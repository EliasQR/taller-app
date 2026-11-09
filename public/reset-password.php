<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use TallerApp\Auth\{LoginThrottle, PasswordPolicy, PasswordReset, Session};
use TallerApp\Database\Connection;

$db = Connection::get(databaseConfig());
$token = (string) ($_GET['token'] ?? $_POST['token'] ?? '');
$reset = PasswordReset::findValid($db, $token);
$error = null;

if ($reset !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');

    if (!Session::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $error = 'No se ha podido procesar la solicitud. Recarga la página e inténtalo de nuevo.';
    } elseif ($password !== $confirm) {
        $error = 'Las contraseñas no coinciden.';
    } elseif (!PasswordPolicy::isStrong($password)) {
        $error = 'La contraseña no cumple los requisitos. ' . PasswordPolicy::DESCRIPTION;
    } else {
        try {
            PasswordReset::complete($db, $token, $password);
            LoginThrottle::clear();
            Session::flash('notice', 'Contraseña actualizada. Ya puedes iniciar sesión.');
            header('Location: /taller-app/public/login.php', true, 303);
            exit;
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Nueva contraseña | Taller App</title>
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

            <?php if ($reset === null): ?>
                <div class="login-header">
                    <h2>Enlace no válido</h2>
                    <p>Este enlace ha caducado o ya se usó. Solicita uno nuevo.</p>
                </div>
                <a class="login-button" href="/taller-app/public/forgot-password.php">Solicitar otro enlace <span>→</span></a>
            <?php else: ?>
                <div class="login-header">
                    <h2>Nueva contraseña</h2>
                    <p>Para <?= e($reset['email']) ?></p>
                </div>

                <?php if ($error): ?>
                    <div class="message message-error" role="alert"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="post" action="/taller-app/public/reset-password.php" class="login-form">
                    <input type="hidden" name="csrf_token" value="<?= e(Session::csrfToken()) ?>">
                    <input type="hidden" name="token" value="<?= e($token) ?>">

                    <div class="form-group">
                        <label for="password">Contraseña nueva</label>
                        <div class="input-wrapper">
                            <span class="input-icon">●</span>
                            <input id="password" type="password" name="password" required minlength="12" autocomplete="new-password">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="password_confirm">Repite la contraseña</label>
                        <div class="input-wrapper">
                            <span class="input-icon">●</span>
                            <input id="password_confirm" type="password" name="password_confirm" required minlength="12" autocomplete="new-password">
                        </div>
                    </div>

                    <ul class="pw-rules" id="pw-rules">
                        <li data-rule="len">Al menos 12 caracteres</li>
                        <li data-rule="upper">Una mayúscula</li>
                        <li data-rule="lower">Una minúscula</li>
                        <li data-rule="digit">Un número</li>
                        <li data-rule="symbol">Un símbolo (# $ % & ! …)</li>
                        <li data-rule="match">Las dos coinciden</li>
                    </ul>

                    <button type="submit" class="login-button">Guardar contraseña <span>→</span></button>
                </form>
            <?php endif; ?>

            <div class="login-footer">
                <a class="login-link" href="/taller-app/public/login.php">← Volver a iniciar sesión</a>
            </div>

        </section>
    </main>
<?php if ($reset !== null): ?>
<script>
    const pw = document.getElementById('password');
    const pc = document.getElementById('password_confirm');
    const rules = {
        len: v => v.length >= 12,
        upper: v => /[A-Z]/.test(v),
        lower: v => /[a-z]/.test(v),
        digit: v => /[0-9]/.test(v),
        symbol: v => /[^a-zA-Z0-9]/.test(v),
        match: v => v.length > 0 && v === pc.value,
    };
    function check() {
        document.querySelectorAll('#pw-rules li').forEach(li => {
            li.classList.toggle('ok', rules[li.dataset.rule](pw.value));
        });
    }
    pw.addEventListener('input', check);
    pc.addEventListener('input', check);
</script>
<?php endif; ?>
</body>
</html>
