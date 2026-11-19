<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Activity\ActivityLogger;
use TallerApp\Backup\BackupService;
use TallerApp\Files\FileService;
use TallerApp\Http\Page;
use TallerApp\View\{Form, Layout};

[$db, $user] = Page::boot('administrator');

if (Page::isPost()) {
    $type = ($_POST['type'] ?? '') === 'zip' ? 'zip' : 'sql';
    @set_time_limit(600);
    $name = 'copia-taller-' . date('Y-m-d-Hi');
    ActivityLogger::log($db, $user['id'], 'backup_downloaded', 'backup', $type === 'zip' ? 1 : 0);
    if (function_exists('session_write_close')) {
        session_write_close(); // la descarga puede tardar: no bloquea otras pestañas
    }
    if ($type === 'sql') {
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '.sql"');
        header('Cache-Control: no-store');
        BackupService::writeSql($db, fopen('php://output', 'wb'));
        exit;
    }
    $zip = BackupService::createZip($db);
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $name . '.zip"');
    header('Content-Length: ' . filesize($zip));
    header('Cache-Control: no-store');
    readfile($zip);
    @unlink($zip);
    exit;
}

$dbBytes = (int) $db->query('SELECT COALESCE(SUM(data_length + index_length), 0) FROM information_schema.TABLES WHERE table_schema = DATABASE()')->fetchColumn();
$files = $db->query('SELECT COUNT(*) AS n, COALESCE(SUM(size_bytes), 0) AS bytes FROM files')->fetch();
$history = $db->query(
    "SELECT a.created_at, a.entity_id, TRIM(CONCAT(u.name, ' ', COALESCE(u.surname, ''))) AS person
     FROM activity_log a LEFT JOIN users u ON u.id = a.user_id WHERE a.action = 'backup_downloaded' ORDER BY a.created_at DESC LIMIT 10"
)->fetchAll();
$daysSince = $history ? (int) floor((time() - strtotime($history[0]['created_at'])) / 86400) : null;

Layout::start('Copias de seguridad', $user, 'admin-backup.php');
Layout::heading('Copias de seguridad', '', 'Descarga todos los datos del taller para guardarlos en un lugar seguro.');
if ($daysSince === null): ?>
    <div class="alert alert-warn">Todavía no has descargado ninguna copia de seguridad. Haz una ahora y guárdala fuera de este ordenador (un pendrive o la nube).</div>
<?php elseif ($daysSince >= 7): ?>
    <div class="alert alert-warn">La última copia es de hace <?= $daysSince ?> días. Te recomendamos hacer una cada semana.</div>
<?php endif; ?>

<div class="backup-options">
    <form method="post" class="panel backup-option">
        <?= Form::csrf() ?><input type="hidden" name="type" value="zip">
        <span class="admin-section-icon"><?= Layout::iconSvg('database') ?></span>
        <h2>Copia completa <span class="badge ok">Recomendada</span></h2>
        <p class="muted">Base de datos + <?= (int) $files['n'] ?> foto<?= (int) $files['n'] === 1 ? '' : 's' ?> y documento<?= (int) $files['n'] === 1 ? '' : 's' ?>, con instrucciones para restaurarla. Archivo .zip.</p>
        <p class="small">Tamaño aproximado: <strong><?= e(FileService::humanSize((int) ($dbBytes / 3) + (int) $files['bytes'])) ?></strong></p>
        <button class="btn btn-primary">Descargar copia completa</button>
    </form>
    <form method="post" class="panel backup-option">
        <?= Form::csrf() ?><input type="hidden" name="type" value="sql">
        <span class="admin-section-icon"><?= Layout::iconSvg('history') ?></span>
        <h2>Solo la base de datos</h2>
        <p class="muted">Clientes, vehículos, órdenes, facturas, almacén, usuarios y ajustes. Sin fotos ni documentos. Archivo .sql.</p>
        <p class="small">Tamaño aproximado: <strong><?= e(FileService::humanSize(max(1024, (int) ($dbBytes / 3)))) ?></strong></p>
        <button class="btn btn-secondary">Descargar base de datos</button>
    </form>
</div>

<div class="columns">
<section class="panel">
    <h2>Últimas copias descargadas</h2>
    <?php if (!$history): ?>
        <p class="empty">Ninguna todavía.</p>
    <?php else: ?>
    <ul class="device-list">
        <?php foreach ($history as $h): ?>
            <li><span class="device-icon" aria-hidden="true"><?= (int) $h['entity_id'] === 1 ? '🗂️' : '🗄️' ?></span>
                <span><strong><?= e(dateTimeEs($h['created_at'])) ?></strong><small class="muted"><?= (int) $h['entity_id'] === 1 ? 'Completa' : 'Base de datos' ?> · <?= e($h['person'] ?: '—') ?></small></span></li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</section>
<section class="panel">
    <h2>Buenas costumbres</h2>
    <ul class="tips">
        <li>Haz una copia completa <strong>cada semana</strong> y antes de cambios importantes.</li>
        <li>Guárdala <strong>fuera de este ordenador</strong>: un pendrive, un disco externo o tu nube (Google Drive, OneDrive…).</li>
        <li>La copia contiene los datos de tus clientes: <strong>no la compartas</strong> y guárdala en un sitio con contraseña.</li>
        <li>Las sesiones abiertas y los intentos de acceso no se copian: al restaurar, todos vuelven a iniciar sesión.</li>
    </ul>
</section>
</div>

<details class="panel restore">
    <summary><h2>Cómo restaurar una copia</h2></summary>
    <pre><?= e(BackupService::restoreInstructions()) ?></pre>
</details>
<?php Layout::end();
