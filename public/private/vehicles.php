<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Http\Page;
use TallerApp\Vehicles\VehicleRepository;
use TallerApp\View\Layout;

[$db, $user] = Page::boot();
$q = trim((string) ($_GET['q'] ?? ''));
$vehicles = VehicleRepository::search($db, $q);

Layout::start('Vehículos', $user, 'vehicles.php');
Layout::heading('Vehículos', Layout::button('+ Nuevo vehículo', url('private/vehicle-form.php')), count($vehicles) . ($q ? ' resultados' : ' vehículos'));
?>
<form class="toolbar" method="get">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar por matrícula, marca, modelo, bastidor o propietario…" aria-label="Buscar vehículos">
    <button class="btn btn-secondary">Buscar</button>
    <?php if ($q): ?><a class="btn btn-ghost" href="<?= e(url('private/vehicles.php')) ?>">Limpiar</a><?php endif; ?>
</form>

<div class="table-wrap">
<?php if (!$vehicles): ?>
    <p class="empty"><?= $q ? 'Ningún vehículo coincide con la búsqueda.' : 'Aún no hay vehículos registrados.' ?></p>
<?php else: ?>
    <table>
        <thead><tr><th>Matrícula</th><th>Vehículo</th><th>Propietario</th><th>Combustible</th><th class="num">Kilómetros</th></tr></thead>
        <tbody>
        <?php foreach ($vehicles as $v): $href = url('private/vehicle.php', ['id' => $v['id']]); ?>
            <tr class="row-link" onclick="location.href='<?= e($href) ?>'">
                <td><a href="<?= e($href) ?>"><span class="plate"><?= e($v['registration_plate']) ?></span></a></td>
                <td><?= e(trim($v['make'] . ' ' . $v['model']) ?: '—') ?></td>
                <td><?= e($v['owner_name'] ?: 'Sin propietario') ?></td>
                <td><?= e(VehicleRepository::FUEL_TYPES[$v['fuel_type']] ?? '—') ?></td>
                <td class="num"><?= $v['current_mileage'] !== null ? number_format((int) $v['current_mileage'], 0, ',', '.') . ' km' : '—' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
</div>
<?php Layout::end();
