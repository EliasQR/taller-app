<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use TallerApp\Auth\{Auth, PasswordReset, Session};
use TallerApp\Database\Connection;

if (Auth::user() !== null) {
    header('Location: /taller-app/public/private/index.php');
    exit;
}

$error = null;
$sent = false;
$link = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = (string) ($_POST['email'] ?? '');

    if (!Session::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $error = 'No se ha podido procesar la solicitud. Recarga la página e inténtalo de nuevo.';
    } elseif (!filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
        $error = 'Escribe un email válido.';
    } else {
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
    <title>Recuperar contraseña | Taller App</title>
    <link rel="stylesheet" href="/taller-app/public/assets/login.css">
</head>
<body class="login-page">
    <main class="login-container">
        <section class="login-card">

            <div class="login-brand">
                <div class="brand-icon">T</div>
                <div>
                    <h1>Taller App</h1>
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
                <a class="login-link" href="/taller-app/public/login.php">← Volver a iniciar sesión</a>
            </div>

        </section>
    </main>
</body>
</html>
