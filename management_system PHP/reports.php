<?php
require __DIR__ . '/inc/bootstrap.php';
require_login(true);

$pdo = db();

/** Lee una fecha Y-m-d válida o devuelve la de respaldo. */
function read_date(?string $s, DateTime $fallback): DateTime
{
    $d = $s ? DateTime::createFromFormat('!Y-m-d', $s) : false;
    return ($d && $d->format('Y-m-d') === $s) ? $d : clone $fallback;
}

$today = new DateTime('today');

/* ----- Reembolso ----- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'refund') {
    $pdo->beginTransaction();
    $st = $pdo->prepare('SELECT producto, cantidad, estado, codigo_producto FROM historial_ventas WHERE codigo = ?' . for_update());
    $st->execute([(int)($_POST['id'] ?? 0)]);
    $sale = $st->fetch();
    if (!$sale || strcasecmp((string)$sale['estado'], 'Reembolsado') === 0) {
        $pdo->rollBack();
        flash('Artículo no encontrado o ya reembolsado.', 'err');
    } else {
        $pdo->prepare("UPDATE historial_ventas SET estado = 'Reembolsado' WHERE codigo = ?")->execute([(int)$_POST['id']]);

        // Devolver las unidades al inventario
        $pid = $sale['codigo_producto'];
        if ($pid === null) {   // ventas antiguas: buscar por el nombre guardado
            $matches = [];
            foreach ($pdo->query('SELECT codigo, nombre, marca, presentacion FROM productos') as $p) {
                if (etiqueta($p) === $sale['producto']) {
                    $matches[] = $p['codigo'];
                }
            }
            $pid = count($matches) === 1 ? $matches[0] : null;
        }
        $restored = false;
        if ($pid !== null) {
            $up = $pdo->prepare('UPDATE productos SET stock = stock + ? WHERE codigo = ?');
            $up->execute([(int)$sale['cantidad'], (int)$pid]);
            $restored = $up->rowCount() > 0;
        }
        $pdo->commit();
        if ($restored) {
            flash('Artículo reembolsado. Se devolvieron ' . (int)$sale['cantidad'] . ' unidad(es) al stock.');
        } else {
            flash('Artículo reembolsado, pero no se identificó el producto. Ajuste el stock en Inventario.', 'err');
        }
    }
    redirect('reports.php?tab=sales&from=' . urlencode((string)($_POST['from'] ?? '')) . '&to=' . urlencode((string)($_POST['to'] ?? '')));
}

$tab = ($_GET['tab'] ?? 'sales') === 'stock' ? 'stock' : 'sales';

/* ----- Rango de fechas ----- */
$from = read_date($_GET['from'] ?? null, $today);
$to   = read_date($_GET['to'] ?? null, $today);
if ($from > $to) {
    [$from, $to] = [$to, $from];
}
$fromS = $from->format('Y-m-d');
$toS   = $to->format('Y-m-d');
$rangeStart = $from->format('Y-m-d 00:00:00');
$rangeEnd   = (clone $to)->modify('+1 day')->format('Y-m-d 00:00:00');
$days = (int)$from->diff($to)->days + 1;

