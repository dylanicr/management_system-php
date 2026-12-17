<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();

$cart = &$_SESSION['cart'];
if (!is_array($cart)) {
    $cart = [];
}

/** Productos del carrito con datos actuales de la BD. */
function cart_lines(array $cart, bool $lock = false): array
{
    $lines = [];
    $st = db()->prepare('SELECT codigo, nombre, marca, presentacion, precio, stock FROM productos WHERE codigo = ?' . ($lock ? for_update() : ''));
    foreach ($cart as $id => $qty) {
        $st->execute([(int)$id]);
        $p = $st->fetch();
        if ($p) {
            $lines[] = ['id' => (int)$p['codigo'], 'name' => etiqueta($p), 'unit' => cents($p['precio']),
                        'qty' => (int)$qty, 'stock' => (int)$p['stock'], 'total' => cents($p['precio']) * (int)$qty];
        }
    }
    return $lines;
}

function add_to_cart(array &$cart, int $id, int $qty): void
{
    if ($qty <= 0) {
        flash('Ingrese una cantidad válida mayor que 0.', 'err');
        return;
    }
    $st = db()->prepare('SELECT nombre, stock FROM productos WHERE codigo = ?');
    $st->execute([$id]);
    $p = $st->fetch();
    if (!$p) {
        flash('El producto ya no existe.', 'err');
        return;
    }
    $inCart = $cart[$id] ?? 0;
    $free = (int)$p['stock'] - $inCart;
    if ($qty > $free) {
        flash("Stock insuficiente para {$p['nombre']}. Disponible: " . max(0, $free), 'err');
        return;
    }
    $cart[$id] = $inCart + $qty;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        add_to_cart($cart, (int)$_POST['id'], (int)($_POST['qty'] ?? 1));
    } elseif ($action === 'remove') {
        unset($cart[(int)$_POST['id']]);
    } elseif ($action === 'clear') {
        $cart = [];
        flash('Venta cancelada.');
    } elseif ($action === 'checkout' || $action === 'fiar') {
        $pdo = db();
        try {
            if (!$cart) {
                throw new RuntimeException('No hay artículos en la lista. Agregue artículos antes de continuar.');
            }
            once_check();
            $cliente = trim((string)($_POST['cliente'] ?? ''));
            $payCents = null;
            if ($action === 'checkout') {
                $payCents = parse_cents((string)($_POST['payment'] ?? ''));
                if ($payCents === null) {
                    throw new RuntimeException('Ingrese un monto de pago válido (ej. 20 o 20.50).');
                }
            } elseif ($cliente === '') {
                throw new RuntimeException('Ingrese el nombre del cliente para registrar el fiado.');
            }

            $pdo->beginTransaction();
            $lines = cart_lines($cart, true);
            if (count($lines) !== count($cart)) {
                throw new RuntimeException('Un producto del carrito ya no existe. Quítelo e inténtelo de nuevo.');
            }
            $total = 0;
            foreach ($lines as $l) {
                if ($l['qty'] > $l['stock']) {
                    throw new RuntimeException("Stock insuficiente para {$l['name']}. Disponible: {$l['stock']}");
                }
                $total += $l['total'];
            }
            if ($action === 'checkout' && $payCents < $total) {
                throw new RuntimeException('El pago es insuficiente. Faltan ' . CURRENCY . ' ' . fmt_cents($total - $payCents) . '.');
            }

            $now = date('Y-m-d H:i:s');
            $op = bin2hex(random_bytes(8));
            $upd = $pdo->prepare('UPDATE productos SET stock = stock - ? WHERE codigo = ?');
            foreach ($lines as $l) {
                $upd->execute([$l['qty'], $l['id']]);
            }

            if ($action === 'checkout') {
                $ins = $pdo->prepare('INSERT INTO historial_ventas (cantidad, producto, precio, fecha_venta, estado, precio_unitario, operacion, codigo_producto) VALUES (?,?,?,?,?,?,?,?)');
                foreach ($lines as $l) {
                    $ins->execute([$l['qty'], $l['name'], db_amount($l['total']), $now, 'Vendido', db_amount($l['unit']), $op, $l['id']]);
                }
                $pdo->commit();
            unset($_SESSION['once']);
                $_SESSION['receipt'] = ['lines' => $lines, 'total' => $total, 'payment' => $payCents,
                                        'change' => $payCents - $total, 'time' => $now, 'cashier' => current_user()['usuario']];
                $cart = [];
                redirect('receipt.php');
            }

            $pdo->prepare('INSERT INTO fiados (cliente, total, abonado, fecha, estado) VALUES (?,?,0,?,?)')
                ->execute([$cliente, db_amount($total), $now, 'Pendiente']);
            $fid = (int)$pdo->lastInsertId();
            $ins = $pdo->prepare('INSERT INTO detalle_fiado (codigo_fiado, producto, cantidad, precio, codigo_producto) VALUES (?,?,?,?,?)');
            foreach ($lines as $l) {
                $ins->execute([$fid, $l['name'], $l['qty'], db_amount($l['total']), $l['id']]);
            }
            $pdo->commit();
            unset($_SESSION['once']);
            $cart = [];
            flash("Fiado registrado para $cliente por " . CURRENCY . ' ' . fmt_cents($total) . '.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash($e->getMessage(), 'err');
        }
    }
    redirect('pos.php' . (isset($_POST['keep']) ? '?' . $_POST['keep'] : ''));
}

