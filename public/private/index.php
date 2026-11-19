<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Dashboard\DashboardRepository;
use TallerApp\Http\Page;
use TallerApp\View\Layout;
use TallerApp\WorkOrders\WorkOrderRepository;

[$db, $user] = Page::boot();
$data = DashboardRepository::data($db);
$ready = WorkOrderRepository::search($db, ['status' => 'finished'], 10);
$hour = (int) date('G');
$greeting = $hour < 12 ? 'Buenos días' : ($hour < 20 ? 'Buenas tardes' : 'Buenas noches');

$cards = [
    'clients' => ['Clientes', 'private/clients.php'],
    'open_orders' => ['OT abiertas', 'private/work-orders.php'],
    'today_appointments' => ['Citas de hoy', 'private/appointments.php'],
    'low_stock' => ['Piezas por reponer', 'private/inventory.php?low=1'],
];

Layout::start('Inicio', $user, 'index.php');
Layout::heading(
    $greeting . ', ' . $user['name'] . ' 👋',
    Layout::button('+ Cita', url('private/appointment-form.php'), 'secondary') . Layout::button('+ Orden de trabajo', url('private/work-order-new.php')),
    'Este es el resumen de tu taller.'
);
?>
<div class="grid">
    <?php foreach ($cards as $key => [$label, $href]): ?>
        <a class="card" href="<?= e(url($href)) ?>" style="text-decoration:none;color:inherit">
            <span class="muted"><?= e($label) ?></span>
            <div class="metric"><?= (int) $data['stats'][$key] ?></div>
        </a>
    <?php endforeach; ?>
</div>

<div class="columns">
    <section class="panel">
        <div class="panel-head"><h2>Próximas citas</h2><a class="small" href="<?= e(url('private/appointments.php')) ?>">Ver agenda</a></div>
        <?php if (!$data['appointments']): ?>
            <p class="empty">No hay próximas citas.</p>
        <?php else: ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Hora</th><th>Cliente</th><th>Vehículo</th><th>Estado</th></tr></thead>
            <tbody>
            <?php foreach ($data['appointments'] as $a): ?>
                <tr>
                    <td><?= e(date('d/m H:i', strtotime($a['scheduled_at']))) ?></td>
                    <td><?= e($a['client']) ?></td>
                    <td><span class="plate"><?= e($a['registration_plate']) ?></span> <?= e($a['vehicle']) ?></td>
                    <td><?= Layout::badge($a['status'], $a['status_code']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="panel-head"><h2>Órdenes abiertas</h2><a class="small" href="<?= e(url('private/work-orders.php')) ?>">Ver todas</a></div>
        <?php $withOrders = array_filter($data['statuses'], static fn ($s) => (int) $s['total'] > 0); ?>
        <?php if (!$withOrders): ?>
            <p class="empty">No hay órdenes abiertas. <a href="<?= e(url('private/work-order-new.php')) ?>">Abrir una</a>.</p>
        <?php else: ?>
            <div class="status-list">
            <?php foreach ($withOrders as $s): ?>
                <a href="<?= e(url('private/work-orders.php', ['status' => $s['code']])) ?>">
                    <?= Layout::badge($s['name'], $s['code']) ?>
                    <strong><?= (int) $s['total'] ?></strong>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
                </a>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<div class="columns">
    <section class="panel">
        <h2>Listos para entregar</h2>
        <?php if (!$ready): ?>
            <p class="empty">Ningún vehículo terminado pendiente de entrega.</p>
        <?php else: ?>
        <ul class="ready-list">
            <?php $vatRate = TallerApp\Settings\Settings::float('default_vat_rate', 21);
            foreach ($ready as $o): $first = strtok((string) $o['client_name'], ' '); $orderTotal = WorkOrderRepository::total($o); ?>
                <li>
                    <a class="ready-main" href="<?= e(url('private/work-order.php', ['id' => $o['id']])) ?>">
                        <span class="plate"><?= e($o['registration_plate']) ?></span>
                        <span><strong><?= e($o['client_name']) ?></strong><span class="muted small"><?= e($o['vehicle_name']) ?> · <?= e($o['work_order_number']) ?></span></span>
                    </a>
                    <span class="ready-actions"><?= Layout::contactButtons($o['client_phone'], TallerApp\Settings\Messages::render('wa_ready', ['nombre' => (string) $first, 'vehiculo' => $o['vehicle_name'], 'matricula' => $o['registration_plate'], 'importe' => money($orderTotal + round($orderTotal * $vatRate / 100, 2))])) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="panel-head"><h2>Piezas por reponer</h2>
            <?php if ($data['alerts']): ?><a class="small" href="<?= e(url('private/purchase-order-form.php', ['low' => 1])) ?>">Crear pedido</a><?php endif; ?></div>
        <?php if (!$data['alerts']): ?>
            <p class="empty">No hay piezas con stock bajo.</p>
        <?php else: ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Pieza</th><th>Referencia</th><th class="num">Stock</th><th class="num">Mínimo</th></tr></thead>
            <tbody>
            <?php foreach ($data['alerts'] as $a): ?>
                <tr><td><?= e($a['name']) ?></td><td><?= e($a['reference_code']) ?></td>
                    <td class="num"><?= qty($a['current_stock']) ?></td><td class="num"><?= qty($a['minimum_stock']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </section>
</div>
<?php Layout::end();
