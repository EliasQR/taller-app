<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
use TallerApp\Auth\{Auth, LoginThrottle, Session};
if (Auth::user() !== null) { header('Location: /taller-app/public/private/index.php'); exit; }
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Session::verifyCsrf($_POST['csrf_token'] ?? null)) { $error = 'No se ha podido procesar la solicitud.'; }
    elseif (LoginThrottle::isBlocked()) { $error = 'No se ha podido iniciar sesión. Inténtalo más tarde.'; }
    elseif (!Auth::attempt(TallerApp\Database\Connection::get(databaseConfig()), (string) ($_POST['email'] ?? ''), (string) ($_POST['password'] ?? ''))) { LoginThrottle::recordFailure(); $error = 'Email o contraseña incorrectos.'; }
    else { header('Location: /taller-app/public/private/index.php'); exit; }
}
$notice = Session::flash('notice');
?><!doctype html><html lang="es"><meta charset="utf-8"><title>Acceso | Taller App</title><body><h1>Taller App</h1><?php if ($notice): ?><p><?= e($notice) ?></p><?php endif; ?><?php if ($error): ?><p role="alert"><?= e($error) ?></p><?php endif; ?><form method="post" action=""><input type="hidden" name="csrf_token" value="<?= e(Session::csrfToken()) ?>"><label>Email <input type="email" name="email" required autocomplete="email"></label><br><label>Contraseña <input type="password" name="password" required autocomplete="current-password"></label><br><button type="submit">Iniciar sesión</button></form></body></html>
