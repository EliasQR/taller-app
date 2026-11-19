<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Activity\ActivityLogger;
use TallerApp\Auth\{LoginThrottle, SessionRegistry};
use TallerApp\Http\Page;
use TallerApp\Settings\Settings;
use TallerApp\View\{Form, Layout};

[$db, $user] = Page::boot('administrator');
$currentId = SessionRegistry::currentId($db);

if (Page::isPost()) {
    switch ($_POST['action'] ?? '') {
        case 'sessions_policy':
            $multiple = !empty($_POST['allow_multiple_sessions']);
            Settings::save($db, ['allow_multiple_sessions' => $multiple ? '1' : '0']);
            ActivityLogger::log($db, $user['id'], 'settings_updated', 'settings', 0);
            Page::flash('notice', $multiple ? 'Ahora cada cuenta puede estar abierta en varios dispositivos a la vez.' : 'Ahora cada cuenta solo puede estar abierta en un dispositivo. Se aplica en el próximo inicio de sesión.');
            break;
        case 'close':
            $sessionId = (int) ($_POST['session_id'] ?? 0);
            if ($sessionId === $currentId) {
                Page::flash('error', 'Esa es tu sesión actual. Para salir usa «Cerrar sesión».');
                break;
            }
            $closed = SessionRegistry::close($db, $sessionId);
            if ($closed) {
                ActivityLogger::log($db, $user['id'], 'session_closed', 'user', (int) $closed['user_id']);
            }
            Page::flash('notice', $closed ? 'Sesión cerrada. Esa persona tendrá que volver a entrar.' : 'Esa sesión ya estaba cerrada.');
            break;
        case 'close_all':
            $count = SessionRegistry::closeAllExceptCurrent($db);
            ActivityLogger::log($db, $user['id'], 'sessions_closed_all', 'user', $user['id']);
            Page::flash('notice', $count ? "Se han cerrado {$count} sesiones. La tuya sigue abierta." : 'No había otras sesiones abiertas.');
            break;
        case 'unblock':
            $hash = (string) ($_POST['email_hash'] ?? '');
            $ip = (string) ($_POST['ip'] ?? '');
            if (preg_match('/^[a-f0-9]{64}$/', $hash) && $ip !== '') {
                LoginThrottle::unblock($db, $hash, $ip);
                ActivityLogger::log($db, $user['id'], 'login_unblocked', 'authentication', 0);
                Page::flash('notice', 'Acceso desbloqueado: ya se puede volver a intentar.');
            }
            break;
    }
    redirect('private/admin-security.php');
}

$sessions = SessionRegistry::active($db);
$failures = LoginThrottle::recentFailures($db);
$multiple = Settings::get('allow_multiple_sessions', '0') === '1';
$ago = static function (string $datetime): string {
    $minutes = (int) floor((time() - strtotime($datetime)) / 60);

    return $minutes < 1 ? 'Ahora mismo' : ($minutes < 60 ? "Hace {$minutes} min" : 'Hace ' . floor($minutes / 60) . ' h ' . ($minutes % 60) . ' min');
};

