<?php

declare(strict_types=1);

namespace TallerApp\Auth;

use PDO;

/**
 * Límite de intentos guardado en la base de datos (no en la sesión, que se puede
 * descartar borrando cookies).
 *
 * - Login: 5 fallos de un email desde la misma IP bloquean esa combinación (así un atacante no
 *   puede dejar fuera al dueño de la cuenta desde otro equipo); 20 fallos por IP bloquean la IP, y
 *   50 fallos de un email desde cualquier sitio bloquean el email (ataques repartidos entre muchas IP).
 * - «¿Olvidaste tu contraseña?»: 5 solicitudes por IP en 15 minutos.
 */
final class LoginThrottle
{
    private const WINDOW_MINUTES = 15;
    private const MAX_PER_EMAIL_AND_IP = 5;
    private const MAX_PER_EMAIL = 50;
    private const MAX_PER_IP = 20;
    private const MAX_RESETS_PER_IP = 5;

    public static function isBlocked(PDO $db, string $email): bool
    {
        $statement = $db->prepare(
            "SELECT COUNT(*) FROM login_attempts WHERE scope = 'login' AND email_hash = ? AND ip = ?
             AND attempted_at > NOW() - INTERVAL " . self::WINDOW_MINUTES . ' MINUTE'
        );
        $statement->execute([self::hash($email), self::ip()]);

        return (int) $statement->fetchColumn() >= self::MAX_PER_EMAIL_AND_IP
            || self::count($db, 'login', 'ip', self::ip()) >= self::MAX_PER_IP
            || self::count($db, 'login', 'email_hash', self::hash($email)) >= self::MAX_PER_EMAIL;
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

    /**
     * Intentos fallidos de las últimas 24 h agrupados por email e IP (para el panel de administración).
     * El email no se guarda: se reconoce comparando el hash con el de las cuentas existentes.
     */
    public static function recentFailures(PDO $db): array
    {
        $rows = $db->query(
            "SELECT email_hash, ip, COUNT(*) AS attempts, MAX(attempted_at) AS last_at,
                    SUM(attempted_at > NOW() - INTERVAL " . self::WINDOW_MINUTES . " MINUTE) AS recent
             FROM login_attempts WHERE scope = 'login' AND attempted_at > NOW() - INTERVAL 1 DAY
             GROUP BY email_hash, ip ORDER BY last_at DESC LIMIT 100"
        )->fetchAll();
        $accounts = [];
        foreach ($db->query('SELECT name, surname, email FROM users') as $u) {
            $accounts[self::hash((string) $u['email'])] = trim($u['name'] . ' ' . ($u['surname'] ?? ''));
        }
        $ipCounts = [];
        foreach ($rows as $row) {
            $ipCounts[$row['ip']] = ($ipCounts[$row['ip']] ?? 0) + (int) $row['recent'];
        }
        foreach ($rows as &$row) {
            $row['account'] = $accounts[$row['email_hash']] ?? null;
            $row['blocked'] = (int) $row['recent'] >= self::MAX_PER_EMAIL_AND_IP || ($ipCounts[$row['ip']] ?? 0) >= self::MAX_PER_IP;
        }

        return $rows;
    }

    /** Borra los intentos fallidos de un email desde una IP (y los de esa IP, si estaba bloqueada entera). */
    public static function unblock(PDO $db, string $emailHash, string $ip): void
    {
        $db->prepare("DELETE FROM login_attempts WHERE scope = 'login' AND (email_hash = ? OR ip = ?)")->execute([$emailHash, $ip]);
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
