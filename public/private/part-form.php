<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Http\Page;
use TallerApp\Inventory\{PartRepository, SupplierRepository};
use TallerApp\Support\{Input, ValidationException};
use TallerApp\View\{Form, Layout};

[$db, $user] = Page::boot();
$id = Page::idParam() ?: null;
$part = $id ? PartRepository::find($db, $id) : null;
if ($id && !$part) {
    Page::notFound('La pieza');
}
$values = $part ?? [];
$errors = [];
$suppliers = SupplierRepository::options($db);

if (Page::isPost()) {
    try {
        if (isset($_POST['delete']) && $id) {
            PartRepository::delete($db, $id, $user['id']);
            Page::flash('notice', 'Pieza eliminada.');
            redirect('private/inventory.php');
        }
        $in = Input::post();
        $data = PartRepository::fromInput($in, $id === null);
        if ($data['primary_supplier_id'] !== null && !isset($suppliers[$data['primary_supplier_id']])) {
            throw ValidationException::single('Elige un proveedor de la lista.', 'primary_supplier_id');
        }
        $savedId = PartRepository::save($db, $id, $data, $user['id']);
        Page::flash('notice', $id ? 'Pieza actualizada.' : 'Pieza creada.');
        redirect('private/part.php', ['id' => $savedId]);
    } catch (ValidationException $e) {
        $errors = $e->errors;
        $values = $_POST;
    }
}

$title = $part ? 'Editar pieza' : 'Nueva pieza';
Layout::start($title, $user, 'inventory.php');
Layout::heading($title);
echo Form::errorSummary($errors);
?>
<form method="post" class="panel">
    <?= Form::csrf() ?>
    <div class="form-grid cols-3">
        <?= Form::input('name', 'Nombre *', $values['name'] ?? '', $errors, ['required' => true, 'maxlength' => 200, 'placeholder' => 'Filtro de aceite']) ?>
        <?= Form::input('reference_code', 'Referencia *', $values['reference_code'] ?? '', $errors, ['required' => true, 'maxlength' => 100]) ?>
        <?= Form::select('primary_supplier_id', 'Proveedor habitual', $suppliers, $values['primary_supplier_id'] ?? '', $errors, ['placeholder' => '—']) ?>
        <?= Form::input('purchase_price', 'Precio de compra', $values['purchase_price'] ?? '', $errors, ['inputmode' => 'decimal']) ?>
        <?= Form::input('sale_price', 'Precio de venta (sin IVA)', $values['sale_price'] ?? '', $errors, ['inputmode' => 'decimal']) ?>
        <?= Form::input('minimum_stock', 'Avisar cuando queden', $values['minimum_stock'] ?? '', $errors, ['inputmode' => 'decimal']) ?>
        <?php if (!$part): ?>
            <?= Form::input('initial_stock', 'Stock inicial', $values['initial_stock'] ?? '', $errors, ['inputmode' => 'decimal', 'hint' => 'Después, el stock solo cambia con movimientos (pedidos, órdenes o ajustes).']) ?>
        <?php endif; ?>
        <?= Form::textarea('description', 'Descripción', $values['description'] ?? '', $errors) ?>
        <?= Form::textarea('notes', 'Notas internas', $values['notes'] ?? '', $errors) ?>
    </div>
    <div class="form-actions">
        <?php if ($part): ?>
            <button class="btn btn-danger left" name="delete" value="1" formnovalidate
                    onclick="return confirm('¿Eliminar esta pieza? Solo es posible si nunca se ha usado.')">Eliminar</button>
        <?php endif; ?>
        <a class="btn btn-ghost" href="<?= e($part ? url('private/part.php', ['id' => $id]) : url('private/inventory.php')) ?>">Cancelar</a>
        <button class="btn btn-primary">Guardar</button>
    </div>
</form>
<?php Layout::end();
