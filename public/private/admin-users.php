<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Auth\SessionRegistry;
use TallerApp\Http\Page;
use TallerApp\Users\UserRepository;
use TallerApp\View\Layout;

[$db, $user] = Page::boot('administrator');

$online = array_count_values(array_map('intval', array_column(SessionRegistry::active($db), 'user_id')));
$lastLogin = $db->query("SELECT user_id, MAX(created_at) FROM activity_log WHERE action = 'login_success' GROUP BY user_id")->fetchAll(PDO::FETCH_KEY_PAIR);

Layout::start('Usuarios', $user, 'admin-users.php');
Layout::heading('Usuarios', Layout::button('+ Nuevo usuario', url('private/user-form.php')), 'Quién puede entrar en la aplicación y con qué permisos.');
?>
<section class="panel">
    <div class="table-wrap"><table>
        <thead><tr><th>Nombre</th><th>Email</th><th>Rol</th><th>Estado</th><th>Último acceso</th><th></th></tr></thead>
        <tbody>
        <?php foreach (UserRepository::all($db) as $u): $uid = (int) $u['id']; ?>
            <tr>
                <td>
                    <?php if (isset($online[$uid])): ?><span class="online-dot" title="Conectado ahora" aria-label="Conectado ahora"></span><?php endif; ?>
                    <?= e(trim($u['name'] . ' ' . ($u['surname'] ?? ''))) ?><?= $uid === $user['id'] ? ' <span class="muted small">(tú)</span>' : '' ?>
                </td>
                <td><?= e($u['email'] ?? '—') ?></td>
                <td><?= e(UserRepository::ROLES[$u['role']] ?? 'Sin rol') ?></td>
                <td><?= $u['is_active'] ? Layout::badge('Activo', 'ok') : Layout::badge('Desactivado', 'inactive') ?></td>
                <td><?= isset($online[$uid]) ? '<strong>Conectado ahora</strong>' . ($online[$uid] > 1 ? ' <span class="muted small">(' . $online[$uid] . ' dispositivos)</span>' : '')
                    : (isset($lastLogin[$uid]) ? e(dateTimeEs($lastLogin[$uid])) : '<span class="muted">Nunca</span>') ?></td>
                <td class="num"><a class="btn btn-ghost btn-sm" href="<?= e(url('private/user-form.php', ['id' => $uid])) ?>">Editar</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>
<section class="panel">
    <h2>Roles</h2>
    <dl class="facts">
        <dt>Administrador</dt><dd>Todo el taller y, entrando en el modo administración con su contraseña, este panel.</dd>
        <dt>Empleado</dt><dd>Todo el trabajo diario (órdenes, citas, clientes, almacén y facturación), sin acceso a este panel. No puede borrar cobros.</dd>
    </dl>
    <p class="muted small">Al desactivar una cuenta o cambiar su contraseña, sus sesiones abiertas se cierran al momento. Cada persona tiene sus propias preferencias de apariencia, avisos y menú.</p>
</section>
<?php Layout::end();
