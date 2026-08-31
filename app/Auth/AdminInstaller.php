<?php

declare(strict_types=1);

namespace TallerApp\Auth;

use PDO;
use RuntimeException;
use TallerApp\Activity\ActivityLogger;

final class AdminInstaller
{
    public static function administratorExists(PDO $database): bool
    {
        return (bool) $database->query(
            "SELECT EXISTS(SELECT 1 FROM users u INNER JOIN user_roles ur ON ur.user_id = u.id INNER JOIN roles r ON r.id = ur.role_id WHERE r.code = 'administrator')"
        )->fetchColumn();
    }

    public static function create(PDO $database, string $name, string $email, string $password): void
    {
        $name = trim($name);
        $email = mb_strtolower(trim($email));
        if (mb_strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Los datos introducidos no son válidos.');
        }
        if (!self::isStrongPassword($password)) {
            throw new RuntimeException('La contraseña no cumple los requisitos de seguridad.');
        }

        $database->beginTransaction();
        try {
            if (self::administratorExists($database)) {
                throw new RuntimeException('La instalación ya está completada.');
            }
            $roleId = $database->query("SELECT id FROM roles WHERE code = 'administrator' LIMIT 1")->fetchColumn();
            if ($roleId === false) {
                throw new RuntimeException('No existe el rol de administrador.');
            }
            $statement = $database->prepare('INSERT INTO users (name, email, password_hash, is_active) VALUES (:name, :email, :password_hash, 1)');
            $statement->execute(['name' => $name, 'email' => $email, 'password_hash' => password_hash($password, PASSWORD_DEFAULT)]);
            $userId = (int) $database->lastInsertId();
            $database->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (:user_id, :role_id)')->execute(['user_id' => $userId, 'role_id' => $roleId]);
            ActivityLogger::log($database, $userId, 'first_administrator_created', 'user', $userId);
            $database->commit();
        } catch (\Throwable $exception) {
            if ($database->inTransaction()) { $database->rollBack(); }
            throw $exception;
        }
    }

    private static function isStrongPassword(string $password): bool
    {
        return strlen($password) >= 12
            && preg_match('/[a-z]/', $password)
            && preg_match('/[A-Z]/', $password)
            && preg_match('/[0-9]/', $password)
            && preg_match('/[^a-zA-Z0-9]/', $password);
    }

    private function __construct()
    {
    }
}
