<?php

declare(strict_types=1);

namespace TallerApp\Auth;

use PDO;

/**
 * Sesiones abiertas: una fila por dispositivo (tabla user_sessions).
 *
 * El navegador solo tiene la cookie de sesión de PHP; el testigo vive en $_SESSION y en la base
 * de datos se guarda su hash. Si la fila desaparece (cerrar sesión, cambio de contraseña, un
 * administrador la cierra…), esa sesión queda fuera en su siguiente clic.
 */
final class SessionRegistry
{
    /** Crea la fila de este dispositivo y deja el testigo en la sesión. */
    public static function open(PDO $db, int $userId): void
    {
        $token = bin2hex(random_bytes(32));
        $db->prepare('INSERT INTO user_sessions (user_id, token_hash, ip, user_agent) VALUES (?, ?, ?, ?)')
            ->execute([$userId, hash('sha256', $token), self::ip(), mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)]);
        Session::start();
        $_SESSION['session_token'] = $token;
        unset($_SESSION['admin_mode']);
        self::cleanup($db);
    }

    /**
     * Comprueba que la sesión de este navegador sigue registrada. Con $touch actualiza la última actividad
     * (como mucho una vez por minuto, para no escribir en cada clic).
     * @return array<string,mixed>|null la fila, o null si la sesión ya no es válida
     */
    public static function check(PDO $db, int $userId, bool $touch): ?array
    {
        $token = (string) ($_SESSION['session_token'] ?? '');
        if ($token === '') {
            return null;
        }
        $statement = $db->prepare('SELECT * FROM user_sessions WHERE token_hash = ? AND user_id = ?');
        $statement->execute([hash('sha256', $token), $userId]);
        $row = $statement->fetch();
        if (!$row) {
            return null;
        }
        if ($touch && strtotime((string) $row['last_seen_at']) < time() - 60) {
            $db->prepare('UPDATE user_sessions SET last_seen_at = NOW(), ip = ? WHERE id = ?')->execute([self::ip(), $row['id']]);
        }

        return $row;
    }

    public static function currentId(PDO $db): ?int
    {
        $token = (string) ($_SESSION['session_token'] ?? '');
        if ($token === '') {
            return null;
        }
        $statement = $db->prepare('SELECT id FROM user_sessions WHERE token_hash = ?');
        $statement->execute([hash('sha256', $token)]);
        $id = $statement->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    /** Cierra la sesión de este navegador. */
    public static function closeCurrent(PDO $db): void
    {
        $token = (string) ($_SESSION['session_token'] ?? '');
        if ($token !== '') {
            $db->prepare('DELETE FROM user_sessions WHERE token_hash = ?')->execute([hash('sha256', $token)]);
        }
    }

    /** Cierra todas las sesiones de un usuario; con $keepCurrent, menos la de este navegador. */
    public static function closeAllFor(PDO $db, int $userId, bool $keepCurrent): void
    {
        $token = (string) ($_SESSION['session_token'] ?? '');
        if ($keepCurrent && $token !== '') {
            $db->prepare('DELETE FROM user_sessions WHERE user_id = ? AND token_hash <> ?')->execute([$userId, hash('sha256', $token)]);
        } else {
            $db->prepare('DELETE FROM user_sessions WHERE user_id = ?')->execute([$userId]);
        }
    }

    /** Cierra una sesión concreta (desde el panel de administración). */
    public static function close(PDO $db, int $sessionId): ?array
    {
        $statement = $db->prepare('SELECT * FROM user_sessions WHERE id = ?');
        $statement->execute([$sessionId]);
        $row = $statement->fetch();
        if ($row) {
            $db->prepare('DELETE FROM user_sessions WHERE id = ?')->execute([$sessionId]);
        }

        return $row ?: null;
    }

    /** Cierra todas las sesiones de todo el mundo menos la de este navegador. Devuelve cuántas cerró. */
    public static function closeAllExceptCurrent(PDO $db): int
    {
        $token = (string) ($_SESSION['session_token'] ?? '');
        $statement = $db->prepare('DELETE FROM user_sessions WHERE token_hash <> ?');
        $statement->execute([hash('sha256', $token)]);

        return $statement->rowCount();
    }

    public static function setAdminMode(PDO $db, bool $on): void
    {
        $token = (string) ($_SESSION['session_token'] ?? '');
        $db->prepare('UPDATE user_sessions SET admin_mode = ? WHERE token_hash = ?')->execute([$on ? 1 : 0, hash('sha256', $token)]);
    }

    /** Sesiones abiertas (con actividad en el tiempo máximo de inactividad), las más recientes primero. */
    public static function active(PDO $db, ?int $userId = null): array
    {
        $sql = 'SELECT s.*, u.name, u.surname, u.email FROM user_sessions s JOIN users u ON u.id = s.user_id
                WHERE s.last_seen_at > NOW() - INTERVAL ' . Auth::IDLE_MINUTES . ' MINUTE';
        $params = [];
        if ($userId !== null) {
            $sql .= ' AND s.user_id = ?';
            $params[] = $userId;
        }
        $statement = $db->prepare($sql . ' ORDER BY s.last_seen_at DESC');
        $statement->execute($params);

        return $statement->fetchAll();
    }

    /** «Chrome · Windows», «Safari · iPhone»… y si es un móvil. @return array{0:string,1:bool} */
    public static function describeDevice(string $agent): array
    {
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agent, 'Firefox/') || str_contains($agent, 'FxiOS') => 'Firefox',
            str_contains($agent, 'Chrome/') || str_contains($agent, 'CriOS') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Navegador desconocido',
        };
        $system = match (true) {
            str_contains($agent, 'iPhone') => 'iPhone',
            str_contains($agent, 'iPad') => 'iPad',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS X') => 'Mac',
            str_contains($agent, 'Linux') => 'Linux',
            default => '',
        };
        $mobile = in_array($system, ['iPhone', 'Android'], true) || str_contains($agent, 'Mobile');

        return [$system !== '' ? "{$browser} · {$system}" : $browser, $mobile];
    }

    /** Las sesiones sin actividad más allá del límite ya no sirven: se borran de vez en cuando. */
    private static function cleanup(PDO $db): void
    {
        $db->exec('DELETE FROM user_sessions WHERE last_seen_at < NOW() - INTERVAL ' . Auth::IDLE_MINUTES . ' MINUTE');
    }

    private static function ip(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45);
    }

    private function __construct()
    {
    }
}
