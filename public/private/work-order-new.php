<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Http\Page;
use TallerApp\Support\{Input, ValidationException};
use TallerApp\Vehicles\VehicleRepository;
use TallerApp\View\{Form, Layout};
use TallerApp\WorkOrders\WorkOrderService;

[$db, $user] = Page::boot();
$clientId = Page::idParam('client_id') ?: null;
$vehicles = VehicleRepository::options($db, $clientId);
$users = $db->query('SELECT id, name FROM users WHERE is_active = 1 ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
$errors = [];
$values = [
    'vehicle_id' => Page::idParam('vehicle_id') ?: (count($vehicles) === 1 ? array_key_first($vehicles) : ''),
    'received_at' => date('Y-m-d\TH:i'),
    'assigned_user_id' => $user['id'],
    'appointment_id' => Page::idParam('appointment_id') ?: '',
];

// Si viene de una cita, se rellenan vehículo y motivo.
if ($values['appointment_id']) {
    $statement = $db->prepare('SELECT vehicle_id, reason FROM appointments WHERE id = ?');
    $statement->execute([$values['appointment_id']]);
    if ($appointment = $statement->fetch()) {
        $values['vehicle_id'] = $appointment['vehicle_id'];
        $values['customer_reason'] = $appointment['reason'];
        $vehicles = VehicleRepository::options($db);
    }
}
if ($values['vehicle_id'] && ($v = VehicleRepository::find($db, (int) $values['vehicle_id']))) {
    $values['entry_mileage'] = $v['current_mileage'];
}

if (Page::isPost()) {
    $values = $_POST;
    try {
        $in = Input::post();
        $data = [
            'vehicle_id' => $in->int('vehicle_id', 'El vehículo', true, 1),
            'received_at' => $in->dateTime('received_at', 'La fecha de entrada', true),
            'entry_mileage' => $in->int('entry_mileage', 'El kilometraje', false, 0, 9999999),
            'customer_reason' => $in->str('customer_reason', 'El motivo', true, 5000),
            'assigned_user_id' => $in->int('assigned_user_id', 'El mecánico', false, 1),
            'appointment_id' => $in->int('appointment_id', 'La cita', false, 1),
            'notes' => $in->str('notes', 'Las notas', false, 5000),
        ];
        if ($data['assigned_user_id'] !== null && !isset($users[$data['assigned_user_id']])) {
            $in->error('assigned_user_id', 'Elige un usuario de la lista.');
        }
        $in->check();
        $id = WorkOrderService::create($db, $data, $user['id']);
        Page::flash('notice', 'Orden de trabajo creada.');
        redirect('private/work-order.php', ['id' => $id]);
    } catch (ValidationException $e) {
        $errors = $e->errors;
        $vehicles = VehicleRepository::options($db);
    }
}

Layout::start('Nueva orden de trabajo', $user, 'work-orders.php');
Layout::heading('Nueva orden de trabajo', Layout::button('+ Vehículo nuevo', url('private/vehicle-form.php'), 'secondary'));
echo Form::errorSummary($errors);
if (!$vehicles): ?>
    <div class="alert alert-warn">No hay vehículos<?= $clientId ? ' de este cliente' : '' ?>. <a href="<?= e(url('private/vehicle-form.php', ['client_id' => $clientId])) ?>">Registra el vehículo</a> primero.</div>
<?php endif; ?>
<form method="post" class="panel">
    <?= Form::csrf() ?>
    <input type="hidden" name="appointment_id" value="<?= e((string) ($values['appointment_id'] ?? '')) ?>">
    <div class="form-grid">
        <?= Form::select('vehicle_id', 'Vehículo *', $vehicles, $values['vehicle_id'] ?? '', $errors, ['placeholder' => '— Elige el vehículo —', 'required' => true, 'wide' => true]) ?>
        <?= Form::input('received_at', 'Entrada *', $values['received_at'] ?? '', $errors, ['type' => 'datetime-local', 'required' => true]) ?>
        <?= Form::input('entry_mileage', 'Kilometraje a la entrada', $values['entry_mileage'] ?? '', $errors, ['inputmode' => 'numeric']) ?>
        <?= Form::textarea('customer_reason', 'Motivo / lo que pide el cliente *', $values['customer_reason'] ?? '', $errors, ['required' => true, 'placeholder' => 'Ruido al frenar, revisión de 60.000 km…']) ?>
        <?= Form::select('assigned_user_id', 'Mecánico asignado', $users, $values['assigned_user_id'] ?? '', $errors, ['placeholder' => '— Sin asignar —']) ?>
        <?= Form::textarea('notes', 'Notas internas', $values['notes'] ?? '', $errors, ['rows' => 2]) ?>
    </div>
    <div class="form-actions">
        <a class="btn btn-ghost" href="<?= e(url('private/work-orders.php')) ?>">Cancelar</a>
        <button class="btn btn-primary">Abrir orden</button>
    </div>
</form>
<?php Layout::end();
