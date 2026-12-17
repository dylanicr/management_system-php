<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();

$pdo = db();
$editId = (int)($_GET['edit'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'delete') {
            $pdo->prepare('DELETE FROM proveedores WHERE codigo = ?')->execute([(int)$_POST['id']]);
            flash('Proveedor eliminado.');
            redirect('proveedores.php');
        }
        $id = (int)($_POST['id'] ?? 0);
        $f = [];
        foreach (['nombre' => 100, 'empresa' => 100, 'telefono' => 30, 'correo' => 100, 'direccion' => 255, 'productos' => 255, 'notas' => 500] as $k => $max) {
            $f[$k] = trim((string)($_POST[$k] ?? ''));
            if (mb_strlen($f[$k]) > $max) {
                throw new RuntimeException("El campo $k admite como máximo $max caracteres.");
            }
        }
        if ($f['nombre'] === '') {
            throw new RuntimeException('El nombre del proveedor es obligatorio.');
        }
        if ($f['correo'] !== '' && !filter_var($f['correo'], FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('El correo no tiene un formato válido.');
        }
        $dup = $pdo->prepare('SELECT COUNT(*) FROM proveedores WHERE nombre = ? AND codigo <> ?');
        $dup->execute([$f['nombre'], $id]);
        if ((int)$dup->fetchColumn() > 0) {
            throw new RuntimeException('Ya existe un proveedor con ese nombre.');
        }
        $vals = array_values($f);
        if ($id > 0) {
            $pdo->prepare('UPDATE proveedores SET nombre=?, empresa=?, telefono=?, correo=?, direccion=?, productos=?, notas=? WHERE codigo=?')
                ->execute([...$vals, $id]);
            flash('Proveedor actualizado.');
        } else {
            $pdo->prepare('INSERT INTO proveedores (nombre, empresa, telefono, correo, direccion, productos, notas) VALUES (?,?,?,?,?,?,?)')
                ->execute($vals);
            flash('Proveedor agregado.');
        }
        redirect('proveedores.php');
    } catch (RuntimeException $e) {
        flash($e->getMessage(), 'err');
        redirect('proveedores.php' . ((int)($_POST['id'] ?? 0) ? '?edit=' . (int)$_POST['id'] : ''));
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$like = '%' . $q . '%';
$st = $pdo->prepare('SELECT * FROM proveedores WHERE nombre LIKE ? OR empresa LIKE ? OR productos LIKE ? OR telefono LIKE ? ORDER BY nombre');
$st->execute([$like, $like, $like, $like]);
$rows = $st->fetchAll();

$edit = null;
if ($editId) {
    $e = $pdo->prepare('SELECT * FROM proveedores WHERE codigo = ?');
    $e->execute([$editId]);
    $edit = $e->fetch() ?: null;
}
$v = fn(string $k) => h($edit[$k] ?? '');

page_header('Proveedores', 'proveedores');
?>
<h1>Proveedores</h1>
<div class="grid2">
  <section class="card">
    <form method="get" class="row"><div><label>Buscar (nombre, empresa, producto, teléfono)</label><input name="q" value="<?= h($q) ?>"></div><button>Buscar</button></form>
    <table style="margin-top:12px">
      <tr><th>Nombre</th><th>Empresa</th><th>Teléfono</th><th>Productos que provee</th><th></th></tr>
      <?php foreach ($rows as $r): ?>
        <tr class="<?= $edit && $edit['codigo'] == $r['codigo'] ? 'sel' : '' ?>">
          <td><b><?= h($r['nombre']) ?></b><br><span class="mute"><?= h($r['correo']) ?></span></td>
          <td><?= h($r['empresa']) ?></td>
          <td><?= h($r['telefono']) ?></td>
          <td><?= h($r['productos']) ?><?php if ($r['notas']): ?><br><span class="mute"><?= h($r['notas']) ?></span><?php endif; ?></td>
          <td style="white-space:nowrap">
            <a class="btn sm sec" href="proveedores.php?edit=<?= (int)$r['codigo'] ?>">Editar</a>
            <form method="post" style="display:inline" onsubmit="return confirm('¿Eliminar este proveedor?')">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['codigo'] ?>">
              <button class="sm bad">Eliminar</button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="5" class="mute">No hay proveedores registrados.</td></tr><?php endif; ?>
    </table>
  </section>

  <section class="card">
    <h2><?= $edit ? 'Editar proveedor' : 'Agregar proveedor' ?></h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $edit ? (int)$edit['codigo'] : 0 ?>">
      <label>Nombre *</label><input name="nombre" required maxlength="100" style="width:100%" value="<?= $v('nombre') ?>">
      <label>Empresa</label><input name="empresa" maxlength="100" style="width:100%" value="<?= $v('empresa') ?>">
      <label>Teléfono</label><input name="telefono" maxlength="30" style="width:100%" value="<?= $v('telefono') ?>">
      <label>Correo</label><input name="correo" type="email" maxlength="100" style="width:100%" value="<?= $v('correo') ?>">
      <label>Dirección</label><input name="direccion" maxlength="255" style="width:100%" value="<?= $v('direccion') ?>">
      <label>Productos que provee</label><input name="productos" maxlength="255" style="width:100%" value="<?= $v('productos') ?>">
      <label>Notas</label><textarea name="notas" maxlength="500" rows="3" style="width:100%"><?= $v('notas') ?></textarea>
      <p><button><?= $edit ? 'Guardar cambios' : 'Agregar' ?></button>
        <?php if ($edit): ?><a class="btn sec" href="proveedores.php">Cancelar</a><?php endif; ?></p>
    </form>
  </section>
</div>
<?php page_footer();
