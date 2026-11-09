<?php
/**
 * Cambia la contraseña de un usuario de Taller App desde la terminal.
 *
 * Uso:
 *   C:\xampp\php\php.exe C:\xampp\htdocs\taller-app\bin\reset-password.php correo@ejemplo.com
 *
 * Solo funciona desde la línea de comandos (nunca desde el navegador).
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

use TallerApp\Database\Connection;

function ask(string $label): string
{
    echo $label;
    $line = fgets(STDIN);
    return $line === false ? '' : rtrim($line, "\r\n");
}

function isStrongPassword(string $password): bool
{
    return strlen($password) >= 12
        && preg_match('/[a-z]/', $password)
        && preg_match('/[A-Z]/', $password)
        && preg_match('/[0-9]/', $password)
        && preg_match('/[^a-zA-Z0-9]/', $password);
}

$email = mb_strtolower(trim($argv[1] ?? ''));
if ($email === '') {
    $email = mb_strtolower(trim(ask('Correo del usuario: ')));
}

try {
    $db = Connection::get(databaseConfig());
} catch (Throwable $e) {
    fwrite(STDERR, "No se pudo conectar a la base de datos. ¿Está encendido el servicio MySQL84Taller?\n");
    exit(1);
}

$stmt = $db->prepare('SELECT id, name FROM users WHERE email = :email LIMIT 1');
$stmt->execute(['email' => $email]);
$user = $stmt->fetch();
if (!is_array($user)) {
    fwrite(STDERR, "No existe ningún usuario con el correo {$email}.\n");
    exit(1);
}

echo "Usuario: {$user['name']} <{$email}>\n";
echo "La contraseña debe tener al menos 12 caracteres, con mayúscula, minúscula, número y símbolo.\n";

for ($try = 1; $try <= 3; $try++) {
    $password = ask('Nueva contraseña: ');
    if (!isStrongPassword($password)) {
        echo "No cumple los requisitos. Inténtalo de nuevo.\n";
        continue;
    }
    if (ask('Repite la contraseña: ') !== $password) {
        echo "No coinciden. Inténtalo de nuevo.\n";
        continue;
    }

    $db->prepare('UPDATE users SET password_hash = :hash, is_active = 1 WHERE id = :id')
        ->execute(['hash' => password_hash($password, PASSWORD_DEFAULT), 'id' => $user['id']]);
    echo "Contraseña cambiada. Ya puedes entrar en http://localhost/taller-app/public/\n";
    exit(0);
}

fwrite(STDERR, "No se cambió la contraseña.\n");
exit(1);
