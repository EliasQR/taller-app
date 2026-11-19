<?php

declare(strict_types=1);

namespace TallerApp\View;

use PDO;
use TallerApp\Auth\Session;
use TallerApp\Files\FileService;

/**
 * Panel «Fotos y documentos» reutilizable para cualquier ficha.
 * Funciona sin JavaScript (formulario normal); con JavaScript añade cámara, arrastrar y soltar,
 * reducción de fotos en el navegador y barra de progreso (public/assets/app.js).
 */
final class FilesPanel
{
    private const ICON_CAMERA = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8h3l2-3h6l2 3h3a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1z"/><circle cx="12" cy="13.5" r="3.5"/></svg>';
    private const ICON_UPLOAD = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V4M7 9l5-5 5 5M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/></svg>';
    private const ICON_DOC = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3h7l5 5v12a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1zM14 3v5h5M9 13h6M9 17h6"/></svg>';

    public static function render(PDO $db, string $type, int $id, array $user, string $hint = ''): string
    {
        $files = FileService::forEntity($db, $type, $id);
        $photos = array_values(array_filter($files, static fn ($f) => $f['kind'] === 'photo'));
        $docs = array_values(array_filter($files, static fn ($f) => $f['kind'] === 'document'));
        $isAdmin = in_array('administrator', $user['roles'], true);
        $csrf = e(Session::csrfToken());
        $action = e(url('private/files.php'));
        $canDelete = static fn (array $f) => $isAdmin || (int) $f['uploaded_by_user_id'] === (int) $user['id'];
        $deleteForm = static fn (array $f) => '<form method="post" action="' . $action . '" class="inline js-file-delete">'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="action" value="delete">'
            . '<input type="hidden" name="file_id" value="' . (int) $f['id'] . '">'
            . '<button class="btn btn-ghost btn-sm" aria-label="Eliminar ' . e($f['original_name']) . '">Eliminar</button></form>';

        $html = '<section class="panel files-panel" id="archivos" data-upload-url="' . $action . '" data-entity-type="' . e($type)
            . '" data-entity-id="' . $id . '" data-csrf="' . $csrf . '" data-max-bytes="' . FileService::MAX_BYTES . '">'
            . '<div class="panel-head"><div><h2>Fotos y documentos</h2>' . ($hint ? '<p class="muted small" style="margin:2px 0 0">' . e($hint) . '</p>' : '') . '</div>'
            . '<div class="actions">'
            . '<button type="button" class="btn btn-primary js-camera">' . self::ICON_CAMERA . 'Hacer foto</button>'
            . '<label class="btn btn-secondary js-pick">' . self::ICON_UPLOAD . 'Subir archivos'
            . '<input type="file" class="js-file" multiple accept="image/jpeg,image/png,image/webp,image/heic,.pdf,.docx,.xlsx,.txt" hidden></label>'
            . '<input type="file" class="js-capture" accept="image/*" capture="environment" hidden>'
            . '</div></div>'
            // Formulario sin JavaScript
            . '<noscript><form method="post" action="' . $action . '" enctype="multipart/form-data" class="toolbar">'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="action" value="upload">'
            . '<input type="hidden" name="entity_type" value="' . e($type) . '"><input type="hidden" name="entity_id" value="' . $id . '">'
            . '<input type="file" name="files[]" multiple><button class="btn btn-secondary">Subir</button></form></noscript>'
            . '<div class="dropzone js-drop">Arrastra aquí fotos o documentos · JPG, PNG, PDF, Word, Excel · máx. ' . FileService::humanSize(FileService::MAX_BYTES) . '</div>'
            . '<div class="upload-status js-status" role="status" hidden></div>';

        if (!$files) {
            $html .= '<p class="empty">Todavía no hay fotos ni documentos.</p>';
        }

        if ($photos) {
            $html .= '<div class="photo-grid">';
            foreach ($photos as $f) {
                $view = e(url('private/file.php', ['id' => $f['id']]));
                $thumb = e(url('private/file.php', ['id' => $f['id'], 'thumb' => 1]));
                $label = $f['caption'] ?: $f['original_name'];
                $html .= '<figure class="photo">'
                    . '<a href="' . $view . '" target="_blank" rel="noopener" class="js-lightbox" data-full="' . $view . '" data-caption="' . e($label) . '">'
                    . '<img src="' . $thumb . '" alt="' . e($label) . '" loading="lazy"></a>'
                    . '<figcaption><span class="photo-caption">' . e($f['caption'] ?? '') . '</span>'
                    . '<span class="muted small">' . dateTimeEs($f['uploaded_at']) . ' · ' . e($f['uploaded_by']) . '</span></figcaption>'
                    . ($canDelete($f) ? '<div class="photo-actions">' . $deleteForm($f) . '</div>' : '')
                    . '</figure>';
            }
            $html .= '</div>';
        }

        if ($docs) {
            $html .= '<ul class="doc-list">';
            foreach ($docs as $f) {
                $html .= '<li><span class="doc-icon">' . self::ICON_DOC . '</span>'
                    . '<a href="' . e(url('private/file.php', ['id' => $f['id']])) . '" target="_blank" rel="noopener"><strong>' . e($f['original_name']) . '</strong></a>'
                    . '<span class="muted small">' . FileService::humanSize((int) $f['size_bytes']) . ' · ' . dateTimeEs($f['uploaded_at']) . ' · ' . e($f['uploaded_by']) . '</span>'
                    . '<span class="doc-actions"><a class="btn btn-ghost btn-sm" href="' . e(url('private/file.php', ['id' => $f['id'], 'download' => 1])) . '">Descargar</a>'
                    . ($canDelete($f) ? $deleteForm($f) : '') . '</span></li>';
            }
            $html .= '</ul>';
        }

        // Cámara dentro de la página (se abre con «Hacer foto»)
        $html .= '<dialog class="camera-dialog js-camera-dialog" aria-label="Cámara">'
            . '<div class="camera-stage"><video class="js-video" playsinline autoplay muted></video><img class="js-shot" alt="Foto tomada" hidden></div>'
            . '<p class="camera-error js-camera-error" hidden></p>'
            . '<label class="camera-caption"><span>Descripción (opcional)</span><input type="text" class="js-caption" maxlength="255" placeholder="Golpe en la puerta trasera, estado del disco…"></label>'
            . '<div class="camera-actions">'
            . '<button type="button" class="btn btn-ghost js-close">Cerrar</button>'
            . '<button type="button" class="btn btn-secondary js-switch">Cambiar cámara</button>'
            . '<button type="button" class="btn btn-secondary js-retake" hidden>Repetir</button>'
            . '<button type="button" class="btn btn-primary js-shoot">' . self::ICON_CAMERA . 'Disparar</button>'
            . '<button type="button" class="btn btn-primary js-use" hidden>Guardar foto</button>'
            . '</div></dialog>';

        return $html . '</section>';
    }

    private function __construct()
    {
    }
}