if ($tab === 'sales') {
    $st = $pdo->prepare('SELECT codigo, cantidad, producto, precio, precio_unitario, operacion, fecha_venta, estado FROM historial_ventas
                         WHERE fecha_venta >= ? AND fecha_venta < ? ORDER BY fecha_venta, codigo');
    $st->execute([$rangeStart, $rangeEnd]);
    $sales = $st->fetchAll();

}

page_header('Reportes', 'reports');
echo '<h1>Transacciones, análisis y reportes</h1>';
echo '<div class="tabs"><a class="btn ' . ($tab === 'sales' ? '' : 'sec') . '" href="reports.php?tab=sales">Historial de ventas</a>'
   . '<a class="btn ' . ($tab === 'stock' ? '' : 'sec') . '" href="reports.php?tab=stock">Estado del stock</a></div>';

/* ===================== Estado del stock ===================== */
if ($tab === 'stock') {
    $rows = $pdo->query('SELECT stock, nombre, marca, presentacion, categoria, precio FROM productos ORDER BY stock ASC, nombre')->fetchAll();
    $low = $out = 0;
    foreach ($rows as $r) {
        $s = (int)$r['stock'];
        if ($s === 0) { $out++; } elseif ($s <= LOW_STOCK) { $low++; }
    }
    echo '<div class="stats"><div class="stat">Productos<b>' . count($rows) . '</b></div>'
       . '<div class="stat">Stock bajo (≤ ' . LOW_STOCK . ')<b>' . $low . '</b></div>'
       . '<div class="stat">Agotados<b>' . $out . '</b></div></div>';
    echo '<section class="card"><table><tr><th class="n">Stock</th><th>Producto</th><th>Categoría</th><th>Estado</th><th class="n">Precio</th></tr>';
    foreach ($rows as $r) {
        $s = (int)$r['stock'];
        [$label, $cls] = $s === 0 ? ['Agotado', 'out'] : ($s <= LOW_STOCK ? ['Stock bajo', 'low'] : ['En stock', 'ok']);
        echo '<tr><td class="n">' . $s . '</td><td>' . h(etiqueta($r)) . '</td><td>' . h($r['categoria']) . '</td>'
           . '<td><span class="tag ' . $cls . '">' . $label . '</span></td><td class="n">' . h(money($r['precio'])) . '</td></tr>';
    }
    echo '</table></section>';
    page_footer();
    exit;
}

/* ===================== Historial de ventas por rango ===================== */
$total = $refunded = $units = $lines = 0;
$perDay = $perWeek = $perMonth = [];
foreach ($sales as $s) {
    $c = cents($s['precio']);
    if (strcasecmp($s['estado'], 'Reembolsado') === 0) {
        $refunded += $c;
        continue;
    }
    $t = new DateTime($s['fecha_venta']);
    $total += $c;
    $units += (int)$s['cantidad'];
    $lines++;
    $k = $t->format('Y-m-d');
    $perDay[$k] ??= ['lines' => 0, 'units' => 0, 'total' => 0];
    $perDay[$k]['lines']++;
    $perDay[$k]['units'] += (int)$s['cantidad'];
    $perDay[$k]['total'] += $c;
    $perWeek[$t->format('o-W')] = ($perWeek[$t->format('o-W')] ?? 0) + $c;
    $perMonth[$t->format('Y-m')] = ($perMonth[$t->format('Y-m')] ?? 0) + $c;
}
ksort($perDay);
$ops = [];
foreach ($sales as $s) {
    if ($s['estado'] !== 'Reembolsado') { $ops[$s['operacion'] ?: 'l' . $s['codigo']] = true; }
}
$avgDay   = $days ? (int)round($total / $days) : 0;
$avgWeek  = $perWeek ? (int)round(array_sum($perWeek) / count($perWeek)) : 0;
$avgMonth = $perMonth ? (int)round(array_sum($perMonth) / count($perMonth)) : 0;
$best = null;
foreach ($perDay as $k => $v) {
    if ($best === null || $v['total'] > $perDay[$best]['total']) {
        $best = $k;
    }
}

$mk = fn(DateTime $a, DateTime $b) => 'reports.php?tab=sales&from=' . $a->format('Y-m-d') . '&to=' . $b->format('Y-m-d');
$weekStart = (clone $today)->modify('monday this week');
$quick = [
    'Hoy'            => $mk($today, $today),
    'Ayer'           => $mk((clone $today)->modify('-1 day'), (clone $today)->modify('-1 day')),
    'Esta semana'    => $mk($weekStart, (clone $weekStart)->modify('+6 days')),
    'Últimos 7 días' => $mk((clone $today)->modify('-6 days'), $today),
    'Este mes'       => $mk(new DateTime($today->format('Y-m-01')), new DateTime($today->format('Y-m-t'))),
    'Mes pasado'     => $mk(new DateTime('first day of last month today'), new DateTime('last day of last month today')),
    'Este año'       => $mk(new DateTime($today->format('Y-01-01')), new DateTime($today->format('Y-12-31'))),
];
$fmtD = fn(string $d) => date('d/m/Y', strtotime($d));
?>
<form method="get" class="card">
  <input type="hidden" name="tab" value="sales">
  <div class="row">
    <div><label>Desde</label><input type="date" name="from" value="<?= h($fromS) ?>" required></div>
    <div><label>Hasta</label><input type="date" name="to" value="<?= h($toS) ?>" required></div>
    <button>Ver ventas</button>
  </div>
  <p class="noprint" style="margin:10px 0 0">Accesos rápidos:
    <?php foreach ($quick as $label => $url): ?><a class="btn sm sec" href="<?= h($url) ?>"><?= h($label) ?></a> <?php endforeach; ?>
  </p>
</form>

<p class="mute">Mostrando del <b><?= $fmtD($fromS) ?></b> al <b><?= $fmtD($toS) ?></b> (<?= $days ?> día<?= $days === 1 ? '' : 's' ?>). Los reembolsos no se suman.</p>
<div class="stats">
  <div class="stat">Operaciones<b><?= count($ops) ?></b></div>
  <div class="stat">Total vendido<b><?= h(CURRENCY) ?> <?= fmt_cents($total) ?></b></div>
  <div class="stat">Artículos vendidos<b><?= $units ?></b></div>
  <div class="stat">Promedio por día<b><?= h(CURRENCY) ?> <?= fmt_cents($avgDay) ?></b></div>
  <div class="stat">Promedio semanal<b><?= h(CURRENCY) ?> <?= fmt_cents($avgWeek) ?></b></div>
  <div class="stat">Promedio mensual<b><?= h(CURRENCY) ?> <?= fmt_cents($avgMonth) ?></b></div>
  <div class="stat">Mejor día<b><?= $best ? h($fmtD($best)) . ' · ' . fmt_cents($perDay[$best]['total']) : '—' ?></b></div>
  <div class="stat">Reembolsado<b><?= h(CURRENCY) ?> <?= fmt_cents($refunded) ?></b></div>
</div>

<?php if (count($perDay) > 1): ?>
<section class="card">
  <h2>Resumen por día</h2>
  <table>
    <tr><th>Fecha</th><th class="n">Líneas</th><th class="n">Artículos</th><th class="n">Total</th></tr>
    <?php foreach ($perDay as $d => $v): ?>
      <tr><td><?= h($fmtD($d)) ?></td><td class="n"><?= $v['lines'] ?></td><td class="n"><?= $v['units'] ?></td><td class="n"><?= h(CURRENCY) ?> <?= fmt_cents($v['total']) ?></td></tr>
    <?php endforeach; ?>
  </table>
</section>
<?php endif; ?>

<section class="card">
  <h2>Detalle de ventas</h2>
  <table>
    <tr><th>Fecha</th><th>Hora</th><th class="n">Cantidad</th><th>Producto</th><th class="n">P. unit.</th><th class="n">Importe</th><th>Estado</th><th class="noprint"></th></tr>
    <?php foreach ($sales as $s): $ref = strcasecmp($s['estado'], 'Reembolsado') === 0; $t = strtotime($s['fecha_venta']); ?>
      <tr class="<?= $ref ? 'refunded' : '' ?>">
        <td><?= h(date('d/m/Y', $t)) ?></td><td><?= h(date('H:i', $t)) ?></td>
        <td class="n"><?= (int)$s['cantidad'] ?></td><td><?= h($s['producto']) ?></td>
        <td class="n"><?= h(money($s['precio_unitario'] ?? $s['precio'] / max(1, (int)$s['cantidad']))) ?></td><td class="n"><?= h(money($s['precio'])) ?></td><td><?= $ref ? 'Reembolsado' : h($s['estado']) ?></td>
        <td class="n noprint"><?php if (!$ref): ?>
          <form method="post" onsubmit="return confirm('¿Marcar este artículo como reembolsado?')">
            <?= csrf_field() ?><input type="hidden" name="action" value="refund"><input type="hidden" name="id" value="<?= (int)$s['codigo'] ?>">
            <input type="hidden" name="from" value="<?= h($fromS) ?>"><input type="hidden" name="to" value="<?= h($toS) ?>"><button class="sm bad">Reembolsar</button></form>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$sales): ?><tr><td colspan="8" class="mute">No hay ventas en este rango de fechas.</td></tr><?php endif; ?>
  </table>
  <p class="noprint"><button class="sec" onclick="window.print()">Imprimir / Guardar PDF</button></p>
</section>
<?php page_footer();
