<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Http\Page;
use TallerApp\Inventory\SupplierRepository;
use TallerApp\Support\{Input, ValidationException};
use TallerApp\View\{Form, Layout};

[$db, $user] = Page::boot();
$id = Page::idParam() ?: null;
$supplier = $id ? SupplierRepository::find($db, $id) : null;
if ($id && !$supplier) {
    Page::notFound('El proveedor');
}
$values = $supplier ?? [];
$errors = [];

if (Page::isPost()) {
    try {
        if (isset($_POST['delete']) && $id) {
            SupplierRepository::delete($db, $id, $user['id']);
            Page::flash('notice', 'Proveedor eliminado.');
            redirect('private/suppliers.php');
        }
        SupplierRepository::save($db, $id, SupplierRepository::fromInput(Input::post()), $user['id']);
        Page::flash('notice', $id ? 'Proveedor actualizado.' : 'Proveedor creado.');
        redirect('private/suppliers.php');
    } catch (ValidationException $e) {
        $errors = $e->errors;
        $values = $_POST;
    }
}

$title = $supplier ? 'Editar proveedor' : 'Nuevo proveedor';
Layout::start($title, $user, 'suppliers.php');
Layout::heading($title);
echo Form::errorSummary($errors);
?>
<form method="post" class="panel">
    <?= Form::csrf() ?>
    <div class="form-grid">
        <?= Form::input('name', 'Nombre *', $values['name'] ?? '', $errors, ['required' => true, 'maxlength' => 150]) ?>
        <?= Form::input('tax_id', 'CIF / NIF', $values['tax_id'] ?? '', $errors, ['maxlength' => 30]) ?>
        <?= Form::input('contact_name', 'Persona de contacto', $values['contact_name'] ?? '', $errors, ['maxlength' => 150]) ?>
        <?= Form::input('phone', 'Teléfono', $values['phone'] ?? '', $errors, ['type' => 'tel', 'maxlength' => 30]) ?>
        <?= Form::input('email', 'Email', $values['email'] ?? '', $errors, ['type' => 'email', 'maxlength' => 255]) ?>
        <?= Form::input('address', 'Dirección', $values['address'] ?? '', $errors, ['maxlength' => 255]) ?>
        <?= Form::textarea('notes', 'Notas', $values['notes'] ?? '', $errors) ?>
    </div>
    <div class="form-actions">
        <?php if ($supplier): ?>
            <button class="btn btn-danger left" name="delete" value="1" formnovalidate onclick="return confirm('¿Eliminar este proveedor?')">Eliminar</button>
        <?php endif; ?>
        <a class="btn btn-ghost" href="<?= e(url('private/suppliers.php')) ?>">Cancelar</a>
        <button class="btn btn-primary">Guardar</button>
    </div>
</form>
<?php Layout::end();
