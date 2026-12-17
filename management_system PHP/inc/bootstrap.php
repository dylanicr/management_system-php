<?php
declare(strict_types=1);

if (!defined('DB_DSN')) {
    require __DIR__ . '/../config.php';
}
date_default_timezone_set('America/Lima');
require_once __DIR__ . '/settings.php';

// Cookie propia: evita chocar con otras aplicaciones PHP de localhost que usan PHPSESSID.
session_name('MGMTSYSSESSID');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/*Base de datos*/
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(DB_DSN, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (PDOException $e) {
            http_response_code(500);
            exit('<h2>No se pudo conectar a la base de datos</h2><p>Revisa que MySQL esté encendido en XAMPP y los datos de <code>config.php</code>.</p>');
        }
    }
    return $pdo;
}

function is_mysql(): bool
{
    return db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
}

function for_update(): string
{
    return is_mysql() ? ' FOR UPDATE' : '';
}

/** Crea las tablas de fiados y proveedores si no existen (igual que el programa de escritorio). */
function ensure_tables(): void
{
    if (!empty($_SESSION['schema_v3'])) {
        return;
    }
    $pk = is_mysql() ? 'INT NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $tail = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS fiados (
        codigo $pk, cliente VARCHAR(100) NOT NULL, total DECIMAL(10,2) NOT NULL,
        abonado DECIMAL(10,2) NOT NULL DEFAULT 0.00, fecha DATETIME NOT NULL,
        fecha_pago DATETIME NULL, estado VARCHAR(20) NOT NULL DEFAULT 'Pendiente'
    )$tail");
    $pdo->exec("CREATE TABLE IF NOT EXISTS detalle_fiado (
        codigo $pk, codigo_fiado INT NOT NULL, producto VARCHAR(255) NOT NULL,
        cantidad INT NOT NULL, precio DECIMAL(10,2) NOT NULL,
        FOREIGN KEY (codigo_fiado) REFERENCES fiados(codigo) ON DELETE CASCADE
    )$tail");
    $pdo->exec("CREATE TABLE IF NOT EXISTS proveedores (
        codigo $pk, nombre VARCHAR(100) NOT NULL, empresa VARCHAR(100) NULL, telefono VARCHAR(30) NULL,
        correo VARCHAR(100) NULL, direccion VARCHAR(255) NULL, productos VARCHAR(255) NULL,
        notas VARCHAR(500) NULL, fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    )$tail");
    $pdo->exec("CREATE TABLE IF NOT EXISTS configuracion (
        parametro VARCHAR(64) NOT NULL PRIMARY KEY, valor TEXT NULL
    )$tail");
    $pdo->exec("CREATE TABLE IF NOT EXISTS abonos (codigo $pk, codigo_fiado INT NOT NULL, monto DECIMAL(10,2) NOT NULL,
        fecha DATETIME NOT NULL, usuario VARCHAR(255) NOT NULL, FOREIGN KEY (codigo_fiado) REFERENCES fiados(codigo) ON DELETE CASCADE)$tail");
    foreach (['productos' => ['marca' => 'VARCHAR(100) NULL', 'presentacion' => 'VARCHAR(150) NULL'],
              'historial_ventas' => ['precio_unitario' => 'DECIMAL(10,2) NULL', 'operacion' => 'VARCHAR(32) NULL', 'codigo_producto' => 'INT NULL'],
              'detalle_fiado' => ['codigo_producto' => 'INT NULL']] as $t => $cols) {
        foreach ($cols as $c => $def) {
            if (!$pdo->query("SHOW COLUMNS FROM $t LIKE '$c'")->fetch()) {
                $pdo->exec("ALTER TABLE $t ADD COLUMN $c $def");
            }
        }
    }
    $pdo->prepare("UPDATE configuracion SET valor = ? WHERE parametro = 'store_name' AND valor = ?")->execute(['MANAGEMENT SYSTEM', 'Slime' . ' Basket']);
    $_SESSION['schema_v3'] = true;
}

/* Utilidades*/
function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Céntimos (int) a partir de un valor decimal de la BD o del usuario. */
function cents($v): int
{
    return (int)round(((float)$v) * 100);
}

function fmt_cents(int $c): string
{
    return number_format($c / 100, 2, '.', ',');
}

/** Monto para guardar en la BD: sin separador de miles. */
function db_amount(int $c): string
{
    return number_format($c / 100, 2, '.', '');
}

function money($v): string
{
    return CURRENCY . ' ' . number_format((float)$v, 2, '.', ',');
}

