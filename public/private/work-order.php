<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Billing\{InvoiceService, QuoteService};
use TallerApp\Http\Page;
use TallerApp\Inventory\PartRepository;
use TallerApp\Settings\Settings;
use TallerApp\Support\{Input, ValidationException};
use TallerApp\View\{Form, Layout};
use TallerApp\WorkOrders\{WorkOrderRepository, WorkOrderService};

[$db, $user] = Page::boot();
$id = Page::idParam();
$order = WorkOrderRepository::find($db, $id) ?? Page::notFound('La orden de trabajo');
$users = $db->query('SELECT id, name FROM users WHERE is_active = 1 ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
$errors = [];
$action = (string) ($_POST['action'] ?? '');

if (Page::isPost()) {
    try {
        $in = Input::post();
        switch ($action) {
            case 'status':
                WorkOrderService::changeStatus($db, $order, (string) ($_POST['to'] ?? ''), $in->bool('confirmed'), $user['id']);
                Page::flash('notice', 'Estado actualizado.');
                break;
            case 'details':
                $data = [
                    'customer_reason' => $in->str('customer_reason', 'El motivo', true, 5000),
                    'diagnosis' => $in->str('diagnosis', 'El diagnóstico', false, 10000),
                    'notes' => $in->str('notes', 'Las notas', false, 10000),
                    'assigned_user_id' => $in->int('assigned_user_id', 'El mecánico', false, 1),
                ];
                $in->check();
                WorkOrderService::updateDetails($db, $order, $data, $user['id']);
                Page::flash('notice', 'Datos de la orden guardados.');
                break;
            case 'add_task':
                $description = $in->str('task_description', 'La descripción', true, 1000);
                $hours = $in->decimal('task_hours', 'Las horas', true, 0.0, 999999.0);
                $rate = $in->decimal('task_rate', 'El precio por hora') ?? Settings::float('default_hourly_rate', 0);
                $in->check();
                WorkOrderService::addTask($db, $order, $description, $hours, $rate, $user['id']);
                Page::flash('notice', 'Trabajo añadido.');
                break;
            case 'delete_task':
                WorkOrderService::deleteTask($db, $order, (int) ($_POST['task_id'] ?? 0), $user['id']);
                Page::flash('notice', 'Trabajo eliminado.');
                break;
            case 'add_part':
                $partId = $in->int('part_id', 'La pieza', true, 1);
                $quantity = $in->decimal('part_quantity', 'La cantidad', true);
                $price = $in->decimal('part_price', 'El precio');
                $in->check();
                WorkOrderService::addPart($db, $order, $partId, $quantity, $price, $user['id']);
                Page::flash('notice', 'Pieza añadida y descontada del stock.');
                break;
            case 'remove_part':
                WorkOrderService::removePart($db, $order, (int) ($_POST['line_id'] ?? 0), $user['id']);
                Page::flash('notice', 'Pieza retirada y devuelta al stock.');
                break;
            case 'create_invoice':
                $invoiceId = InvoiceService::createFromWorkOrder($db, $id, $user['id']);
                Page::flash('notice', 'Factura creada.');
                redirect('private/invoice.php', ['id' => $invoiceId]);
            case 'create_quote':
                $quoteId = QuoteService::createFromWorkOrder($db, $id, $user['id']);
                Page::flash('notice', 'Presupuesto creado. Revísalo e imprímelo para el cliente.');
                redirect('private/quote.php', ['id' => $quoteId]);
        }
        redirect('private/work-order.php', ['id' => $id]);
    } catch (ValidationException $e) {
        $errors = $e->errors;
        $order = WorkOrderRepository::find($db, $id);
    }
}

$tasks = WorkOrderRepository::tasks($db, $id);
$parts = WorkOrderRepository::parts($db, $id);
$next = WorkOrderRepository::nextStatuses($db, (int) $order['status_id']);
$editable = !(int) $order['is_terminal'];
$vatRate = Settings::float('default_vat_rate', 21);
$subtotal = WorkOrderRepository::total($order);
$vat = round($subtotal * $vatRate / 100, 2);
$partOptions = $editable ? PartRepository::options($db) : [];

$quotes = $db->prepare('SELECT q.id, q.version, q.total, s.code, s.name FROM quotes q JOIN quote_statuses s ON s.id = q.status_id WHERE q.work_order_id = ? ORDER BY q.version DESC');
$quotes->execute([$id]);
$quotes = $quotes->fetchAll();
$invoices = $db->prepare('SELECT i.id, i.invoice_number, i.total, s.code, s.name FROM invoices i JOIN invoice_statuses s ON s.id = i.status_id WHERE i.work_order_id = ? ORDER BY i.id DESC');
$invoices->execute([$id]);
$invoices = $invoices->fetchAll();

// Mensaje de WhatsApp preparado según el estado de la orden.
$firstName = strtok((string) $order['client_name'], ' ') ?: '';
$workshop = TallerApp\Settings\Settings::get('workshop_name', 'el taller');
$waText = match ($order['status_code']) {
    'finished' => "Hola {$firstName}, tu {$order['vehicle_name']} ({$order['registration_plate']}) ya está listo en {$workshop}. Importe: " . money($subtotal + $vat) . '. ¡Te esperamos!',
    'awaiting_approval', 'quotation' => "Hola {$firstName}, ya tenemos el presupuesto de tu {$order['vehicle_name']} ({$order['registration_plate']}): " . money($subtotal + $vat) . ' con IVA. ¿Damos el visto bueno?',
    'awaiting_parts' => "Hola {$firstName}, estamos esperando una pieza para tu {$order['vehicle_name']} ({$order['registration_plate']}). Te avisamos en cuanto llegue.",
    default => "Hola {$firstName}, te escribimos de {$workshop} sobre tu {$order['vehicle_name']} ({$order['registration_plate']}).",
};

Layout::start($order['work_order_number'], $user, 'work-orders.php');
Layout::heading(
    $order['work_order_number'],
    Layout::badge($order['status_name'], $order['status_code']) . Layout::contactButtons($order['client_phone'], $waText),
    'Entrada ' . dateTimeEs($order['received_at'])
);
echo Form::errorSummary($errors);
?>
<section class="panel">
    <dl class="facts">
        <div><dt>Vehículo</dt><dd><a href="<?= e(url('private/vehicle.php', ['id' => $order['vehicle_id']])) ?>"><span class="plate"><?= e($order['registration_plate']) ?></span></a> <?= e($order['vehicle_name']) ?></dd></div>
        <div><dt>Cliente</dt><dd><a href="<?= e(url('private/client.php', ['id' => $order['client_id']])) ?>"><?= e($order['client_name']) ?></a> · <?= e($order['client_phone']) ?></dd></div>
        <div><dt>Km a la entrada</dt><dd><?= $order['entry_mileage'] !== null ? number_format((int) $order['entry_mileage'], 0, ',', '.') : '—' ?></dd></div>
        <div><dt>Mecánico</dt><dd><?= e($order['assigned_name'] ?? 'Sin asignar') ?></dd></div>
        <div><dt>Terminada</dt><dd><?= dateTimeEs($order['completed_at']) ?></dd></div>
        <div><dt>Entregada</dt><dd><?= dateTimeEs($order['delivered_at']) ?></dd></div>
    </dl>
</section>

<?php if ($next): ?>
<section class="panel">
    <h2>Siguiente paso</h2>
    <form method="post">
        <?= Form::csrf() ?>
        <input type="hidden" name="action" value="status">
        <div class="status-flow">
            <?php foreach ($next as $s): ?>
                <button class="btn <?= $s['code'] === 'cancelled' ? 'btn-danger' : 'btn-secondary' ?>" name="to" value="<?= e($s['code']) ?>"
                        data-confirm="<?= $s['requires_confirmation'] ? e(WorkOrderService::confirmationText($s['required_action_code'])) : '' ?>">→ <?= e($s['name']) ?></button>
            <?php endforeach; ?>
        </div>
        <div class="confirm-box" id="confirm-box">
            <label class="check"><input type="checkbox" name="confirmed" value="1" id="confirmed"> <span id="confirm-text"></span></label>
        </div>
    </form>
</section>
<?php endif; ?>

<div>
<section class="panel">
    <div class="panel-head"><h2>Mano de obra</h2></div>
    <?php if ($tasks): ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Trabajo</th><th class="num">Horas</th><th class="num">€/hora</th><th class="num">Importe</th><?php if ($editable): ?><th></th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($tasks as $t): ?>
            <tr>
                <td><?= e($t['description']) ?></td>
                <td class="num"><?= qty($t['labor_hours']) ?></td>
                <td class="num"><?= money($t['hourly_rate']) ?></td>
                <td class="num"><?= money($t['labor_amount']) ?></td>
                <?php if ($editable): ?><td class="num"><form method="post" class="inline"><?= Form::csrf() ?><input type="hidden" name="action" value="delete_task"><input type="hidden" name="task_id" value="<?= (int) $t['id'] ?>"><button class="btn btn-ghost btn-sm" aria-label="Eliminar trabajo" onclick="return confirm('¿Eliminar este trabajo?')">✕</button></form></td><?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php else: ?>
        <p class="empty">Sin trabajos registrados.</p>
    <?php endif; ?>
    <?php if ($editable): ?>
    <form method="post" class="inline-form">
        <?= Form::csrf() ?><input type="hidden" name="action" value="add_task">
        <?= Form::input('task_description', 'Trabajo', $action === 'add_task' ? ($_POST['task_description'] ?? '') : '', $errors, ['required' => true, 'maxlength' => 1000, 'placeholder' => 'Cambio de pastillas delanteras']) ?>
        <?= Form::input('task_hours', 'Horas', $action === 'add_task' ? ($_POST['task_hours'] ?? '') : '', $errors, ['inputmode' => 'decimal', 'required' => true, 'placeholder' => '1,5']) ?>
        <?= Form::input('task_rate', '€/hora', $action === 'add_task' ? ($_POST['task_rate'] ?? '') : qty(Settings::float('default_hourly_rate', 0)), $errors, ['inputmode' => 'decimal']) ?>
        <button class="btn btn-secondary">Añadir</button>
    </form>
    <?php endif; ?>
</section>

<section class="panel">
    <div class="panel-head"><h2>Piezas</h2></div>
    <?php if ($parts): ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Pieza</th><th class="num">Cant.</th><th class="num">Precio</th><th class="num">Importe</th><?php if ($editable): ?><th></th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($parts as $p): ?>
            <tr>
                <td><a href="<?= e(url('private/part.php', ['id' => $p['part_id']])) ?>"><?= e($p['description']) ?></a></td>
                <td class="num"><?= qty($p['quantity']) ?></td>
                <td class="num"><?= money($p['unit_sale_price']) ?></td>
                <td class="num"><?= money($p['line_amount']) ?></td>
                <?php if ($editable): ?><td class="num"><form method="post" class="inline"><?= Form::csrf() ?><input type="hidden" name="action" value="remove_part"><input type="hidden" name="line_id" value="<?= (int) $p['id'] ?>"><button class="btn btn-ghost btn-sm" aria-label="Quitar pieza" onclick="return confirm('¿Quitar esta pieza? Volverá al stock.')">✕</button></form></td><?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php else: ?>
        <p class="empty">Sin piezas.</p>
    <?php endif; ?>
    <?php if ($editable): ?>
        <?php if ($partOptions): ?>
        <form method="post" class="inline-form">
            <?= Form::csrf() ?><input type="hidden" name="action" value="add_part">
            <?= Form::select('part_id', 'Pieza del inventario', $partOptions, $action === 'add_part' ? ($_POST['part_id'] ?? '') : '', $errors, ['placeholder' => '— Elige —', 'required' => true]) ?>
            <?= Form::input('part_quantity', 'Cantidad', $action === 'add_part' ? ($_POST['part_quantity'] ?? '1') : '1', $errors, ['inputmode' => 'decimal', 'required' => true]) ?>
            <?= Form::input('part_price', 'Precio (opcional)', $action === 'add_part' ? ($_POST['part_price'] ?? '') : '', $errors, ['inputmode' => 'decimal', 'placeholder' => 'PVP']) ?>
            <button class="btn btn-secondary">Añadir</button>
        </form>
        <?php else: ?>
            <p class="muted small">Para añadir piezas, primero <a href="<?= e(url('private/part-form.php')) ?>">regístralas en el inventario</a>.</p>
        <?php endif; ?>
    <?php endif; ?>
</section>
</div>

<div class="columns">
<section class="panel">
    <h2>Detalles</h2>
    <?php if ($editable): ?>
    <form method="post">
        <?= Form::csrf() ?><input type="hidden" name="action" value="details">
        <div class="form-grid">
            <?= Form::textarea('customer_reason', 'Motivo del cliente *', $action === 'details' ? ($_POST['customer_reason'] ?? '') : $order['customer_reason'], $errors, ['required' => true]) ?>
            <?= Form::textarea('diagnosis', 'Diagnóstico', $action === 'details' ? ($_POST['diagnosis'] ?? '') : $order['diagnosis'], $errors, ['rows' => 4]) ?>
            <?= Form::textarea('notes', 'Notas internas', $action === 'details' ? ($_POST['notes'] ?? '') : $order['notes'], $errors) ?>
            <?= Form::select('assigned_user_id', 'Mecánico asignado', $users, $order['assigned_user_id'] ?? '', $errors, ['placeholder' => '— Sin asignar —']) ?>
        </div>
        <div class="form-actions"><button class="btn btn-primary">Guardar detalles</button></div>
    </form>
    <?php else: ?>
        <dl class="facts" style="grid-template-columns:1fr">
            <div><dt>Motivo del cliente</dt><dd><?= nl2br(e($order['customer_reason'])) ?></dd></div>
            <div><dt>Diagnóstico</dt><dd><?= nl2br(e($order['diagnosis'] ?: '—')) ?></dd></div>
            <div><dt>Notas</dt><dd><?= nl2br(e($order['notes'] ?: '—')) ?></dd></div>
        </dl>
    <?php endif; ?>
</section>

<section class="panel">
    <h2>Importe</h2>
    <div class="totals">
        <div><span>Mano de obra</span><span><?= money($order['labor_total']) ?></span></div>
        <div><span>Piezas</span><span><?= money($order['parts_total']) ?></span></div>
        <div><span>Base imponible</span><span><?= money($subtotal) ?></span></div>
        <div><span>IVA <?= qty($vatRate) ?> %</span><span><?= money($vat) ?></span></div>
        <div class="grand"><span>Total</span><span><?= money($subtotal + $vat) ?></span></div>
    </div>
    <div id="billing">
    <div class="form-actions" style="justify-content:flex-start">
        <?php if ($editable && ($tasks || $parts)): ?>
            <form method="post" class="inline"><?= Form::csrf() ?><button class="btn btn-secondary" name="action" value="create_quote"><?= $quotes ? 'Nueva versión de presupuesto' : 'Crear presupuesto' ?></button></form>
        <?php endif; ?>
        <?php if (!$invoices && ($tasks || $parts) && $order['status_code'] !== 'cancelled'): ?>
            <form method="post" class="inline"><?= Form::csrf() ?><button class="btn btn-primary" name="action" value="create_invoice"
                onclick="return confirm('¿Crear la factura con las líneas actuales? Después no se podrá modificar el importe.')">Crear factura</button></form>
        <?php endif; ?>
    </div>
    <?php if ($quotes): ?>
        <h3 style="margin-top:18px">Presupuestos</h3>
        <?php foreach ($quotes as $qt): ?>
            <p><a href="<?= e(url('private/quote.php', ['id' => $qt['id']])) ?>">Versión <?= (int) $qt['version'] ?></a> · <?= Layout::badge($qt['name'], $qt['code']) ?> · <?= money($qt['total']) ?></p>
        <?php endforeach; ?>
    <?php endif; ?>
    <?php if ($invoices): ?>
        <h3 style="margin-top:18px">Facturas</h3>
        <?php foreach ($invoices as $inv): ?>
            <p><a href="<?= e(url('private/invoice.php', ['id' => $inv['id']])) ?>"><?= e($inv['invoice_number']) ?></a> · <?= Layout::badge($inv['name'], $inv['code']) ?> · <?= money($inv['total']) ?></p>
        <?php endforeach; ?>
    <?php endif; ?>
    </div>
</section>
</div>

<script>
    // Los cambios de estado que requieren confirmación muestran una casilla antes de enviarse.
    document.querySelectorAll('.status-flow button[data-confirm]').forEach(btn => {
        btn.addEventListener('click', e => {
            const text = btn.dataset.confirm;
            const box = document.getElementById('confirm-box');
            const check = document.getElementById('confirmed');
            if (!text) { check.checked = false; return; }
            if (!box.classList.contains('show') || document.getElementById('confirm-text').dataset.for !== btn.value) {
                e.preventDefault();
                box.classList.add('show');
                document.getElementById('confirm-text').textContent = text + ' Después pulsa de nuevo «' + btn.textContent.trim() + '».';
                document.getElementById('confirm-text').dataset.for = btn.value;
                check.checked = false;
                check.focus();
            } else if (!check.checked) {
                e.preventDefault();
                check.focus();
            }
        });
    });
</script>
<?= TallerApp\View\FilesPanel::render($db, 'work_order', $id, $user, 'Fotos del estado del vehículo, piezas dañadas, presupuestos firmados…') ?>
<?php Layout::end();
