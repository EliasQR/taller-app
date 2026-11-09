<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Http\Page;
use TallerApp\Inventory\PurchaseOrderService;
use TallerApp\View\Layout;

[$db, $user] = Page::boot();
$status = (string) ($_GET['status'] ?? '');
$statuses = $db->query('SELECT code, name FROM purchase_order_statuses ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
if ($status !== '' && !isset($statuses[$status])) {
    $status = '';
}
$orders = PurchaseOrderService::search($db, $status);

Layout::start('Pedidos a proveedor', $user, 'inventory.php');
Layout::heading('Inventario', Layout::button('+ Nuevo pedido', url('private/purchase-order-form.php')));
Layout::tabs(['inventory.php' => 'Piezas', 'suppliers.php' => 'Proveedores', 'purchase-orders.php' => 'Pedidos a proveedor'], 'purchase-orders.php');
?>
<div class="toolbar chips">
    <a class="chip<?= $status === '' ? ' active' : '' ?>" href="<?= e(url('private/purchase-orders.php')) ?>">Todos</a>
    <?php foreach ($statuses as $code => $name): ?>
        <a class="chip<?= $status === $code ? ' active' : '' ?>" href="<?= e(url('private/purchase-orders.php', ['status' => $code])) ?>"><?= e($name) ?></a>
    <?php endforeach; ?>
</div>
<div class="table-wrap">
<?php if (!$orders): ?>
    <p class="empty">No hay pedidos<?= $status ? ' con ese estado' : '' ?>.</p>
<?php else: ?>
    <table>
        <thead><tr><th>Pedido</th><th>Proveedor</th><th>Fecha</th><th>Llegada prevista</th><th>Estado</th><th class="num">Líneas</th><th class="num">Total</th></tr></thead>
        <tbody>
        <?php foreach ($orders as $o): $href = url('private/purchase-order.php', ['id' => $o['id']]); ?>
            <tr class="row-link" onclick="location.href='<?= e($href) ?>'">
                <td><a href="<?= e($href) ?>">#<?= (int) $o['id'] ?></a></td>
                <td><?= e($o['supplier_name']) ?></td>
                <td><?= dateEs($o['ordered_at']) ?></td>
                <td><?= dateEs($o['expected_arrival_on']) ?></td>
                <td><?= Layout::badge($o['status_name'], $o['status_code'] === 'received' ? 'paid' : $o['status_code']) ?></td>
                <td class="num"><?= (int) $o['item_count'] ?></td>
                <td class="num"><?= money($o['total']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
</div>
<?php Layout::end();
