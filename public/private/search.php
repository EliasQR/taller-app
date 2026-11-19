<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Billing\InvoiceService;
use TallerApp\Clients\ClientRepository;
use TallerApp\Http\Page;
use TallerApp\Inventory\PartRepository;
use TallerApp\Vehicles\VehicleRepository;
use TallerApp\View\Layout;
use TallerApp\WorkOrders\WorkOrderRepository;

// Búsqueda en todo el taller: matrícula, cliente, teléfono, número de orden o de factura, pieza…
[$db, $user] = Page::boot();
$q = trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : '');
$q = mb_substr($q, 0, 100);

$groups = [];
if (mb_strlen($q) >= 2) {
    $groups = [
        'Órdenes de trabajo' => array_map(static fn ($o) => [
            'url' => url('private/work-order.php', ['id' => $o['id']]),
            'title' => $o['work_order_number'] . ' · ' . $o['client_name'],
            'meta' => $o['vehicle_name'] . ' · ' . $o['status_name'],
            'plate' => $o['registration_plate'],
        ], WorkOrderRepository::search($db, ['q' => $q], 6)),
        'Vehículos' => array_map(static fn ($v) => [
            'url' => url('private/vehicle.php', ['id' => $v['id']]),
            'title' => trim($v['make'] . ' ' . $v['model']) ?: 'Vehículo',
            'meta' => $v['owner_name'] ?: 'Sin propietario',
            'plate' => $v['registration_plate'],
        ], VehicleRepository::search($db, $q, 6)),
        'Clientes' => array_map(static fn ($c) => [
            'url' => url('private/client.php', ['id' => $c['id']]),
            'title' => $c['first_name'] . ' ' . $c['last_name'],
            'meta' => $c['phone'] . ($c['email'] ? ' · ' . $c['email'] : ''),
            'plate' => null,
        ], ClientRepository::search($db, $q, 6)),
        'Piezas' => array_map(static fn ($p) => [
            'url' => url('private/part.php', ['id' => $p['id']]),
            'title' => $p['name'],
            'meta' => $p['reference_code'] . ' · stock ' . qty($p['current_stock']),
            'plate' => null,
        ], array_slice(PartRepository::search($db, $q), 0, 6)),
        'Facturas' => array_map(static fn ($i) => [
            'url' => url('private/invoice.php', ['id' => $i['id']]),
            'title' => $i['invoice_number'] . ' · ' . $i['client_name'],
            'meta' => money($i['total']) . ' · ' . $i['status_name'],
            'plate' => null,
        ], array_slice(InvoiceService::search($db, ['q' => $q]), 0, 6)),
    ];
    $groups = array_filter($groups);
}
$total = array_sum(array_map('count', $groups));

Layout::start('Buscar', $user, 'search.php');
Layout::heading('Buscar', '', 'Matrícula, cliente, teléfono, número de orden o de factura, pieza…');
?>
<form method="get" class="search-big" role="search">
    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Escribe al menos 2 letras o números…" aria-label="Buscar" autocomplete="off" <?= $q === '' ? 'autofocus' : '' ?>>
    <button class="btn btn-primary">Buscar</button>
</form>

<?php if ($q !== '' && mb_strlen($q) < 2): ?>
    <p class="empty">Escribe al menos 2 caracteres.</p>
<?php elseif ($q !== '' && !$total): ?>
    <div class="empty-state">
        <p><strong>Nada encontrado para «<?= e($q) ?>».</strong></p>
        <p class="muted">Prueba con parte de la matrícula, el apellido o el teléfono.</p>
        <div class="actions" style="justify-content:center">
            <a class="btn btn-secondary" href="<?= e(url('private/client-form.php')) ?>">+ Nuevo cliente</a>
            <a class="btn btn-secondary" href="<?= e(url('private/vehicle-form.php')) ?>">+ Nuevo vehículo</a>
        </div>
    </div>
<?php elseif ($q !== ''): ?>
    <p class="muted small"><?= $total ?> resultado<?= $total === 1 ? '' : 's' ?></p>
    <?php foreach ($groups as $label => $results): ?>
        <section class="panel search-group">
            <h2><?= e($label) ?> <span class="muted small">(<?= count($results) ?>)</span></h2>
            <ul class="result-list">
                <?php foreach ($results as $r): ?>
                    <li><a href="<?= e($r['url']) ?>">
                        <?php if ($r['plate']): ?><span class="plate"><?= e($r['plate']) ?></span><?php endif; ?>
                        <span class="result-text"><strong><?= e($r['title']) ?></strong><span class="muted small"><?= e($r['meta']) ?></span></span>
                        <svg class="result-arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
                    </a></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endforeach; ?>
<?php endif; ?>
<?php Layout::end();
