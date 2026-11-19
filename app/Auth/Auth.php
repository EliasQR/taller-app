<?php

declare(strict_types=1);

namespace TallerApp\Auth;

use PDO;
use TallerApp\Activity\ActivityLogger;

final class Auth
{
    /** Hash de relleno: si el email no existe se comprueba igualmente, para que el tiempo de respuesta no lo delate. */
    private const DUMMY_HASH = '$2y$10$wDwZ9rEeNT2fBCL8aQ9QNuHfPQRYrbakf1ogGkyBP728FMc8I8thO';

    public static function attempt(PDO $database, string $email, string $password): bool
    {
        $statement = $database->prepare(
            'SELECT id, name, surname, email, password_hash, session_token
             FROM users WHERE email = :email AND is_active = 1 LIMIT 1'
        );
        $statement->execute(['email' => mb_strtolower(trim($email))]);
        $user = $statement->fetch();

        $valid = password_verify($password, is_array($user) ? $user['password_hash'] : self::DUMMY_HASH);
        if (!is_array($user) || !$valid) {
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

        // Con «una sola sesión» cada inicio crea un testigo nuevo y cierra las demás sesiones.
        // Con varias sesiones permitidas se reutiliza el testigo actual (si existe).
        $multiple = \TallerApp\Settings\Settings::get('allow_multiple_sessions', '0') === '1';
        if ($multiple && $user['session_token']) {
            $_SESSION['session_token'] = (string) $user['session_token'];
        } else {
            self::rotateSessionToken($database, (int) $user['id'], true);
        }
        LoginThrottle::clear($database, (string) $user['email']);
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

    /** Minutos sin actividad tras los que hay que volver a iniciar sesión. */
    public const IDLE_MINUTES = 120;

    /**
     * @param bool $touch false para peticiones automáticas (la campana), que no deben
     *                    mantener viva una sesión que nadie está usando.
     */
    public static function requireAuthenticated(bool $touch = true): array
    {
        $user = self::user();
        if ($user === null) {
            header('Location: ' . url('login.php'), true, 302);
            exit;
        }

        $last = (int) ($_SESSION['last_activity'] ?? time());
        if (time() - $last > self::IDLE_MINUTES * 60) {
            $_SESSION = [];
            session_regenerate_id(true);
            Session::flash('notice', 'Tu sesión se cerró tras ' . (self::IDLE_MINUTES / 60) . ' horas sin actividad. Vuelve a entrar.');
            header('Location: ' . url('login.php'), true, 302);
            exit;
        }
        if ($touch || !isset($_SESSION['last_activity'])) {
            $_SESSION['last_activity'] = time();
        }

        // En cada petición se comprueba que la cuenta sigue activa y se refrescan nombre y roles,
        // así un usuario desactivado o borrado queda fuera al momento y los cambios de rol se aplican ya.
        $database = \TallerApp\Database\Connection::get(databaseConfig());
        $statement = $database->prepare('SELECT name, surname, email, session_token FROM users WHERE id = ? AND is_active = 1');
        $statement->execute([$user['id']]);
        $fresh = $statement->fetch();
        if (!$fresh) {
            self::kickOut('Tu cuenta ya no está activa. Contacta con el administrador.');
        }
        // El testigo de esta sesión debe coincidir con el de la cuenta: si no, se abrió otra sesión,
        // se cambió la contraseña o se cerraron todas las sesiones desde otro dispositivo.
        $mine = (string) ($_SESSION['session_token'] ?? '');
        if (!$fresh['session_token'] || $mine === '' || !hash_equals((string) $fresh['session_token'], $mine)) {
            self::kickOut('Tu sesión se ha cerrado porque se entró con tu cuenta desde otro dispositivo o se cambió la contraseña. Vuelve a entrar.');
        }
        unset($fresh['session_token']);
        $user = array_merge($user, $fresh, ['roles' => self::rolesFor($database, (int) $user['id'])]);
        $_SESSION['user'] = $user;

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
            setcookie(session_name(), '', ['expires' => time() - 42000, 'path' => $parameters['path'], 'domain' => $parameters['domain'], 'secure' => (bool) $parameters['secure'], 'httponly' => true, 'samesite' => 'Lax']);
        }
        session_destroy();
    }

    /**
     * Crea un testigo nuevo para la cuenta: todas sus sesiones abiertas se cierran en su siguiente clic.
     * Con $keepCurrent la sesión de este navegador recibe el testigo nuevo y sigue abierta.
     */
    public static function rotateSessionToken(PDO $database, int $userId, bool $keepCurrent): void
    {
        // El testigo solo se guarda en el servidor (base de datos y sesión), nunca viaja al navegador.
        $token = bin2hex(random_bytes(32));
        $database->prepare('UPDATE users SET session_token = ? WHERE id = ?')->execute([$token, $userId]);
        if ($keepCurrent) {
            Session::start();
            $_SESSION['session_token'] = $token;
        }
    }

    private static function kickOut(string $message): never
    {
        $_SESSION = [];
        session_regenerate_id(true);
        Session::flash('notice', $message);
        header('Location: ' . url('login.php'), true, 302);
        exit;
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
