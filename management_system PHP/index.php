<?php
require __DIR__ . '/inc/bootstrap.php';

if (current_user()) {
    redirect('pos.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $user = trim((string)($_POST['usuario'] ?? ''));
    $pass = (string)($_POST['clave'] ?? '');
    $role = (string)($_POST['rol'] ?? '');

    if ($user === '' || $pass === '') {
        $error = 'Ingrese usuario y contraseña.';
    } else {
        $st = db()->prepare('SELECT codigo, usuario, clave, rol FROM usuarios WHERE usuario = ?');
        $st->execute([$user]);
        $acc = $st->fetch();
        $stored = (string)($acc['clave'] ?? '');
        // Compatible con el programa de escritorio (texto plano) y con contraseñas con hash.
        $ok = $acc && $acc['usuario'] === $user && (
            str_starts_with($stored, '$2y$') || str_starts_with($stored, '$argon')
                ? password_verify($pass, $stored)
                : hash_equals($stored, $pass)
        );
        if (!$ok) {
            $error = 'Usuario o contraseña incorrectos.';
        } elseif ($acc['rol'] !== $role) {
            $error = 'Su cuenta es de ' . $acc['rol'] . '. No puede iniciar sesión como ' . $role . '.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user'] = ['codigo' => (int)$acc['codigo'], 'usuario' => $acc['usuario'], 'rol' => $acc['rol']];
            $_SESSION['cart'] = [];
            redirect('pos.php');
        }
    }
}

page_header('Iniciar sesión', '');
?>
<div class="card login">
  <?php if (logo_url('login_image') !== ''): ?><img src="<?= h(logo_url('login_image')) ?>" alt="" style="width:100%;max-height:220px;object-fit:cover;border-radius:8px"><?php endif; ?>
  <?php $lg = logo_url('logo_login') ?: logo_url(); if ($lg !== ''): ?><p style="text-align:center"><img src="<?= h($lg) ?>" alt="logo" style="max-height:90px;max-width:100%"></p><?php endif; ?>
  <h1><?= h(setting('store_name')) ?></h1>
  <p class="mute"><?= h(setting('store_slogan')) ?></p>
  <?php if ($error): ?><div class="flash err"><?= h($error) ?></div><?php endif; ?>
  <form method="post" autocomplete="off">
    <?= csrf_field() ?>
    <label>Usuario</label><input name="usuario" required autofocus style="width:100%">
    <label>Contraseña</label><input name="clave" type="password" required style="width:100%">
    <label>Entrar como</label>
    <select name="rol" style="width:100%"><option>Administrador</option><option>Miembro</option></select>
    <p><button style="width:100%">Iniciar sesión</button></p>
  </form>
</div>
<?php page_footer();
