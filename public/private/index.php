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
        <?php foreach ($data['statuses'] as $s): ?>
            <p style="display:flex;justify-content:space-between;margin:6px 0">
                <a href="<?= e(url('private/work-orders.php', ['status' => $s['code']])) ?>"><?= e($s['name']) ?></a>
                <strong><?= (int) $s['total'] ?></strong>
            </p>
        <?php endforeach; ?>
    </section>
</div>

<div class="columns">
    <section class="panel">
        <h2>Listos para entregar</h2>
        <?php if (!$ready): ?>
            <p class="empty">Ningún vehículo terminado pendiente de entrega.</p>
        <?php else: ?>
        <div class="table-wrap"><table>
            <tbody>
            <?php foreach ($ready as $o): ?>
                <tr>
                    <td><a href="<?= e(url('private/work-order.php', ['id' => $o['id']])) ?>"><?= e($o['work_order_number']) ?></a></td>
                    <td><span class="plate"><?= e($o['registration_plate']) ?></span></td>
                    <td><?= e($o['client_name']) ?> · <?= e($o['client_phone']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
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
