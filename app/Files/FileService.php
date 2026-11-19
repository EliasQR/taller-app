<?php

declare(strict_types=1);

namespace TallerApp\Files;

use PDO;
use TallerApp\Activity\ActivityLogger;
use TallerApp\Support\ValidationException;

/**
 * Fotos y documentos adjuntos.
 *
 * Seguridad:
 * - Solo se aceptan tipos de la lista blanca, comprobados por su CONTENIDO (no por el nombre).
 * - Se guardan fuera de la web, con nombre aleatorio, en storage/uploads/AAAA/MM/.
 * - Solo se sirven con sesión iniciada (public/private/file.php) y con cabeceras que impiden ejecutarlos.
 */
final class FileService
{
    public const MAX_BYTES = 15 * 1024 * 1024;

    /** Dónde se pueden adjuntar archivos: tipo => [tabla, nombre, página de la ficha] */
    public const ENTITIES = [
        'work_order' => ['work_orders', 'Orden de trabajo', 'private/work-order.php'],
        'part' => ['parts', 'Pieza', 'private/part.php'],
        'vehicle' => ['vehicles', 'Vehículo', 'private/vehicle.php'],
        'purchase_order' => ['purchase_orders', 'Pedido a proveedor', 'private/purchase-order.php'],
    ];

