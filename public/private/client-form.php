<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Clients\ClientRepository;
use TallerApp\Http\Page;
use TallerApp\Support\{Input, ValidationException};
use TallerApp\View\{Form, Layout};

[$db, $user] = Page::boot();
$id = Page::idParam() ?: null;
$client = $id ? ClientRepository::find($db, $id) : null;
if ($id && !$client) {
    Page::notFound('El cliente');
}
$values = $client ?? [];
$errors = [];

if (Page::isPost()) {
    try {
        if (isset($_POST['delete']) && $id) {
            ClientRepository::delete($db, $id, $user['id']);
            Page::flash('notice', 'Cliente eliminado.');
            redirect('private/clients.php');
        }
        $data = ClientRepository::fromInput(Input::post());
        $savedId = ClientRepository::save($db, $id, $data, $user['id']);
        Page::flash('notice', $id ? 'Cliente actualizado.' : 'Cliente creado.');
        $next = $_POST['next'] ?? '';
        if (!$id && $next === 'vehicle') {
            redirect('private/vehicle-form.php', ['client_id' => $savedId]);
        }
        redirect('private/client.php', ['id' => $savedId]);
    } catch (ValidationException $e) {
        $errors = $e->errors;
        $values = $_POST;
    }
}

$title = $client ? 'Editar cliente' : 'Nuevo cliente';
Layout::start($title, $user, 'clients.php');
Layout::heading($title, $client ? Layout::button('Ver ficha', url('private/client.php', ['id' => $id]), 'secondary') : '');
echo Form::errorSummary($errors);
?>
<form method="post" class="panel">
    <?= Form::csrf() ?>
    <div class="form-grid">
        <?= Form::input('first_name', 'Nombre *', $values['first_name'] ?? '', $errors, ['required' => true, 'maxlength' => 100, 'autocomplete' => 'off']) ?>
        <?= Form::input('last_name', 'Apellidos *', $values['last_name'] ?? '', $errors, ['required' => true, 'maxlength' => 150, 'autocomplete' => 'off']) ?>
        <?= Form::input('phone', 'Teléfono *', $values['phone'] ?? '', $errors, ['required' => true, 'type' => 'tel', 'maxlength' => 30]) ?>
        <?= Form::input('email', 'Email', $values['email'] ?? '', $errors, ['type' => 'email', 'maxlength' => 255]) ?>
        <?= Form::input('document_number', 'DNI / NIF', $values['document_number'] ?? '', $errors, ['maxlength' => 20, 'hint' => 'Necesario para emitir facturas a nombre del cliente.']) ?>
        <?= Form::input('postal_code', 'Código postal', $values['postal_code'] ?? '', $errors, ['maxlength' => 15]) ?>
        <?= Form::input('address', 'Dirección', $values['address'] ?? '', $errors, ['maxlength' => 255, 'wide' => true]) ?>
    </div>
    <div class="form-actions">
        <?php if ($client): ?>
            <button class="btn btn-danger left" name="delete" value="1" formnovalidate
                    onclick="return confirm('¿Eliminar este cliente? Solo es posible si no tiene historial.')">Eliminar</button>
        <?php endif; ?>
        <a class="btn btn-ghost" href="<?= e($client ? url('private/client.php', ['id' => $id]) : url('private/clients.php')) ?>">Cancelar</a>
        <?php if (!$client): ?>
            <button class="btn btn-secondary" name="next" value="vehicle">Guardar y añadir vehículo</button>
        <?php endif; ?>
        <button class="btn btn-primary">Guardar</button>
    </div>
</form>
<?php Layout::end();
