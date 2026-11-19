<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Files\FileService;
use TallerApp\Http\Page;

/**
 * Entrega un archivo adjunto solo a usuarios con sesión.
 * ?thumb=1 sirve la miniatura (si existe) · ?download=1 fuerza la descarga.
 */
[$db, $user] = Page::boot(null, false);

$file = FileService::find($db, Page::idParam());
if (!$file) {
    http_response_code(404);
    exit('Archivo no encontrado.');
}

$useThumb = !empty($_GET['thumb']) && $file['thumb_key'];
$path = FileService::path($useThumb ? $file['thumb_key'] : $file['storage_key']);
if (!$path) {
    http_response_code(404);
    exit('El archivo no está en el disco.');
}

$mime = $useThumb ? 'image/jpeg' : $file['mime_type'];
$inline = empty($_GET['download']) && (str_starts_with($mime, 'image/') || $mime === 'application/pdf');
$filename = str_replace(['"', "\r", "\n"], '', $file['original_name']);

// Nunca se interpreta como página ni se ejecuta código del archivo.
header_remove('Content-Security-Policy');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; object-src 'self'; frame-ancestors 'self'");
header('X-Frame-Options: SAMEORIGIN');
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename=\"{$filename}\"; filename*=UTF-8''" . rawurlencode($file['original_name']));
header('Cache-Control: private, max-age=86400');
readfile($path);
