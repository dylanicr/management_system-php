<?php
require __DIR__ . '/inc/bootstrap.php';
require_login(true);   // solo Administrador

// false: guarda la contraseña en texto plano (compatible con el programa de escritorio).
// true:  la guarda cifrada (más seguro; la web la acepta).
const CIFRAR_CLAVES = false;

$pdo = db();
$roles = ['Administrador', 'Miembro'];
$me = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    try {
        $find = $pdo->prepare('SELECT codigo, usuario, rol FROM usuarios WHERE codigo = ?');
        $find->execute([$id]);
        $old = $find->fetch();
        if ($id > 0 && !$old) {
            throw new RuntimeException('El usuario no existe.');
        }

        if (($_POST['action'] ?? '') === 'delete') {
            if ($id === $me['codigo']) {
                throw new RuntimeException('No puede eliminar su propia cuenta.');
            }
            $pdo->prepare('DELETE FROM usuarios WHERE codigo = ?')->execute([$id]);
            flash('Usuario eliminado.');
            redirect('usuarios.php');
        }

        $user = trim((string)($_POST['usuario'] ?? ''));
        $pass = (string)($_POST['clave'] ?? '');
        $rol  = (string)($_POST['rol'] ?? '');

        if ($user === '' || mb_strlen($user) > 50) {
            throw new RuntimeException('Escriba un usuario de 1 a 50 caracteres.');
        }
        if (!in_array($rol, $roles, true)) {
            throw new RuntimeException('Rol no válido.');
        }
        if (($id === 0 || $pass !== '') && (strlen($pass) < 6 || strlen($pass) > 72)) {
            throw new RuntimeException('La contraseña debe tener de 6 a 72 caracteres.');
        }
        if ($pass !== ($_POST['clave2'] ?? '')) {
            throw new RuntimeException('Las contraseñas no coinciden.');
        }
        if ($id === $me['codigo'] && $rol !== 'Administrador') {
            throw new RuntimeException('No puede quitarse a sí mismo el rol de Administrador.');
        }
        $dup = $pdo->prepare('SELECT COUNT(*) FROM usuarios WHERE usuario = ? AND codigo <> ?');
        $dup->execute([$user, $id]);
        if ((int)$dup->fetchColumn() > 0) {
            throw new RuntimeException('Ya existe un usuario con ese nombre.');
        }

        $clave = CIFRAR_CLAVES && $pass !== '' ? password_hash($pass, PASSWORD_DEFAULT) : $pass;
        if ($id === 0) {
            $pdo->prepare('INSERT INTO usuarios (usuario, clave, rol) VALUES (?,?,?)')->execute([$user, $clave, $rol]);
            flash('Usuario creado.');
        } else {
            $pdo->prepare('UPDATE usuarios SET usuario = ?, rol = ? WHERE codigo = ?')->execute([$user, $rol, $id]);
            if ($pass !== '') {
                $pdo->prepare('UPDATE usuarios SET clave = ? WHERE codigo = ?')->execute([$clave, $id]);
            }
            if ($id === $me['codigo']) {
                $_SESSION['user']['usuario'] = $user;
            }
            flash('Usuario actualizado.');
        }
        redirect('usuarios.php');
    } catch (RuntimeException $e) {
        flash($e->getMessage(), 'err');
        redirect('usuarios.php' . ($id ? '?edit=' . $id : ''));
    }
}

$rows = $pdo->query('SELECT codigo, usuario, rol FROM usuarios ORDER BY usuario')->fetchAll();
$edit = null;
foreach ($rows as $r) {
    if ((int)$r['codigo'] === (int)($_GET['edit'] ?? 0)) {
        $edit = $r;
    }
}

page_header('Usuarios', 'usuarios');
?>
<h1>Usuarios</h1>
<div class="grid2">
  <section class="card">
    <table>
      <tr><th>Usuario</th><th>Rol</th><th></th></tr>
      <?php foreach ($rows as $r): ?>
        <tr class="<?= $edit && $edit['codigo'] == $r['codigo'] ? 'sel' : '' ?>">
          <td><b><?= h($r['usuario']) ?></b></td>
          <td><?= h($r['rol']) ?></td>
          <td style="white-space:nowrap">
            <a class="btn sm sec" href="usuarios.php?edit=<?= (int)$r['codigo'] ?>">Editar</a>
            <?php if ((int)$r['codigo'] !== $me['codigo']): ?>
              <form method="post" style="display:inline" onsubmit="return confirm('¿Eliminar este usuario?')">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['codigo'] ?>">
                <button class="sm bad">Eliminar</button></form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </section>

  <section class="card">
    <h2><?= $edit ? 'Editar usuario' : 'Nuevo usuario' ?></h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $edit ? (int)$edit['codigo'] : 0 ?>">
      <label>Usuario</label><input name="usuario" required maxlength="50" style="width:100%" value="<?= h($edit['usuario'] ?? '') ?>">
      <label><?= $edit ? 'Nueva contraseña (vacío = no cambiar)' : 'Contraseña (mínimo 6 caracteres)' ?></label>
      <input type="password" name="clave" autocomplete="new-password" style="width:100%" <?= $edit ? '' : 'required' ?>>
      <label>Repetir contraseña</label>
      <input type="password" name="clave2" autocomplete="new-password" style="width:100%" <?= $edit ? '' : 'required' ?>>
      <label>Rol</label>
      <select name="rol" style="width:100%">
        <?php foreach ($roles as $o): ?><option <?= ($edit['rol'] ?? 'Miembro') === $o ? 'selected' : '' ?>><?= $o ?></option><?php endforeach; ?>
      </select>
      <p><button><?= $edit ? 'Guardar cambios' : 'Crear usuario' ?></button>
        <?php if ($edit): ?><a class="btn sec" href="usuarios.php">Cancelar</a><?php endif; ?></p>
    </form>
  </section>
</div>
<?php page_footer();
