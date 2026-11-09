<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use TallerApp\Auth\{Auth, LoginThrottle, PasswordReset, Session};
use TallerApp\Database\Connection;

if (Auth::user() !== null) {
    header('Location: ' . url('private/index.php'));
    exit;
}

$error = null;
$sent = false;
$link = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = is_string($_POST['email'] ?? null) ? $_POST['email'] : '';

    if (!Session::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $error = 'No se ha podido procesar la solicitud. Recarga la página e inténtalo de nuevo.';
    } elseif (!filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
        $error = 'Escribe un email válido.';
    } elseif (!LoginThrottle::resetAllowed(Connection::get(databaseConfig()))) {
        $error = 'Demasiadas solicitudes seguidas. Espera 15 minutos e inténtalo de nuevo.';
    } else {
        LoginThrottle::recordReset(Connection::get(databaseConfig()));
        $token = PasswordReset::request(Connection::get(databaseConfig()), $email);
        $sent = true;
        if ($token !== null && PasswordReset::canShowLinkOnScreen()) {
            $link = PasswordReset::linkFor($token);
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Recuperar contraseña | <?= e(TallerApp\Settings\Settings::get('workshop_name', 'Taller App')) ?></title>
    <link rel="stylesheet" href="<?= e(url('assets/login.css')) ?>?v=2">
</head>
<body class="login-page">
    <main class="login-container">
        <section class="login-card">

            <div class="login-brand">
                <div class="brand-icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.7 6.3a4 4 0 0 0-5.4 5.2L3 17.8V21h3.2l6.3-6.3a4 4 0 0 0 5.2-5.4l-2.6 2.6-2.4-.6-.6-2.4z"/></svg></div>
                <div>
                    <h1><?= e(TallerApp\Settings\Settings::get('workshop_name', 'Taller App')) ?></h1>
                    <p>Gestión del taller</p>
                </div>
            </div>

            <div class="login-header">
                <h2>¿Olvidaste tu contraseña?</h2>
                <p>Escribe el email de tu cuenta y te daremos un enlace para crear una nueva.</p>
            </div>

            <?php if ($error): ?>
                <div class="message message-error" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <?php if ($sent): ?>
                <?php if ($link !== null): ?>
                    <div class="message message-notice">
                        Enlace creado. Es válido durante <?= PasswordReset::VALID_MINUTES ?> minutos y solo funciona una vez.
                    </div>
                    <a class="login-button" href="<?= e($link) ?>">Crear contraseña nueva <span>→</span></a>
                    <p class="reset-hint">Como estás en el equipo del taller, el enlace se muestra aquí directamente.</p>
                <?php else: ?>
                    <div class="message message-notice">
                        Si ese email pertenece a una cuenta activa, se ha generado un enlace de recuperación.
                        Por seguridad, el enlace solo se muestra en el equipo donde está instalado el sistema:
                        pide al administrador que lo abra desde allí.
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <form method="post" action="" class="login-form">
                    <input type="hidden" name="csrf_token" value="<?= e(Session::csrfToken()) ?>">
                    <div class="form-group">
                        <label for="email">Email</label>
                        <div class="input-wrapper">
                            <span class="input-icon">✉</span>
                            <input id="email" type="email" name="email" required autocomplete="email" placeholder="tu@email.com"
                                   value="<?= e((string) ($_POST['email'] ?? '')) ?>">
                        </div>
                    </div>
                    <button type="submit" class="login-button">Enviar enlace <span>→</span></button>
                </form>
            <?php endif; ?>

            <div class="login-footer">
                <a class="login-link" href="<?= e(url('login.php')) ?>">← Volver a iniciar sesión</a>
            </div>

        </section>
    </main>
</body>
</html>
