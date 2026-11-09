<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Billing\InvoiceService;
use TallerApp\Http\Page;
use TallerApp\View\Layout;

[$db, $user] = Page::boot();
$q = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
$statuses = ['unpaid' => 'Por cobrar'] + $db->query('SELECT code, name FROM invoice_statuses ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
if ($status !== '' && !isset($statuses[$status])) {
    $status = '';
}
$invoices = InvoiceService::search($db, ['status' => $status, 'q' => $q]);
$pendingTotal = (float) $db->query('SELECT COALESCE(SUM(i.total), 0) - COALESCE((SELECT SUM(amount) FROM payments), 0) FROM invoices i')->fetchColumn();

Layout::start('Facturación', $user, 'invoices.php');
Layout::heading('Facturación', '', 'Pendiente de cobro: ' . money($pendingTotal) . ' · Las facturas se crean desde la orden de trabajo.');
?>
<form class="toolbar" method="get">
    <input type="hidden" name="status" value="<?= e($status) ?>">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar por número, cliente, NIF, matrícula u orden…" aria-label="Buscar facturas">
    <button class="btn btn-secondary">Buscar</button>
</form>
<div class="toolbar chips">
    <a class="chip<?= $status === '' ? ' active' : '' ?>" href="<?= e(url('private/invoices.php', ['q' => $q])) ?>">Todas</a>
    <?php foreach ($statuses as $code => $name): ?>
        <a class="chip<?= $status === $code ? ' active' : '' ?>" href="<?= e(url('private/invoices.php', ['status' => $code, 'q' => $q])) ?>"><?= e($name) ?></a>
    <?php endforeach; ?>
</div>
<div class="table-wrap">
<?php if (!$invoices): ?>
    <p class="empty">No hay facturas<?= $status || $q ? ' con ese filtro' : '' ?>.</p>
<?php else: ?>
    <table>
        <thead><tr><th>Factura</th><th>Fecha</th><th>Cliente</th><th>Orden</th><th>Estado</th><th class="num">Total</th><th class="num">Pendiente</th></tr></thead>
        <tbody>
        <?php foreach ($invoices as $i): $href = url('private/invoice.php', ['id' => $i['id']]); $pending = (float) $i['total'] - (float) $i['paid']; ?>
            <tr class="row-link" onclick="location.href='<?= e($href) ?>'">
                <td><a href="<?= e($href) ?>"><strong><?= e($i['invoice_number']) ?></strong></a></td>
                <td><?= dateEs($i['issued_on']) ?></td>
                <td><?= e($i['client_name']) ?></td>
                <td><?= e($i['work_order_number'] ?? '—') ?></td>
                <td><?= Layout::badge($i['status_name'], $i['status_code']) ?></td>
                <td class="num"><?= money($i['total']) ?></td>
                <td class="num"><?= $pending > 0.004 ? money($pending) : '—' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
</div>
<?php Layout::end();
