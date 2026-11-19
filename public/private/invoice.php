<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Billing\{BillingDocument, InvoiceService};
use TallerApp\Clients\ClientRepository;
use TallerApp\Http\Page;
use TallerApp\Settings\Settings;
use TallerApp\Support\{Input, ValidationException};
use TallerApp\View\{Form, Layout};

[$db, $user] = Page::boot();
$id = Page::idParam();
$invoice = InvoiceService::find($db, $id) ?? Page::notFound('La factura');
$errors = [];

if (Page::isPost()) {
    try {
        $in = Input::post();
        switch ($_POST['action'] ?? '') {
            case 'pay':
                $amount = $in->decimal('amount', 'El importe', true);
                $paidAt = $in->dateTime('paid_at', 'La fecha', true);
                $method = $in->str('payment_method', 'La forma de pago', true);
                $reference = $in->str('reference', 'La referencia', false, 150);
                $in->check();
                InvoiceService::addPayment($db, $invoice, $amount, $paidAt, $method, $reference, null, $user['id']);
                Page::flash('notice', 'Cobro registrado.');
                break;
            case 'delete_payment':
                if (!Page::isAdmin($user)) {
                    throw ValidationException::single('Solo un administrador puede eliminar cobros.');
                }
                InvoiceService::deletePayment($db, $id, (int) ($_POST['payment_id'] ?? 0), $user['id']);
                Page::flash('notice', 'Cobro eliminado.');
                break;
            case 'notes':
                InvoiceService::updateNotes($db, $id, $in->str('notes', 'Las notas', false, 5000), $user['id']);
                Page::flash('notice', 'Notas guardadas.');
                break;
        }
        redirect('private/invoice.php', ['id' => $id]);
    } catch (ValidationException $e) {
        $errors = $e->errors;
    }
}

$items = InvoiceService::items($db, $id);
$payments = InvoiceService::payments($db, $id);
$client = ClientRepository::find($db, (int) $invoice['client_id']);
$pending = round((float) $invoice['total'] - (float) $invoice['paid'], 2);

$actions = ($invoice['work_order_id'] ? Layout::button('← Orden ' . $invoice['work_order_number'], url('private/work-order.php', ['id' => $invoice['work_order_id']]), 'ghost') : '')
    . '<button class="btn btn-secondary" onclick="window.print()">Imprimir / PDF</button>';

Layout::start('Factura ' . $invoice['invoice_number'], $user, 'invoices.php');
Layout::heading('Factura ' . $invoice['invoice_number'], $actions);
echo Form::errorSummary($errors);
if (empty($client['document_number'])): ?>
    <div class="alert alert-warn no-print">El cliente no tiene DNI/NIF. Para una factura completa, <a href="<?= e(url('private/client-form.php', ['id' => $client['id']])) ?>">añádelo en su ficha</a>.</div>
<?php endif; ?>
<article class="doc">
    <div class="doc-head">
        <div><h2>FACTURA</h2><div class="muted">Nº <?= e($invoice['invoice_number']) ?></div></div>
        <div style="text-align:right">
            <div class="no-print"><?= Layout::badge($invoice['status_name'], $invoice['status_code']) ?></div>
            <div class="small">Fecha: <?= dateEs($invoice['issued_on']) ?></div>
            <?php if ($invoice['work_order_number']): ?><div class="small">Orden: <?= e($invoice['work_order_number']) ?></div><?php endif; ?>
        </div>
    </div>
    <?= BillingDocument::renderParties($client) ?>
    <?php if ($invoice['registration_plate']): ?>
        <p><strong>Vehículo:</strong> <span class="plate"><?= e($invoice['registration_plate']) ?></span> <?= e($invoice['vehicle_name']) ?></p>
    <?php endif; ?>
    <?= BillingDocument::renderItems($items, $invoice) ?>
    <?php if ($invoice['notes']): ?><p><?= nl2br(e($invoice['notes'])) ?></p><?php endif; ?>
    <?php if ($footer = Settings::get('invoice_footer')): ?><p class="muted small" style="margin-top:28px"><?= nl2br(e($footer)) ?></p><?php endif; ?>
</article>

<div class="columns no-print">
<section class="panel">
    <div class="panel-head"><h2>Cobros</h2><span><?= $pending > 0.004 ? 'Pendiente: <strong>' . money($pending) . '</strong>' : Layout::badge('Cobrada', 'paid') ?></span></div>
    <?php if ($payments): ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Fecha</th><th>Forma</th><th>Referencia</th><th class="num">Importe</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($payments as $p): ?>
            <tr>
                <td><?= dateTimeEs($p['paid_at']) ?><div class="muted small"><?= e($p['user_name']) ?></div></td>
                <td><?= e(InvoiceService::PAYMENT_METHODS[$p['payment_method']] ?? $p['payment_method']) ?></td>
                <td><?= e($p['reference'] ?: '—') ?></td>
                <td class="num"><?= money($p['amount']) ?></td>
                <td class="num"><?php if (Page::isAdmin($user)): ?><form method="post" class="inline"><?= Form::csrf() ?><input type="hidden" name="action" value="delete_payment"><input type="hidden" name="payment_id" value="<?= (int) $p['id'] ?>"><button class="btn btn-ghost btn-sm" aria-label="Eliminar cobro" onclick="return confirm('¿Eliminar este cobro?')">✕</button></form><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php else: ?>
        <p class="empty">Sin cobros registrados.</p>
    <?php endif; ?>
    <?php if ($pending > 0.004): ?>
    <form method="post" style="margin-top:14px">
        <?= Form::csrf() ?><input type="hidden" name="action" value="pay">
        <div class="form-grid">
            <?= Form::input('amount', 'Importe', $_POST['amount'] ?? number_format($pending, 2, ',', ''), $errors, ['inputmode' => 'decimal', 'required' => true]) ?>
            <?= Form::select('payment_method', 'Forma de pago', InvoiceService::PAYMENT_METHODS, $_POST['payment_method'] ?? 'tarjeta', $errors) ?>
            <?= Form::input('paid_at', 'Fecha', $_POST['paid_at'] ?? date('Y-m-d\TH:i'), $errors, ['type' => 'datetime-local', 'required' => true]) ?>
            <?= Form::input('reference', 'Referencia (opcional)', $_POST['reference'] ?? '', $errors, ['maxlength' => 150]) ?>
        </div>
        <div class="form-actions"><button class="btn btn-primary">Registrar cobro</button></div>
    </form>
    <?php endif; ?>
</section>
<section class="panel">
    <h2>Notas de la factura</h2>
    <form method="post">
        <?= Form::csrf() ?><input type="hidden" name="action" value="notes">
        <?= Form::textarea('notes', 'Texto que aparece en la factura', $invoice['notes'], $errors, ['rows' => 4]) ?>
        <div class="form-actions"><button class="btn btn-secondary">Guardar notas</button></div>
    </form>
</section>
</div>
<?php Layout::end();
