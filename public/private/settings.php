<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Auth\PasswordPolicy;
use TallerApp\Http\Page;
use TallerApp\Notifications\SoundCatalog;
use TallerApp\Settings\Settings;
use TallerApp\Support\{Input, ValidationException};
use TallerApp\Users\{UserPreferences, UserRepository};
use TallerApp\View\{Form, Layout};

[$db, $user] = Page::boot();
$isAdmin = Page::isAdmin($user);

$tabs = ['perfil' => 'Mi perfil', 'apariencia' => 'Apariencia', 'avisos' => 'Avisos', 'menu' => 'Menú y accesos'];
if ($isAdmin) {
    $tabs += ['taller' => 'Datos del taller', 'usuarios' => 'Usuarios'];
}
$tab = (string) ($_GET['tab'] ?? 'perfil');
if (!isset($tabs[$tab])) {
    $tab = 'perfil';
}
$errors = [];
$action = (string) ($_POST['action'] ?? '');
$prefs = UserPreferences::forUser($user['id']);

if (Page::isPost()) {
    try {
        $in = Input::post();
        switch ($action) {
            case 'profile':
                $name = $in->str('name', 'El nombre', true, 100);
                $surname = $in->str('surname', 'Los apellidos', false, 150);
                $email = $in->email('email', 'El email', true);
                $in->check();
                UserRepository::updateProfile($db, $user['id'], $name, $surname, $email);
                Page::flash('notice', 'Perfil guardado.');
                break;
            case 'password':
                UserRepository::changeOwnPassword(
                    $db, $user['id'],
                    (string) ($_POST['current_password'] ?? ''),
                    (string) ($_POST['new_password'] ?? ''),
                    (string) ($_POST['new_password_confirm'] ?? '')
                );
                Page::flash('notice', 'Contraseña cambiada.');
                break;
            case 'appearance':
                UserPreferences::save($db, $user['id'], [
                    'theme' => (string) ($_POST['theme'] ?? ''),
                    'accent' => (string) ($_POST['accent'] ?? ''),
                    'density' => (string) ($_POST['density'] ?? ''),
                    'text_size' => (string) ($_POST['text_size'] ?? ''),
                    'reduce_motion' => $in->bool('reduce_motion') ? '1' : '0',
                ]);
                Page::flash('notice', 'Apariencia guardada.');
                break;
            case 'notifications':
                $levels = [];
                foreach (array_keys(UserPreferences::LEVELS) as $level) {
                    $levels["sound_{$level}"] = ($_POST["category_{$level}"] ?? '') === 'none' ? 'none' : (string) ($_POST["sound_{$level}"] ?? '');
                    $levels["volume_{$level}"] = (string) ($_POST["volume_{$level}"] ?? '80');
                }
                UserPreferences::save($db, $user['id'], $levels + [
                    'notify_types' => implode(',', array_map('strval', (array) ($_POST['notify_types'] ?? []))),
                    'notify_desktop' => $in->bool('notify_desktop') ? '1' : '0',
                    'notify_interval' => (string) ($_POST['notify_interval'] ?? '2'),
                    'auto_hide_alerts' => $in->bool('auto_hide_alerts') ? '1' : '0',
                ]);
                Page::flash('notice', 'Avisos guardados.');
                break;
            case 'menu':
                $visible = array_map('strval', (array) ($_POST['visible_menu'] ?? []));
                $hidden = array_diff(array_keys(Layout::hideableMenuItems()), $visible);
                UserPreferences::save($db, $user['id'], [
                    'start_page' => (string) ($_POST['start_page'] ?? ''),
                    'hidden_menu' => implode(',', $hidden),
                ]);
                Page::flash('notice', 'Menú guardado.');
                break;
            case 'logout_others':
                TallerApp\Auth\Auth::rotateSessionToken($db, $user['id'], true);
                Page::flash('notice', 'Se han cerrado tus sesiones en los demás dispositivos. Esta sigue abierta.');
                break;
            case 'reset_prefs':
                UserPreferences::reset($db, $user['id']);
                Page::flash('notice', 'Se han restaurado tus preferencias por defecto.');
                break;
            case 'workshop':
                if (!$isAdmin) {
                    break;
                }
                $values = [];
                foreach (array_keys(Settings::KEYS) as $key) {
                    $values[$key] = (string) $in->str($key, Settings::KEYS[$key], $key === 'workshop_name', $key === 'invoice_footer' ? 2000 : 255);
                }
                foreach (['default_vat_rate', 'default_hourly_rate'] as $key) {
                    $number = $in->decimal($key, Settings::KEYS[$key], true, 0.0, $key === 'default_vat_rate' ? 100.0 : 999999.0);
                    $values[$key] = $number === null ? '' : number_format($number, 2, '.', '');
                }
                $values['quote_valid_days'] = (string) $in->int('quote_valid_days', Settings::KEYS['quote_valid_days'], true, 1, 365);
                $values['allow_multiple_sessions'] = $in->bool('allow_multiple_sessions') ? '1' : '0';
                $in->check();
                Settings::save($db, $values);
                Page::flash('notice', 'Datos del taller guardados.');
                break;
        }
        redirect('private/settings.php', ['tab' => $tab]);
    } catch (ValidationException $e) {
        $errors = $e->errors;
    }
}

