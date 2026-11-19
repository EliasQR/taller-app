<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Clients\ClientRepository;
use TallerApp\Http\Page;
use TallerApp\View\Layout;
use TallerApp\WorkOrders\WorkOrderRepository;

[$db, $user] = Page::boot();
$id = Page::idParam();
$client = ClientRepository::find($db, $id) ?? Page::notFound('El cliente');
$vehicles = ClientRepository::vehicles($db, $id);
$orders = WorkOrderRepository::search($db, ['client_id' => $id], 50);

$invoices = $db->prepare(
    'SELECT i.*, s.code AS status_code, s.name AS status_name,
            (SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.invoice_id = i.id) AS paid
     FROM invoices i JOIN invoice_statuses s ON s.id = i.status_id WHERE i.client_id = ? ORDER BY i.issued_on DESC LIMIT 50'
);
$invoices->execute([$id]);
$invoices = $invoices->fetchAll();
$pending = array_sum(array_map(static fn ($i) => (float) $i['total'] - (float) $i['paid'], $invoices));

$name = ClientRepository::fullName($client);
Layout::start($name, $user, 'clients.php');
Layout::heading(
    $name,
    Layout::contactButtons($client['phone'], 'Hola ' . $client['first_name'] . ', te escribimos de ' . TallerApp\Settings\Settings::get('workshop_name', 'el taller') . '. ')
    . Layout::button('Editar', url('private/client-form.php', ['id' => $id]), 'secondary')
    . Layout::button('+ Vehículo', url('private/vehicle-form.php', ['client_id' => $id]), 'secondary')
    . ($vehicles ? Layout::button('+ Orden de trabajo', url('private/work-order-new.php', ['client_id' => $id])) : ''),
    'Cliente desde ' . dateEs($client['created_at'])
);
?>
<section class="panel">
    <dl class="facts">
        <div><dt>Teléfono</dt><dd><?= e($client['phone']) ?></dd></div>
        <div><dt>Email</dt><dd><?= e($client['email'] ?: '—') ?></dd></div>
        <div><dt>DNI / NIF</dt><dd><?= e($client['document_number'] ?: '—') ?></dd></div>
        <div><dt>Dirección</dt><dd><?= e(trim(($client['address'] ?? '') . ' ' . ($client['postal_code'] ?? '')) ?: '—') ?></dd></div>
        <div><dt>Pendiente de cobro</dt><dd><?= money($pending) ?></dd></div>
    </dl>
</section>

<section class="panel">
    <div class="panel-head"><h2>Vehículos</h2></div>
    <?php if (!$vehicles): ?>
        <p class="empty">Este cliente no tiene vehículos. <a href="<?= e(url('private/vehicle-form.php', ['client_id' => $id])) ?>">Añadir uno</a>.</p>
    <?php else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Matrícula</th><th>Vehículo</th><th class="num">Kilómetros</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($vehicles as $v): ?>
            <tr>
                <td><a href="<?= e(url('private/vehicle.php', ['id' => $v['id']])) ?>"><span class="plate"><?= e($v['registration_plate']) ?></span></a></td>
                <td><?= e(trim($v['make'] . ' ' . $v['model']) ?: '—') ?></td>
                <td class="num"><?= $v['current_mileage'] !== null ? number_format((int) $v['current_mileage'], 0, ',', '.') . ' km' : '—' ?></td>
                <td class="num"><a class="btn btn-sm btn-secondary" href="<?= e(url('private/work-order-new.php', ['vehicle_id' => $v['id']])) ?>">Nueva orden</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>

<div class="columns">
<section class="panel">
    <div class="panel-head"><h2>Órdenes de trabajo</h2></div>
    <?php if (!$orders): ?>
        <p class="empty">Sin órdenes todavía.</p>
    <?php else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Orden</th><th>Fecha</th><th>Vehículo</th><th>Estado</th><th class="num">Importe</th></tr></thead>
        <tbody>
        <?php foreach ($orders as $o): ?>
            <tr>
                <td><a href="<?= e(url('private/work-order.php', ['id' => $o['id']])) ?>"><?= e($o['work_order_number']) ?></a></td>
                <td><?= dateEs($o['received_at']) ?></td>
                <td><span class="plate"><?= e($o['registration_plate']) ?></span></td>
                <td><?= Layout::badge($o['status_name'], $o['status_code']) ?></td>
                <td class="num"><?= money(WorkOrderRepository::total($o)) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>

<section class="panel">
    <div class="panel-head"><h2>Facturas</h2></div>
    <?php if (!$invoices): ?>
        <p class="empty">Sin facturas.</p>
    <?php else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Factura</th><th>Fecha</th><th>Estado</th><th class="num">Total</th></tr></thead>
        <tbody>
        <?php foreach ($invoices as $i): ?>
            <tr>
                <td><a href="<?= e(url('private/invoice.php', ['id' => $i['id']])) ?>"><?= e($i['invoice_number']) ?></a></td>
                <td><?= dateEs($i['issued_on']) ?></td>
                <td><?= Layout::badge($i['status_name'], $i['status_code']) ?></td>
                <td class="num"><?= money($i['total']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>
</div>
<?php Layout::end();