    /** Tipos permitidos (MIME real del contenido => extensión con la que se guarda) */
    private const ALLOWED = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'text/plain' => 'txt',
    ];

    public static function storageDir(): string
    {
        return dirname(__DIR__, 2) . '/storage/uploads';
    }

    public static function entityExists(PDO $db, string $type, int $id): bool
    {
        if (!isset(self::ENTITIES[$type]) || $id < 1) {
            return false;
        }
        $statement = $db->prepare('SELECT 1 FROM ' . self::ENTITIES[$type][0] . ' WHERE id = ?');
        $statement->execute([$id]);

        return (bool) $statement->fetchColumn();
    }

    public static function forEntity(PDO $db, string $type, int $id): array
    {
        $statement = $db->prepare(
            'SELECT f.*, u.name AS uploaded_by FROM files f JOIN users u ON u.id = f.uploaded_by_user_id
             WHERE f.entity_type = ? AND f.entity_id = ? ORDER BY f.kind DESC, f.uploaded_at DESC, f.id DESC'
        );
        $statement->execute([$type, $id]);

        return $statement->fetchAll();
    }

    public static function find(PDO $db, int $id): ?array
    {
        $statement = $db->prepare('SELECT * FROM files WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();

        return $row ?: null;
    }

    /**
     * Guarda un archivo subido (entrada de $_FILES). $thumb es la miniatura que genera el navegador para las fotos.
     */
    public static function store(PDO $db, string $type, int $entityId, array $upload, ?array $thumb, ?string $caption, int $userId): int
    {
        if (!self::entityExists($db, $type, $entityId)) {
            throw ValidationException::single('No se encontró dónde adjuntar el archivo.');
        }
        $name = self::cleanName((string) ($upload['name'] ?? 'archivo'));
        [$mime, $ext, $size, $dims] = self::validate($upload, $name);
        $kind = str_starts_with($mime, 'image/') ? 'photo' : 'document';

        $key = self::move($upload['tmp_name'], $ext);
        $thumbKey = null;
        if ($kind === 'photo' && $thumb && ($thumb['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            try {
                [$thumbMime, $thumbExt] = self::validate($thumb, 'miniatura.jpg');
                if (str_starts_with($thumbMime, 'image/')) {
                    $thumbKey = self::move($thumb['tmp_name'], $thumbExt);
                }
            } catch (ValidationException) {
                // Sin miniatura válida se usa la foto original.
            }
        }

        $db->prepare(
            'INSERT INTO files (entity_type, entity_id, kind, original_name, mime_type, size_bytes, storage_key, thumb_key, width, height, caption, uploaded_by_user_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$type, $entityId, $kind, $name, $mime, $size, $key, $thumbKey, $dims[0] ?? null, $dims[1] ?? null, $caption, $userId]);
        $id = (int) $db->lastInsertId();
        ActivityLogger::log($db, $userId, 'file_uploaded', $type, $entityId);

        return $id;
    }

    /** Solo quien lo subió o un administrador puede borrarlo. */
    public static function delete(PDO $db, array $file, array $user): void
    {
        $isAdmin = in_array('administrator', $user['roles'], true);
        if (!$isAdmin && (int) $file['uploaded_by_user_id'] !== (int) $user['id']) {
            throw ValidationException::single('Solo quien subió el archivo o un administrador puede eliminarlo.');
        }
        $db->prepare('DELETE FROM files WHERE id = ?')->execute([$file['id']]);
        self::unlink($file['storage_key']);
        if ($file['thumb_key']) {
            self::unlink($file['thumb_key']);
        }
        ActivityLogger::log($db, (int) $user['id'], 'file_deleted', $file['entity_type'], (int) $file['entity_id']);
    }

    /** Borra todos los archivos de un registro (al eliminar una pieza o un vehículo). */
    public static function deleteForEntity(PDO $db, string $type, int $id): void
    {
        foreach (self::forEntity($db, $type, $id) as $file) {
            self::unlink($file['storage_key']);
            if ($file['thumb_key']) {
                self::unlink($file['thumb_key']);
            }
        }
        $db->prepare('DELETE FROM files WHERE entity_type = ? AND entity_id = ?')->execute([$type, $id]);
    }

    public static function updateCaption(PDO $db, array $file, ?string $caption, array $user): void
    {
        if (!in_array('administrator', $user['roles'], true) && (int) $file['uploaded_by_user_id'] !== (int) $user['id']) {
            throw ValidationException::single('Solo quien subió el archivo o un administrador puede cambiar su descripción.');
        }
        $db->prepare('UPDATE files SET caption = ? WHERE id = ?')->execute([$caption, $file['id']]);
    }

    /** Ruta en disco de una clave guardada (nunca sale de storage/uploads). */
    public static function path(string $key): ?string
    {
        if (!preg_match('#^\d{4}/\d{2}/[a-f0-9]{32}\.[a-z0-9]{2,5}$#', $key)) {
            return null;
        }
        $path = self::storageDir() . '/' . $key;

        return is_file($path) ? $path : null;
    }

    public static function humanSize(int $bytes): string
    {
        return $bytes >= 1048576 ? number_format($bytes / 1048576, 1, ',', '.') . ' MB' : max(1, (int) round($bytes / 1024)) . ' KB';
    }

    /** @return array{0:string,1:string,2:int,3:array} MIME, extensión, tamaño y [ancho, alto] */
    private static function validate(array $upload, string $name): array
    {
        $error = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw ValidationException::single("«{$name}» es demasiado grande (máximo " . self::humanSize(self::MAX_BYTES) . ').');
        }
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($upload['tmp_name'] ?? ''))) {
            throw ValidationException::single("No se pudo subir «{$name}». Inténtalo de nuevo.");
        }
        $size = (int) filesize($upload['tmp_name']);
        if ($size < 1 || $size > self::MAX_BYTES) {
            throw ValidationException::single("«{$name}» está vacío o supera " . self::humanSize(self::MAX_BYTES) . '.');
        }

        // El tipo se decide por el contenido real del archivo, no por su nombre.
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
        $nameExt = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (in_array($mime, ['application/zip', 'application/octet-stream'], true) && in_array($nameExt, ['docx', 'xlsx'], true)) {
            $mime = $nameExt === 'docx' ? 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        }
        if (!isset(self::ALLOWED[$mime])) {
            throw ValidationException::single("«{$name}» no es un tipo permitido. Se admiten fotos (JPG, PNG, WebP), PDF, Word, Excel y texto.");
        }

        $dims = [];
        if (str_starts_with($mime, 'image/')) {
            $info = @getimagesize($upload['tmp_name']);
            if (!$info || $info[0] < 1 || $info[0] > 20000 || $info[1] < 1 || $info[1] > 20000) {
                throw ValidationException::single("«{$name}» no es una imagen válida.");
            }
            $dims = [min(65535, $info[0]), min(65535, $info[1])];
        }

        return [$mime, self::ALLOWED[$mime], $size, $dims];
    }

    private static function move(string $tmp, string $ext): string
    {
        $folder = date('Y/m');
        $dir = self::storageDir() . '/' . $folder;
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('No se pudo crear la carpeta de subidas.');
        }
        $key = $folder . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
        if (!move_uploaded_file($tmp, self::storageDir() . '/' . $key)) {
            throw new \RuntimeException('No se pudo guardar el archivo subido.');
        }

        return $key;
    }

    private static function unlink(string $key): void
    {
        $path = self::path($key);
        if ($path) {
            @unlink($path);
        }
    }

    /** Nombre original sin rutas ni caracteres de control (solo se muestra, nunca se usa para guardar). */
    private static function cleanName(string $name): string
    {
        // Algunos programas de Windows envían el nombre en Windows-1252: se pasa a UTF-8 para no perder los acentos.
        if (!mb_check_encoding($name, 'UTF-8')) {
            $name = mb_convert_encoding($name, 'UTF-8', 'Windows-1252');
        }
        $parts = preg_split('#[/\\\\]#', $name) ?: [$name];
        $name = (string) end($parts);
        $name = (string) preg_replace('/[\x00-\x1F\x7F]+/', '', $name);
        $name = trim($name) ?: 'archivo';

        return mb_substr($name, 0, 200);
    }

    private function __construct()
    {
    }
}
