<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
use TallerApp\Auth\Auth;
header('Location: ' . (Auth::user() === null ? url('login.php') : TallerApp\Users\UserPreferences::startUrl((int) Auth::user()['id'])), true, 302);
exit;
