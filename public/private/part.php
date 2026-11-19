<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Http\Page;
use TallerApp\Inventory\{InventoryService, PartRepository};
use TallerApp\Support\{Input, ValidationException};
use TallerApp\View\{Form, Layout};

[$db, $user] = Page::boot();
$id = Page::idParam();
$part = PartRepository::find($db, $id) ?? Page::notFound('La pieza');
$errors = [];

if (Page::isPost()) {
    try {
        $in = Input::post();
        $type = $in->str('type', 'El tipo', true);
        $direction = $in->str('direction', 'La dirección', true);
        $quantity = $in->decimal('quantity', 'La cantidad', true);
        $reason = $in->str('reason', 'El motivo', true, 255);
        if ($type !== null && !isset(InventoryService::MANUAL_TYPES[$type])) {
            $in->error('type', 'Elige un tipo de la lista.');
        }
        $in->check();
        $signed = $direction === 'out' ? -$quantity : $quantity;
        InventoryService::move($db, $id, $type, $signed, $user['id'], [], $reason);
        Page::flash('notice', 'Movimiento registrado.');
        redirect('private/part.php', ['id' => $id]);
    } catch (ValidationException $e) {
        $errors = $e->errors;
    }
}

$movements = InventoryService::movements($db, $id);
$isLow = (float) $part['current_stock'] <= (float) $part['minimum_stock'];

Layout::start($part['name'], $user, 'inventory.php');
Layout::heading($part['name'], Layout::button('Editar', url('private/part-form.php', ['id' => $id]), 'secondary'), 'Ref. ' . $part['reference_code']);
echo Form::errorSummary($errors);
?>
<div class="grid">
    <article class="card"><span class="muted">Stock actual</span><div class="metric"><?= qty($part['current_stock']) ?></div><?= $isLow ? Layout::badge('Por debajo del mínimo', 'low') : '' ?></article>
    <article class="card"><span class="muted">Stock mínimo</span><div class="metric"><?= qty($part['minimum_stock']) ?></div></article>
    <article class="card"><span class="muted">Precio de compra</span><div class="metric"><?= money($part['purchase_price']) ?></div></article>
    <article class="card"><span class="muted">Precio de venta</span><div class="metric"><?= money($part['sale_price']) ?></div></article>
</div>

<div class="columns">
<section class="panel">
    <h2>Movimientos</h2>
    <?php if (!$movements): ?>
        <p class="empty">Sin movimientos todavía.</p>
    <?php else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Fecha</th><th>Tipo</th><th>Detalle</th><th class="num">Cantidad</th><th class="num">Stock</th></tr></thead>
        <tbody>
        <?php foreach ($movements as $m): ?>
            <tr>
                <td><?= dateTimeEs($m['occurred_at']) ?><div class="muted small"><?= e($m['user_name']) ?></div></td>
                <td><?= e($m['type_name']) ?></td>
                <td><?php if ($m['work_order_number']): ?><a href="<?= e(url('private/work-order.php', ['id' => $m['work_order_id']])) ?>"><?= e($m['work_order_number']) ?></a> <?php endif; ?>
                    <?php if ($m['purchase_order_id']): ?><a href="<?= e(url('private/purchase-order.php', ['id' => $m['purchase_order_id']])) ?>">Pedido #<?= (int) $m['purchase_order_id'] ?></a> <?php endif; ?>
                    <?= e($m['reason'] ?? '') ?></td>
                <td class="num" style="color:<?= (float) $m['quantity'] < 0 ? 'var(--bad)' : 'var(--ok)' ?>"><?= ((float) $m['quantity'] > 0 ? '+' : '') . qty($m['quantity']) ?></td>
                <td class="num"><?= qty($m['resulting_stock']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>

<section class="panel">
    <h2>Ajustar stock</h2>
    <p class="muted small">Para entradas de proveedor usa mejor un <a href="<?= e(url('private/purchase-orders.php')) ?>">pedido</a>; las piezas usadas en reparaciones se descuentan solas desde la orden de trabajo.</p>
    <form method="post">
        <?= Form::csrf() ?>
        <div class="form-grid">
            <?= Form::select('direction', 'Operación', ['in' => 'Entrada (+)', 'out' => 'Salida (−)'], $_POST['direction'] ?? 'in', $errors) ?>
            <?= Form::input('quantity', 'Cantidad', $_POST['quantity'] ?? '', $errors, ['inputmode' => 'decimal', 'required' => true]) ?>
            <?= Form::select('type', 'Tipo', InventoryService::MANUAL_TYPES, $_POST['type'] ?? 'manual_adjustment', $errors, ['wide' => true]) ?>
            <?= Form::input('reason', 'Motivo', $_POST['reason'] ?? '', $errors, ['required' => true, 'maxlength' => 255, 'wide' => true, 'placeholder' => 'Recuento, pieza dañada, compra en tienda…']) ?>
        </div>
        <div class="form-actions"><button class="btn btn-primary">Registrar movimiento</button></div>
    </form>
    <?php if ($part['supplier_name'] || $part['description'] || $part['notes']): ?>
        <hr style="border:0;border-top:1px solid var(--line);margin:18px 0">
        <dl class="facts">
            <?php if ($part['supplier_name']): ?><div><dt>Proveedor</dt><dd><a href="<?= e(url('private/supplier-form.php', ['id' => $part['primary_supplier_id']])) ?>"><?= e($part['supplier_name']) ?></a></dd></div><?php endif; ?>
            <?php if ($part['description']): ?><div class="field-wide"><dt>Descripción</dt><dd><?= nl2br(e($part['description'])) ?></dd></div><?php endif; ?>
            <?php if ($part['notes']): ?><div class="field-wide"><dt>Notas</dt><dd><?= nl2br(e($part['notes'])) ?></dd></div><?php endif; ?>
        </dl>
    <?php endif; ?>
</section>
</div>
<?= TallerApp\View\FilesPanel::render($db, 'part', $id, $user, 'Fotos de la pieza, fichas técnicas, garantías…') ?>
<?php Layout::end();
