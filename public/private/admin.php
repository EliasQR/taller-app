<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Activity\ActivityPresenter;
use TallerApp\Auth\{LoginThrottle, SessionRegistry};
use TallerApp\Http\Page;
use TallerApp\Settings\Settings;
use TallerApp\View\Layout;

[$db, $user] = Page::boot('administrator');

$activeUsers = (int) $db->query('SELECT COUNT(*) FROM users WHERE is_active = 1')->fetchColumn();
$sessions = SessionRegistry::active($db);
$connected = count(array_unique(array_column($sessions, 'user_id')));
$failures = LoginThrottle::recentFailures($db);
$failed = array_sum(array_column($failures, 'attempts'));
$blocked = count(array_filter($failures, static fn ($f) => $f['blocked']));
$multiple = Settings::get('allow_multiple_sessions', '0') === '1';

$cards = [
    ['Usuarios activos', (string) $activeUsers, 'private/admin-users.php'],
    ['Conectados ahora', (string) $connected, 'private/admin-security.php'],
    ['Accesos fallidos 24 h', (string) $failed, 'private/admin-security.php#fallidos'],
    ['Sesiones por cuenta', $multiple ? 'Varias' : 'Una', 'private/admin-security.php'],
];
$sections = [
    ['admin-users.php', 'users', 'Usuarios', 'Altas y bajas de empleados, roles y contraseñas.'],
    ['admin-workshop.php', 'store', 'Datos del taller', 'Nombre, NIF, IVA, precio hora y textos de las facturas.'],
    ['admin-security.php', 'lock', 'Seguridad y sesiones', 'Quién está conectado, cerrar sesiones e intentos de acceso fallidos.'],
    ['admin-activity.php', 'history', 'Historial de actividad', 'Quién creó, cambió o borró cada cosa y cuándo.'],
    ['admin-backup.php', 'database', 'Copias de seguridad', 'Descarga todos los datos, fotos y documentos del taller.'],
    ['admin-operations.php', 'sliders', 'Funcionamiento', 'Estados de las órdenes, numeración y mensajes de WhatsApp.'],
];
$lastBackup = $db->query("SELECT MAX(created_at) FROM activity_log WHERE action = 'backup_downloaded'")->fetchColumn();
$backupDays = $lastBackup ? (int) floor((time() - strtotime((string) $lastBackup)) / 86400) : null;
$recent = ActivityPresenter::describe($db, $db->query(
    "SELECT a.*, u.name, u.surname FROM activity_log a LEFT JOIN users u ON u.id = a.user_id
     WHERE a.action NOT IN ('login_success', 'logout') ORDER BY a.created_at DESC, a.id DESC LIMIT 8"
)->fetchAll());

Layout::start('Administración', $user, 'admin.php');
Layout::heading('Administración', '', 'Gestión de usuarios, seguridad y ajustes de todo el taller.');
if ($blocked): ?>
    <div class="alert alert-warn">Hay <?= $blocked ?> acceso<?= $blocked > 1 ? 's' : '' ?> bloqueado<?= $blocked > 1 ? 's' : '' ?> por demasiados intentos fallidos. <a href="<?= e(url('private/admin-security.php')) ?>#fallidos">Revisar</a></div>
<?php endif; ?>
<?php if ($backupDays === null || $backupDays >= 7): ?>
    <div class="alert alert-warn"><?= $backupDays === null ? 'Aún no has hecho ninguna copia de seguridad.' : "La última copia de seguridad es de hace {$backupDays} días." ?> <a href="<?= e(url('private/admin-backup.php')) ?>">Hacer una ahora</a></div>
<?php endif; ?>
<div class="grid">
    <?php foreach ($cards as [$label, $value, $href]): ?>
        <a class="card" href="<?= e(url($href)) ?>" style="text-decoration:none;color:inherit">
            <span class="muted"><?= e($label) ?></span>
            <div class="metric"><?= e($value) ?></div>
        </a>
    <?php endforeach; ?>
</div>

<div class="admin-sections">
    <?php foreach ($sections as [$file, $icon, $title, $hint]): ?>
        <a class="admin-section" href="<?= e(url('private/' . $file)) ?>">
            <span class="admin-section-icon"><?= Layout::iconSvg($icon) ?></span>
            <span><strong><?= e($title) ?></strong><small><?= e($hint) ?></small></span>
            <svg class="chev" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
        </a>
    <?php endforeach; ?>
</div>

<section class="panel" style="margin-top:18px">
    <div class="panel-head"><h2>Actividad reciente</h2><a class="small" href="<?= e(url('private/admin-activity.php')) ?>">Ver todo el historial</a></div>
    <?php if (!$recent): ?>
        <p class="empty">Todavía no hay actividad.</p>
    <?php else: ?>
    <ol class="timeline">
        <?php foreach ($recent as $r): ?>
            <li class="timeline-item<?= str_contains((string) $r['action'], 'failed') ? ' is-warn' : '' ?>">
                <time><?= e(substr($r['created_at'], 0, 10) === date('Y-m-d') ? substr($r['created_at'], 11, 5) : date('d/m', strtotime($r['created_at']))) ?></time>
                <span class="timeline-who"><?= $r['user_id'] ? e(trim($r['name'] . ' ' . ($r['surname'] ?? ''))) : '<span class="muted">Sin usuario</span>' ?></span>
                <span class="timeline-what"><?= e($r['text']) ?>
                    <?php if ($r['target'] !== null): ?><?= $r['href'] ? '<a href="' . e($r['href']) . '">' . e($r['target']) . '</a>' : '<span class="muted">' . e($r['target']) . '</span>' ?><?php endif; ?></span>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php endif; ?>
</section>
<?php Layout::end();
