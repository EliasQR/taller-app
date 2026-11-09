<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
use TallerApp\Auth\Auth;
header('Location: ' . (Auth::user() === null ? url('login.php') : url('private/index.php')), true, 302);
exit;
