<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Http\Page;
use TallerApp\Notifications\NotificationService;
use TallerApp\Users\UserPreferences;

// Avisos de la campana en JSON; la página los consulta cada pocos minutos.
[$db, $user] = Page::boot(null, false); // la consulta automática no cuenta como actividad
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(['items' => NotificationService::forUser($db, UserPreferences::forUser($user['id']))], JSON_UNESCAPED_UNICODE);