/** Convierte "2,50" o "2.50" a céntimos; devuelve null si no es válido. */
function parse_cents(string $s): ?int
{
    $s = trim(str_replace(',', '.', $s));
    if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $s)) {
        return null;
    }
    return cents($s);
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function flash(string $msg, string $type = 'ok'): void
{
    $_SESSION['flash'][] = [$type, $msg];
}

/** Nombre completo de un producto: nombre, marca (si no está ya en el nombre) y presentación. */
function etiqueta(array $p): string
{
    $n = $p['nombre'];
    if (!empty($p['marca']) && mb_stripos($n, $p['marca']) === false) {
        $n .= ' ' . $p['marca'];
    }
    return empty($p['presentacion']) ? $n : $n . ' - ' . $p['presentacion'];
}

/* Token de un solo uso: evita registrar dos veces la misma operación. */
function once_field(): string
{
    $_SESSION['once'] ??= bin2hex(random_bytes(16));
    return '<input type="hidden" name="once" value="' . $_SESSION['once'] . '">';
}

function once_check(): void
{
    if (!isset($_SESSION['once']) || !hash_equals($_SESSION['once'], (string)($_POST['once'] ?? ''))) {
        throw new RuntimeException('Esta operación ya fue enviada. Revisa el historial antes de repetirla.');
    }
}

/* ---------- CSRF ---------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_check(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $ok = isset($_POST['csrf']) && hash_equals($_SESSION['csrf'] ?? '', (string)$_POST['csrf']);
        if (!$ok) {
            http_response_code(400);
            exit('Solicitud no válida (token de seguridad). Vuelve atrás y recarga la página.');
        }
    }
}

/* ---------- Sesión / roles ---------- */
function current_user(): ?array
{
    $u = $_SESSION['user'] ?? null;
    // Solo es válido si tiene los tres datos que guarda el login de esta app.
    return (is_array($u) && isset($u['codigo'], $u['usuario'], $u['rol'])) ? $u : null;
}

function is_admin(): bool
{
    return (current_user()['rol'] ?? '') === 'Administrador';
}

function require_login(bool $adminOnly = false): void
{
    if (!current_user()) {
        redirect('index.php');
    }
    ensure_tables();
    csrf_check();
    if ($adminOnly && !is_admin()) {
        http_response_code(403);
        page_header('Acceso denegado', '');
        echo '<div class="card"><h2>Acceso denegado</h2><p>Esta sección es solo para cuentas de <b>Administrador</b>.</p></div>';
        page_footer();
        exit;
    }
}

/* ---------- Plantilla ---------- */
function brand_html(): string
{
    $logo = logo_url();
    return ($logo !== '' ? '<img src="' . h($logo) . '" alt="" class="brand-logo">' : '') . '<span>' . h(setting('store_name')) . '</span>';
}

function page_header(string $title, string $active): void
{
    $u = current_user();
    $links = [
        'pos'         => ['pos.php', 'Punto de venta', false],
        'products'    => ['products.php', 'Productos', true],
        'inventory'   => ['inventory.php', 'Inventario', true],
        'reports'     => ['reports.php', 'Reportes', true],
        'fiados'      => ['fiados.php', 'Fiados', false],
        'proveedores' => ['proveedores.php', 'Proveedores', false],
        'usuarios' => ['usuarios.php', 'Usuarios', true],
        'settings'    => ['settings.php', 'Configuración', true],
    ];
    $name = (string)setting('store_name');
    $logo = logo_url();
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . h($title) . ' · ' . h($name) . '</title>';
    if ($logo !== '') {
        echo '<link rel="icon" href="' . h($logo) . '">';
    }
    echo '<link rel="stylesheet" href="assets/style.css"></head><body' . ($u ? ' class="app"' : '') . '>';
    if ($u) {
        echo '<header class="top"><div class="brand">' . brand_html() . '</div><nav>';
        foreach ($links as $key => [$href, $label, $adminOnly]) {
            if ($adminOnly && !is_admin()) {
                continue;
            }
            echo '<a href="' . $href . '"' . ($key === $active ? ' class="on"' : '') . '>' . h($label) . '</a>';
        }
        echo '</nav><div class="user">' . h($u['usuario']) . ' (' . h($u['rol']) . ') · <a href="logout.php">Cerrar sesión</a></div></header>';
    }
    echo '<main>';
    foreach ($_SESSION['flash'] ?? [] as [$type, $msg]) {
        echo '<div class="flash ' . h($type) . '">' . h($msg) . '</div>';
    }
    unset($_SESSION['flash']);
}

function page_footer(): void
{
    echo '</main></body></html>';
}
