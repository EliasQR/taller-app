<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Appointments\AppointmentRepository;
use TallerApp\Http\Page;
use TallerApp\Support\ValidationException;
use TallerApp\View\{Form, Layout};

[$db, $user] = Page::boot();

if (Page::isPost()) {
    $id = Page::idParam();
    try {
        AppointmentRepository::setStatus($db, $id, (string) ($_POST['status'] ?? ''), $user['id']);
        Page::flash('notice', 'Cita actualizada.');
    } catch (ValidationException $e) {
        Page::flash('error', $e->getMessage());
    }
    redirect('private/appointments.php', ['from' => $_POST['from'] ?? null]);
}

$from = (string) ($_GET['from'] ?? '');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !strtotime($from)) {
    $from = date('Y-m-d');
}
$to = date('Y-m-d', strtotime($from . ' +6 days'));
$appointments = AppointmentRepository::between($db, $from, $to, !empty($_GET['all']));
$byDay = [];
foreach ($appointments as $a) {
    $byDay[substr($a['scheduled_at'], 0, 10)][] = $a;
}
$days = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];

Layout::start('Citas', $user, 'appointments.php');
Layout::heading('Citas', Layout::button('+ Nueva cita', url('private/appointment-form.php', ['date' => $from])), 'Del ' . dateEs($from) . ' al ' . dateEs($to));
?>
<form class="toolbar" method="get">
    <a class="btn btn-ghost" href="<?= e(url('private/appointments.php', ['from' => date('Y-m-d', strtotime($from . ' -7 days'))])) ?>">← Semana anterior</a>
    <input type="date" name="from" value="<?= e($from) ?>" onchange="this.form.submit()" aria-label="Desde">
    <a class="btn btn-ghost" href="<?= e(url('private/appointments.php')) ?>">Hoy</a>
    <a class="btn btn-ghost" href="<?= e(url('private/appointments.php', ['from' => date('Y-m-d', strtotime($from . ' +7 days'))])) ?>">Semana siguiente →</a>
    <label class="check"><input type="checkbox" name="all" value="1" <?= !empty($_GET['all']) ? 'checked' : '' ?> onchange="this.form.submit()"> Mostrar canceladas</label>
</form>

<?php for ($d = 0; $d < 7; $d++):
    $day = date('Y-m-d', strtotime($from . " +{$d} days"));
    $list = $byDay[$day] ?? [];
    if (!$list && $day !== date('Y-m-d')) {
        continue;
    } ?>
<section class="panel">
    <div class="panel-head">
        <h2><?= e($days[(int) date('w', strtotime($day))]) ?> <?= dateEs($day) ?><?= $day === date('Y-m-d') ? ' · Hoy' : '' ?></h2>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('private/appointment-form.php', ['date' => $day])) ?>">+ Cita este día</a>
    </div>
    <?php if (!$list): ?>
        <p class="empty">Sin citas.</p>
    <?php else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Hora</th><th>Vehículo</th><th>Cliente</th><th>Motivo</th><th>Estado</th><th class="num">Acciones</th></tr></thead>
        <tbody>
        <?php foreach ($list as $a): ?>
            <tr>
                <td><strong><?= date('H:i', strtotime($a['scheduled_at'])) ?></strong><div class="muted small"><?= (int) $a['expected_duration_minutes'] ?> min</div></td>
                <td><span class="plate"><?= e($a['registration_plate']) ?></span><div class="muted small"><?= e($a['vehicle_name']) ?></div></td>
                <td><?= e($a['client_name']) ?><div class="muted small"><?= e($a['client_phone']) ?></div></td>
                <td><?= e($a['reason']) ?></td>
                <td><?= Layout::badge($a['status_name'], $a['status_code']) ?></td>
                <td class="num">
                    <div class="actions" style="justify-content:flex-end">
                    <?php if ($a['work_order_id']): ?>
                        <a class="btn btn-sm btn-secondary" href="<?= e(url('private/work-order.php', ['id' => $a['work_order_id']])) ?>"><?= e($a['work_order_number']) ?></a>
                    <?php elseif (in_array($a['status_code'], ['pending', 'confirmed', 'arrived'], true)): ?>
                        <a class="btn btn-sm btn-primary" href="<?= e(url('private/work-order-new.php', ['appointment_id' => $a['id']])) ?>">Llegó · abrir orden</a>
                        <?php if ($a['status_code'] === 'pending'): ?>
                            <form method="post" class="inline"><?= Form::csrf() ?><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><input type="hidden" name="from" value="<?= e($from) ?>"><button class="btn btn-sm btn-secondary" name="status" value="confirmed">Confirmar</button></form>
                        <?php endif; ?>
                        <form method="post" class="inline"><?= Form::csrf() ?><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><input type="hidden" name="from" value="<?= e($from) ?>"><button class="btn btn-sm btn-ghost" name="status" value="no_show">No vino</button></form>
                    <?php endif; ?>
                    <a class="btn btn-sm btn-ghost" href="<?= e(url('private/appointment-form.php', ['id' => $a['id']])) ?>">Editar</a>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>
<?php endfor; ?>
<?php if (!$appointments): ?>
    <p class="muted">No hay más citas esta semana.</p>
<?php endif; ?>
<?php Layout::end();
