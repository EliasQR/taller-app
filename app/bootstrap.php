<?php

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefix = 'TallerApp\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relativePath = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix)));
    $file = __DIR__ . DIRECTORY_SEPARATOR . $relativePath . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});

/**
 * @return array{host: string, port: int, database: string, charset: string, username: string, password: string}
 */
function databaseConfig(): array
{
    $config = require dirname(__DIR__) . '/config/database.php';

    return $config;
}

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
