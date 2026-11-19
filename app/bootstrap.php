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

/** Configuración local (config/local.php): datos de la base de datos y opciones como 'base_url' o 'debug'. */
function localConfig(): array
{
    static $config = null;
    if ($config === null) {
        $file = dirname(__DIR__) . '/config/local.php';
        $config = is_file($file) ? (array) require $file : [];
    }

    return $config;
}

/* ---------- Errores: nunca se muestran detalles internos en el navegador ---------- */
$debug = PHP_SAPI === 'cli' || !empty(localConfig()['debug']);
$logDir = dirname(__DIR__) . '/storage/logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0775, true);
}
ini_set('display_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', $logDir . '/php-errors.log');

if (PHP_SAPI !== 'cli') {
    header_remove('X-Powered-By');
    sendSecurityHeaders();

    set_exception_handler(static function (Throwable $e) use ($debug): void {
        $code = strtoupper(bin2hex(random_bytes(3)));
        error_log(sprintf('[%s] %s: %s en %s:%d', $code, get_class($e), $e->getMessage(), $e->getFile(), $e->getLine()));
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=utf-8');
        }
        echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Algo ha fallado</title><style>body{margin:0;font:16px/1.5 system-ui,sans-serif;background:#ECEDE8;color:#1A1D21;display:grid;place-items:center;min-height:100vh}'
            . 'main{background:#fff;border:1px solid #DADCD5;border-radius:14px;padding:32px;max-width:440px;margin:16px}h1{margin:0 0 8px;font-size:24px}'
            . 'a{color:#C2410C;font-weight:600}code{background:#F1F2EE;padding:2px 6px;border-radius:5px}</style></head><body><main>'
            . '<h1>Algo ha fallado</h1><p>No se ha podido completar la acción. Revisa los datos e inténtalo de nuevo.</p>'
            . '<p>Si se repite, comunica este código: <code>' . $code . '</code></p>'
            . '<p><a href="javascript:history.back()">← Volver</a></p>'
            . ($debug ? '<pre style="white-space:pre-wrap;font-size:12px">' . htmlspecialchars((string) $e) . '</pre>' : '')
            . '</main></body></html>';
    });
}

/**
 * Cabeceras de seguridad para todas las páginas:
 * - no se puede incrustar en otra web (clickjacking),
 * - el navegador solo carga recursos de la propia app y de Google Fonts.
 */
function sendSecurityHeaders(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(self), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; "
        . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; "
        . "img-src 'self' data: blob:; media-src 'self'; connect-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'; object-src 'none'");
}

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
        $base = rtrim((string) (localConfig()['base_url'] ?? '/taller-app/public'), '/');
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
