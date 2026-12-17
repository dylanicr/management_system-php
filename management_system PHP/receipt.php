<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();

$s = settings_all();

/* Vista previa para la pantalla de Configuración (solo Admin): usa los valores del formulario sin guardarlos. */
if (isset($_GET['preview'])) {
    if (!is_admin()) {
        http_response_code(403);
        exit;
    }
    $s = settings_sanitize($_GET, $s);
    $logo = logo_url();
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<style>body{margin:0;padding:14px;background:#e9edf5}</style></head><body>'
       . render_receipt(sample_receipt(), $s, $logo)
       . '</body></html>';
    exit;
}

$r = $_SESSION['receipt'] ?? null;
if (!$r) {
    redirect('pos.php');
}
page_header('Recibo', 'pos');
?>
<p class="noprint"><button onclick="window.print()">Imprimir / Guardar PDF</button>
  <a class="btn sec" href="pos.php">Nueva venta</a>
  <?php if (is_admin()): ?><a class="btn sec" href="settings.php#recibo">Editar diseño del recibo</a><?php endif; ?></p>
<?= render_receipt($r, $s, logo_url()) ?>
<?php page_footer();
