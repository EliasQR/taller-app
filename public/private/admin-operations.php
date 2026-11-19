<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Activity\ActivityLogger;
use TallerApp\Http\Page;
use TallerApp\Settings\{Messages, Settings};
use TallerApp\Support\{Input, ValidationException};
use TallerApp\View\{Form, Layout};
use TallerApp\WorkOrders\WorkOrderService;

[$db, $user] = Page::boot('administrator');
$errors = [];

if (Page::isPost()) {
    try {
        $in = Input::post();
        $values = ['status_flow' => ($_POST['status_flow'] ?? '') === 'short' ? 'short' : 'full'];
        foreach (['work_order' => 'las órdenes', 'invoice' => 'las facturas'] as $kind => $label) {
            $prefix = mb_strtoupper(trim((string) ($_POST["number_prefix_{$kind}"] ?? '')));
            if (!preg_match('/^[A-Z0-9]{1,6}$/', $prefix)) {
                $in->error("number_prefix_{$kind}", "El prefijo de {$label} debe tener de 1 a 6 letras o números, sin espacios.");
            }
            $values["number_prefix_{$kind}"] = $prefix;
            $values["number_start_{$kind}"] = (string) $in->int("number_start_{$kind}", "El primer número de {$label}", true, 1, 999999);
        }
        foreach (Messages::TEMPLATES as $key => [$label, $default]) {
            $text = (string) $in->str($key, 'El mensaje «' . $label . '»', false, 500);
            $values[$key] = $text === '' || $text === $default ? '' : $text; // vacío = texto original
        }
        $in->check();
        Settings::save($db, $values);
        ActivityLogger::log($db, $user['id'], 'settings_updated', 'settings', 0);
        Page::flash('notice', 'Funcionamiento guardado.');
        redirect('private/admin-operations.php');
    } catch (ValidationException $e) {
        $errors = $e->errors;
    }
}

$current = $errors ? $_POST : Settings::all();
$val = static fn (string $key, string $default) => (string) (($current[$key] ?? '') !== '' ? $current[$key] : $default);
$flow = $val('status_flow', 'full');
$preview = static function (string $kind, string $table, string $column, string $prefixDefault) use ($db, $val): string {
    return WorkOrderService::nextNumber($db, $val("number_prefix_{$kind}", $prefixDefault), $table, $column, (int) $val("number_start_{$kind}", '1'));
};
$card = static fn (string $value, bool $checked, string $content) =>
    '<label class="option-card"><input type="radio" name="status_flow" value="' . e($value) . '"' . ($checked ? ' checked' : '') . '>' . $content . '</label>';
$steps = static fn (array $names) => '<span class="flow">' . implode('<i aria-hidden="true">→</i>', array_map(static fn ($n) => '<b>' . e($n) . '</b>', $names)) . '</span>';

Layout::start('Funcionamiento', $user, 'admin-operations.php');
Layout::heading('Funcionamiento', '', 'Cómo trabaja la aplicación: estados de las órdenes, numeración y mensajes a clientes.');
echo Form::errorSummary($errors);
?>
<form method="post" id="operations-form">
<?= Form::csrf() ?>
<section class="panel">
    <h2>Estados de las órdenes</h2>
    <p class="muted">Elige cuántos pasos sigue una orden desde que entra el vehículo hasta que se entrega. Puedes cambiarlo cuando quieras: las órdenes abiertas siguen funcionando.</p>
    <div class="option-cards flow-cards">
        <?= $card('full', $flow !== 'short', '<strong>Completo</strong>' . $steps(['Recibido', 'Diagnóstico', 'Presupuesto', 'Aprobación', 'Reparación', 'Pruebas', 'Terminado', 'Entregado'])
            . '<span class="hint">Para talleres que presupuestan y piden aprobación al cliente en cada trabajo.</span>') ?>
        <?= $card('short', $flow === 'short', '<strong>Corto</strong>' . $steps(['Recibido', 'En reparación', 'Terminado', 'Entregado'])
            . '<span class="hint">Para el día a día rápido. Si falta una pieza, también puedes marcar «Esperando piezas».</span>') ?>
    </div>
</section>

