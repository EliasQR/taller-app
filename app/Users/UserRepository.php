<?php

declare(strict_types=1);

namespace TallerApp\Users;

use PDO;
use PDOException;
use TallerApp\Activity\ActivityLogger;
use TallerApp\Auth\PasswordPolicy;
use TallerApp\Support\ValidationException;

final class UserRepository
{
    public const ROLES = ['administrator' => 'Administrador', 'staff' => 'Empleado'];

    public static function all(PDO $db): array
    {
        return $db->query(
            "SELECT u.*, (SELECT r.code FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id
                          ORDER BY r.code = 'administrator' DESC LIMIT 1) AS role
             FROM users u ORDER BY u.is_active DESC, u.name"
        )->fetchAll();
    }

    public static function find(PDO $db, int $id): ?array
    {
        foreach (self::all($db) as $user) {
            if ((int) $user['id'] === $id) {
                return $user;
            }
        }

        return null;
    }

    /**
     * @param array{name:string, surname:?string, email:string, role:string, is_active:bool} $data
     */
    public static function save(PDO $db, ?int $id, array $data, ?string $password, int $currentUserId): int
    {
        if (!isset(self::ROLES[$data['role']])) {
            throw ValidationException::single('Elige un rol.', 'role');
        }
        if ($id === null || $password !== null) {
            if ($password === null || !PasswordPolicy::isStrong($password)) {
                throw ValidationException::single('La contraseña no cumple los requisitos. ' . PasswordPolicy::DESCRIPTION, 'password');
            }
        }
        if ($id !== null) {
            $existing = self::find($db, $id);
            $losesAdmin = $existing && $existing['role'] === 'administrator' && ($data['role'] !== 'administrator' || !$data['is_active']);
            if ($losesAdmin && self::activeAdminCount($db) <= 1) {
                throw ValidationException::single('Debe quedar al menos un administrador activo.', 'role');
            }
            if ($id === $currentUserId && !$data['is_active']) {
                throw ValidationException::single('No puedes desactivar tu propia cuenta.', 'is_active');
            }
        }

        $db->beginTransaction();
        try {
            $params = ['name' => $data['name'], 'surname' => $data['surname'], 'email' => $data['email'], 'active' => $data['is_active'] ? 1 : 0];
            if ($id === null) {
                $db->prepare('INSERT INTO users (name, surname, email, password_hash, is_active) VALUES (:name, :surname, :email, :hash, :active)')
                    ->execute($params + ['hash' => password_hash($password, PASSWORD_DEFAULT)]);
                $id = (int) $db->lastInsertId();
                ActivityLogger::log($db, $currentUserId, 'user_created', 'user', $id);
            } else {
                $db->prepare('UPDATE users SET name = :name, surname = :surname, email = :email, is_active = :active WHERE id = :id')
                    ->execute($params + ['id' => $id]);
                if ($password !== null) {
                    $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
                    // Contraseña nueva: se cierran las sesiones abiertas de ese usuario (la tuya sigue si eres tú).
                    \TallerApp\Auth\Auth::rotateSessionToken($db, $id, $id === $currentUserId);
                } elseif (!$data['is_active']) {
                    // Cuenta desactivada: fuera de todos sus dispositivos.
                    \TallerApp\Auth\Auth::rotateSessionToken($db, $id, false);
                }
                ActivityLogger::log($db, $currentUserId, 'user_updated', 'user', $id);
            }
            $db->prepare('DELETE FROM user_roles WHERE user_id = ?')->execute([$id]);
            $db->prepare('INSERT INTO user_roles (user_id, role_id) SELECT ?, id FROM roles WHERE code = ?')->execute([$id, $data['role']]);
            $db->commit();
        } catch (PDOException $e) {
            $db->rollBack();
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw ValidationException::single('Ya existe otro usuario con ese email.', 'email');
            }
            throw $e;
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        return $id;
    }

    /** Cada usuario puede cambiar su nombre, apellidos y email. */
    public static function updateProfile(PDO $db, int $userId, string $name, ?string $surname, string $email): void
    {
        try {
            $db->prepare('UPDATE users SET name = ?, surname = ?, email = ? WHERE id = ?')->execute([$name, $surname, $email, $userId]);
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw ValidationException::single('Ya existe otro usuario con ese email.', 'email');
            }
            throw $e;
        }
        ActivityLogger::log($db, $userId, 'profile_updated', 'user', $userId);
    }

    public static function changeOwnPassword(PDO $db, int $userId, string $current, string $new, string $confirm): void
    {
        $statement = $db->prepare('SELECT password_hash FROM users WHERE id = ?');
        $statement->execute([$userId]);
        if (!password_verify($current, (string) $statement->fetchColumn())) {
            throw ValidationException::single('La contraseña actual no es correcta.', 'current_password');
        }
        if ($new !== $confirm) {
            throw ValidationException::single('Las contraseñas nuevas no coinciden.', 'new_password_confirm');
        }
        if (!PasswordPolicy::isStrong($new)) {
            throw ValidationException::single('La contraseña no cumple los requisitos. ' . PasswordPolicy::DESCRIPTION, 'new_password');
        }
        $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);
        // Las demás sesiones abiertas con la contraseña antigua se cierran; esta sigue abierta.
        \TallerApp\Auth\Auth::rotateSessionToken($db, $userId, true);
        ActivityLogger::log($db, $userId, 'password_changed', 'user', $userId);
    }

    private static function activeAdminCount(PDO $db): int
    {
        return (int) $db->query(
            "SELECT COUNT(DISTINCT u.id) FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
             WHERE r.code = 'administrator' AND u.is_active = 1"
        )->fetchColumn();
    }

    private function __construct()
    {
    }
}
