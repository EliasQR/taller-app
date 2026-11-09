<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Billing\InvoiceService;
use TallerApp\Http\Page;
use TallerApp\Reports\ReportRepository;
use TallerApp\View\Layout;

[$db, $user] = Page::boot();

$valid = static fn ($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d);
$from = $valid($_GET['from'] ?? null) ? $_GET['from'] : date('Y-m-01');
$to = $valid($_GET['to'] ?? null) ? $_GET['to'] : date('Y-m-d');
if ($from > $to) {
    [$from, $to] = [$to, $from];
}

$s = ReportRepository::summary($db, $from, $to);
$monthly = ReportRepository::monthly($db);
$maxMonth = max($monthly) ?: 1;
$parts = ReportRepository::topParts($db, $from, $to);
$clients = ReportRepository::topClients($db, $from, $to);
$labor = ReportRepository::laborByMechanic($db, $from, $to);
$methods = ReportRepository::paymentsByMethod($db, $from, $to);
$monthNames = ['01' => 'ene', '02' => 'feb', '03' => 'mar', '04' => 'abr', '05' => 'may', '06' => 'jun', '07' => 'jul', '08' => 'ago', '09' => 'sep', '10' => 'oct', '11' => 'nov', '12' => 'dic'];

$presets = [
    'Este mes' => [date('Y-m-01'), date('Y-m-d')],
    'Mes pasado' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
    'Este año' => [date('Y-01-01'), date('Y-m-d')],
];

Layout::start('Informes', $user, 'reports.php');
Layout::heading('Informes', '', 'Del ' . dateEs($from) . ' al ' . dateEs($to) . ' · importes sin IVA salvo indicación');
?>
<form class="toolbar" method="get">
    <label class="small">Desde <input type="date" name="from" value="<?= e($from) ?>"></label>
    <label class="small">Hasta <input type="date" name="to" value="<?= e($to) ?>"></label>
    <button class="btn btn-secondary">Ver</button>
    <div class="chips">
        <?php foreach ($presets as $label => [$pf, $pt]): ?>
            <a class="chip<?= $from === $pf && $to === $pt ? ' active' : '' ?>" href="<?= e(url('private/reports.php', ['from' => $pf, 'to' => $pt])) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>
</form>

<div class="grid">
    <article class="card"><span class="muted">Facturado</span><div class="metric"><?= money($s['invoiced']) ?></div><span class="muted small"><?= (int) $s['invoice_count'] ?> facturas · <?= money($s['invoiced_with_vat']) ?> con IVA</span></article>
    <article class="card"><span class="muted">Cobrado</span><div class="metric"><?= money($s['collected']) ?></div><span class="muted small">Con IVA, en el periodo</span></article>
    <article class="card"><span class="muted">Ticket medio</span><div class="metric"><?= money($s['average_ticket']) ?></div><span class="muted small">Por factura</span></article>
    <article class="card"><span class="muted">Pendiente de cobro</span><div class="metric"><?= money($s['outstanding']) ?></div><span class="muted small">Total acumulado</span></article>
</div>
<div class="grid" style="margin-top:16px">
    <article class="card"><span class="muted">Vehículos recibidos</span><div class="metric"><?= (int) $s['orders_received'] ?></div></article>
    <article class="card"><span class="muted">Vehículos entregados</span><div class="metric"><?= (int) $s['orders_delivered'] ?></div></article>
</div>

<section class="panel" style="margin-top:18px">
    <h2>Facturación de los últimos 12 meses</h2>
    <?php foreach ($monthly as $month => $amount): [$y, $m] = explode('-', $month); ?>
        <div class="bar-row">
            <span class="muted"><?= $monthNames[$m] . ' ' . substr($y, 2) ?></span>
            <div class="bar-track"><div class="bar" style="width:<?= round($amount / $maxMonth * 100, 1) ?>%"></div></div>
            <span class="num"><?= money($amount) ?></span>
        </div>
    <?php endforeach; ?>
</section>

<div class="columns">
<section class="panel">
    <h2>Piezas más vendidas</h2>
    <?php if (!$parts): ?><p class="empty">Sin piezas usadas en el periodo.</p><?php else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Pieza</th><th class="num">Cantidad</th><th class="num">Importe</th></tr></thead>
        <tbody><?php foreach ($parts as $p): ?>
            <tr><td><a href="<?= e(url('private/part.php', ['id' => $p['id']])) ?>"><?= e($p['name']) ?></a> <span class="muted small"><?= e($p['reference_code']) ?></span></td>
                <td class="num"><?= qty($p['quantity']) ?></td><td class="num"><?= money($p['amount']) ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</section>
<section class="panel">
    <h2>Mejores clientes</h2>
    <?php if (!$clients): ?><p class="empty">Sin facturas en el periodo.</p><?php else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Cliente</th><th class="num">Facturas</th><th class="num">Importe</th></tr></thead>
        <tbody><?php foreach ($clients as $c): ?>
            <tr><td><a href="<?= e(url('private/client.php', ['id' => $c['id']])) ?>"><?= e($c['name']) ?></a></td>
                <td class="num"><?= (int) $c['invoices'] ?></td><td class="num"><?= money($c['amount']) ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</section>
</div>

<div class="columns">
<section class="panel">
    <h2>Mano de obra por mecánico</h2>
    <?php if (!$labor): ?><p class="empty">Sin trabajos registrados en el periodo.</p><?php else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Mecánico</th><th class="num">Horas</th><th class="num">Importe</th></tr></thead>
        <tbody><?php foreach ($labor as $l): ?>
            <tr><td><?= e($l['name']) ?></td><td class="num"><?= qty($l['hours']) ?></td><td class="num"><?= money($l['amount']) ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</section>
<section class="panel">
    <h2>Cobros por forma de pago</h2>
    <?php if (!$methods): ?><p class="empty">Sin cobros en el periodo.</p><?php else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Forma de pago</th><th class="num">Cobros</th><th class="num">Importe</th></tr></thead>
        <tbody><?php foreach ($methods as $m): ?>
            <tr><td><?= e(InvoiceService::PAYMENT_METHODS[$m['payment_method']] ?? $m['payment_method']) ?></td><td class="num"><?= (int) $m['count'] ?></td><td class="num"><?= money($m['amount']) ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</section>
</div>
<?php Layout::end();
