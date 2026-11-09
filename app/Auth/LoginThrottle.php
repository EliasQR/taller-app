<?php

declare(strict_types=1);

namespace TallerApp\Auth;

use PDO;

/**
 * Límite de intentos guardado en la base de datos (no en la sesión, que se puede
 * descartar borrando cookies).
 *
 * - Login: 5 fallos por email o 20 por IP en 15 minutos bloquean ese email / esa IP.
 * - «¿Olvidaste tu contraseña?»: 5 solicitudes por IP en 15 minutos.
 */
final class LoginThrottle
{
    private const WINDOW_MINUTES = 15;
    private const MAX_PER_EMAIL = 5;
    private const MAX_PER_IP = 20;
    private const MAX_RESETS_PER_IP = 5;

    public static function isBlocked(PDO $db, string $email): bool
    {
        return self::count($db, 'login', 'email_hash', self::hash($email)) >= self::MAX_PER_EMAIL
            || self::count($db, 'login', 'ip', self::ip()) >= self::MAX_PER_IP;
    }

    public static function recordFailure(PDO $db, string $email): void
    {
        self::record($db, 'login', self::hash($email));
    }

    /** Tras entrar bien o cambiar la contraseña se olvidan los fallos de ese email. */
    public static function clear(PDO $db, string $email): void
    {
        $db->prepare("DELETE FROM login_attempts WHERE scope = 'login' AND email_hash = ?")->execute([self::hash($email)]);
    }

    public static function resetAllowed(PDO $db): bool
    {
        return self::count($db, 'reset', 'ip', self::ip()) < self::MAX_RESETS_PER_IP;
    }

    public static function recordReset(PDO $db): void
    {
        self::record($db, 'reset', null);
    }

    private static function count(PDO $db, string $scope, string $column, string $value): int
    {
        $statement = $db->prepare(
            "SELECT COUNT(*) FROM login_attempts WHERE scope = ? AND {$column} = ?
             AND attempted_at > NOW() - INTERVAL " . self::WINDOW_MINUTES . ' MINUTE'
        );
        $statement->execute([$scope, $value]);

        return (int) $statement->fetchColumn();
    }

    private static function record(PDO $db, string $scope, ?string $emailHash): void
    {
        $db->prepare('INSERT INTO login_attempts (scope, email_hash, ip) VALUES (?, ?, ?)')->execute([$scope, $emailHash, self::ip()]);
        // Limpieza: los intentos de hace más de un día ya no sirven.
        if (random_int(1, 20) === 1) {
            $db->exec('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
        }
    }

    private static function hash(string $email): string
    {
        return hash('sha256', mb_strtolower(trim($email)));
    }

    private static function ip(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45);
    }

    private function __construct()
    {
    }
}