/* ----- Datos para mostrar ----- */
$q   = trim((string)($_GET['q'] ?? ''));
$cat = trim((string)($_GET['cat'] ?? ''));
$cats = db()->query('SELECT DISTINCT categoria FROM productos WHERE categoria IS NOT NULL ORDER BY categoria')->fetchAll(PDO::FETCH_COLUMN);

$sql = 'SELECT codigo, nombre, marca, presentacion, precio, stock, categoria FROM productos WHERE stock > 0';
$args = [];
if ($cat !== '') {
    $sql .= ' AND categoria = ?';
    $args[] = $cat;
}
if ($q !== '') {
    $sql .= ' AND (LOWER(CONCAT_WS(\' \', nombre, marca, presentacion)) LIKE ? OR codigo = ?)';
    $args[] = '%' . mb_strtolower($q) . '%';
    $args[] = ctype_digit($q) ? (int)$q : -1;
}
$sql .= ' ORDER BY nombre';
$st = db()->prepare($sql);
$st->execute($args);
$products = $st->fetchAll();
$lines = cart_lines($cart);
$total = array_sum(array_column($lines, 'total'));
$keep = http_build_query(array_filter(['q' => $q, 'cat' => $cat]));

page_header('Punto de venta', 'pos');
?>
<h1>Punto de venta</h1>
<?php
$al = db()->query('SELECT SUM(stock = 0) AS agotados, SUM(stock > 0 AND stock <= ' . (int)LOW_STOCK . ') AS bajos FROM productos')->fetch();
$nAg = (int)($al['agotados'] ?? 0); $nBa = (int)($al['bajos'] ?? 0);
if ($nAg + $nBa > 0):
    $partes = [];
    if ($nBa) { $partes[] = $nBa . ' con stock bajo'; }
    if ($nAg) { $partes[] = $nAg . ' agotado' . ($nAg > 1 ? 's' : ''); }
