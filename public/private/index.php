<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';
use TallerApp\Auth\{Auth, Session};
$user = Auth::requireAuthenticated();
?><!doctype html><html lang="es"><meta charset="utf-8"><title>Área privada | Taller App</title><body><h1>Área privada</h1><p>Sesión iniciada como <?= e($user['name']) ?>.</p><?php if (Auth::hasRole('administrator')): ?><p>Rol: administrador.</p><?php endif; ?><form method="post" action="/taller-app/public/logout.php"><input type="hidden" name="csrf_token" value="<?= e(Session::csrfToken()) ?>"><button type="submit">Cerrar sesión</button></form></body></html>
