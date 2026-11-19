<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Appointments\AppointmentRepository;
use TallerApp\Http\Page;
use TallerApp\Support\ValidationException;
use TallerApp\View\{Form, Layout};

[$db, $user] = Page::boot();

$validDate = static fn (mixed $d): ?string => is_string($d) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m)
    && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && (int) $m[1] >= 2000 && (int) $m[1] <= 2100 ? $d : null;

// Vista: «Mes» (calendario) o «Semana» (lista). Se recuerda la última elegida en este navegador.
$view = $_GET['view'] ?? null;
if (!in_array($view, ['month', 'week'], true)) {
    $view = ($_COOKIE['taller_citas_vista'] ?? '') === 'week' ? 'week' : 'month';
}
if (($_COOKIE['taller_citas_vista'] ?? '') !== $view) {
    setcookie('taller_citas_vista', $view, ['expires' => time() + 31536000, 'path' => (baseUrl() ?: '') . '/', 'samesite' => 'Lax', 'httponly' => true]);
}
$all = !empty($_GET['all']);

if (Page::isPost()) {
    $id = Page::idParam();
    try {
        AppointmentRepository::setStatus($db, $id, (string) ($_POST['status'] ?? ''), $user['id']);
        Page::flash('notice', 'Cita actualizada.');
    } catch (ValidationException $e) {
        Page::flash('error', $e->getMessage());
    }
    redirect('private/appointments.php', array_filter([
        'view' => $view,
        'from' => $validDate($_POST['from'] ?? null),
        'day' => $validDate($_POST['day'] ?? null),
        'all' => $all ? '1' : null,
    ]));
}

$weekDays = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
$months = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$today = date('Y-m-d');

if ($view === 'month') {
    // Día elegido (por defecto hoy) y mes que lo contiene; ?month=AAAA-MM cambia de mes.
    $day = $validDate($_GET['day'] ?? null);
    $month = is_string($_GET['month'] ?? null) && preg_match('/^(\d{4})-(\d{2})$/', $_GET['month'], $m)
        && checkdate((int) $m[2], 1, (int) $m[1]) && (int) $m[1] >= 2000 && (int) $m[1] <= 2100 ? $_GET['month'] : null;
    if ($month !== null && ($day === null || substr($day, 0, 7) !== $month)) {
        $day = substr($today, 0, 7) === $month ? $today : $month . '-01';
    }
    $day ??= $today;
    $first = date('Y-m-01', strtotime($day));
    $last = date('Y-m-t', strtotime($day));
    // La cuadrícula empieza en lunes y termina en domingo.
    $gridStart = date('Y-m-d', strtotime($first . ' -' . ((int) date('N', strtotime($first)) - 1) . ' days'));
    $gridEnd = date('Y-m-d', strtotime($last . ' +' . (7 - (int) date('N', strtotime($last))) . ' days'));
    $from = $gridStart;
    $to = $gridEnd;
} else {
    $from = $validDate($_GET['from'] ?? null) ?? $today;
    $to = date('Y-m-d', strtotime($from . ' +6 days'));
    $day = null;
}

$appointments = AppointmentRepository::between($db, $from, $to, $all);
$byDay = [];
foreach ($appointments as $a) {
    $byDay[substr($a['scheduled_at'], 0, 10)][] = $a;
}
$hidden = static fn () => Form::csrf() . '<input type="hidden" name="from" value="' . e($view === 'week' ? $from : '') . '"><input type="hidden" name="day" value="' . e((string) $day) . '">';
$link = static fn (array $q) => url('private/appointments.php', $q + ['all' => $all ? '1' : null]);

