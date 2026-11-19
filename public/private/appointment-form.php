<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Appointments\AppointmentRepository;
use TallerApp\Http\Page;
use TallerApp\Support\{Input, ValidationException};
use TallerApp\Vehicles\VehicleRepository;
use TallerApp\View\{Form, Layout};

[$db, $user] = Page::boot();
$id = Page::idParam() ?: null;
$appointment = $id ? AppointmentRepository::find($db, $id) : null;
if ($id && !$appointment) {
    Page::notFound('La cita');
}
$vehicles = VehicleRepository::options($db);
$statuses = AppointmentRepository::statuses($db);
$errors = [];

$date = (string) ($_GET['date'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = date('Y-m-d');
}
$values = $appointment
    ? $appointment + ['status' => $appointment['status_code'], 'scheduled_at' => date('Y-m-d\TH:i', strtotime($appointment['scheduled_at']))]
    : ['scheduled_at' => $date . 'T09:00', 'expected_duration_minutes' => 60, 'status' => 'pending', 'vehicle_id' => Page::idParam('vehicle_id') ?: ''];

if (Page::isPost()) {
    try {
        if (isset($_POST['delete']) && $id) {
            AppointmentRepository::delete($db, $id, $user['id']);
            Page::flash('notice', 'Cita eliminada.');
            redirect('private/appointments.php', ['day' => substr($appointment['scheduled_at'], 0, 10), 'from' => substr($appointment['scheduled_at'], 0, 10)]);
        }
        $data = AppointmentRepository::fromInput($db, Input::post());
        AppointmentRepository::save($db, $id, $data, $user['id']);
        Page::flash('notice', $id ? 'Cita actualizada.' : 'Cita creada.');
        redirect('private/appointments.php', ['day' => substr($data['scheduled_at'], 0, 10), 'from' => substr($data['scheduled_at'], 0, 10)]);
    } catch (ValidationException $e) {
        $errors = $e->errors;
        $values = $_POST;
    }
}

$title = $appointment ? 'Editar cita' : 'Nueva cita';
Layout::start($title, $user, 'appointments.php');
Layout::heading($title);
echo Form::errorSummary($errors);
if (!$vehicles): ?>
    <div class="alert alert-warn">Primero <a href="<?= e(url('private/vehicle-form.php')) ?>">registra el vehículo</a> del cliente.</div>
<?php endif; ?>
<form method="post" class="panel">
    <?= Form::csrf() ?>
    <div class="form-grid">
        <?= Form::select('vehicle_id', 'Vehículo *', $vehicles, $values['vehicle_id'] ?? '', $errors, ['placeholder' => '— Elige el vehículo —', 'required' => true, 'wide' => true]) ?>
        <?= Form::input('scheduled_at', 'Fecha y hora *', $values['scheduled_at'] ?? '', $errors, ['type' => 'datetime-local', 'required' => true, 'step' => 900]) ?>
        <?= Form::select('expected_duration_minutes', 'Duración prevista', [15 => '15 min', 30 => '30 min', 60 => '1 hora', 90 => '1 h 30 min', 120 => '2 horas', 180 => '3 horas', 240 => '4 horas', 480 => 'Jornada completa'], $values['expected_duration_minutes'] ?? 60, $errors) ?>
        <?= Form::input('reason', 'Motivo *', $values['reason'] ?? '', $errors, ['required' => true, 'maxlength' => 500, 'wide' => true, 'placeholder' => 'Revisión, ITV, ruido en la suspensión…']) ?>
        <?= Form::select('status', 'Estado', $statuses, $values['status'] ?? 'pending', $errors) ?>
        <?= Form::textarea('notes', 'Notas', $values['notes'] ?? '', $errors, ['rows' => 2]) ?>
    </div>
    <div class="form-actions">
        <?php if ($appointment): ?>
            <button class="btn btn-danger left" name="delete" value="1" formnovalidate onclick="return confirm('¿Eliminar esta cita?')">Eliminar</button>
        <?php endif; ?>
        <a class="btn btn-ghost" href="<?= e(url('private/appointments.php')) ?>">Cancelar</a>
        <button class="btn btn-primary">Guardar</button>
    </div>
</form>
<?php Layout::end();
