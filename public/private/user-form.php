<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use TallerApp\Auth\PasswordPolicy;
use TallerApp\Http\Page;
use TallerApp\Support\{Input, ValidationException};
use TallerApp\Users\UserRepository;
use TallerApp\View\{Form, Layout};

[$db, $user] = Page::boot('administrator');
$id = Page::idParam() ?: null;
$editing = $id ? UserRepository::find($db, $id) : null;
if ($id && !$editing) {
    Page::notFound('El usuario');
}
$values = $editing ?? ['role' => 'staff', 'is_active' => 1];
$errors = [];

if (Page::isPost()) {
    $values = $_POST + ['is_active' => 0];
    try {
        $in = Input::post();
        $data = [
            'name' => $in->str('name', 'El nombre', true, 100),
            'surname' => $in->str('surname', 'Los apellidos', false, 150),
            'email' => $in->email('email', 'El email', true),
            'role' => (string) $in->str('role', 'El rol', true),
            'is_active' => $in->bool('is_active'),
        ];
        $password = (string) ($_POST['password'] ?? '');
        $in->check();
        UserRepository::save($db, $id, $data, $password === '' ? null : $password, $user['id']);
        Page::flash('notice', $id ? 'Usuario actualizado.' : 'Usuario creado. Ya puede iniciar sesión con su email.');
        redirect('private/settings.php', ['tab' => 'usuarios']);
    } catch (ValidationException $e) {
        $errors = $e->errors;
    }
}

$title = $editing ? 'Editar usuario' : 'Nuevo usuario';
Layout::start($title, $user, 'settings.php');
Layout::heading($title);
echo Form::errorSummary($errors);
?>
<form method="post" class="panel" autocomplete="off">
    <?= Form::csrf() ?>
    <div class="form-grid">
        <?= Form::input('name', 'Nombre *', $values['name'] ?? '', $errors, ['required' => true, 'maxlength' => 100]) ?>
        <?= Form::input('surname', 'Apellidos', $values['surname'] ?? '', $errors, ['maxlength' => 150]) ?>
        <?= Form::input('email', 'Email (para iniciar sesión) *', $values['email'] ?? '', $errors, ['type' => 'email', 'required' => true]) ?>
        <?= Form::select('role', 'Rol', UserRepository::ROLES, $values['role'] ?? 'staff', $errors) ?>
        <?= Form::input('password', $editing ? 'Nueva contraseña (déjala vacía para no cambiarla)' : 'Contraseña *', '', $errors, ['type' => 'password', 'autocomplete' => 'new-password', 'required' => !$editing, 'hint' => PasswordPolicy::DESCRIPTION, 'wide' => true]) ?>
        <?= Form::checkbox('is_active', 'Cuenta activa (puede iniciar sesión)', (bool) ($values['is_active'] ?? false), $errors) ?>
    </div>
    <div class="form-actions">
        <a class="btn btn-ghost" href="<?= e(url('private/settings.php', ['tab' => 'usuarios'])) ?>">Cancelar</a>
        <button class="btn btn-primary">Guardar</button>
    </div>
</form>
<?php Layout::end();