/** Panel de un día con sus citas y acciones (se usa en las dos vistas). */
$renderDay = static function (string $date, array $list, bool $anchor = false) use ($weekDays, $today, $hidden): void { ?>
<section class="panel day-panel"<?= $anchor ? ' id="dia"' : '' ?>>
    <div class="panel-head">
        <h2><?= e($weekDays[(int) date('w', strtotime($date))]) ?> <?= dateEs($date) ?><?= $date === $today ? ' · Hoy' : '' ?></h2>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('private/appointment-form.php', ['date' => $date])) ?>">+ Cita este día</a>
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
                            <form method="post" class="inline"><?= $hidden() ?><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="btn btn-sm btn-secondary" name="status" value="confirmed">Confirmar</button></form>
                        <?php endif; ?>
                        <form method="post" class="inline"><?= $hidden() ?><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="btn btn-sm btn-ghost" name="status" value="no_show">No vino</button></form>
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
<?php };

$subtitle = $view === 'month'
    ? ucfirst($months[(int) date('n', strtotime($day))]) . ' de ' . date('Y', strtotime($day))
    : 'Del ' . dateEs($from) . ' al ' . dateEs($to);

Layout::start('Citas', $user, 'appointments.php');
Layout::heading('Citas', Layout::button('+ Nueva cita', url('private/appointment-form.php', ['date' => $day ?? $from])), $subtitle);
?>
<div class="cal-toolbar">
    <div class="segmented" role="tablist" aria-label="Vista">
        <a role="tab" aria-selected="<?= $view === 'month' ? 'true' : 'false' ?>" class="<?= $view === 'month' ? 'on' : '' ?>" href="<?= e($link(['view' => 'month', 'day' => $view === 'week' ? $from : $day])) ?>">Mes</a>
        <a role="tab" aria-selected="<?= $view === 'week' ? 'true' : 'false' ?>" class="<?= $view === 'week' ? 'on' : '' ?>" href="<?= e($link(['view' => 'week', 'from' => $view === 'month' ? $day : $from])) ?>">Semana</a>
    </div>
    <?php if ($view === 'month'):
        $prev = date('Y-m', strtotime($first . ' -1 month'));
        $next = date('Y-m', strtotime($first . ' +1 month')); ?>
        <div class="cal-nav">
            <a class="btn btn-ghost" href="<?= e($link(['view' => 'month', 'month' => $prev])) ?>" aria-label="Mes anterior">←</a>
            <form method="get" class="inline"><input type="hidden" name="view" value="month"><?php if ($all): ?><input type="hidden" name="all" value="1"><?php endif; ?>
                <input type="month" name="month" value="<?= e(substr($day, 0, 7)) ?>" onchange="this.form.submit()" aria-label="Elegir mes"></form>
            <a class="btn btn-ghost" href="<?= e($link(['view' => 'month', 'month' => $next])) ?>" aria-label="Mes siguiente">→</a>
            <a class="btn btn-secondary" href="<?= e($link(['view' => 'month'])) ?>">Hoy</a>
        </div>
    <?php else: ?>
        <form class="cal-nav" method="get">
            <input type="hidden" name="view" value="week">
            <a class="btn btn-ghost" href="<?= e($link(['view' => 'week', 'from' => date('Y-m-d', strtotime($from . ' -7 days'))])) ?>" aria-label="Semana anterior">←</a>
            <input type="date" name="from" value="<?= e($from) ?>" onchange="this.form.submit()" aria-label="Desde">
            <a class="btn btn-ghost" href="<?= e($link(['view' => 'week', 'from' => date('Y-m-d', strtotime($from . ' +7 days'))])) ?>" aria-label="Semana siguiente">→</a>
            <a class="btn btn-secondary" href="<?= e($link(['view' => 'week'])) ?>">Hoy</a>
            <?php if ($all): ?><input type="hidden" name="all" value="1"><?php endif; ?>
        </form>
    <?php endif; ?>
    <a class="check cal-cancelled" href="<?= e(url('private/appointments.php', array_filter(['view' => $view, 'day' => $day, 'from' => $view === 'week' ? $from : null, 'all' => $all ? null : '1']))) ?>">
        <span class="fake-check<?= $all ? ' on' : '' ?>" aria-hidden="true"></span> Mostrar canceladas</a>
</div>

