<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Auth\Session;
use TallerApp\Files\FileService;
use TallerApp\Http\Page;
use TallerApp\Support\ValidationException;

/**
 * Subida, borrado y descripción de fotos y documentos.
 * Responde JSON a las peticiones de la página (fetch) y redirige a la ficha en el resto.
 */
[$db, $user] = Page::boot();

$wantsJson = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
$respond = static function (bool $ok, string $message, ?string $back = null) use ($wantsJson): never {
    if ($wantsJson) {
        http_response_code($ok ? 200 : 422);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }
    Page::flash($ok ? 'notice' : 'error', $message);
    header('Location: ' . ($back ?? url('private/index.php')), true, 303);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}
// Un archivo más grande que post_max_size deja $_POST vacío: se explica en lugar de «sesión caducada».
if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $respond(false, 'El archivo es demasiado grande para subirlo.');
}
if (!Session::verifyCsrf(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null)) {
    $respond(false, 'La sesión ha caducado. Recarga la página e inténtalo de nuevo.');
}

$action = (string) ($_POST['action'] ?? '');

try {
    if ($action === 'upload') {
        $type = (string) ($_POST['entity_type'] ?? '');
        $entityId = (int) ($_POST['entity_id'] ?? 0);
        $back = isset(FileService::ENTITIES[$type]) ? url(FileService::ENTITIES[$type][2], ['id' => $entityId]) . '#archivos' : null;
        $files = normalizeFiles($_FILES['files'] ?? null);
        $thumbs = normalizeFiles($_FILES['thumbs'] ?? null);
        if (!$files) {
            throw ValidationException::single('Elige al menos un archivo.');
        }
        $caption = is_string($_POST['caption'] ?? null) ? mb_substr(trim($_POST['caption']), 0, 255) : '';
        $saved = 0;
        foreach ($files as $i => $file) {
            FileService::store($db, $type, $entityId, $file, $thumbs[$i] ?? null, $caption !== '' ? $caption : null, $user['id']);
            $saved++;
        }
        $respond(true, $saved === 1 ? 'Archivo subido.' : "{$saved} archivos subidos.", $back);
    }

    $file = FileService::find($db, (int) ($_POST['file_id'] ?? 0));
    if (!$file) {
        $respond(false, 'El archivo ya no existe.');
    }
    $back = url(FileService::ENTITIES[$file['entity_type']][2] ?? 'private/index.php', ['id' => $file['entity_id']]) . '#archivos';

    if ($action === 'delete') {
        FileService::delete($db, $file, $user);
        $respond(true, 'Archivo eliminado.', $back);
    }
    if ($action === 'caption') {
        $caption = is_string($_POST['caption'] ?? null) ? mb_substr(trim($_POST['caption']), 0, 255) : '';
        FileService::updateCaption($db, $file, $caption !== '' ? $caption : null, $user);
        $respond(true, 'Descripción guardada.', $back);
    }
    $respond(false, 'Acción no válida.', $back);
} catch (ValidationException $e) {
    $respond(false, $e->getMessage(), $back ?? null);
}

/** Convierte el formato de $_FILES con varios archivos en una lista de archivos. */
function normalizeFiles(mixed $input): array
{
    if (!is_array($input) || !isset($input['name'])) {
        return [];
    }
    if (!is_array($input['name'])) {
        return [$input];
    }
    $out = [];
    foreach (array_keys($input['name']) as $i) {
        if (is_array($input['name'][$i])) {
            continue; // estructuras anidadas: formulario manipulado
        }
        $out[$i] = [
            'name' => $input['name'][$i], 'type' => $input['type'][$i] ?? '', 'tmp_name' => $input['tmp_name'][$i] ?? '',
            'error' => $input['error'][$i] ?? UPLOAD_ERR_NO_FILE, 'size' => $input['size'][$i] ?? 0,
        ];
    }

    return $out;
}
