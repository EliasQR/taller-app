<?php

declare(strict_types=1);

namespace TallerApp\Http;

use PDO;
use TallerApp\Auth\{Auth, Session};
use TallerApp\Database\Connection;

/** Utilidades comunes de las páginas privadas. */
final class Page
{
    /**
     * Exige sesión iniciada (y el rol indicado, si se pasa) y devuelve la conexión y el usuario.
     * @return array{0: PDO, 1: array}
     */
    public static function boot(?string $requiredRole = null, bool $touch = true): array
    {
        $user = Auth::requireAuthenticated($touch);
        if ($requiredRole !== null && !in_array($requiredRole, $user['roles'], true)) {
            http_response_code(403);
            exit('No tienes permiso para ver esta página.');
        }
        // Las páginas de administración exigen además el modo administración (se entra con la contraseña).
        if ($requiredRole === 'administrator' && empty($user['admin_mode'])) {
            $next = basename((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH));
            $query = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY);
            redirect('private/admin-mode.php', ['next' => $next . ($query !== '' ? '?' . $query : '')]);
        }

        return [Connection::get(databaseConfig()), $user];
    }

    public static function isAdmin(array $user): bool
    {
        return in_array('administrator', $user['roles'], true);
    }

    /** true si es un POST con token CSRF válido. Si el token falla, avisa y vuelve a la misma página. */
    public static function isPost(): bool
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return false;
        }
        if (!Session::verifyCsrf($_POST['csrf_token'] ?? null)) {
            self::flash('error', 'La sesión ha caducado. Vuelve a intentarlo.');
            header('Location: ' . ($_SERVER['REQUEST_URI'] ?? url('private/index.php')), true, 303);
            exit;
        }

        return true;
    }

    public static function flash(string $type, string $message): void
    {
        Session::flash($type === 'error' ? 'error' : 'notice', $message);
    }

    public static function idParam(string $key = 'id'): int
    {
        $id = filter_var($_GET[$key] ?? $_POST[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false || $id === null ? 0 : (int) $id;
    }

    public static function notFound(string $what = 'El registro'): never
    {
        http_response_code(404);
        self::flash('error', $what . ' no existe o fue eliminado.');
        redirect('private/index.php');
    }

    private function __construct()
    {
    }
}
