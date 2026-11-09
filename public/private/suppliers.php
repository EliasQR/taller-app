<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Http\Page;
use TallerApp\Inventory\SupplierRepository;
use TallerApp\View\Layout;

[$db, $user] = Page::boot();
$q = trim((string) ($_GET['q'] ?? ''));
$suppliers = SupplierRepository::search($db, $q);

Layout::start('Proveedores', $user, 'inventory.php');
Layout::heading('Inventario', Layout::button('+ Nuevo proveedor', url('private/supplier-form.php')));
Layout::tabs(['inventory.php' => 'Piezas', 'suppliers.php' => 'Proveedores', 'purchase-orders.php' => 'Pedidos a proveedor'], 'suppliers.php');
?>
<form class="toolbar" method="get">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar proveedor…" aria-label="Buscar proveedores">
    <button class="btn btn-secondary">Buscar</button>
</form>
<div class="table-wrap">
<?php if (!$suppliers): ?>
    <p class="empty"><?= $q ? 'Ningún proveedor coincide.' : 'Aún no hay proveedores.' ?></p>
<?php else: ?>
    <table>
        <thead><tr><th>Proveedor</th><th>CIF</th><th>Contacto</th><th>Teléfono</th><th>Email</th><th class="num">Piezas</th></tr></thead>
        <tbody>
        <?php foreach ($suppliers as $s): $href = url('private/supplier-form.php', ['id' => $s['id']]); ?>
            <tr class="row-link" onclick="location.href='<?= e($href) ?>'">
                <td><a href="<?= e($href) ?>"><strong><?= e($s['name']) ?></strong></a></td>
                <td><?= e($s['tax_id'] ?: '—') ?></td>
                <td><?= e($s['contact_name'] ?: '—') ?></td>
                <td><?= e($s['phone'] ?: '—') ?></td>
                <td><?= e($s['email'] ?: '—') ?></td>
                <td class="num"><?= (int) $s['part_count'] ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
</div>
<?php Layout::end();
