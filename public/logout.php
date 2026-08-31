<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
use TallerApp\Auth\{Auth, Session};
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Session::verifyCsrf($_POST['csrf_token'] ?? null)) { http_response_code(405); exit('Solicitud no válida.'); }
Auth::logout(TallerApp\Database\Connection::get(databaseConfig()));
Session::start(); Session::flash('notice', 'Sesión cerrada correctamente.');
header('Location: /taller-app/public/login.php'); exit;
