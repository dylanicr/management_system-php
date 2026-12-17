<?php
/** Ajustes del sistema (nombre, logo, diseño del recibo). Se guardan en la tabla configuracion. */

const UPLOAD_DIR = __DIR__ . '/../uploads';

/** Valores por defecto de todo lo configurable. */
function settings_defaults(): array
{
    return [
        'store_name'       => STORE_NAME,
        'store_slogan'     => STORE_SLOGAN,
        'store_address'    => STORE_ADDRESS,
        'logo'             => '',
        'logo_login'       => '',
        'login_image'      => '',
        // Diseño del recibo
        'r_width'          => 80,          // ancho del papel en mm
        'r_font'           => 'mono',      // mono | sans | serif
        'r_font_size'      => 13,          // px
        'r_align'          => 'center',    // center | left (encabezado)
        'r_show_logo'      => 1,
        'r_logo_height'    => 60,          // px
        'r_show_name'      => 1,
        'r_show_slogan'    => 1,
        'r_show_address'   => 1,
        'r_phone'          => '',
        'r_header_extra'   => '',          // RUC, web, redes...
        'r_show_datetime'  => 1,
        'r_show_cashier'   => 1,
        'r_show_unit'      => 1,           // mostrar precio unitario
        'r_show_payment'   => 1,           // pago y vuelto
        'r_sep'            => 'dashed',    // dashed | dotted | solid | none
        'r_footer'         => '¡Gracias por su compra!',
    ];
}

const SETTING_BOOLS = ['r_show_logo', 'r_show_name', 'r_show_slogan', 'r_show_address', 'r_show_datetime',
                       'r_show_cashier', 'r_show_unit', 'r_show_payment'];

/** Limpia y valida un conjunto de ajustes (de un formulario o de la vista previa). */
function settings_sanitize(array $in, array $base): array
{
    $o = $base;
    $text = function (string $k, int $max) use ($in, &$o) {
        if (isset($in[$k])) {
            $v = trim(str_replace("\r", '', (string)$in[$k]));
            $o[$k] = mb_substr($v, 0, $max);
        }
    };
    $text('store_name', 60);
    if ($o['store_name'] === '') {
        $o['store_name'] = STORE_NAME;
    }
    $text('store_slogan', 120);
    $text('store_address', 200);
    $text('r_phone', 40);
    $text('r_header_extra', 200);
    $text('r_footer', 300);

    $num = function (string $k, int $min, int $max) use ($in, &$o) {
        if (isset($in[$k]) && is_numeric($in[$k])) {
            $o[$k] = max($min, min($max, (int)$in[$k]));
        }
    };
    $num('r_width', 40, 120);
    $num('r_font_size', 9, 20);
    $num('r_logo_height', 20, 160);

    $pick = function (string $k, array $allowed) use ($in, &$o) {
        if (isset($in[$k]) && in_array($in[$k], $allowed, true)) {
            $o[$k] = $in[$k];
        }
    };
    $pick('r_font', ['mono', 'sans', 'serif']);
    $pick('r_align', ['center', 'left']);
    $pick('r_sep', ['dashed', 'dotted', 'solid', 'none']);

    // Casillas: si el formulario viene marcado con _f, lo que no llega es "desmarcado".
    if (isset($in['_f'])) {
        foreach (SETTING_BOOLS as $k) {
            $o[$k] = empty($in[$k]) ? 0 : 1;
        }
    }
    return $o;
}

function settings_all(bool $reload = false): array
{
    static $cache = null;
    if ($cache === null || $reload) {
        ensure_tables();
        $cache = settings_defaults();
        $stored = [];
        foreach (db()->query('SELECT parametro, valor FROM configuracion')->fetchAll() as $r) {
            $stored[$r['parametro']] = $r['valor'];
        }
        $cache = settings_sanitize($stored, $cache);
        foreach (SETTING_BOOLS as $k) {          // casillas: solo cambian si están guardadas
            if (isset($stored[$k])) {
                $cache[$k] = $stored[$k] === '1' ? 1 : 0;
            }
        }
        foreach (['logo', 'logo_login', 'login_image'] as $k) {
            $cache[$k] = preg_match('/^logo_[a-f0-9]{12}\.(png|jpg|gif|webp)$/', $stored[$k] ?? '') ? $stored[$k] : '';
        }
    }
    return $cache;
}

function setting(string $key)
{
    return settings_all()[$key] ?? null;
}

function settings_save(array $s): void
{
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->exec('DELETE FROM configuracion');
    $ins = $pdo->prepare('INSERT INTO configuracion (parametro, valor) VALUES (?, ?)');
    foreach ($s as $k => $v) {
        $ins->execute([$k, (string)$v]);
    }
    $pdo->commit();
    settings_all(true);
}

/* ---------- Logo ---------- */
function logo_url(string $key = 'logo'): string
{
    $l = setting($key);
    return $l ? 'uploads/' . $l : '';
}

function logo_delete(string $file): void
{
    if (preg_match('/^logo_[a-f0-9]{12}\.(png|jpg|gif|webp)$/', $file)) {
        @unlink(UPLOAD_DIR . '/' . $file);
    }
}

