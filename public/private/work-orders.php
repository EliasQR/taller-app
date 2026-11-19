<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Http\Page;
use TallerApp\View\Layout;
use TallerApp\WorkOrders\WorkOrderRepository;

[$db, $user] = Page::boot();
$q = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? 'open');
$statuses = WorkOrderRepository::statuses($db);
if ($status !== 'open' && $status !== 'all' && !isset($statuses[$status])) {
    $status = 'open';
}
$filters = ['q' => $q];
if ($status === 'open') {
    $filters['open'] = true;
} elseif ($status !== 'all') {
    $filters['status'] = $status;
}
$orders = WorkOrderRepository::search($db, $filters);

$counts = $db->query('SELECT s.code, COUNT(w.id) FROM work_order_statuses s LEFT JOIN work_orders w ON w.status_id = s.id GROUP BY s.code')->fetchAll(PDO::FETCH_KEY_PAIR);
$openCount = 0;
foreach ($statuses as $code => $s) {
    if (!$s['is_terminal']) {
        $openCount += (int) ($counts[$code] ?? 0);
    }
}

Layout::start('Órdenes de trabajo', $user, 'work-orders.php');
Layout::heading('Órdenes de trabajo', Layout::button('+ Nueva orden', url('private/work-order-new.php')), $openCount . ' abiertas');
?>
<form class="toolbar" method="get">
    <input type="hidden" name="status" value="<?= e($status) ?>">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar por número, matrícula, cliente o motivo…" aria-label="Buscar órdenes">
    <button class="btn btn-secondary">Buscar</button>
</form>
<div class="toolbar chips">
    <a class="chip<?= $status === 'open' ? ' active' : '' ?>" href="<?= e(url('private/work-orders.php', ['q' => $q])) ?>">Abiertas (<?= $openCount ?>)</a>
    <?php $short = WorkOrderRepository::shortFlow();
    foreach ($statuses as $code => $s):
        // Con el flujo corto solo se ven sus estados (y los demás si aún tienen órdenes).
        if ($short && !in_array($code, ['received', 'in_repair', 'awaiting_parts', 'finished', 'delivered', 'cancelled'], true) && !(int) ($counts[$code] ?? 0) && $status !== $code) {
            continue;
        } ?>
        <a class="chip<?= $status === $code ? ' active' : '' ?>" href="<?= e(url('private/work-orders.php', ['status' => $code, 'q' => $q])) ?>"><?= e($s['name']) ?> (<?= (int) ($counts[$code] ?? 0) ?>)</a>
    <?php endforeach; ?>
    <a class="chip<?= $status === 'all' ? ' active' : '' ?>" href="<?= e(url('private/work-orders.php', ['status' => 'all', 'q' => $q])) ?>">Todas</a>
</div>

<div class="table-wrap">
<?php if (!$orders): ?>
    <p class="empty"><?= $q || $status !== 'open' ? 'No hay órdenes con ese filtro.' : 'No hay órdenes abiertas. Abre una con «+ Nueva orden».' ?></p>
<?php else: ?>
    <table>
        <thead><tr><th>Orden</th><th>Entrada</th><th>Vehículo</th><th>Cliente</th><th>Motivo</th><th>Estado</th><th class="num">Importe</th></tr></thead>
        <tbody>
        <?php foreach ($orders as $o): $href = url('private/work-order.php', ['id' => $o['id']]); ?>
            <tr class="row-link" onclick="location.href='<?= e($href) ?>'">
                <td><a href="<?= e($href) ?>"><strong><?= e($o['work_order_number']) ?></strong></a></td>
                <td><?= dateEs($o['received_at']) ?></td>
                <td><span class="plate"><?= e($o['registration_plate']) ?></span><div class="muted small"><?= e($o['vehicle_name']) ?></div></td>
                <td><?= e($o['client_name']) ?><div class="muted small"><?= e($o['client_phone']) ?></div></td>
                <td><?= e(mb_strimwidth($o['customer_reason'], 0, 60, '…')) ?></td>
                <td><?= Layout::badge($o['status_name'], $o['status_code']) ?></td>
                <td class="num"><?= money(WorkOrderRepository::total($o)) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
</div>
<?php Layout::end();
