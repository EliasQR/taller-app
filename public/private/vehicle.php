<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Http\Page;
use TallerApp\Support\{Input, ValidationException};
use TallerApp\Vehicles\VehicleRepository;
use TallerApp\View\{Form, Layout};
use TallerApp\WorkOrders\WorkOrderRepository;

[$db, $user] = Page::boot();
$id = Page::idParam();
$vehicle = VehicleRepository::find($db, $id) ?? Page::notFound('El vehículo');
$errors = [];

if (Page::isPost()) {
    try {
        $in = Input::post();
        $km = $in->int('mileage', 'El kilometraje', true, 0, 9999999);
        $notes = $in->str('mileage_notes', 'La nota', false, 500);
        $in->check();
        VehicleRepository::recordMileage($db, $id, $km, $user['id'], 'manual', $notes);
        Page::flash('notice', 'Kilometraje registrado.');
        redirect('private/vehicle.php', ['id' => $id]);
    } catch (ValidationException $e) {
        $errors = $e->errors;
    }
}

$orders = WorkOrderRepository::search($db, ['vehicle_id' => $id], 50);
$owners = VehicleRepository::owners($db, $id);
$readings = VehicleRepository::mileage($db, $id);

Layout::start($vehicle['registration_plate'], $user, 'vehicles.php');
Layout::heading(
    $vehicle['registration_plate'] . ' · ' . (trim($vehicle['make'] . ' ' . $vehicle['model']) ?: 'Vehículo'),
    Layout::button('Editar', url('private/vehicle-form.php', ['id' => $id]), 'secondary')
    . ($vehicle['client_id'] ? Layout::button('+ Orden de trabajo', url('private/work-order-new.php', ['vehicle_id' => $id])) : '')
);
echo Form::errorSummary($errors);
?>
<section class="panel">
    <dl class="facts">
        <div><dt>Matrícula</dt><dd><span class="plate"><?= e($vehicle['registration_plate']) ?></span></dd></div>
        <div><dt>Propietario</dt><dd><?php if ($vehicle['client_id']): ?><a href="<?= e(url('private/client.php', ['id' => $vehicle['client_id']])) ?>"><?= e($vehicle['owner_name']) ?></a> · <?= e($vehicle['owner_phone']) ?><?php else: ?>Sin propietario<?php endif; ?></dd></div>
        <div><dt>Kilometraje</dt><dd><?= $vehicle['current_mileage'] !== null ? number_format((int) $vehicle['current_mileage'], 0, ',', '.') . ' km' : '—' ?></dd></div>
        <div><dt>Combustible</dt><dd><?= e(VehicleRepository::FUEL_TYPES[$vehicle['fuel_type']] ?? '—') ?></dd></div>
        <div><dt>Bastidor</dt><dd><?= e($vehicle['vin'] ?: '—') ?></dd></div>
        <div><dt>Motor</dt><dd><?= e(trim(($vehicle['engine_code'] ?? '') . ($vehicle['engine_displacement_cc'] ? ' · ' . $vehicle['engine_displacement_cc'] . ' cc' : '') . ($vehicle['power_kw'] ? ' · ' . qty($vehicle['power_kw']) . ' kW' : ''), ' ·') ?: '—') ?></dd></div>
        <div><dt>Color</dt><dd><?= e($vehicle['color'] ?: '—') ?></dd></div>
    </dl>
    <?php if ($vehicle['notes']): ?><p class="muted"><?= nl2br(e($vehicle['notes'])) ?></p><?php endif; ?>
</section>

<section class="panel">
    <div class="panel-head"><h2>Historial de reparaciones</h2></div>
    <?php if (!$orders): ?>
        <p class="empty">Este vehículo no tiene órdenes de trabajo.</p>
    <?php else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Orden</th><th>Entrada</th><th>Motivo</th><th class="num">Km</th><th>Estado</th><th class="num">Importe</th></tr></thead>
        <tbody>
        <?php foreach ($orders as $o): ?>
            <tr>
                <td><a href="<?= e(url('private/work-order.php', ['id' => $o['id']])) ?>"><?= e($o['work_order_number']) ?></a></td>
                <td><?= dateEs($o['received_at']) ?></td>
                <td><?= e(mb_strimwidth($o['customer_reason'], 0, 70, '…')) ?></td>
                <td class="num"><?= $o['entry_mileage'] !== null ? number_format((int) $o['entry_mileage'], 0, ',', '.') : '—' ?></td>
                <td><?= Layout::badge($o['status_name'], $o['status_code']) ?></td>
                <td class="num"><?= money(WorkOrderRepository::total($o)) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>

<div class="columns">
<section class="panel">
    <h2>Kilometraje</h2>
    <form method="post" class="inline-form" style="grid-template-columns:minmax(0,1fr) minmax(0,2fr) auto">
        <?= Form::csrf() ?>
        <?= Form::input('mileage', 'Nueva lectura (km)', '', $errors, ['inputmode' => 'numeric', 'required' => true]) ?>
        <?= Form::input('mileage_notes', 'Nota', '', $errors, ['maxlength' => 500]) ?>
        <button class="btn btn-secondary">Registrar</button>
    </form>
    <?php if ($readings): ?>
    <div class="table-wrap" style="margin-top:12px"><table>
        <thead><tr><th>Fecha</th><th class="num">Km</th><th>Origen</th></tr></thead>
        <tbody>
        <?php foreach ($readings as $r): ?>
            <tr><td><?= dateTimeEs($r['recorded_at']) ?></td><td class="num"><?= number_format((int) $r['mileage'], 0, ',', '.') ?></td>
                <td><?= e($r['source'] === 'work_order' ? 'Orden de trabajo' : 'Manual') ?><?= $r['notes'] ? ' · ' . e($r['notes']) : '' ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>

<section class="panel">
    <h2>Propietarios</h2>
    <?php if (!$owners): ?>
        <p class="empty">Sin propietario registrado.</p>
    <?php else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Cliente</th><th>Desde</th><th>Hasta</th></tr></thead>
        <tbody>
        <?php foreach ($owners as $o): ?>
            <tr><td><a href="<?= e(url('private/client.php', ['id' => $o['client_id']])) ?>"><?= e($o['name']) ?></a></td>
                <td><?= dateEs($o['starts_on']) ?></td><td><?= $o['ends_on'] ? dateEs($o['ends_on']) : 'Actual' ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>
</div>
<?= TallerApp\View\FilesPanel::render($db, 'vehicle', $id, $user, 'Permiso de circulación, ficha técnica, fotos de daños previos…') ?>
<?php Layout::end();
