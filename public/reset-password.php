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
            LoginThrottle::clear($db, (string) $reset['email']);
            Session::flash('notice', 'Contraseña actualizada. Ya puedes iniciar sesión.');
            header('Location: ' . url('login.php'), true, 303);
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
    <title>Nueva contraseña | <?= e(TallerApp\Settings\Settings::get('workshop_name', 'Taller App')) ?></title>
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

            <?php if ($reset === null): ?>
                <div class="login-header">
                    <h2>Enlace no válido</h2>
                    <p>Este enlace ha caducado o ya se usó. Solicita uno nuevo.</p>
                </div>
                <a class="login-button" href="<?= e(url('forgot-password.php')) ?>">Solicitar otro enlace <span>→</span></a>
            <?php else: ?>
                <div class="login-header">
                    <h2>Nueva contraseña</h2>
                    <p>Para <?= e($reset['email']) ?></p>
                </div>

                <?php if ($error): ?>
                    <div class="message message-error" role="alert"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="post" action="<?= e(url('reset-password.php')) ?>" class="login-form">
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
                <a class="login-link" href="<?= e(url('login.php')) ?>">← Volver a iniciar sesión</a>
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
