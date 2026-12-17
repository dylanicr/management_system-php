<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $back = 'fiados.php?' . http_build_query(array_filter(['cliente' => $_POST['cliente'] ?? '', 'estado' => $_POST['estado'] ?? '', 'id' => $id]));
    try {
        once_check();
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT total, abonado, estado FROM fiados WHERE codigo = ?' . for_update());
        $st->execute([$id]);
        $f = $st->fetch();
        if (!$f) {
            throw new RuntimeException('El fiado ya no existe.');
        }
        if ($f['estado'] === 'Pagado') {
            throw new RuntimeException('Este fiado ya está pagado.');
        }
        $saldo = cents($f['total']) - cents($f['abonado']);
        $monto = ($_POST['action'] ?? '') === 'pagar' ? $saldo : parse_cents((string)($_POST['monto'] ?? ''));
        if ($monto === null || $monto <= 0 || $monto > $saldo) {
            throw new RuntimeException('El abono debe ser mayor que 0 y no puede superar el saldo (' . fmt_cents($saldo) . ').');
        }
        $pdo->prepare('INSERT INTO abonos (codigo_fiado, monto, fecha, usuario) VALUES (?,?,?,?)')
            ->execute([$id, db_amount($monto), date('Y-m-d H:i:s'), current_user()['usuario']]);
        if ($monto === $saldo) {
            $now = date('Y-m-d H:i:s');
            $pdo->prepare("UPDATE fiados SET abonado = total, estado = 'Pagado', fecha_pago = ? WHERE codigo = ?")->execute([$now, $id]);
            // Al pagarse completo, sus artículos cuentan como venta de hoy
            $pdo->prepare("INSERT INTO historial_ventas (cantidad, producto, precio, fecha_venta, estado, precio_unitario, operacion, codigo_producto)
                           SELECT cantidad, producto, precio, ?, 'Vendido', ROUND(precio / cantidad, 2), ?, codigo_producto FROM detalle_fiado WHERE codigo_fiado = ?")->execute([$now, 'fiado' . $id, $id]);
            $msg = 'Fiado pagado por completo y registrado en las ventas.';
        } else {
            $pdo->prepare('UPDATE fiados SET abonado = abonado + ? WHERE codigo = ?')->execute([db_amount($monto), $id]);
            $msg = 'Abono registrado. Saldo pendiente: ' . fmt_cents($saldo - $monto);
        }
        $pdo->commit();
        unset($_SESSION['once']);
        flash($msg);
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash($e->getMessage(), 'err');
    }
    redirect($back);
}

$cliente = trim((string)($_GET['cliente'] ?? ''));
$estado  = (string)($_GET['estado'] ?? '');
$sel     = (int)($_GET['id'] ?? 0);

$sql = 'SELECT codigo, cliente, total, abonado, fecha, fecha_pago, estado FROM fiados WHERE cliente LIKE ?';
$args = ['%' . $cliente . '%'];
if (in_array($estado, ['Pendiente', 'Pagado'], true)) {
    $sql .= ' AND estado = ?';
    $args[] = $estado;
}
$st = $pdo->prepare($sql . ' ORDER BY fecha DESC');
$st->execute($args);
$rows = $st->fetchAll();

$pendiente = 0;
foreach ($rows as $r) {
    if ($r['estado'] !== 'Pagado') {
        $pendiente += cents($r['total']) - cents($r['abonado']);
    }
}
$items = [];
$selRow = null;
foreach ($rows as $r) {
    if ((int)$r['codigo'] === $sel) {
        $selRow = $r;
    }
}
if ($selRow) {
    $it = $pdo->prepare('SELECT producto, cantidad, precio FROM detalle_fiado WHERE codigo_fiado = ? ORDER BY codigo');
    $it->execute([$sel]);
    $items = $it->fetchAll();
}