/** Valida y guarda el logo subido. Devuelve el nombre de archivo nuevo o lanza RuntimeException. */
function logo_store(array $f): string
{
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('El logo es demasiado grande (máximo 2 MB).');
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('No se pudo subir el logo (código ' . $f['error'] . ').');
    }
    if ($f['size'] > 2 * 1024 * 1024) {
        throw new RuntimeException('El logo es demasiado grande (máximo 2 MB).');
    }
    if (!preg_match('/\.(png|jpe?g|gif|webp)$/i', (string)$f['name'])) {
        throw new RuntimeException('Extensión no permitida. Usa PNG, JPG, GIF o WEBP.');
    }
    $info = @getimagesize($f['tmp_name']);
    $ext = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
    if (!$info || !$ext) {
        throw new RuntimeException('El logo debe ser una imagen PNG, JPG, GIF o WEBP.');
    }
    if (!is_dir(UPLOAD_DIR) && !@mkdir(UPLOAD_DIR, 0775, true)) {
        throw new RuntimeException('No se pudo crear la carpeta uploads/.');
    }
    $name = 'logo_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], UPLOAD_DIR . '/' . $name)) {
        throw new RuntimeException('No se pudo guardar el logo en la carpeta uploads/.');
    }
    return $name;
}

/* ---------- Recibo ---------- */
function receipt_css(array $s): string
{
    $fonts = ['mono' => '"Courier New", monospace', 'sans' => 'Arial, Helvetica, sans-serif', 'serif' => 'Georgia, "Times New Roman", serif'];
    $sep = ['dashed' => '1px dashed #444', 'dotted' => '1px dotted #444', 'solid' => '1px solid #444', 'none' => '0'][$s['r_sep']];
    return '.rc{width:' . (int)$s['r_width'] . 'mm;max-width:100%;margin:0 auto;background:#fff;color:#000;padding:3mm;'
         . 'font-family:' . $fonts[$s['r_font']] . ';font-size:' . (int)$s['r_font_size'] . 'px;line-height:1.35}'
         . '.rc .hd{text-align:' . $s['r_align'] . '}.rc .hd>*{margin:2px 0}.rc .hd img{max-width:100%;height:' . (int)$s['r_logo_height'] . 'px;object-fit:contain}'
         . '.rc .nm{font-size:1.5em;font-weight:700}.rc hr{border:0;border-top:' . $sep . ';margin:6px 0}'
         . '.rc table{width:100%;border-collapse:collapse}.rc td,.rc th{padding:1px 0;vertical-align:top;border:0;text-align:left}'
         . '.rc .r{text-align:right}.rc .ft{text-align:center;margin-top:4px}'
         . '@page{size:' . (int)$s['r_width'] . 'mm auto;margin:0}'
         . '@media print{body{margin:0}.rc{width:100%;padding:2mm}}';
}

function render_receipt(array $r, array $s, string $logoSrc): string
{
    $o = '<style>' . receipt_css($s) . '</style><div class="rc"><div class="hd">';
    if ($s['r_show_logo'] && $logoSrc !== '') {
        $o .= '<div><img src="' . h($logoSrc) . '" alt="logo"></div>';
    }
    if ($s['r_show_name']) {
        $o .= '<div class="nm">' . h($s['store_name']) . '</div>';
    }
    if ($s['r_show_slogan'] && $s['store_slogan'] !== '') {
        $o .= '<div><i>' . h($s['store_slogan']) . '</i></div>';
    }
    if ($s['r_show_address'] && $s['store_address'] !== '') {
        $o .= '<div>' . h($s['store_address']) . '</div>';
    }
    if ($s['r_phone'] !== '') {
        $o .= '<div>Tel: ' . h($s['r_phone']) . '</div>';
    }
    if ($s['r_header_extra'] !== '') {
        $o .= '<div>' . h($s['r_header_extra']) . '</div>';
    }
    $o .= '</div><hr>';
    if ($s['r_show_datetime'] || $s['r_show_cashier']) {
        $bits = [];
        if ($s['r_show_datetime']) {
            $bits[] = h(date('d/m/Y H:i', strtotime($r['time'])));
        }
        if ($s['r_show_cashier']) {
            $bits[] = 'Atendió: ' . h($r['cashier']);
        }
        $o .= '<div>' . implode(' · ', $bits) . '</div><hr>';
    }
    $o .= '<table><tr><th>Cant.</th><th>Artículo</th>' . ($s['r_show_unit'] ? '<th class="r">P.Unit</th>' : '') . '<th class="r">Importe</th></tr>';
    foreach ($r['lines'] as $l) {
        $o .= '<tr><td>' . (int)$l['qty'] . '</td><td>' . h($l['name']) . '</td>'
            . ($s['r_show_unit'] ? '<td class="r">' . fmt_cents($l['unit']) . '</td>' : '')
            . '<td class="r">' . fmt_cents($l['total']) . '</td></tr>';
    }
    $o .= '</table><hr><table><tr><td>Total</td><td class="r"><b>' . h(CURRENCY) . ' ' . fmt_cents($r['total']) . '</b></td></tr>';
    if ($s['r_show_payment']) {
        $o .= '<tr><td>Pago</td><td class="r">' . fmt_cents($r['payment']) . '</td></tr>'
            . '<tr><td>Vuelto</td><td class="r">' . fmt_cents($r['change']) . '</td></tr>';
    }
    $o .= '</table>';
    if ($s['r_footer'] !== '') {
        $o .= '<hr><div class="ft">' . nl2br(h($s['r_footer'])) . '</div>';
    }
    return $o . '</div>';
}

function sample_receipt(): array
{
    $lines = [
        ['name' => 'Gaseosa Coca-Cola - Personal (500ml)', 'qty' => 2, 'unit' => 300, 'total' => 600],
        ['name' => 'Galletas Oreo - Paquete regular', 'qty' => 1, 'unit' => 200, 'total' => 200],
        ['name' => 'Leche Evaporada - Lata grande', 'qty' => 3, 'unit' => 400, 'total' => 1200],
    ];
    return ['lines' => $lines, 'total' => 2000, 'payment' => 2500, 'change' => 500, 'time' => date('Y-m-d H:i:s'), 'cashier' => 'admin'];
}
