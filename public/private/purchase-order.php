<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Http\Page;
use TallerApp\Inventory\PurchaseOrderService;
use TallerApp\Support\ValidationException;
use TallerApp\View\{Form, Layout};

[$db, $user] = Page::boot();
$id = Page::idParam();
$order = PurchaseOrderService::find($db, $id) ?? Page::notFound('El pedido');

if (Page::isPost()) {
    try {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'receive') {
            PurchaseOrderService::receiveAll($db, $id, $user['id']);
            Page::flash('notice', 'Pedido recibido. El stock se ha actualizado.');
        } elseif (in_array($action, ['ordered', 'cancelled'], true)) {
            PurchaseOrderService::setStatus($db, $id, $action, $user['id']);
            Page::flash('notice', $action === 'ordered' ? 'Pedido marcado como enviado al proveedor.' : 'Pedido cancelado.');
        }
    } catch (ValidationException $e) {
        Page::flash('error', $e->getMessage());
    }
    redirect('private/purchase-order.php', ['id' => $id]);
}

$items = PurchaseOrderService::items($db, $id);
$total = array_sum(array_column($items, 'line_total'));
$code = $order['status_code'];

$actions = '';
if (in_array($code, ['draft', 'ordered', 'partial'], true)) {
    $actions .= '<form method="post" class="inline">' . Form::csrf() . '<button class="btn btn-primary" name="action" value="receive" onclick="return confirm(\'¿Has recibido todas las piezas? Se sumarán al stock.\')">Marcar como recibido</button></form>';
}
if ($code === 'draft') {
    $actions .= '<form method="post" class="inline">' . Form::csrf() . '<button class="btn btn-secondary" name="action" value="ordered">Marcar como enviado</button></form>';
}
if (in_array($code, ['draft', 'ordered'], true)) {
    $actions .= '<form method="post" class="inline">' . Form::csrf() . '<button class="btn btn-danger" name="action" value="cancelled" onclick="return confirm(\'¿Cancelar este pedido?\')">Cancelar pedido</button></form>';
}

Layout::start('Pedido #' . $id, $user, 'purchase-orders.php');
Layout::heading('Pedido #' . $id . ' · ' . $order['supplier_name'], $actions);
?>
<section class="panel">
    <dl class="facts">
        <div><dt>Estado</dt><dd><?= Layout::badge($order['status_name'], $code === 'received' ? 'paid' : $code) ?></dd></div>
        <div><dt>Fecha</dt><dd><?= dateEs($order['ordered_at']) ?></dd></div>
        <div><dt>Llegada prevista</dt><dd><?= dateEs($order['expected_arrival_on']) ?></dd></div>
        <div><dt>Recibido</dt><dd><?= dateTimeEs($order['received_at']) ?></dd></div>
        <div><dt>Proveedor</dt><dd><?= e($order['supplier_name']) ?><?= $order['supplier_phone'] ? ' · ' . e($order['supplier_phone']) : '' ?></dd></div>
        <div><dt>Creado por</dt><dd><?= e($order['created_by']) ?></dd></div>
    </dl>
    <?php if ($order['notes']): ?><p class="muted"><?= nl2br(e($order['notes'])) ?></p><?php endif; ?>
</section>
<section class="panel">
    <div class="table-wrap"><table>
        <thead><tr><th>Pieza</th><th>Referencia</th><th class="num">Cantidad</th><th class="num">Recibido</th><th class="num">Precio</th><th class="num">Importe</th></tr></thead>
        <tbody>
        <?php foreach ($items as $i): ?>
            <tr>
                <td><a href="<?= e(url('private/part.php', ['id' => $i['part_id']])) ?>"><?= e($i['name']) ?></a></td>
                <td><?= e($i['reference_code']) ?></td>
                <td class="num"><?= qty($i['quantity']) ?></td>
                <td class="num"><?= qty($i['received_quantity']) ?></td>
                <td class="num"><?= money($i['unit_purchase_price']) ?></td>
                <td class="num"><?= money($i['line_total']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr><td colspan="5">Total (sin IVA)</td><td class="num"><?= money($total) ?></td></tr></tfoot>
    </table></div>
</section>
<?= TallerApp\View\FilesPanel::render($db, 'purchase_order', $id, $user, 'Albaranes y facturas del proveedor…') ?>
<?php Layout::end();
