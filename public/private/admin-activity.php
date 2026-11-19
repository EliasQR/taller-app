<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Activity\ActivityPresenter;
use TallerApp\Http\Page;
use TallerApp\View\{Form, Layout};

[$db, $user] = Page::boot('administrator');

const PER_PAGE = 50;
$people = $db->query("SELECT id, TRIM(CONCAT(name, ' ', COALESCE(surname, ''))) FROM users ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR);
$validDate = static fn (string $d): ?string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) ? $d : null;

$filters = [
    'user' => (string) ($_GET['user'] ?? ''),
    'type' => isset(ActivityPresenter::CATEGORIES[$_GET['type'] ?? '']) ? (string) $_GET['type'] : '',
    'from' => $validDate((string) ($_GET['from'] ?? '')) ?? '',
    'to' => $validDate((string) ($_GET['to'] ?? '')) ?? '',
];
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = [];
$params = [];
if ($filters['user'] === 'none') {
    $where[] = 'a.user_id IS NULL';
} elseif (isset($people[(int) $filters['user']])) {
    $where[] = 'a.user_id = ?';
    $params[] = (int) $filters['user'];
} else {
    $filters['user'] = '';
}
if ($filters['type'] !== '') {
    [$sql, $p] = ActivityPresenter::categoryWhere($filters['type']);
    $where[] = $sql;
    array_push($params, ...$p);
}
if ($filters['from'] !== '') {
    $where[] = 'a.created_at >= ?';
    $params[] = $filters['from'] . ' 00:00:00';
}
if ($filters['to'] !== '') {
    $where[] = 'a.created_at < ? + INTERVAL 1 DAY';
    $params[] = $filters['to'];
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$base = "FROM activity_log a LEFT JOIN users u ON u.id = a.user_id{$whereSql}";

// Descarga en CSV (abre en Excel) con los mismos filtros, hasta 20.000 filas.
if (($_GET['export'] ?? '') === 'csv') {
    $statement = $db->prepare("SELECT a.*, TRIM(CONCAT(u.name, ' ', COALESCE(u.surname, ''))) AS person {$base} ORDER BY a.created_at DESC, a.id DESC LIMIT 20000");
    $statement->execute($params);
    $rows = ActivityPresenter::describe($db, $statement->fetchAll());
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="historial-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM: Excel reconoce los acentos
    fputcsv($out, ['Fecha', 'Persona', 'Acción', 'Registro'], ';');
    foreach ($rows as $r) {
        // Un apóstrofo delante evita que Excel ejecute textos que empiezan por = + - @
        $safe = static fn (?string $v): string => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;
        fputcsv($out, [dateTimeEs($r['created_at']), $safe($r['person'] ?: 'Sin usuario'), $safe($r['text']), $safe($r['target'] ?? '')], ';');
    }
    exit;
}

$count = $db->prepare("SELECT COUNT(*) {$base}");
$count->execute($params);
$total = (int) $count->fetchColumn();
$pages = max(1, (int) ceil($total / PER_PAGE));
$page = min($page, $pages);
$statement = $db->prepare("SELECT a.*, u.name, u.surname {$base} ORDER BY a.created_at DESC, a.id DESC LIMIT " . PER_PAGE . ' OFFSET ' . (($page - 1) * PER_PAGE));
$statement->execute($params);
$rows = ActivityPresenter::describe($db, $statement->fetchAll());

$query = array_filter($filters, static fn ($v) => $v !== '');
$days = ['Monday' => 'lunes', 'Tuesday' => 'martes', 'Wednesday' => 'miércoles', 'Thursday' => 'jueves', 'Friday' => 'viernes', 'Saturday' => 'sábado', 'Sunday' => 'domingo'];

Layout::start('Historial de actividad', $user, 'admin-activity.php');
Layout::heading('Historial de actividad', $total ? Layout::button('Descargar CSV', url('private/admin-activity.php', $query + ['export' => 'csv']), 'secondary') : '', 'Quién hizo qué y cuándo en la aplicación.');
?>
<form method="get" class="panel filters">
    <div class="form-grid cols-4">
        <?= Form::select('user', 'Persona', ['' => 'Todas'] + array_combine(array_map('strval', array_keys($people)), $people) + ['none' => 'Sin usuario (accesos fallidos)'], $filters['user']) ?>
        <?= Form::select('type', 'Tipo', ['' => 'Todo'] + array_map(static fn ($c) => $c[0], ActivityPresenter::CATEGORIES), $filters['type']) ?>
        <?= Form::input('from', 'Desde', $filters['from'], [], ['type' => 'date']) ?>
        <?= Form::input('to', 'Hasta', $filters['to'], [], ['type' => 'date']) ?>
    </div>
    <div class="form-actions">
        <?php if ($query): ?><a class="btn btn-ghost" href="<?= e(url('private/admin-activity.php')) ?>">Quitar filtros</a><?php endif; ?>
        <button class="btn btn-primary">Filtrar</button>
    </div>
</form>

<section class="panel">
    <div class="panel-head"><h2><?= number_format($total, 0, ',', '.') ?> registro<?= $total === 1 ? '' : 's' ?></h2>
        <?php if ($pages > 1): ?><span class="muted small">Página <?= $page ?> de <?= $pages ?></span><?php endif; ?></div>
    <?php if (!$rows): ?>
        <p class="empty">No hay actividad<?= $query ? ' con estos filtros' : '' ?>.</p>
    <?php else: ?>
    <ol class="timeline">
        <?php $lastDay = null; foreach ($rows as $r):
            $day = substr($r['created_at'], 0, 10);
            if ($day !== $lastDay): $lastDay = $day; ?>
            <li class="timeline-day"><?= $day === date('Y-m-d') ? 'Hoy' : ($day === date('Y-m-d', strtotime('-1 day')) ? 'Ayer' : e(ucfirst($days[date('l', strtotime($day))]) . ' ' . dateEs($day))) ?></li>
            <?php endif;
            $person = $r['user_id'] ? trim($r['name'] . ' ' . ($r['surname'] ?? '')) : null;
            $failed = str_contains((string) $r['action'], 'failed'); ?>
            <li class="timeline-item<?= $failed ? ' is-warn' : '' ?>">
                <time><?= e(substr($r['created_at'], 11, 5)) ?></time>
                <span class="timeline-who"><?= $person !== null ? e($person) : '<span class="muted">Sin usuario</span>' ?></span>
                <span class="timeline-what"><?= e($r['text']) ?>
                    <?php if ($r['target'] !== null): ?><?= $r['href'] ? '<a href="' . e($r['href']) . '">' . e($r['target']) . '</a>' : '<span class="muted">' . e($r['target']) . '</span>' ?><?php endif; ?>
                </span>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php if ($pages > 1): ?>
    <nav class="pager" aria-label="Páginas">
        <?php if ($page > 1): ?><a class="btn btn-secondary btn-sm" href="<?= e(url('private/admin-activity.php', $query + ['page' => $page - 1])) ?>">← Más recientes</a><?php endif; ?>
        <?php if ($page < $pages): ?><a class="btn btn-secondary btn-sm" href="<?= e(url('private/admin-activity.php', $query + ['page' => $page + 1])) ?>">Más antiguos →</a><?php endif; ?>
    </nav>
    <?php endif; ?>
    <?php endif; ?>
</section>
<?php Layout::end();
