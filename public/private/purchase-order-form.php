<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Http\Page;
use TallerApp\Inventory\{PurchaseOrderService, SupplierRepository};
use TallerApp\Support\{Input, ValidationException};
use TallerApp\View\{Form, Layout};

[$db, $user] = Page::boot();
$suppliers = SupplierRepository::options($db);
$parts = $db->query('SELECT id, name, reference_code, purchase_price, current_stock, minimum_stock FROM parts ORDER BY name')->fetchAll();
$partsById = array_column($parts, null, 'id');
$errors = [];
$values = [];
$rows = [];

// Precarga: piezas por debajo del mínimo (?low=1)
if (!empty($_GET['low'])) {
    foreach ($parts as $p) {
        if ((float) $p['current_stock'] <= (float) $p['minimum_stock']) {
            $rows[] = ['part_id' => $p['id'], 'quantity' => max(1, (float) $p['minimum_stock'] * 2 - (float) $p['current_stock']), 'price' => $p['purchase_price']];
        }
    }
}

if (Page::isPost()) {
    $values = $_POST;
    try {
        $in = Input::post();
        $supplierId = $in->int('supplier_id', 'El proveedor', true, 1);
        if ($supplierId !== null && !isset($suppliers[$supplierId])) {
            $in->error('supplier_id', 'Elige un proveedor de la lista.');
        }
        $expected = $in->date('expected_arrival_on', 'La fecha prevista');
        $notes = $in->str('notes', 'Las notas', false, 5000);
        $items = [];
        $rows = [];
        foreach ((array) ($_POST['items'] ?? []) as $i => $row) {
            $rowIn = new Input((array) $row);
            $partId = $rowIn->int('part_id', '', false, 1);
            if ($partId === null) {
                continue;
            }
            $quantity = $rowIn->decimal('quantity', 'La cantidad', true);
            $price = $rowIn->decimal('price', 'El precio') ?? (float) ($partsById[$partId]['purchase_price'] ?? 0);
            $rows[] = ['part_id' => $partId, 'quantity' => $row['quantity'] ?? '', 'price' => $row['price'] ?? ''];
            if (!isset($partsById[$partId])) {
                $in->error('items', 'Alguna pieza no existe.');
            } elseif ($quantity === null || $quantity <= 0) {
                $in->error('items', 'Cada línea necesita una cantidad mayor que cero.');
            } else {
                $items[] = ['part_id' => $partId, 'quantity' => $quantity, 'unit_purchase_price' => $price];
            }
        }
        $in->check();
        $id = PurchaseOrderService::create($db, $supplierId, $expected, $notes, $items, $user['id']);
        Page::flash('notice', 'Pedido creado como borrador.');
        redirect('private/purchase-order.php', ['id' => $id]);
    } catch (ValidationException $e) {
        $errors = $e->errors;
    }
}
if (!$rows) {
    $rows[] = ['part_id' => '', 'quantity' => '', 'price' => ''];
}

Layout::start('Nuevo pedido', $user, 'purchase-orders.php');
Layout::heading('Nuevo pedido a proveedor', Layout::button('Rellenar con stock bajo', url('private/purchase-order-form.php', ['low' => 1]), 'secondary'));
echo Form::errorSummary($errors);
if (!$suppliers || !$parts): ?>
    <div class="alert alert-warn">Necesitas al menos un <a href="<?= e(url('private/supplier-form.php')) ?>">proveedor</a> y una <a href="<?= e(url('private/part-form.php')) ?>">pieza</a> para crear un pedido.</div>
<?php endif; ?>
<form method="post" class="panel">
    <?= Form::csrf() ?>
    <div class="form-grid">
        <?= Form::select('supplier_id', 'Proveedor *', $suppliers, $values['supplier_id'] ?? '', $errors, ['placeholder' => '— Elige —', 'required' => true]) ?>
        <?= Form::input('expected_arrival_on', 'Llegada prevista', $values['expected_arrival_on'] ?? '', $errors, ['type' => 'date']) ?>
    </div>
    <h2 style="margin-top:20px">Piezas</h2>
    <?php if (isset($errors['items'])): ?><p class="field-error"><?= e($errors['items']) ?></p><?php endif; ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Pieza</th><th class="num" style="width:120px">Cantidad</th><th class="num" style="width:140px">Precio unidad</th><th style="width:50px"></th></tr></thead>
        <tbody id="po-rows">
        <?php foreach ($rows as $i => $row): ?>
            <tr>
                <td><select name="items[<?= $i ?>][part_id]" aria-label="Pieza"><option value="">— Elige pieza —</option>
                    <?php foreach ($parts as $p): ?><option value="<?= (int) $p['id'] ?>" data-price="<?= e((string) $p['purchase_price']) ?>"<?= (string) $p['id'] === (string) $row['part_id'] ? ' selected' : '' ?>><?= e($p['name'] . ' · ' . $p['reference_code'] . ' (stock ' . qty($p['current_stock']) . ')') ?></option><?php endforeach; ?>
                </select></td>
                <td><input name="items[<?= $i ?>][quantity]" value="<?= e(is_float($row['quantity']) ? qty($row['quantity']) : (string) $row['quantity']) ?>" inputmode="decimal" aria-label="Cantidad"></td>
                <td><input name="items[<?= $i ?>][price]" value="<?= e((string) $row['price']) ?>" inputmode="decimal" aria-label="Precio unidad" placeholder="Precio"></td>
                <td><button type="button" class="btn btn-ghost btn-sm" onclick="removeRow(this)" aria-label="Quitar línea">✕</button></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <p><button type="button" class="btn btn-secondary btn-sm" onclick="addRow()">+ Añadir pieza</button></p>
    <div class="form-grid"><?= Form::textarea('notes', 'Notas', $values['notes'] ?? '', $errors) ?></div>
    <div class="form-actions">
        <a class="btn btn-ghost" href="<?= e(url('private/purchase-orders.php')) ?>">Cancelar</a>
        <button class="btn btn-primary">Crear pedido</button>
    </div>
</form>
<script>
    let next = <?= count($rows) ?>;
    const tbody = document.getElementById('po-rows');
    function addRow() {
        const row = tbody.rows[0].cloneNode(true);
        row.querySelectorAll('select, input').forEach(el => {
            el.name = el.name.replace(/items\[\d+\]/, 'items[' + next + ']');
            el.value = '';
        });
        next++;
        tbody.appendChild(row);
    }
    function removeRow(btn) {
        if (tbody.rows.length > 1) btn.closest('tr').remove();
    }
    tbody.addEventListener('change', e => {
        if (e.target.tagName !== 'SELECT') return;
        const price = e.target.selectedOptions[0]?.dataset.price;
        const input = e.target.closest('tr').querySelector('input[name$="[price]"]');
        if (price && !input.value) input.value = price;
    });
</script>
<?php Layout::end();
