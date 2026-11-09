<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Auth\PasswordPolicy;
use TallerApp\Http\Page;
use TallerApp\Settings\Settings;
use TallerApp\Support\{Input, ValidationException};
use TallerApp\Users\UserRepository;
use TallerApp\View\{Form, Layout};

[$db, $user] = Page::boot();
$isAdmin = Page::isAdmin($user);
$errors = [];
$action = (string) ($_POST['action'] ?? '');

if (Page::isPost()) {
    try {
        if ($action === 'password') {
            UserRepository::changeOwnPassword(
                $db, $user['id'],
                (string) ($_POST['current_password'] ?? ''),
                (string) ($_POST['new_password'] ?? ''),
                (string) ($_POST['new_password_confirm'] ?? '')
            );
            Page::flash('notice', 'Contraseña cambiada.');
        } elseif ($action === 'workshop' && $isAdmin) {
            $in = Input::post();
            $values = [];
            foreach (array_keys(Settings::KEYS) as $key) {
                $values[$key] = (string) $in->str($key, Settings::KEYS[$key], $key === 'workshop_name', $key === 'invoice_footer' ? 2000 : 255);
            }
            foreach (['default_vat_rate', 'default_hourly_rate'] as $key) {
                $number = $in->decimal($key, Settings::KEYS[$key], true);
                $values[$key] = $number === null ? '' : number_format($number, 2, '.', '');
            }
            $days = $in->int('quote_valid_days', Settings::KEYS['quote_valid_days'], true, 1, 365);
            $values['quote_valid_days'] = (string) $days;
            $in->check();
            Settings::save($db, $values);
            Page::flash('notice', 'Configuración guardada.');
        }
        redirect('private/settings.php');
    } catch (ValidationException $e) {
        $errors = $e->errors;
    }
}

$settings = $action === 'workshop' ? $_POST : Settings::all();
$users = $isAdmin ? UserRepository::all($db) : [];

Layout::start('Configuración', $user, 'settings.php');
Layout::heading('Configuración');
echo Form::errorSummary($errors);
?>
<?php if ($isAdmin): ?>
<section class="panel">
    <h2>Datos del taller</h2>
    <p class="muted small">Aparecen en presupuestos y facturas.</p>
    <form method="post">
        <?= Form::csrf() ?><input type="hidden" name="action" value="workshop">
        <div class="form-grid cols-3">
            <?= Form::input('workshop_name', 'Nombre del taller *', $settings['workshop_name'] ?? '', $errors, ['required' => true]) ?>
            <?= Form::input('workshop_tax_id', 'NIF / CIF', $settings['workshop_tax_id'] ?? '', $errors) ?>
            <?= Form::input('workshop_phone', 'Teléfono', $settings['workshop_phone'] ?? '', $errors, ['type' => 'tel']) ?>
            <?= Form::input('workshop_email', 'Email', $settings['workshop_email'] ?? '', $errors, ['type' => 'email']) ?>
            <?= Form::input('workshop_address', 'Dirección', $settings['workshop_address'] ?? '', $errors, ['wide' => true]) ?>
            <?= Form::input('default_vat_rate', 'IVA por defecto (%)', $settings['default_vat_rate'] ?? '21', $errors, ['inputmode' => 'decimal', 'required' => true]) ?>
            <?= Form::input('default_hourly_rate', 'Precio hora mano de obra', $settings['default_hourly_rate'] ?? '', $errors, ['inputmode' => 'decimal', 'required' => true]) ?>
            <?= Form::input('currency_symbol', 'Símbolo de moneda', $settings['currency_symbol'] ?? '€', $errors, ['maxlength' => 5]) ?>
            <?= Form::input('quote_valid_days', 'Validez de presupuestos (días)', $settings['quote_valid_days'] ?? '15', $errors, ['inputmode' => 'numeric', 'required' => true]) ?>
            <?= Form::textarea('invoice_footer', 'Texto al pie de las facturas', $settings['invoice_footer'] ?? '', $errors, ['rows' => 2]) ?>
        </div>
        <div class="form-actions"><button class="btn btn-primary">Guardar configuración</button></div>
    </form>
</section>

<section class="panel">
    <div class="panel-head"><h2>Usuarios</h2><?= Layout::button('+ Nuevo usuario', url('private/user-form.php')) ?></div>
    <div class="table-wrap"><table>
        <thead><tr><th>Nombre</th><th>Email</th><th>Rol</th><th>Estado</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <tr>
                <td><?= e(trim($u['name'] . ' ' . ($u['surname'] ?? ''))) ?><?= (int) $u['id'] === $user['id'] ? ' <span class="muted small">(tú)</span>' : '' ?></td>
                <td><?= e($u['email'] ?? '—') ?></td>
                <td><?= e(UserRepository::ROLES[$u['role']] ?? 'Sin rol') ?></td>
                <td><?= $u['is_active'] ? Layout::badge('Activo', 'ok') : Layout::badge('Desactivado', 'inactive') ?></td>
                <td class="num"><a class="btn btn-ghost btn-sm" href="<?= e(url('private/user-form.php', ['id' => $u['id']])) ?>">Editar</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <p class="muted small">Los empleados usan todo el taller pero no ven esta configuración ni gestionan usuarios.</p>
</section>
<?php endif; ?>

<section class="panel">
    <h2>Mi contraseña</h2>
    <form method="post" autocomplete="off">
        <?= Form::csrf() ?><input type="hidden" name="action" value="password">
        <div class="form-grid cols-3">
            <?= Form::input('current_password', 'Contraseña actual', '', $errors, ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password']) ?>
            <?= Form::input('new_password', 'Contraseña nueva', '', $errors, ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password', 'hint' => PasswordPolicy::DESCRIPTION]) ?>
            <?= Form::input('new_password_confirm', 'Repite la nueva', '', $errors, ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password']) ?>
        </div>
        <div class="form-actions"><button class="btn btn-secondary">Cambiar contraseña</button></div>
    </form>
</section>
<?php Layout::end();
