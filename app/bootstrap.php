<?php

declare(strict_types=1);

date_default_timezone_set('Europe/Madrid');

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

/**
 * Ruta pública de la aplicación. Por defecto /taller-app/public (XAMPP).
 * En un hosting se puede cambiar con la clave 'base_url' de config/local.php (por ejemplo '').
 */
function baseUrl(): string
{
    static $base = null;
    if ($base === null) {
        $local = dirname(__DIR__) . '/config/local.php';
        $config = is_file($local) ? require $local : [];
        $base = rtrim((string) ($config['base_url'] ?? '/taller-app/public'), '/');
    }

    return $base;
}

/** URL absoluta dentro de la aplicación: url('private/clients.php') */
function url(string $path = '', array $query = []): string
{
    $url = baseUrl() . '/' . ltrim($path, '/');
    $query = array_filter($query, static fn ($v) => $v !== null && $v !== '');

    return $query ? $url . '?' . http_build_query($query) : $url;
}

function redirect(string $path, array $query = []): never
{
    header('Location: ' . url($path, $query), true, 303);
    exit;
}

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Importe con el símbolo de moneda configurado: 1.234,50 € */
function money(float|int|string|null $amount): string
{
    $symbol = TallerApp\Settings\Settings::get('currency_symbol', '€');

    return number_format((float) $amount, 2, ',', '.') . ' ' . $symbol;
}

/** Número con decimales solo si los tiene: 2 → "2", 1.5 → "1,5" */
function qty(float|int|string|null $value): string
{
    $value = (float) $value;
    $text = number_format($value, 3, ',', '.');

    return rtrim(rtrim($text, '0'), ',');
}

function dateEs(?string $value): string
{
    return $value ? date('d/m/Y', strtotime($value)) : '—';
}

function dateTimeEs(?string $value): string
{
    return $value ? date('d/m/Y H:i', strtotime($value)) : '—';
}
