<?php

declare(strict_types=1);

namespace TallerApp\Auth;

use PDO;
use TallerApp\Activity\ActivityLogger;

final class Auth
{
    public static function attempt(PDO $database, string $email, string $password): bool
    {
        $statement = $database->prepare(
            'SELECT id, name, surname, email, password_hash
             FROM users WHERE email = :email AND is_active = 1 LIMIT 1'
        );
        $statement->execute(['email' => mb_strtolower(trim($email))]);
        $user = $statement->fetch();

        if (!is_array($user) || !password_verify($password, $user['password_hash'])) {
            ActivityLogger::log($database, null, 'login_failed', 'authentication', 0);
            return false;
        }

        $roles = self::rolesFor($database, (int) $user['id']);
        Session::start();
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'surname' => $user['surname'],
            'email' => $user['email'],
            'roles' => $roles,
        ];
        LoginThrottle::clear();
        ActivityLogger::log($database, (int) $user['id'], 'login_success', 'user', (int) $user['id']);

        return true;
    }

    /** @return array{id:int,name:string,surname:?string,email:string,roles:list<string>}|null */
    public static function user(): ?array
    {
        Session::start();
        $user = $_SESSION['user'] ?? null;

        return is_array($user) ? $user : null;
    }

    public static function hasRole(string $role): bool
    {
        return in_array($role, self::user()['roles'] ?? [], true);
    }

    public static function requireAuthenticated(): array
    {
        $user = self::user();
        if ($user === null) {
            header('Location: /taller-app/public/login.php', true, 302);
            exit;
        }

        return $user;
    }

    public static function logout(PDO $database): void
    {
        $user = self::user();
        if ($user !== null) {
            ActivityLogger::log($database, $user['id'], 'logout', 'user', $user['id']);
        }

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $parameters = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $parameters['path'], $parameters['domain'], (bool) $parameters['secure'], (bool) $parameters['httponly']);
        }
        session_destroy();
    }

    /** @return list<string> */
    private static function rolesFor(PDO $database, int $userId): array
    {
        $statement = $database->prepare(
            'SELECT r.code FROM roles r
             INNER JOIN user_roles ur ON ur.role_id = r.id
             WHERE ur.user_id = :user_id ORDER BY r.code'
        );
        $statement->execute(['user_id' => $userId]);

        return array_values($statement->fetchAll(PDO::FETCH_COLUMN));
    }

    private function __construct()
    {
    }
}
