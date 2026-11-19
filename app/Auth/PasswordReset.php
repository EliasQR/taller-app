<?php

declare(strict_types=1);

namespace TallerApp\Auth;

use PDO;
use RuntimeException;
use TallerApp\Activity\ActivityLogger;

/**
 * Restablecimiento de contraseña con enlaces de un solo uso.
 * El token en claro solo existe en el enlace; en la base de datos se guarda su hash.
 */
final class PasswordReset
{
    public const VALID_MINUTES = 30;

    /**
     * Crea un enlace para el correo indicado. Devuelve el token, o null si el correo
     * no pertenece a un usuario activo (quien llama no debe revelar la diferencia).
     */
    public static function request(PDO $db, string $email): ?string
    {
        $statement = $db->prepare('SELECT id FROM users WHERE email = :email AND is_active = 1 LIMIT 1');
        $statement->execute(['email' => mb_strtolower(trim($email))]);
        $userId = $statement->fetchColumn();
        if ($userId === false) {
            return null;
        }
        $userId = (int) $userId;

        $token = bin2hex(random_bytes(32));

        $db->beginTransaction();
        try {
            // Solo un enlace válido a la vez por usuario.
            $db->prepare('DELETE FROM password_resets WHERE user_id = :user_id')->execute(['user_id' => $userId]);
            $db->prepare(
                'INSERT INTO password_resets (user_id, token_hash, expires_at)
                 VALUES (:user_id, :token_hash, NOW() + INTERVAL ' . self::VALID_MINUTES . ' MINUTE)'
            )->execute(['user_id' => $userId, 'token_hash' => hash('sha256', $token)]);
            ActivityLogger::log($db, $userId, 'password_reset_requested', 'user', $userId);
            $db->commit();
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }

        return $token;
    }

    /** @return array{reset_id:int,user_id:int,name:string,email:string}|null */
    public static function findValid(PDO $db, string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }

        $statement = $db->prepare(
            'SELECT pr.id AS reset_id, u.id AS user_id, u.name, u.email
             FROM password_resets pr
             INNER JOIN users u ON u.id = pr.user_id
             WHERE pr.token_hash = :token_hash
               AND pr.used_at IS NULL
               AND pr.expires_at > NOW()
               AND u.is_active = 1
             LIMIT 1'
        );
        $statement->execute(['token_hash' => hash('sha256', $token)]);
        $row = $statement->fetch();

        return is_array($row)
            ? ['reset_id' => (int) $row['reset_id'], 'user_id' => (int) $row['user_id'], 'name' => $row['name'], 'email' => $row['email']]
            : null;
    }

    public static function complete(PDO $db, string $token, string $password): void
    {
        if (!PasswordPolicy::isStrong($password)) {
            throw new RuntimeException('La contraseña no cumple los requisitos. ' . PasswordPolicy::DESCRIPTION);
        }

        $db->beginTransaction();
        try {
            $reset = self::findValid($db, $token);
            if ($reset === null) {
                throw new RuntimeException('El enlace no es válido o ha caducado. Solicita uno nuevo.');
            }

            $db->prepare('UPDATE users SET password_hash = :hash WHERE id = :id')
                ->execute(['hash' => password_hash($password, PASSWORD_DEFAULT), 'id' => $reset['user_id']]);
            Auth::rotateSessionToken($db, $reset['user_id'], false); // cierra todas las sesiones abiertas
            $db->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = :user_id AND used_at IS NULL')
                ->execute(['user_id' => $reset['user_id']]);
            ActivityLogger::log($db, $reset['user_id'], 'password_reset_completed', 'user', $reset['user_id']);
            $db->commit();
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    /** El enlace se muestra en pantalla solo si se pide desde el propio equipo del servidor. */
    public static function canShowLinkOnScreen(): bool
    {
        return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    }

    public static function linkFor(string $token): string
    {
        $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

        return ($isHttps ? 'https' : 'http') . '://' . $host . url('reset-password.php', ['token' => $token]);
    }

    private function __construct()
    {
    }
}
