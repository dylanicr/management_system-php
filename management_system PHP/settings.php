<?php
require __DIR__ . '/inc/bootstrap.php';
require_login(true);

$cur = settings_all();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'reset_receipt') {
            $def = settings_defaults();
            $new = $cur;
            foreach ($def as $k => $v) {
                if (str_starts_with($k, 'r_')) {
                    $new[$k] = $v;
                }
            }
            settings_save($new);
            flash('El diseño del recibo volvió a los valores originales.');
            redirect('settings.php#recibo');
        }

        $new = settings_sanitize($_POST, $cur);
        $drop = [];
        foreach (['logo', 'logo_login', 'login_image'] as $k) {
            $new[$k] = empty($_POST['remove_' . $k]) ? $cur[$k] : '';
            if (isset($_FILES[$k]) && $_FILES[$k]['error'] !== UPLOAD_ERR_NO_FILE) {
                $new[$k] = logo_store($_FILES[$k]);
            }
            if ($cur[$k] !== '' && $cur[$k] !== $new[$k]) {
                $drop[] = $cur[$k];
            }
        }
        settings_save($new);
        array_map('logo_delete', $drop);
        flash('Configuración guardada.');
    } catch (RuntimeException $e) {
        flash($e->getMessage(), 'err');
    }
    redirect('settings.php');
}

$s = $cur;
$chk = fn(string $k) => $s[$k] ? 'checked' : '';
$sel = fn(string $k, string $v) => $s[$k] === $v ? 'selected' : '';

