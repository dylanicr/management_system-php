<?php
require __DIR__ . '/inc/bootstrap.php';
require_login(true);

$pdo = db();

function stock_status(int $s): array
{
    if ($s === 0) {
        return ['Agotado', 'out'];
    }
    return $s <= LOW_STOCK ? ['Stock bajo', 'low'] : ['En stock', 'ok'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $n  = (int)($_POST['amount'] ?? 0);
    $action = $_POST['action'] ?? '';
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT stock FROM productos WHERE codigo = ?' . for_update());
        $st->execute([$id]);
        $cur = $st->fetchColumn();
        if ($cur === false) {
            throw new RuntimeException('El producto ya no existe.');
        }
        $cur = (int)$cur;
        if ($n < 0 || ($action !== 'set' && $n === 0)) {
            throw new RuntimeException('Ingrese una cantidad válida.');
        }
        $new = match ($action) {
            'set' => $n,
            'add' => $cur + $n,
            'sub' => $cur - $n,
            default => throw new RuntimeException('Acción no válida.'),
        };
        if ($new < 0) {
            throw new RuntimeException("No se puede quitar $n: solo hay $cur en stock.");
        }
        $pdo->prepare('UPDATE productos SET stock = ? WHERE codigo = ?')->execute([$new, $id]);
        $pdo->commit();
        flash("Stock actualizado: $cur → $new.");
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash($e->getMessage(), 'err');
    }
    redirect('inventory.php' . (!empty($_POST['keep']) ? '?' . $_POST['keep'] : ''));
}

$q = trim((string)($_GET['q'] ?? ''));
$f = (string)($_GET['f'] ?? '');
$sql = 'SELECT codigo, nombre, marca, presentacion, categoria, stock FROM productos WHERE LOWER(CONCAT_WS(\' \', codigo, nombre, marca, presentacion)) LIKE ?';
if ($f === 'low') {
    $sql .= ' AND stock > 0 AND stock <= ' . (int)LOW_STOCK;
} elseif ($f === 'out') {
    $sql .= ' AND stock = 0';
}
$sql .= ' ORDER BY categoria, nombre';
$st = $pdo->prepare($sql);
$st->execute(['%' . mb_strtolower($q) . '%']);
$rows = $st->fetchAll();
$keep = http_build_query(array_filter(['q' => $q, 'f' => $f]));

page_header('Inventario', 'inventory');
?>
<h1>Administrar inventario</h1>
<section class="card">
  <form method="get" class="row">
    <div><label>Buscar</label><input name="q" value="<?= h($q) ?>"></div>
    <div><label>Mostrar</label><select name="f" onchange="this.form.submit()">
      <option value="">Todos</option><option value="low" <?= $f === 'low' ? 'selected' : '' ?>>Stock bajo</option>
      <option value="out" <?= $f === 'out' ? 'selected' : '' ?>>Agotados</option></select></div>
    <button>Filtrar</button>
  </form>
  <table style="margin-top:12px">
    <tr><th>ID</th><th>Producto</th><th>Categoría</th><th class="n">Stock</th><th>Estado</th><th>Modificar</th></tr>
    <?php foreach ($rows as $r): [$label, $cls] = stock_status((int)$r['stock']); ?>
      <tr>
        <td class="mute"><?= (int)$r['codigo'] ?></td><td><?= h(etiqueta($r)) ?></td><td><?= h($r['categoria']) ?></td>
        <td class="n"><b><?= (int)$r['stock'] ?></b></td><td><span class="tag <?= $cls ?>"><?= $label ?></span></td>
        <td>
          <form method="post" class="row" style="flex-wrap:nowrap;gap:4px">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['codigo'] ?>"><input type="hidden" name="keep" value="<?= h($keep) ?>">
            <input type="number" name="amount" min="0" value="1">
            <button class="sm" name="action" value="add" title="Sumar al stock">+ Agregar</button>
            <button class="sm sec" name="action" value="sub" title="Restar del stock">− Quitar</button>
            <button class="sm sec" name="action" value="set" title="Fijar el stock a esta cantidad">= Fijar</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="mute">Sin resultados.</td></tr><?php endif; ?>
  </table>
</section>
<?php page_footer();