<?php if ($view === 'month'): ?>
<div class="calendar" role="grid" aria-label="Calendario de <?= e($subtitle) ?>">
    <div class="cal-head" role="row">
        <?php foreach (['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'] as $i => $label): ?>
            <span role="columnheader"<?= $i >= 5 ? ' class="weekend"' : '' ?>><?= $label ?></span>
        <?php endforeach; ?>
    </div>
    <div class="cal-grid">
        <?php for ($d = $gridStart; $d <= $gridEnd; $d = date('Y-m-d', strtotime($d . ' +1 day'))):
            $list = $byDay[$d] ?? [];
            $classes = ['cal-day'];
            if (substr($d, 0, 7) !== substr($day, 0, 7)) { $classes[] = 'other'; }
            if ($d === $today) { $classes[] = 'today'; }
            if ($d === $day) { $classes[] = 'selected'; }
            if ((int) date('N', strtotime($d)) >= 6) { $classes[] = 'weekend'; }
            if ($d < $today) { $classes[] = 'past'; }
            $label = (int) date('j', strtotime($d)) . ' de ' . $months[(int) date('n', strtotime($d))] . ': ' . (count($list) ? count($list) . ' cita' . (count($list) > 1 ? 's' : '') : 'sin citas'); ?>
            <div class="<?= implode(' ', $classes) ?>" role="gridcell">
                <a class="cal-daylink" href="<?= e($link(['view' => 'month', 'day' => $d])) ?>#dia" aria-label="<?= e($label) ?>"<?= $d === $day ? ' aria-current="date"' : '' ?>>
                    <span class="cal-num"><?= (int) date('j', strtotime($d)) ?></span>
                    <?php if ($list): ?><span class="cal-count"><?= count($list) ?></span><?php endif; ?>
                </a>
                <?php if ($list): ?>
                <div class="cal-events">
                    <?php foreach (array_slice($list, 0, 3) as $a): ?>
                        <a class="cal-ev st-<?= e($a['status_code']) ?>" href="<?= e(url('private/appointment-form.php', ['id' => $a['id']])) ?>"
                           title="<?= e(date('H:i', strtotime($a['scheduled_at'])) . ' · ' . $a['registration_plate'] . ' · ' . $a['client_name'] . ' · ' . $a['reason'] . ' (' . $a['status_name'] . ')') ?>">
                            <b><?= date('H:i', strtotime($a['scheduled_at'])) ?></b> <?= e($a['registration_plate']) ?></a>
                    <?php endforeach; ?>
                    <?php if (count($list) > 3): ?><a class="cal-more" href="<?= e($link(['view' => 'month', 'day' => $d])) ?>#dia">+<?= count($list) - 3 ?> más</a><?php endif; ?>
                </div>
                <span class="cal-dots" aria-hidden="true"><?php foreach (array_slice($list, 0, 4) as $a): ?><i class="st-<?= e($a['status_code']) ?>"></i><?php endforeach; ?></span>
                <?php endif; ?>
            </div>
        <?php endfor; ?>
    </div>
</div>
<div class="cal-legend" aria-label="Leyenda">
    <span><i class="st-pending"></i> Pendiente</span><span><i class="st-confirmed"></i> Confirmada</span><span><i class="st-arrived"></i> Ha llegado</span>
    <span><i class="st-no_show"></i> No vino</span><?php if ($all): ?><span><i class="st-cancelled"></i> Cancelada</span><?php endif; ?>
</div>
<?php $renderDay($day, $byDay[$day] ?? [], true); ?>

<?php else: ?>
<?php for ($d = 0; $d < 7; $d++):
    $date = date('Y-m-d', strtotime($from . " +{$d} days"));
    $list = $byDay[$date] ?? [];
    if ($list || $date === $today) {
        $renderDay($date, $list);
    }
endfor; ?>
<?php if (!$appointments): ?>
    <p class="muted">No hay más citas esta semana.</p>
<?php endif; ?>
<?php endif; ?>
<?php Layout::end();