page_header('Configuración', 'settings');
?>
<h1>Configuración del sistema</h1>
<form method="post" enctype="multipart/form-data" id="cfg">
  <?= csrf_field() ?><input type="hidden" name="_f" value="1">
  <div class="grid2">
    <div>
      <section class="card">
        <h2>Identidad del sistema</h2>
        <label>Nombre del sistema / bodega</label>
        <input name="store_name" maxlength="60" required style="width:100%" value="<?= h($s['store_name']) ?>">
        <label>Eslogan (opcional)</label>
        <input name="store_slogan" maxlength="120" style="width:100%" value="<?= h($s['store_slogan']) ?>">
        <label>Dirección (sale en el recibo)</label>
        <input name="store_address" maxlength="200" style="width:100%" value="<?= h($s['store_address']) ?>">

        <?php foreach (['logo' => 'Logo principal (menú y recibo)', 'logo_login' => 'Logo de inicio de sesión', 'login_image' => 'Imagen de la pantalla de inicio de sesión'] as $k => $label): ?>
          <label><?= $label ?> (PNG, JPG, GIF o WEBP, máx. 2 MB)</label>
          <p><img id="v_<?= $k ?>" src="<?= h(logo_url($k)) ?>" alt="vista previa" <?= logo_url($k) === '' ? 'hidden' : '' ?> style="max-height:90px;max-width:100%"></p>
          <?php if (logo_url($k) !== ''): ?><label class="chk"><input type="checkbox" name="remove_<?= $k ?>" value="1"> Quitar</label><?php endif; ?>
          <input type="file" name="<?= $k ?>" accept="image/png,image/jpeg,image/gif,image/webp" onchange="var i=document.getElementById('v_<?= $k ?>');if(this.files[0]){i.src=URL.createObjectURL(this.files[0]);i.hidden=false}">
        <?php endforeach; ?>
      </section>

      <section class="card" id="recibo">
        <h2>Diseño del recibo</h2>
        <div class="opts">
          <div><label>Ancho del papel (mm)</label><input type="number" name="r_width" min="40" max="120" value="<?= (int)$s['r_width'] ?>"><div class="mute" style="font-size:12px">58 y 80 son los más comunes en impresoras térmicas</div></div>
          <div><label>Tipo de letra</label>
            <select name="r_font"><option value="mono" <?= $sel('r_font', 'mono') ?>>Máquina (Courier)</option><option value="sans" <?= $sel('r_font', 'sans') ?>>Moderna (Arial)</option><option value="serif" <?= $sel('r_font', 'serif') ?>>Clásica (Georgia)</option></select></div>
          <div><label>Tamaño de letra (px)</label><input type="number" name="r_font_size" min="9" max="20" value="<?= (int)$s['r_font_size'] ?>"></div>
          <div><label>Alineación del encabezado</label>
            <select name="r_align"><option value="center" <?= $sel('r_align', 'center') ?>>Centrado</option><option value="left" <?= $sel('r_align', 'left') ?>>Izquierda</option></select></div>
          <div><label>Línea separadora</label>
            <select name="r_sep"><option value="dashed" <?= $sel('r_sep', 'dashed') ?>>Guiones</option><option value="dotted" <?= $sel('r_sep', 'dotted') ?>>Puntos</option><option value="solid" <?= $sel('r_sep', 'solid') ?>>Continua</option><option value="none" <?= $sel('r_sep', 'none') ?>>Ninguna</option></select></div>
          <div><label>Altura del logo (px)</label><input type="number" name="r_logo_height" min="20" max="160" value="<?= (int)$s['r_logo_height'] ?>"></div>
        </div>

        <label>Teléfono (opcional)</label><input name="r_phone" maxlength="40" style="width:100%" value="<?= h($s['r_phone']) ?>">
        <label>Texto adicional en el encabezado (RUC, web, redes…)</label><input name="r_header_extra" maxlength="200" style="width:100%" value="<?= h($s['r_header_extra']) ?>">
        <label>Mensaje al pie</label><textarea name="r_footer" rows="2" maxlength="300" style="width:100%"><?= h($s['r_footer']) ?></textarea>

        <div class="opts" style="margin-top:6px">
          <label class="chk"><input type="checkbox" name="r_show_logo" value="1" <?= $chk('r_show_logo') ?>> Mostrar logo</label>
          <label class="chk"><input type="checkbox" name="r_show_name" value="1" <?= $chk('r_show_name') ?>> Mostrar nombre</label>
          <label class="chk"><input type="checkbox" name="r_show_slogan" value="1" <?= $chk('r_show_slogan') ?>> Mostrar eslogan</label>
          <label class="chk"><input type="checkbox" name="r_show_address" value="1" <?= $chk('r_show_address') ?>> Mostrar dirección</label>
          <label class="chk"><input type="checkbox" name="r_show_datetime" value="1" <?= $chk('r_show_datetime') ?>> Mostrar fecha y hora</label>
          <label class="chk"><input type="checkbox" name="r_show_cashier" value="1" <?= $chk('r_show_cashier') ?>> Mostrar quién atendió</label>
          <label class="chk"><input type="checkbox" name="r_show_unit" value="1" <?= $chk('r_show_unit') ?>> Mostrar precio unitario</label>
          <label class="chk"><input type="checkbox" name="r_show_payment" value="1" <?= $chk('r_show_payment') ?>> Mostrar pago y vuelto</label>
        </div>
      </section>

      <p><button>Guardar configuración</button>
        <button class="sec" type="submit" name="action" value="reset_receipt" formnovalidate
                onclick="return confirm('¿Volver el diseño del recibo a los valores originales?')">Restaurar diseño del recibo</button></p>
    </div>

    <aside>
      <section class="card" style="position:sticky;top:10px">
        <h2>Vista previa del recibo</h2>
        <p class="mute" style="font-size:13px;margin-top:0">Se actualiza al cambiar cualquier opción. El logo nuevo se ve después de guardar.</p>
        <iframe class="preview" id="prev" title="Vista previa"></iframe>
      </section>
    </aside>
  </div>
</form>
<script>
(function () {
  var f = document.getElementById('cfg'), p = document.getElementById('prev'), t;
  function update() {
    var q = new URLSearchParams();
    new FormData(f).forEach(function (v, k) {
      if (typeof v === 'string' && k !== 'csrf' && k !== 'action' && k.indexOf('remove_') !== 0) q.append(k, v);
    });
    q.append('preview', '1');
    p.src = 'receipt.php?' + q.toString();
  }
  f.addEventListener('input', function () { clearTimeout(t); t = setTimeout(update, 250); });
  f.addEventListener('change', update);
  update();
})();
</script>
<?php page_footer();
