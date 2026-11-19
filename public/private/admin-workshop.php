<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Activity\ActivityLogger;
use TallerApp\Http\Page;
use TallerApp\Settings\Settings;
use TallerApp\Support\{Input, ValidationException};
use TallerApp\View\{Form, Layout};

[$db, $user] = Page::boot('administrator');
$errors = [];
$fields = ['workshop_name', 'workshop_tax_id', 'workshop_address', 'workshop_phone', 'workshop_email', 'currency_symbol', 'invoice_footer'];

if (Page::isPost()) {
    try {
        $in = Input::post();
        $values = [];
        foreach ($fields as $key) {
            $values[$key] = (string) $in->str($key, Settings::KEYS[$key], $key === 'workshop_name', $key === 'invoice_footer' ? 2000 : 255);
        }
        foreach (['default_vat_rate', 'default_hourly_rate'] as $key) {
            $number = $in->decimal($key, Settings::KEYS[$key], true, 0.0, $key === 'default_vat_rate' ? 100.0 : 999999.0);
            $values[$key] = $number === null ? '' : number_format($number, 2, '.', '');
        }
        $values['quote_valid_days'] = (string) $in->int('quote_valid_days', Settings::KEYS['quote_valid_days'], true, 1, 365);
        $in->check();
        Settings::save($db, $values);
        ActivityLogger::log($db, $user['id'], 'settings_updated', 'settings', 0);
        Page::flash('notice', 'Datos del taller guardados.');
        redirect('private/admin-workshop.php');
    } catch (ValidationException $e) {
        $errors = $e->errors;
    }
}

$settings = $errors ? $_POST : Settings::all();

Layout::start('Datos del taller', $user, 'admin-workshop.php');
Layout::heading('Datos del taller', '', 'Aparecen en presupuestos y facturas y afectan a todos los usuarios.');
echo Form::errorSummary($errors);
?>
<form method="post" class="panel">
    <?= Form::csrf() ?>
    <div class="settings-section">
        <h3>El taller</h3>
        <div class="form-grid cols-3">
            <?= Form::input('workshop_name', 'Nombre del taller *', $settings['workshop_name'] ?? '', $errors, ['required' => true]) ?>
            <?= Form::input('workshop_tax_id', 'NIF / CIF', $settings['workshop_tax_id'] ?? '', $errors) ?>
            <?= Form::input('workshop_phone', 'Teléfono', $settings['workshop_phone'] ?? '', $errors, ['type' => 'tel']) ?>
            <?= Form::input('workshop_email', 'Email', $settings['workshop_email'] ?? '', $errors, ['type' => 'email']) ?>
            <?= Form::input('workshop_address', 'Dirección', $settings['workshop_address'] ?? '', $errors, ['wide' => true]) ?>
        </div>
    </div>
    <div class="settings-section">
        <h3>Precios y facturas</h3>
        <div class="form-grid cols-3">
            <?= Form::input('default_vat_rate', 'IVA por defecto (%)', $settings['default_vat_rate'] ?? '21', $errors, ['inputmode' => 'decimal', 'required' => true]) ?>
            <?= Form::input('default_hourly_rate', 'Precio hora mano de obra', $settings['default_hourly_rate'] ?? '', $errors, ['inputmode' => 'decimal', 'required' => true]) ?>
            <?= Form::input('currency_symbol', 'Símbolo de moneda', $settings['currency_symbol'] ?? '€', $errors, ['maxlength' => 5]) ?>
            <?= Form::input('quote_valid_days', 'Validez de presupuestos (días)', $settings['quote_valid_days'] ?? '15', $errors, ['inputmode' => 'numeric', 'required' => true]) ?>
            <?= Form::textarea('invoice_footer', 'Texto al pie de las facturas', $settings['invoice_footer'] ?? '', $errors, ['rows' => 2]) ?>
        </div>
    </div>
    <div class="form-actions"><button class="btn btn-primary">Guardar datos del taller</button></div>
</form>
<?php Layout::end();
