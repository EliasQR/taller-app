<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Billing\{BillingDocument, QuoteService};
use TallerApp\Clients\ClientRepository;
use TallerApp\Http\Page;
use TallerApp\Support\ValidationException;
use TallerApp\View\{Form, Layout};

[$db, $user] = Page::boot();
$id = Page::idParam();
$quote = QuoteService::find($db, $id) ?? Page::notFound('El presupuesto');

if (Page::isPost()) {
    try {
        QuoteService::setStatus($db, $quote, (string) ($_POST['status'] ?? ''), $user['id']);
        Page::flash('notice', 'Presupuesto actualizado.');
    } catch (ValidationException $e) {
        Page::flash('error', $e->getMessage());
    }
    redirect('private/quote.php', ['id' => $id]);
}

$items = QuoteService::items($db, $id);
$client = ClientRepository::find($db, (int) $quote['client_id']);
$expired = $quote['valid_until'] && $quote['valid_until'] < date('Y-m-d') && in_array($quote['status_code'], ['draft', 'sent'], true);

$actions = Layout::button('← Orden ' . $quote['work_order_number'], url('private/work-order.php', ['id' => $quote['work_order_id']]), 'ghost')
    . '<button class="btn btn-secondary" onclick="window.print()">Imprimir / PDF</button>';
foreach (QuoteService::STATUS_FLOW[$quote['status_code']] as $code => $label) {
    $actions .= '<form method="post" class="inline">' . Form::csrf() . '<button class="btn ' . ($code === 'rejected' ? 'btn-danger' : 'btn-primary')
        . '" name="status" value="' . e($code) . '">' . e($label) . '</button></form>';
}

$title = 'Presupuesto ' . $quote['work_order_number'] . ' v' . $quote['version'];
Layout::start($title, $user, 'quotes.php');
Layout::heading($title, $actions);
if ($expired): ?>
    <div class="alert alert-warn">Este presupuesto caducó el <?= dateEs($quote['valid_until']) ?>. Si los precios han cambiado, genera una nueva versión desde la orden.</div>
<?php endif; ?>
<article class="doc">
    <div class="doc-head">
        <div><h2>PRESUPUESTO</h2><div class="muted"><?= e($quote['work_order_number']) ?> · versión <?= (int) $quote['version'] ?></div></div>
        <div style="text-align:right">
            <div><?= Layout::badge($quote['status_name'], $quote['status_code']) ?></div>
            <div class="small">Fecha: <?= dateEs($quote['issued_at']) ?></div>
            <div class="small">Válido hasta: <?= dateEs($quote['valid_until']) ?></div>
        </div>
    </div>
    <?= BillingDocument::renderParties($client) ?>
    <p><strong>Vehículo:</strong> <span class="plate"><?= e($quote['registration_plate']) ?></span> <?= e($quote['vehicle_name']) ?></p>
    <?= BillingDocument::renderItems($items, $quote) ?>
    <?php if ($quote['notes']): ?><p class="muted"><?= nl2br(e($quote['notes'])) ?></p><?php endif; ?>
    <p class="muted small" style="margin-top:28px">Presupuesto sin compromiso. Los precios pueden variar si durante la reparación aparecen averías no detectadas.</p>
</article>
<?php Layout::end();
