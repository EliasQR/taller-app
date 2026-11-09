<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Billing\QuoteService;
use TallerApp\Http\Page;
use TallerApp\View\Layout;

[$db, $user] = Page::boot();
$statuses = $db->query('SELECT code, name FROM quote_statuses ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
$status = (string) ($_GET['status'] ?? '');
if ($status !== '' && !isset($statuses[$status])) {
    $status = '';
}
$quotes = QuoteService::search($db, $status);

Layout::start('Presupuestos', $user, 'quotes.php');
Layout::heading('Presupuestos', '', 'Se generan desde una orden de trabajo con «Crear presupuesto».');
?>
<div class="toolbar chips">
    <a class="chip<?= $status === '' ? ' active' : '' ?>" href="<?= e(url('private/quotes.php')) ?>">Todos</a>
    <?php foreach ($statuses as $code => $name): ?>
        <a class="chip<?= $status === $code ? ' active' : '' ?>" href="<?= e(url('private/quotes.php', ['status' => $code])) ?>"><?= e($name) ?></a>
    <?php endforeach; ?>
</div>
<div class="table-wrap">
<?php if (!$quotes): ?>
    <p class="empty">No hay presupuestos<?= $status ? ' con ese estado' : '' ?>. Abre una <a href="<?= e(url('private/work-orders.php')) ?>">orden de trabajo</a> y pulsa «Crear presupuesto».</p>
<?php else: ?>
    <table>
        <thead><tr><th>Presupuesto</th><th>Fecha</th><th>Cliente</th><th>Vehículo</th><th>Válido hasta</th><th>Estado</th><th class="num">Total</th></tr></thead>
        <tbody>
        <?php foreach ($quotes as $q): $href = url('private/quote.php', ['id' => $q['id']]); ?>
            <tr class="row-link" onclick="location.href='<?= e($href) ?>'">
                <td><a href="<?= e($href) ?>"><strong><?= e($q['work_order_number']) ?> · v<?= (int) $q['version'] ?></strong></a></td>
                <td><?= dateEs($q['issued_at'] ?? $q['created_at']) ?></td>
                <td><?= e($q['client_name']) ?></td>
                <td><span class="plate"><?= e($q['registration_plate']) ?></span></td>
                <td><?= dateEs($q['valid_until']) ?></td>
                <td><?= Layout::badge($q['status_name'], $q['status_code']) ?></td>
                <td class="num"><?= money($q['total']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
</div>
<?php Layout::end();
