<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Activity\ActivityLogger;
use TallerApp\Auth\{Auth, LoginThrottle};
use TallerApp\Http\Page;
use TallerApp\View\{Form, Layout};

/**
 * Cambio de modo: taller ⇄ administración.
 * Entrar en administración pide la contraseña una vez; el modo dura hasta volver al modo taller o cerrar sesión.
 */
[$db, $user] = Page::boot();
if (!Page::isAdmin($user)) {
    http_response_code(403);
    exit('No tienes permiso para ver esta página.');
}

// Solo se vuelve a páginas de esta aplicación (nada de enlaces externos).
$next = (string) ($_GET['next'] ?? $_POST['next'] ?? '');
if (!preg_match('/^[a-z0-9-]+\.php(\?[A-Za-z0-9_=&%.+-]*)?$/', $next) || str_starts_with($next, 'admin-mode.php')) {
    $next = 'admin.php';
}
$errors = [];

if (Page::isPost()) {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'leave') {
        if (!empty($user['admin_mode'])) {
            Auth::setAdminMode($db, false);
            ActivityLogger::log($db, $user['id'], 'admin_mode_off', 'user', $user['id']);
            Page::flash('notice', 'Has vuelto al modo taller.');
        }
        redirect('private/index.php');
    }
    if ($action === 'enter') {
        if (LoginThrottle::isBlocked($db, (string) $user['email'])) {
            $errors['password'] = 'Demasiados intentos fallidos. Espera 15 minutos y vuelve a probar.';
        } else {
            $statement = $db->prepare('SELECT password_hash FROM users WHERE id = ?');
            $statement->execute([$user['id']]);
            if (password_verify((string) ($_POST['password'] ?? ''), (string) $statement->fetchColumn())) {
                LoginThrottle::clear($db, (string) $user['email']);
                Auth::setAdminMode($db, true);
                ActivityLogger::log($db, $user['id'], 'admin_mode_on', 'user', $user['id']);
                [$path, $query] = array_pad(explode('?', $next, 2), 2, '');
                parse_str($query, $params);
                redirect('private/' . $path, $params);
            }
            LoginThrottle::recordFailure($db, (string) $user['email']);
            ActivityLogger::log($db, $user['id'], 'admin_mode_failed', 'user', $user['id']);
            $errors['password'] = 'La contraseña no es correcta.';
        }
    }
}

if (!empty($user['admin_mode'])) {
    [$path, $query] = array_pad(explode('?', $next, 2), 2, '');
    parse_str($query, $params);
    redirect('private/' . $path, $params);
}

Layout::start('Modo administración', $user, 'admin-mode.php');
?>
<div class="unlock">
    <form method="post" class="panel unlock-card">
        <?= Form::csrf() ?>
        <input type="hidden" name="action" value="enter">
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <div class="unlock-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="5" y="10.5" width="14" height="10" rx="2"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/></svg></div>
        <h1>Modo administración</h1>
        <p class="muted">Usuarios, seguridad y ajustes de todo el taller. Confirma que eres tú con tu contraseña.</p>
        <?= Form::input('password', 'Tu contraseña', '', $errors, ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password', 'autofocus' => true]) ?>
        <div class="form-actions">
            <a class="btn btn-ghost" href="<?= e(url('private/index.php')) ?>">Cancelar</a>
            <button class="btn btn-primary">Entrar</button>
        </div>
        <p class="muted small unlock-note">Seguirás en este modo hasta que vuelvas al modo taller desde tu nombre (arriba a la derecha) o cierres sesión.</p>
    </form>
</div>
<?php Layout::end();
