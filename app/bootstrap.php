<?php

declare(strict_types=1);

require_once __DIR__ . '/Database/Connection.php';

/**
 * @return array{host: string, port: int, database: string, charset: string, username: string, password: string}
 */
function databaseConfig(): array
{
    $config = require dirname(__DIR__) . '/config/database.php';

    return $config;
}