$card = static fn (string $name, string $value, bool $checked, string $content) =>
    '<label class="option-card"><input type="radio" name="' . e($name) . '" value="' . e($value) . '"' . ($checked ? ' checked' : '') . '>' . $content . '</label>';

Layout::start('Configuración', $user, 'settings.php');
Layout::heading('Configuración');
echo '<div class="chips" style="margin-bottom:18px" role="navigation" aria-label="Apartados de configuración">';
foreach ($tabs as $key => $label) {
    echo '<a class="chip' . ($key === $tab ? ' active' : '') . '" href="' . e(url('private/settings.php', ['tab' => $key])) . '">' . e($label) . '</a>';
}
echo '</div>';
echo Form::errorSummary($errors);
?>

<?php if ($tab === 'perfil'): ?>
<section class="panel">
    <div class="settings-section">
        <h3>Mis datos</h3>
        <p class="muted">Tu nombre aparece arriba a la derecha y en las órdenes que te asignan. Con el email inicias sesión.</p>
        <form method="post">
            <?= Form::csrf() ?><input type="hidden" name="action" value="profile">
            <div class="form-grid cols-3">
                <?= Form::input('name', 'Nombre *', $action === 'profile' ? ($_POST['name'] ?? '') : $user['name'], $errors, ['required' => true, 'maxlength' => 100]) ?>
                <?= Form::input('surname', 'Apellidos', $action === 'profile' ? ($_POST['surname'] ?? '') : ($user['surname'] ?? ''), $errors, ['maxlength' => 150]) ?>
                <?= Form::input('email', 'Email *', $action === 'profile' ? ($_POST['email'] ?? '') : ($user['email'] ?? ''), $errors, ['type' => 'email', 'required' => true]) ?>
            </div>
            <div class="form-actions"><button class="btn btn-primary">Guardar perfil</button></div>
        </form>
    </div>
    <div class="settings-section">
        <h3>Contraseña</h3>
        <p class="muted"><?= e(PasswordPolicy::DESCRIPTION) ?></p>
        <form method="post" autocomplete="off">
            <?= Form::csrf() ?><input type="hidden" name="action" value="password">
            <div class="form-grid cols-3">
                <?= Form::input('current_password', 'Contraseña actual', '', $errors, ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password']) ?>
                <?= Form::input('new_password', 'Contraseña nueva', '', $errors, ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password']) ?>
                <?= Form::input('new_password_confirm', 'Repite la nueva', '', $errors, ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password']) ?>
            </div>
            <div class="form-actions"><button class="btn btn-secondary">Cambiar contraseña</button></div>
        </form>
    </div>
    <div class="settings-section">
        <h3>Sesiones</h3>
        <p class="muted">Si has entrado en un ordenador o móvil que no es tuyo, o crees que alguien usa tu cuenta, cierra las demás sesiones. Esta seguirá abierta.</p>
        <form method="post">
            <?= Form::csrf() ?><input type="hidden" name="action" value="logout_others">
            <button class="btn btn-danger" onclick="return confirm('¿Cerrar tu sesión en todos los demás dispositivos?')">Cerrar sesión en los demás dispositivos</button>
        </form>
    </div>
</section>

<?php elseif ($tab === 'apariencia'): ?>
<form method="post" class="panel" id="appearance-form">
    <?= Form::csrf() ?><input type="hidden" name="action" value="appearance">
    <div class="settings-section">
        <h3>Tema</h3>
        <p class="muted">Los cambios se ven al momento; pulsa «Guardar» para conservarlos.</p>
        <div class="option-cards">
            <?= $card('theme', 'light', $prefs['theme'] === 'light', '<div class="theme-preview"><i style="background:#15171A"></i><i style="background:#ECEDE8"></i></div><strong>Claro</strong>') ?>
            <?= $card('theme', 'dark', $prefs['theme'] === 'dark', '<div class="theme-preview"><i style="background:#0B0C0E"></i><i style="background:#1A1D21"></i></div><strong>Oscuro</strong>') ?>
            <?= $card('theme', 'auto', $prefs['theme'] === 'auto', '<div class="theme-preview"><i style="background:#15171A"></i><i style="background:linear-gradient(135deg,#ECEDE8 50%,#1A1D21 50%)"></i></div><strong>Automático</strong><span class="hint">Igual que Windows</span>') ?>
        </div>
    </div>
    <div class="settings-section">
        <h3>Color principal</h3>
        <p class="muted">Botones, enlaces y la página activa del menú.</p>
        <div class="swatches">
            <?php foreach (UserPreferences::ACCENTS as $code => [$label, $hex]): ?>
                <label class="swatch"><input type="radio" name="accent" value="<?= e($code) ?>" <?= $prefs['accent'] === $code ? 'checked' : '' ?>><span style="background:<?= e($hex) ?>"></span><?= e($label) ?></label>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="settings-section">
        <h3>Lectura</h3>
        <div class="form-grid">
            <?= Form::select('density', 'Densidad de tablas y formularios', UserPreferences::DENSITIES, $prefs['density']) ?>
            <?= Form::select('text_size', 'Tamaño del texto', UserPreferences::TEXT_SIZES, $prefs['text_size']) ?>
            <?= Form::checkbox('reduce_motion', 'Reducir animaciones', $prefs['reduce_motion'] === '1') ?>
        </div>
    </div>
    <div class="form-actions"><button class="btn btn-primary">Guardar apariencia</button></div>
</form>
<script>
    // Vista previa al instante: cambia los atributos de <html> mientras eliges.
    document.getElementById('appearance-form').addEventListener('change', e => {
        const map = { theme: 'theme', accent: 'accent', density: 'density', text_size: 'text' };
        const root = document.documentElement;
        if (map[e.target.name]) root.dataset[map[e.target.name]] = e.target.value;
        if (e.target.name === 'reduce_motion') {
            if (e.target.checked) root.dataset.motion = 'reduce'; else delete root.dataset.motion;
        }
    });
</script>

<?php elseif ($tab === 'avisos'): $enabled = UserPreferences::list($prefs, 'notify_types'); ?>
<form method="post" class="panel">
    <?= Form::csrf() ?><input type="hidden" name="action" value="notifications">
    <div class="settings-section">
        <h3>Qué avisos ver en la campana</h3>
        <p class="muted">La campana de arriba muestra cuántas cosas tienes pendientes y se actualiza sola.</p>
        <div class="check-list">
            <?php foreach (UserPreferences::NOTIFY_TYPES as $code => $label): ?>
                <label class="check"><input type="checkbox" name="notify_types[]" value="<?= e($code) ?>" <?= in_array($code, $enabled, true) ? 'checked' : '' ?>> <?= e($label) ?></label>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="settings-section">
        <h3>Efectos cuando llega un aviso nuevo</h3>
        <p class="muted">La campana se mueve y suena según la importancia del aviso. Si llegan varios a la vez, suena el más importante. Solo funciona con la aplicación abierta en alguna pestaña.</p>
        <div class="sound-levels">
        <?php foreach (UserPreferences::LEVELS as $level => $info):
            $value = $prefs["sound_{$level}"];
            $category = $value === 'none' ? 'none' : explode('/', $value, 2)[0]; ?>
            <div class="sound-level" data-level="<?= e($level) ?>">
                <div class="sound-level-head"><span class="level-dot level-<?= e($level) ?>"></span><strong><?= e($info['label']) ?></strong><span class="muted small"><?= e($info['hint']) ?></span></div>
                <div class="form-grid cols-3">
                    <div class="field">
                        <label for="f-category_<?= e($level) ?>">Tipo de sonido</label>
                        <select id="f-category_<?= e($level) ?>" name="category_<?= e($level) ?>" class="js-category">
                            <option value="none" <?= $category === 'none' ? 'selected' : '' ?>>Sin sonido</option>
                            <?php foreach (SoundCatalog::CATEGORIES as $code => $cat): ?>
                                <option value="<?= e($code) ?>" <?= $category === $code ? 'selected' : '' ?>><?= e($cat['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="f-sound_<?= e($level) ?>">Sonido</label>
                        <select id="f-sound_<?= e($level) ?>" name="sound_<?= e($level) ?>" class="js-sound" data-current="<?= e($value) ?>"></select>
                    </div>
                    <div class="field">
                        <label for="f-volume_<?= e($level) ?>">Volumen: <output class="js-volume-out"><?= (int) $prefs["volume_{$level}"] ?></output> %</label>
                        <div style="display:flex;gap:8px;align-items:center">
                            <input type="range" id="f-volume_<?= e($level) ?>" name="volume_<?= e($level) ?>" class="js-volume" min="0" max="100" step="5" value="<?= (int) $prefs["volume_{$level}"] ?>" style="padding:0">
                            <button type="button" class="btn btn-secondary js-test" aria-label="Probar sonido <?= e($info['label']) ?>">▶ Probar</button>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
        </div>
        <div class="form-grid" style="margin-top:14px">
            <?= Form::select('notify_interval', 'Comprobar avisos cada', ['1' => '1 minuto', '2' => '2 minutos', '5' => '5 minutos', '10' => '10 minutos', '30' => '30 minutos'], $prefs['notify_interval']) ?>
            <div class="field field-wide">
                <label class="check"><input type="checkbox" name="notify_desktop" value="1" <?= $prefs['notify_desktop'] === '1' ? 'checked' : '' ?>> Mostrar notificaciones de Windows</label>
                <span class="hint" id="perm-state"></span>
                <div><button type="button" class="btn btn-secondary btn-sm" id="perm-btn" hidden>Permitir notificaciones en este navegador</button></div>
            </div>
        </div>
    </div>
    <div class="settings-section">
        <h3>Mensajes de confirmación</h3>
        <?= Form::checkbox('auto_hide_alerts', 'Ocultar solos los mensajes verdes («Guardado», «Creado»…) a los 5 segundos', $prefs['auto_hide_alerts'] === '1') ?>
    </div>
    <div class="form-actions"><button class="btn btn-primary">Guardar avisos</button></div>
</form>
<script>
    // Selector de tonos (uno por nivel): al elegir un tipo, la segunda lista muestra solo sus sonidos y suena al cambiar.
    (() => {
        const catalog = <?= json_encode(SoundCatalog::forJs(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
        document.querySelectorAll('.sound-level').forEach(row => {
            const category = row.querySelector('.js-category');
            const sound = row.querySelector('.js-sound');
            const volume = row.querySelector('.js-volume');
            const out = row.querySelector('.js-volume-out');
            const current = sound.dataset.current;
            function test() {
                const [cat, code] = (sound.value || '').split('/');
                const url = catalog[cat]?.sounds[code]?.url;
                if (url) tallerPlay(url, volume.value);
            }
            function fill(play) {
                const info = catalog[category.value];
                sound.replaceChildren();
                sound.disabled = !info;
                row.querySelector('.js-test').disabled = !info;
                if (!info) { sound.append(new Option('—', '')); return; }
                for (const [code, s] of Object.entries(info.sounds)) {
                    const value = category.value + '/' + code;
                    sound.append(new Option(s.label, value, false, value === current));
                }
                if (play) test();
            }
            category.addEventListener('change', () => fill(true));
            sound.addEventListener('change', test);
            volume.addEventListener('input', () => { out.textContent = volume.value; });
            volume.addEventListener('change', test);
            row.querySelector('.js-test').addEventListener('click', test);
            fill(false);
        });
    })();

    (() => {
        const state = document.getElementById('perm-state');
        const btn = document.getElementById('perm-btn');
        function show() {
            if (!('Notification' in window)) { state.textContent = 'Este navegador no admite notificaciones.'; return; }
            if (!window.isSecureContext) { state.textContent = 'Solo funcionan abriendo la aplicación desde este PC (localhost) o con HTTPS.'; return; }
            const p = Notification.permission;
            state.textContent = p === 'granted' ? 'Permitidas en este navegador.' : p === 'denied' ? 'Bloqueadas: actívalas en los ajustes del navegador (icono del candado).' : 'Este navegador aún no tiene permiso.';
            btn.hidden = p !== 'default';
        }
        btn.addEventListener('click', () => Notification.requestPermission().then(p => {
            show();
            if (p === 'granted') new Notification('Notificaciones activadas', { body: 'Así se verán los avisos del taller.' });
        }));
        show();
    })();
</script>

<?php elseif ($tab === 'menu'): $hidden = UserPreferences::list($prefs, 'hidden_menu'); ?>
<form method="post" class="panel">
    <?= Form::csrf() ?><input type="hidden" name="action" value="menu">
    <div class="settings-section">
        <h3>Al iniciar sesión, abrir</h3>
        <div class="form-grid"><?= Form::select('start_page', 'Página de inicio', UserPreferences::START_PAGES, $prefs['start_page']) ?></div>
    </div>
    <div class="settings-section">
        <h3>Secciones visibles en el menú</h3>
        <p class="muted">Desmarca lo que no uses para tener un menú más limpio. Las secciones ocultas siguen funcionando: se abren desde los enlaces de otras páginas.</p>
        <div class="check-list">
            <?php foreach (Layout::hideableMenuItems() as $file => $label): ?>
                <label class="check"><input type="checkbox" name="visible_menu[]" value="<?= e($file) ?>" <?= in_array($file, $hidden, true) ? '' : 'checked' ?>> <?= e($label) ?></label>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="form-actions"><button class="btn btn-primary">Guardar menú</button></div>
</form>
<form method="post" class="panel">
    <?= Form::csrf() ?><input type="hidden" name="action" value="reset_prefs">
    <div class="panel-head" style="margin:0">
        <div><h2>Restaurar preferencias</h2><p class="muted small" style="margin:0">Vuelve a la apariencia, avisos y menú por defecto. No afecta a los datos del taller.</p></div>
        <button class="btn btn-danger" onclick="return confirm('¿Restaurar todas tus preferencias personales?')">Restaurar</button>
    </div>
</form>

<?php elseif ($tab === 'taller' && $isAdmin): $settings = $action === 'workshop' ? $_POST : Settings::all(); ?>
<section class="panel">
    <p class="muted small" style="margin-top:0">Aparecen en presupuestos y facturas y afectan a todos los usuarios.</p>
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
            <div class="field field-wide">
                <label class="check"><input type="checkbox" name="allow_multiple_sessions" value="1" <?= ($settings['allow_multiple_sessions'] ?? '0') === '1' ? 'checked' : '' ?>> Permitir que una cuenta esté abierta en varios dispositivos a la vez</label>
                <span class="hint">Desactivado (recomendado): al entrar en un dispositivo se cierra la sesión en los demás. Así nadie puede usar tu cuenta a la vez que tú sin que lo notes.</span>
            </div>
        </div>
        <div class="form-actions"><button class="btn btn-primary">Guardar datos del taller</button></div>
    </form>
</section>

<?php elseif ($tab === 'usuarios' && $isAdmin): ?>
<section class="panel">
    <div class="panel-head"><h2>Usuarios</h2><?= Layout::button('+ Nuevo usuario', url('private/user-form.php')) ?></div>
    <div class="table-wrap"><table>
        <thead><tr><th>Nombre</th><th>Email</th><th>Rol</th><th>Estado</th><th></th></tr></thead>
        <tbody>
        <?php foreach (UserRepository::all($db) as $u): ?>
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
    <p class="muted small">Los empleados usan todo el taller pero no ven los datos del taller ni gestionan usuarios. Cada uno tiene sus propias preferencias de apariencia, avisos y menú.</p>
</section>
<?php endif; ?>
<?php Layout::end();
