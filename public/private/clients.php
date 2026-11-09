<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Clients\ClientRepository;
use TallerApp\Http\Page;
use TallerApp\View\Layout;

[$db, $user] = Page::boot();
$q = trim((string) ($_GET['q'] ?? ''));
$clients = ClientRepository::search($db, $q);

Layout::start('Clientes', $user, 'clients.php');
Layout::heading('Clientes', Layout::button('+ Nuevo cliente', url('private/client-form.php')), count($clients) . ($q ? ' resultados' : ' clientes'));
?>
<form class="toolbar" method="get">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar por nombre, teléfono, DNI o matrícula…" aria-label="Buscar clientes">
    <button class="btn btn-secondary">Buscar</button>
    <?php if ($q): ?><a class="btn btn-ghost" href="<?= e(url('private/clients.php')) ?>">Limpiar</a><?php endif; ?>
</form>

<div class="table-wrap">
<?php if (!$clients): ?>
    <p class="empty"><?= $q ? 'Ningún cliente coincide con la búsqueda.' : 'Aún no hay clientes. Crea el primero con «+ Nuevo cliente».' ?></p>
<?php else: ?>
    <table>
        <thead><tr><th>Cliente</th><th>Teléfono</th><th>Email</th><th class="num">Vehículos</th><th>Última visita</th></tr></thead>
        <tbody>
        <?php foreach ($clients as $c): $href = url('private/client.php', ['id' => $c['id']]); ?>
            <tr class="row-link" onclick="location.href='<?= e($href) ?>'">
                <td><a href="<?= e($href) ?>"><strong><?= e($c['last_name'] . ', ' . $c['first_name']) ?></strong></a>
                    <?php if ($c['document_number']): ?><div class="muted small"><?= e($c['document_number']) ?></div><?php endif; ?></td>
                <td><?= e($c['phone']) ?></td>
                <td><?= e($c['email'] ?: '—') ?></td>
                <td class="num"><?= (int) $c['vehicle_count'] ?></td>
                <td><?= dateEs($c['last_visit']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
</div>
<?php Layout::end();
