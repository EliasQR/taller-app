<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Clients\ClientRepository;
use TallerApp\Http\Page;
use TallerApp\Support\{Input, ValidationException};
use TallerApp\Vehicles\VehicleRepository;
use TallerApp\View\{Form, Layout};

[$db, $user] = Page::boot();
$id = Page::idParam() ?: null;
$vehicle = $id ? VehicleRepository::find($db, $id) : null;
if ($id && !$vehicle) {
    Page::notFound('El vehículo');
}
$values = $vehicle ?? ['client_id' => Page::idParam('client_id') ?: null];
$errors = [];
$clients = ClientRepository::options($db);

if (Page::isPost()) {
    try {
        if (isset($_POST['delete']) && $id) {
            VehicleRepository::delete($db, $id, $user['id']);
            Page::flash('notice', 'Vehículo eliminado.');
            redirect('private/vehicles.php');
        }
        $in = Input::post();
        $ownerId = $in->int('client_id', 'El propietario', false, 1);
        if ($ownerId !== null && !isset($clients[$ownerId])) {
            $in->error('client_id', 'Elige un cliente de la lista.');
        }
        $data = VehicleRepository::fromInput($in);
        $savedId = VehicleRepository::save($db, $id, $data, $ownerId, $user['id']);
        Page::flash('notice', $id ? 'Vehículo actualizado.' : 'Vehículo creado.');
        if (!$id && ($_POST['next'] ?? '') === 'order') {
            redirect('private/work-order-new.php', ['vehicle_id' => $savedId]);
        }
        redirect('private/vehicle.php', ['id' => $savedId]);
    } catch (ValidationException $e) {
        $errors = $e->errors;
        $values = $_POST;
    }
}

$title = $vehicle ? 'Editar vehículo' : 'Nuevo vehículo';
Layout::start($title, $user, 'vehicles.php');
Layout::heading($title, $vehicle ? Layout::button('Ver ficha', url('private/vehicle.php', ['id' => $id]), 'secondary') : '');
echo Form::errorSummary($errors);
if (!$clients): ?>
    <div class="alert alert-warn">Todavía no hay clientes. <a href="<?= e(url('private/client-form.php')) ?>">Crea primero el cliente</a> para asignarle el vehículo.</div>
<?php endif; ?>
<form method="post" class="panel">
    <?= Form::csrf() ?>
    <div class="form-grid cols-3">
        <?= Form::input('registration_plate', 'Matrícula *', $values['registration_plate'] ?? '', $errors, ['required' => true, 'maxlength' => 20, 'autocomplete' => 'off', 'style' => 'text-transform:uppercase']) ?>
        <?= Form::input('make', 'Marca', $values['make'] ?? '', $errors, ['maxlength' => 100, 'placeholder' => 'Seat']) ?>
        <?= Form::input('model', 'Modelo', $values['model'] ?? '', $errors, ['maxlength' => 100, 'placeholder' => 'León 1.5 TSI']) ?>
        <?= Form::select('client_id', 'Propietario', $clients, $values['client_id'] ?? '', $errors, ['placeholder' => '— Sin propietario —', 'wide' => true]) ?>
        <?= Form::input('current_mileage', 'Kilometraje actual', $values['current_mileage'] ?? '', $errors, ['inputmode' => 'numeric']) ?>
        <?= Form::select('fuel_type', 'Combustible', VehicleRepository::FUEL_TYPES, $values['fuel_type'] ?? '', $errors, ['placeholder' => '—']) ?>
        <?= Form::input('color', 'Color', $values['color'] ?? '', $errors, ['maxlength' => 50]) ?>
        <?= Form::input('vin', 'Bastidor (VIN)', $values['vin'] ?? '', $errors, ['maxlength' => 17, 'style' => 'text-transform:uppercase']) ?>
        <?= Form::input('engine_code', 'Código de motor', $values['engine_code'] ?? '', $errors, ['maxlength' => 100]) ?>
        <?= Form::input('engine_displacement_cc', 'Cilindrada (cc)', $values['engine_displacement_cc'] ?? '', $errors, ['inputmode' => 'numeric']) ?>
        <?= Form::input('power_kw', 'Potencia (kW)', $values['power_kw'] ?? '', $errors, ['inputmode' => 'decimal']) ?>
        <?= Form::textarea('notes', 'Notas', $values['notes'] ?? '', $errors) ?>
    </div>
    <div class="form-actions">
        <?php if ($vehicle): ?>
            <button class="btn btn-danger left" name="delete" value="1" formnovalidate
                    onclick="return confirm('¿Eliminar este vehículo? Solo es posible si no tiene órdenes ni citas.')">Eliminar</button>
        <?php endif; ?>
        <a class="btn btn-ghost" href="<?= e($vehicle ? url('private/vehicle.php', ['id' => $id]) : url('private/vehicles.php')) ?>">Cancelar</a>
        <?php if (!$vehicle): ?><button class="btn btn-secondary" name="next" value="order">Guardar y abrir orden</button><?php endif; ?>
        <button class="btn btn-primary">Guardar</button>
    </div>
</form>
<?php Layout::end();