Layout::start('Seguridad y sesiones', $user, 'admin-security.php');
Layout::heading('Seguridad y sesiones', '', 'Quién está conectado, desde dónde, y quién ha intentado entrar sin éxito.');
?>
<section class="panel">
    <div class="panel-head">
        <h2>Conectados ahora <span class="muted small">(<?= count($sessions) ?>)</span></h2>
        <?php if (count($sessions) > 1): ?>
        <form method="post" class="inline">
            <?= Form::csrf() ?><input type="hidden" name="action" value="close_all">
            <button class="btn btn-danger btn-sm" onclick="return confirm('¿Cerrar todas las sesiones abiertas menos la tuya? Todos tendrán que volver a entrar.')">Cerrar todas menos la mía</button>
        </form>
        <?php endif; ?>
    </div>
    <div class="table-wrap"><table>
        <thead><tr><th>Persona</th><th>Dispositivo</th><th>IP</th><th>Entró</th><th>Última actividad</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($sessions as $s): [$device, $mobile] = SessionRegistry::describeDevice((string) $s['user_agent']); $mine = (int) $s['id'] === $currentId; ?>
            <tr>
                <td><span class="online-dot" aria-hidden="true"></span><?= e(trim($s['name'] . ' ' . ($s['surname'] ?? ''))) ?>
                    <?php if ($s['admin_mode']): ?> <?= Layout::badge('Administración', 'admin-mode') ?><?php endif; ?></td>
                <td><span class="device"><?= $mobile ? '📱' : '💻' ?> <?= e($device) ?></span></td>
                <td><code><?= e($s['ip']) ?></code></td>
                <td><?= e(dateTimeEs($s['created_at'])) ?></td>
                <td><?= e($ago((string) $s['last_seen_at'])) ?></td>
                <td class="num">
                    <?php if ($mine): ?>
                        <span class="muted small">Esta sesión</span>
                    <?php else: ?>
                        <form method="post" class="inline">
                            <?= Form::csrf() ?><input type="hidden" name="action" value="close"><input type="hidden" name="session_id" value="<?= (int) $s['id'] ?>">
                            <button class="btn btn-secondary btn-sm" onclick="return confirm('¿Cerrar la sesión de <?= e(addslashes($s['name'])) ?> en <?= e(addslashes($device)) ?>?')">Cerrar sesión</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <p class="muted small">Una sesión deja de aparecer al cerrar sesión o tras <?= TallerApp\Auth\Auth::IDLE_MINUTES / 60 ?> horas sin actividad.</p>
</section>

<section class="panel">
    <h2>Sesiones por cuenta</h2>
    <form method="post">
        <?= Form::csrf() ?><input type="hidden" name="action" value="sessions_policy">
        <label class="check"><input type="checkbox" name="allow_multiple_sessions" value="1" <?= $multiple ? 'checked' : '' ?>> Permitir que una cuenta esté abierta en varios dispositivos a la vez</label>
        <p class="hint">Desactivado (recomendado): al entrar en un dispositivo se cierra la sesión en los demás. Así nadie puede usar una cuenta a la vez que su dueño sin que lo note.</p>
        <div class="form-actions"><button class="btn btn-primary">Guardar</button></div>
    </form>
</section>

<section class="panel" id="fallidos">
    <h2>Intentos de acceso fallidos <span class="muted small">(últimas 24 h)</span></h2>
    <?php if (!$failures): ?>
        <p class="empty">Ningún intento fallido. Todo tranquilo.</p>
    <?php else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Cuenta</th><th>IP</th><th class="num">Intentos</th><th>Último</th><th>Estado</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($failures as $f): ?>
            <tr>
                <td><?= $f['account'] ? e($f['account']) : '<span class="muted">Email que no existe</span>' ?></td>
                <td><code><?= e($f['ip']) ?></code></td>
                <td class="num"><?= (int) $f['attempts'] ?></td>
                <td><?= e(dateTimeEs($f['last_at'])) ?></td>
                <td><?= $f['blocked'] ? Layout::badge('Bloqueado 15 min', 'cancelled') : Layout::badge('Puede reintentar', 'neutral') ?></td>
                <td class="num">
                    <?php if ($f['blocked']): ?>
                    <form method="post" class="inline">
                        <?= Form::csrf() ?><input type="hidden" name="action" value="unblock">
                        <input type="hidden" name="email_hash" value="<?= e($f['email_hash']) ?>"><input type="hidden" name="ip" value="<?= e($f['ip']) ?>">
                        <button class="btn btn-secondary btn-sm">Desbloquear</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <p class="muted small">Tras 5 fallos seguidos desde el mismo sitio, ese acceso se bloquea 15 minutos. Si muchos intentos vienen de una IP que no conoces, puede ser alguien probando contraseñas: que cada persona use una contraseña fuerte.</p>
    <?php endif; ?>
</section>
<?php Layout::end();