?>
<div class="flash warn">⚠ Atención: <?= h(implode(' y ', $partes)) ?>.<?php if (is_admin()): ?> <a href="inventory.php?f=low">Ver inventario</a><?php endif; ?></div>
<?php endif; ?>
<div class="grid2">
  <section class="card">
    <form method="get" class="row noprint">
      <div><label>Buscar producto</label><input name="q" value="<?= h($q) ?>" placeholder="Nombre o código" autofocus></div>
      <div><label>Categoría</label>
        <select name="cat" onchange="this.form.submit()">
          <option value="">Todas</option>
          <?php foreach ($cats as $c): ?><option <?= $c === $cat ? 'selected' : '' ?>><?= h($c) ?></option><?php endforeach; ?>
        </select></div>
      <button>Buscar</button>
    </form>
    <table style="margin-top:12px">
      <tr><th>Producto</th><th>Categoría</th><th class="n">Precio</th><th class="n">Stock</th><th></th></tr>
      <?php foreach ($products as $p): ?>
        <tr>
          <td><?= h(etiqueta($p)) ?></td><td class="mute"><?= h($p['categoria']) ?></td>
          <td class="n"><?= h(money($p['precio'])) ?></td><td class="n"><?= (int)$p['stock'] ?></td>
          <td class="n">
            <form method="post" class="row" style="justify-content:flex-end;flex-wrap:nowrap">
              <?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="id" value="<?= (int)$p['codigo'] ?>">
              <input type="hidden" name="keep" value="<?= h($keep) ?>">
              <input type="number" name="qty" value="1" min="1" max="<?= (int)$p['stock'] ?>"><button class="sm">Agregar</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$products): ?><tr><td colspan="5" class="mute">No hay productos con stock que coincidan.</td></tr><?php endif; ?>
    </table>
  </section>

  <section class="card">
    <h2>Carrito</h2>
    <table>
      <tr><th class="n">Cant.</th><th>Producto</th><th class="n">P. unit.</th><th class="n">Subtotal</th><th></th></tr>
      <?php foreach ($lines as $l): ?>
        <tr><td class="n"><?= $l['qty'] ?></td><td><?= h($l['name']) ?></td><td class="n"><?= fmt_cents($l['unit']) ?></td><td class="n"><?= fmt_cents($l['total']) ?></td>
          <td class="n"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="remove">
            <input type="hidden" name="id" value="<?= $l['id'] ?>"><input type="hidden" name="keep" value="<?= h($keep) ?>"><button class="sm bad">Quitar</button></form></td></tr>
      <?php endforeach; ?>
      <?php if (!$lines): ?><tr><td colspan="5" class="mute">Carrito vacío.</td></tr><?php endif; ?>
    </table>
    <p>Total: <span class="total"><?= h(CURRENCY) ?> <?= fmt_cents($total) ?></span></p>

    <form method="post" id="payform">
      <?= csrf_field() ?><input type="hidden" name="action" value="checkout"><?= once_field() ?>
      <label>Pago del cliente (<?= h(CURRENCY) ?>)</label>
      <input name="payment" id="payment" inputmode="decimal" autocomplete="off" style="width:100%">
      <p>Vuelto: <b id="change">0.00</b></p>
      <button <?= $lines ? '' : 'disabled' ?>>Cobrar y generar recibo</button>
    </form>

    <form method="post" style="margin-top:14px;border-top:1px solid var(--line);padding-top:10px">
      <?= csrf_field() ?><input type="hidden" name="action" value="fiar"><?= once_field() ?>
      <label>Vender a crédito (fiado) — nombre del cliente</label>
      <input name="cliente" maxlength="100" style="width:100%">
      <p><button class="sec" <?= $lines ? '' : 'disabled' ?>>Registrar fiado</button></p>
    </form>

    <form method="post" onsubmit="return confirm('¿Cancelar la venta y vaciar el carrito?')">
      <?= csrf_field() ?><input type="hidden" name="action" value="clear">
      <button class="bad sm" <?= $lines ? '' : 'disabled' ?>>Cancelar venta</button>
    </form>
  </section>
</div>
<script>
(function(){
  var total = <?= json_encode($total / 100) ?>, pay = document.getElementById('payment'), out = document.getElementById('change');
  pay.addEventListener('input', function(){
    var v = parseFloat(pay.value.replace(',', '.'));
    out.textContent = (isNaN(v) ? 0 : Math.max(0, v - total)).toFixed(2);
  });
})();
</script>
<?php page_footer();
