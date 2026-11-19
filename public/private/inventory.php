<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Http\Page;
use TallerApp\Inventory\PartRepository;
use TallerApp\View\Layout;

[$db, $user] = Page::boot();
$q = trim((string) ($_GET['q'] ?? ''));
$low = !empty($_GET['low']);
$parts = PartRepository::search($db, $q, $low);
$stockValue = (float) $db->query('SELECT COALESCE(SUM(current_stock * purchase_price), 0) FROM parts')->fetchColumn();

Layout::start('Piezas', $user, 'inventory.php');
Layout::heading('Piezas', Layout::button('+ Nueva pieza', url('private/part-form.php')), 'Valor del stock a precio de compra: ' . money($stockValue));
?>
<form class="toolbar" method="get">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar por nombre, referencia o proveedor…" aria-label="Buscar piezas">
    <label class="check"><input type="checkbox" name="low" value="1" <?= $low ? 'checked' : '' ?> onchange="this.form.submit()"> Solo stock bajo</label>
    <button class="btn btn-secondary">Buscar</button>
</form>

<div class="table-wrap">
<?php if (!$parts): ?>
    <p class="empty"><?= $q || $low ? 'Ninguna pieza coincide.' : 'Aún no hay piezas. Registra la primera con «+ Nueva pieza».' ?></p>
<?php else: ?>
    <table>
        <thead><tr><th>Pieza</th><th>Referencia</th><th>Proveedor</th><th class="num">Stock</th><th class="num">Mínimo</th><th class="num">Compra</th><th class="num">Venta</th></tr></thead>
        <tbody>
        <?php foreach ($parts as $p): $isLow = (float) $p['current_stock'] <= (float) $p['minimum_stock']; $href = url('private/part.php', ['id' => $p['id']]); ?>
            <tr class="row-link<?= $isLow ? ' row-warn' : '' ?>" onclick="location.href='<?= e($href) ?>'">
                <td><?php if ($p['photo_id']): ?><img class="part-thumb" src="<?= e(url('private/file.php', ['id' => $p['photo_id'], 'thumb' => 1])) ?>" alt="" loading="lazy"><?php endif; ?><a href="<?= e($href) ?>"><strong><?= e($p['name']) ?></strong></a> <?= $isLow ? Layout::badge('Reponer', 'low') : '' ?></td>
                <td><?= e($p['reference_code']) ?></td>
                <td><?= e($p['supplier_name'] ?? '—') ?></td>
                <td class="num"><?= qty($p['current_stock']) ?></td>
                <td class="num"><?= qty($p['minimum_stock']) ?></td>
                <td class="num"><?= money($p['purchase_price']) ?></td>
                <td class="num"><?= money($p['sale_price']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
</div>
<?php Layout::end();
