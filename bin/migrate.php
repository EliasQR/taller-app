<?php
/**
 * Aplica las migraciones pendientes de database/migrations en orden.
 *
 * Uso:
 *   C:\xampp\php\php.exe C:\xampp\htdocs\taller-app\bin\migrate.php
 *
 * Guarda en la tabla schema_migrations cuáles se aplicaron, así que se puede ejecutar
 * tantas veces como se quiera: solo aplica las nuevas.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

$db = TallerApp\Database\Connection::get(databaseConfig());

$db->exec(
    'CREATE TABLE IF NOT EXISTS schema_migrations (
        migration VARCHAR(255) NOT NULL PRIMARY KEY,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

$applied = $db->query('SELECT migration FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);

// Bases de datos creadas antes de existir este script: el esquema inicial ya está aplicado.
if (!$applied && $db->query("SHOW TABLES LIKE 'users'")->fetchColumn()) {
    $db->exec("INSERT INTO schema_migrations (migration) VALUES ('001_initial_schema.sql')");
    $applied[] = '001_initial_schema.sql';
}

$files = glob(dirname(__DIR__) . '/database/migrations/*.sql') ?: [];
sort($files);
$count = 0;

foreach ($files as $file) {
    $name = basename($file);
    if (in_array($name, $applied, true)) {
        continue;
    }
    echo "Aplicando {$name}... ";
    try {
        $db->exec(file_get_contents($file));
        $db->prepare('INSERT INTO schema_migrations (migration) VALUES (?)')->execute([$name]);
        echo "OK\n";
        $count++;
    } catch (Throwable $e) {
        echo "ERROR\n  " . $e->getMessage() . "\n";
        exit(1);
    }
}

echo $count ? "{$count} migración(es) aplicada(s).\n" : "La base de datos ya está al día.\n";
