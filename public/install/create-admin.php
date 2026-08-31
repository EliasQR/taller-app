<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';
use TallerApp\Auth\{AdminInstaller, Session};
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) { http_response_code(403); exit('Solo disponible localmente.'); }
$database = TallerApp\Database\Connection::get(databaseConfig());
if (AdminInstaller::administratorExists($database)) { http_response_code(404); exit('No disponible.'); }
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Session::verifyCsrf($_POST['csrf_token'] ?? null)) { $error = 'No se ha podido procesar la solicitud.'; }
    else { try { AdminInstaller::create($database, (string) ($_POST['name'] ?? ''), (string) ($_POST['email'] ?? ''), (string) ($_POST['password'] ?? '')); Session::flash('notice', 'Administrador creado. Ya puedes iniciar sesión.'); header('Location: /taller-app/public/login.php'); exit; } catch (Throwable $exception) { $error = $exception->getMessage(); } }
}
?><!doctype html><html lang="es"><meta charset="utf-8"><title>Crear administrador | Taller App</title><body><h1>Crear primer administrador</h1><?php if ($error): ?><p role="alert"><?= e($error) ?></p><?php endif; ?><form method="post"><input type="hidden" name="csrf_token" value="<?= e(Session::csrfToken()) ?>"><label>Nombre <input name="name" required autocomplete="name"></label><br><label>Email <input type="email" name="email" required autocomplete="email"></label><br><label>Contraseña <input type="password" name="password" required autocomplete="new-password"></label><p>12 caracteres mínimo, mayúscula, minúscula, número y símbolo.</p><button>Crear administrador</button></form></body></html>
