<?php

declare(strict_types=1);

use TallerApp\Database\Connection;

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

// Solo desde el propio equipo: no revela datos del servidor a nadie de fuera.
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(404);
    exit;
}

header('Content-Type: text/plain; charset=utf-8');

try {
    $database = Connection::get(databaseConfig());
    $details = $database->query('SELECT DATABASE() AS database_name, VERSION() AS server_version')->fetch();

    echo "Database connection: OK\n";
    echo 'Database: ' . ($details['database_name'] ?? '(none)') . "\n";
    echo 'Server: ' . ($details['server_version'] ?? '(unknown)') . "\n";
} catch (Throwable $exception) {
    http_response_code(503);
    error_log($exception->getMessage());
    echo "Database connection: FAILED\n";
    echo "Check config/local.php and the MySQL 8.4 service.\n";
}
