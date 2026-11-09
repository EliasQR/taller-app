<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use TallerApp\Auth\{Auth, LoginThrottle, Session};

if (Auth::user() !== null) {
    header('Location: ' . TallerApp\Users\UserPreferences::startUrl((int) Auth::user()['id']));
    exit;
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $database = TallerApp\Database\Connection::get(databaseConfig());
    $email = is_string($_POST['email'] ?? null) ? $_POST['email'] : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if (!Session::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $error = 'No se ha podido procesar la solicitud.';
    } elseif (LoginThrottle::isBlocked($database, $email)) {
        $error = 'Demasiados intentos fallidos. Espera 15 minutos o usa «¿Olvidaste tu contraseña?».';
    } elseif (!Auth::attempt($database, $email, $password)) {
        LoginThrottle::recordFailure($database, $email);
        $error = 'Email o contraseña incorrectos.';
    } else {
        header('Location: ' . TallerApp\Users\UserPreferences::startUrl((int) Auth::user()['id']));
        exit;
    }
}

$notice = Session::flash('notice');
?>

<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acceso | <?= e(TallerApp\Settings\Settings::get('workshop_name', 'Taller App')) ?></title>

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
                <h2>Bienvenido</h2>
                <p>Inicia sesión para acceder al sistema.</p>
            </div>

            <?php if ($notice): ?>
                <div class="message message-notice">
                    <?= e($notice) ?>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="message message-error" role="alert">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="post" action="" class="login-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(Session::csrfToken()) ?>"
                >

                <div class="form-group">
                    <label for="email">Email</label>

                    <div class="input-wrapper">
                        <span class="input-icon">✉</span>

                        <input
                            id="email"
                            type="email"
                            name="email"
                            required
                            autocomplete="email"
                            placeholder="tu@email.com"
                        >
                    </div>
                </div>

                <div class="form-group">
                    <label for="password">Contraseña</label>

                    <div class="input-wrapper">
                        <span class="input-icon">●</span>

                        <input
                            id="password"
                            type="password"
                            name="password"
                            required
                            autocomplete="current-password"
                            placeholder="Introduce tu contraseña"
                        >
      
                    <button
                        type="button"
                        class="password-toggle"
                        id="password-toggle"
                        aria-label="Mostrar contraseña"
                    >
                        <svg class="eye-icon eye-open" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"></path>
                        <circle cx="12" cy="12" r="2.8"></circle>
                        </svg>

                                <svg class="eye-icon eye-closed" viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M3 3l18 18"></path>
                                    <path d="M10.6 6.2A10.8 10.8 0 0 1 12 6c6.5 0 10 6 10 6a18.8 18.8 0 0 1-3.1 3.7"></path>
                                 <path d="M6.2 6.2C3.5 8.1 2 12 2 12s3.5 6 10 6c1.5 0 2.8-.3 4-.8"></path>
                              </svg>
                        </button>
                    </div>
                </div>

                <a class="login-link forgot-link" href="<?= e(url('forgot-password.php')) ?>">¿Olvidaste tu contraseña?</a>

                <button type="submit" class="login-button">
                    Iniciar sesión
                    <span>→</span>
                </button>

            </form>

            <div class="login-footer">
                <span>Sistema privado del taller</span>
            </div>

        </section>

    </main>
<script>
    const passwordInput = document.getElementById('password');
    const passwordToggle = document.getElementById('password-toggle');

    passwordToggle.addEventListener('click', () => {
        const isPassword = passwordInput.type === 'password';

        passwordInput.type = isPassword ? 'text' : 'password';

        passwordToggle.classList.toggle('visible', isPassword);

        passwordToggle.setAttribute(
            'aria-label',
            isPassword ? 'Ocultar contraseña' : 'Mostrar contraseña'
        );
    });
</script>
</body>
</html>