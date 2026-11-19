<?php

declare(strict_types=1);

namespace TallerApp\Backup;

use PDO;
use TallerApp\Files\FileService;

/**
 * Copias de seguridad sin programas externos:
 * - Base de datos: un archivo .sql que se puede restaurar con MySQL (estructura + datos).
 * - Completa: un .zip con ese .sql, todas las fotos y documentos, y las instrucciones para restaurar.
 *
 * Las tablas temporales de seguridad (sesiones abiertas, intentos de acceso y enlaces de
 * recuperación de contraseña) se copian vacías: no sirven para restaurar y es mejor no sacarlas.
 */
final class BackupService
{
    private const STRUCTURE_ONLY = ['user_sessions', 'login_attempts', 'password_resets'];
    private const ROWS_PER_INSERT = 200;

    /** Escribe el volcado SQL completo en $out (un recurso abierto: archivo o salida). */
    public static function writeSql(PDO $db, $out): void
    {
        $database = (string) $db->query('SELECT DATABASE()')->fetchColumn();
        fwrite($out, "-- Copia de seguridad de Taller App\n-- Base de datos: {$database}\n-- Fecha: " . date('d/m/Y H:i:s') . "\n"
            . "-- Para restaurarla, lee RESTAURAR.txt (en la copia completa) o la página «Copias de seguridad».\n\n"
            . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET UNIQUE_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\nSET time_zone = '+00:00';\n\n");

        // Los DATETIME se leen y escriben tal cual; el huso solo afecta a TIMESTAMP (no se usa).
        $tables = $db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            $quoted = '`' . str_replace('`', '``', (string) $table) . '`';
            $create = $db->query("SHOW CREATE TABLE {$quoted}")->fetch(PDO::FETCH_NUM)[1];
            fwrite($out, "-- ----------------------------------------\n-- {$table}\n-- ----------------------------------------\n"
                . "DROP TABLE IF EXISTS {$quoted};\n{$create};\n\n");
            if (in_array($table, self::STRUCTURE_ONLY, true)) {
                continue;
            }
            $rows = $db->query("SELECT * FROM {$quoted}", PDO::FETCH_NUM);
            $columns = null;
            $batch = [];
            foreach ($rows as $row) {
                if ($columns === null) {
                    $columns = [];
                    for ($i = 0; $i < $rows->columnCount(); $i++) {
                        $columns[] = '`' . str_replace('`', '``', $rows->getColumnMeta($i)['name']) . '`';
                    }
                }
                $batch[] = '(' . implode(',', array_map(static fn ($v) => $v === null ? 'NULL' : $db->quote((string) $v), $row)) . ')';
                if (count($batch) >= self::ROWS_PER_INSERT) {
                    fwrite($out, "INSERT INTO {$quoted} (" . implode(',', $columns) . ") VALUES\n" . implode(",\n", $batch) . ";\n");
                    $batch = [];
                }
            }
            if ($batch) {
                fwrite($out, "INSERT INTO {$quoted} (" . implode(',', $columns) . ") VALUES\n" . implode(",\n", $batch) . ";\n");
            }
            fwrite($out, "\n");
        }
        fwrite($out, "SET FOREIGN_KEY_CHECKS = 1;\nSET UNIQUE_CHECKS = 1;\n");
    }

    /** Crea un .zip temporal con la base de datos y los archivos subidos. Devuelve su ruta (hay que borrarla después). */
    public static function createZip(PDO $db): string
    {
        $base = tempnam(sys_get_temp_dir(), 'taller');
        @unlink($base);
        $zipPath = $base . '.zip';
        $sqlPath = $base . '.sql';

        $sql = fopen($sqlPath, 'wb');
        self::writeSql($db, $sql);
        fclose($sql);

        try {
            $zip = new \PharData($zipPath, 0, null, \Phar::ZIP);
            $zip->addFile($sqlPath, 'base-de-datos.sql');
            $zip->addFromString('RESTAURAR.txt', self::restoreInstructions());
            $dir = FileService::storageDir();
            if (is_dir($dir)) {
                $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
                foreach ($files as $file) {
                    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
                    // Solo los archivos de la aplicación (AAAA/MM/nombre-aleatorio.ext), nada de .htaccess u otros.
                    if ($file->isFile() && preg_match('#^\d{4}/\d{2}/[a-f0-9]{32}\.[a-z0-9]{2,5}$#', $relative)) {
                        $zip->addFile($file->getPathname(), 'archivos/' . $relative);
                    }
                }
            }
            unset($zip);
        } finally {
            @unlink($sqlPath);
        }

        return $zipPath;
    }

    public static function restoreInstructions(): string
    {
        return <<<TXT
        CÓMO RESTAURAR ESTA COPIA DE SEGURIDAD
        ======================================

        ¡Ojo! Restaurar sustituye TODOS los datos actuales por los de la copia.

        1. Base de datos (base-de-datos.sql)
           Abre PowerShell y ejecuta (te pedirá la contraseña del usuario de MySQL):

           & "C:\\Program Files\\MySQL\\MySQL Server 8.4\\bin\\mysql.exe" -u taller_app -p --port=3307 taller_app -e "source C:/ruta/a/base-de-datos.sql"

           Cambia C:/ruta/a/ por la carpeta donde hayas descomprimido la copia (con barras /).

        2. Fotos y documentos (carpeta «archivos»)
           Copia el contenido de la carpeta «archivos» dentro de:
           C:\\xampp\\htdocs\\taller-app\\storage\\uploads\\

        3. Entra en la aplicación. Todas las sesiones estarán cerradas: inicia sesión de nuevo.

        TXT;
    }

    private function __construct()
    {
    }
}