page_header('Fiados', 'fiados');
?>
<h1>Historial de fiados</h1>
<section class="card">
  <form method="get" class="row">
    <div><label>Cliente</label><input name="cliente" value="<?= h($cliente) ?>"></div>
    <div><label>Estado</label><select name="estado">
      <option value="">Todos</option>
      <option <?= $estado === 'Pendiente' ? 'selected' : '' ?>>Pendiente</option>
      <option <?= $estado === 'Pagado' ? 'selected' : '' ?>>Pagado</option></select></div>
    <button>Actualizar</button>
    <div style="margin-left:auto">Saldo pendiente: <b><?= h(CURRENCY) ?> <?= fmt_cents($pendiente) ?></b></div>
  </form>
  <table style="margin-top:12px">
    <tr><th>#</th><th>Cliente</th><th>Fecha</th><th class="n">Total</th><th class="n">Abonado</th><th class="n">Saldo</th><th>Estado</th><th>Pagado el</th><th></th></tr>
    <?php foreach ($rows as $r): $saldo = cents($r['total']) - cents($r['abonado']); ?>
      <tr class="<?= (int)$r['codigo'] === $sel ? 'sel' : '' ?>">
        <td class="mute"><?= (int)$r['codigo'] ?></td><td><?= h($r['cliente']) ?></td>
        <td><?= h(date('d/m/Y H:i', strtotime($r['fecha']))) ?></td>
        <td class="n"><?= h(money($r['total'])) ?></td><td class="n"><?= h(money($r['abonado'])) ?></td>
        <td class="n"><b><?= h(CURRENCY) ?> <?= fmt_cents($saldo) ?></b></td>
        <td><span class="tag <?= $r['estado'] === 'Pagado' ? 'ok' : 'low' ?>"><?= h($r['estado']) ?></span></td>
        <td><?= $r['fecha_pago'] ? h(date('d/m/Y H:i', strtotime($r['fecha_pago']))) : '—' ?></td>
        <td><a class="btn sm sec" href="fiados.php?<?= h(http_build_query(array_filter(['cliente' => $cliente, 'estado' => $estado, 'id' => $r['codigo']]))) ?>">Ver</a></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="9" class="mute">No hay fiados. Se registran desde el Punto de venta (botón "Registrar fiado").</td></tr><?php endif; ?>
  </table>
</section>

<?php if ($selRow): $saldo = cents($selRow['total']) - cents($selRow['abonado']); ?>
<section class="card">
  <h2>Artículos del fiado #<?= (int)$selRow['codigo'] ?> — <?= h($selRow['cliente']) ?></h2>
  <table>
    <tr><th class="n">Cant.</th><th>Producto</th><th class="n">Importe</th></tr>
    <?php foreach ($items as $i): ?>
      <tr><td class="n"><?= (int)$i['cantidad'] ?></td><td><?= h($i['producto']) ?></td><td class="n"><?= h(money($i['precio'])) ?></td></tr>
    <?php endforeach; ?>
  </table>
  <h2>Historial de pagos</h2>
  <?php $ab = $pdo->prepare('SELECT fecha, monto, usuario FROM abonos WHERE codigo_fiado = ? ORDER BY codigo'); $ab->execute([$sel]); ?>
  <table><tr><th>Fecha</th><th>Registrado por</th><th class="n">Monto</th></tr>
    <?php foreach ($ab as $a): ?><tr><td><?= h(date('d/m/Y H:i', strtotime($a['fecha']))) ?></td><td><?= h($a['usuario']) ?></td><td class="n"><?= h(money($a['monto'])) ?></td></tr><?php endforeach; ?>
  </table>
  <?php if ($selRow['estado'] !== 'Pagado'): ?>
    <div class="row" style="margin-top:12px">
      <form method="post" class="row">
        <?= csrf_field() ?><?= once_field() ?><input type="hidden" name="id" value="<?= (int)$selRow['codigo'] ?>">
        <input type="hidden" name="cliente" value="<?= h($cliente) ?>"><input type="hidden" name="estado" value="<?= h($estado) ?>">
        <div><label>Abono (<?= h(CURRENCY) ?>) — saldo <?= fmt_cents($saldo) ?></label><input name="monto" inputmode="decimal" required></div>
        <button name="action" value="abono">Registrar abono</button>
        <button name="action" value="pagar" class="sec" formnovalidate onclick="return confirm('¿Marcar como pagado el saldo completo?')">Marcar como pagado</button>
      </form>
    </div>
  <?php endif; ?>
</section>
<?php endif; ?>
<?php page_footer();