<section class="panel">
    <h2>Numeración</h2>
    <p class="muted">Los números llevan el año y vuelven a empezar cada 1 de enero. Si vienes de otro programa, indica por qué número seguir este año.</p>
    <div class="form-grid cols-4">
        <?= Form::input('number_prefix_work_order', 'Prefijo de órdenes', $val('number_prefix_work_order', 'OT'), $errors, ['maxlength' => 6, 'required' => true, 'class' => 'js-upper']) ?>
        <?= Form::input('number_start_work_order', 'Primer número este año', $val('number_start_work_order', '1'), $errors, ['inputmode' => 'numeric', 'required' => true]) ?>
        <?= Form::input('number_prefix_invoice', 'Prefijo de facturas', $val('number_prefix_invoice', 'F'), $errors, ['maxlength' => 6, 'required' => true, 'class' => 'js-upper']) ?>
        <?= Form::input('number_start_invoice', 'Primer número este año', $val('number_start_invoice', '1'), $errors, ['inputmode' => 'numeric', 'required' => true]) ?>
    </div>
    <div class="number-preview">
        <span>Próxima orden: <code><?= e($preview('work_order', 'work_orders', 'work_order_number', 'OT')) ?></code></span>
        <span>Próxima factura: <code><?= e($preview('invoice', 'invoices', 'invoice_number', 'F')) ?></code></span>
    </div>
    <p class="hint">Las facturas deben ser correlativas dentro de cada serie. Cambiar el prefijo empieza una serie nueva; hazlo solo a principio de año o si te lo indica tu gestoría.</p>
</section>

<section class="panel">
    <h2>Mensajes de WhatsApp</h2>
    <p class="muted">Texto que se prepara al pulsar «WhatsApp» en una orden, en el inicio o en la ficha de un cliente. Pulsa un hueco para añadirlo donde está el cursor: se sustituye por el dato real al enviar.</p>
    <div class="placeholders" role="toolbar" aria-label="Huecos disponibles">
        <?php foreach (Messages::PLACEHOLDERS as $placeholder => $label): ?>
            <button type="button" class="chip js-placeholder" data-value="<?= e($placeholder) ?>" title="<?= e($label) ?>"><?= e($placeholder) ?></button>
        <?php endforeach; ?>
    </div>
    <div class="templates">
        <?php foreach (Messages::TEMPLATES as $key => [$label, $default]): ?>
            <div class="template" data-default="<?= e($default) ?>">
                <?= Form::textarea($key, $label, $val($key, $default), $errors, ['rows' => 2, 'maxlength' => 500, 'class' => 'js-template']) ?>
                <div class="template-foot">
                    <span class="wa-preview js-preview" aria-live="polite"></span>
                    <button type="button" class="btn btn-ghost btn-sm js-reset">Texto original</button>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<div class="form-actions sticky-actions"><button class="btn btn-primary">Guardar funcionamiento</button></div>
</form>
<script>
(() => {
    const sample = { '{nombre}': 'Laura', '{vehiculo}': 'Seat León', '{matricula}': '1234 KLM', '{taller}': <?= json_encode(Settings::get('workshop_name', 'el taller'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, '{importe}': '245,30 €' };
    let last = null;
    document.querySelectorAll('.template').forEach(box => {
        const area = box.querySelector('textarea');
        const out = box.querySelector('.js-preview');
        const show = () => { out.textContent = Object.entries(sample).reduce((t, [k, v]) => t.split(k).join(v), area.value || box.dataset.default); };
        area.addEventListener('input', show);
        area.addEventListener('focus', () => { last = area; });
        box.querySelector('.js-reset').addEventListener('click', () => { area.value = box.dataset.default; show(); area.focus(); });
        show();
    });
    document.querySelectorAll('.js-placeholder').forEach(btn => btn.addEventListener('click', () => {
        const area = last || document.querySelector('.js-template');
        const start = area.selectionStart ?? area.value.length, end = area.selectionEnd ?? start;
        area.setRangeText(btn.dataset.value, start, end, 'end');
        area.dispatchEvent(new Event('input'));
        area.focus();
    }));
    document.querySelectorAll('.js-upper').forEach(i => i.addEventListener('input', () => { i.value = i.value.toUpperCase().replace(/[^A-Z0-9]/g, ''); }));
})();
</script>
<?php Layout::end();
