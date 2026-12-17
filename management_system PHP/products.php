
<?php
require __DIR__ . '/inc/bootstrap.php';
require_login(true);

$pdo = db();
$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'delete') {
            $pdo->prepare('DELETE FROM productos WHERE codigo = ?')
                ->execute([(int)$_POST['id']]);

            flash('Producto eliminado.');
            redirect('products.php');
        }

        $id    = (int)($_POST['id'] ?? 0);
        $name  = trim((string)($_POST['name'] ?? ''));
        $price = parse_cents((string)($_POST['price'] ?? ''));
        $class = trim((string)($_POST['class_new'] ?? ''))
            ?: trim((string)($_POST['class'] ?? ''));

        $marca = trim((string)($_POST['marca'] ?? ''));
        $pres  = trim((string)($_POST['presentacion'] ?? ''));

        if (mb_strlen($marca) > 100 || mb_strlen($pres) > 100) {
            throw new RuntimeException('Marca o presentación demasiado largas.');
        }

        $stock = max(0, (int)($_POST['stock'] ?? 0));

        if ($name === '' || $class === '') {
            throw new RuntimeException('Todos los campos deben estar completos.');
        }

        if (mb_strlen($name) > 255 || mb_strlen($class) > 255) {
            throw new RuntimeException('Nombre o categoría demasiado largos.');
        }

        if ($price === null || $price <= 0) {
            throw new RuntimeException('El precio debe ser mayor que 0.');
        }

        $dup = $pdo->prepare(
            "SELECT COUNT(*) FROM productos
             WHERE nombre = ?
             AND COALESCE(marca, '') = ?
             AND COALESCE(presentacion, '') = ?
             AND codigo <> ?"
        );

        $dup->execute([$name, $marca, $pres, $id]);

        if ((int)$dup->fetchColumn() > 0) {
            throw new RuntimeException(
                'Ya existe un producto con ese nombre, marca y presentación.'
            );
        }

        if ($id > 0) {
            $pdo->prepare(
                'UPDATE productos
                 SET nombre = ?, precio = ?, categoria = ?,
                     marca = ?, presentacion = ?
                 WHERE codigo = ?'
            )->execute([
                $name,
                db_amount($price),
                $class,
                $marca,
                $pres,
                $id
            ]);

            flash('Producto actualizado.');

        } else {
            $pdo->prepare(
                'INSERT INTO productos
                 (nombre, precio, categoria, stock, marca, presentacion)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([
                $name,
                db_amount($price),
                $class,
                $stock,
                $marca,
                $pres
            ]);

            flash('Producto agregado.');
        }

        redirect('products.php');

    } catch (RuntimeException $e) {
        flash($e->getMessage(), 'err');

        redirect(
            'products.php' .
            ((int)($_POST['id'] ?? 0)
                ? '?edit=' . (int)$_POST['id']
                : '')
        );
    }
}

// Búsqueda de productos
$q = trim((string)($_GET['q'] ?? ''));

$st = $pdo->prepare(
    "SELECT * FROM productos
     WHERE LOWER(CONCAT_WS(' ', codigo, nombre, marca, presentacion))
     LIKE ?
     ORDER BY categoria, nombre"
);

$st->execute(['%' . mb_strtolower($q) . '%']);
$rows = $st->fetchAll();

// Categorías existentes
$cats = $pdo->query(
    'SELECT DISTINCT categoria
     FROM productos
     WHERE categoria IS NOT NULL
     ORDER BY categoria'
)->fetchAll(PDO::FETCH_COLUMN);

// Producto seleccionado para editar
$edit = null;

if ($editId) {
    $e = $pdo->prepare('SELECT * FROM productos WHERE codigo = ?');
    $e->execute([$editId]);
    $edit = $e->fetch() ?: null;
}

page_header('Productos', 'products');
?>

<div class="products-page">

    <div class="products-heading">
        <div>
            <h1>Administrar productos</h1>
            <p>Gestiona los productos y mantén actualizado tu inventario.</p>
        </div>

        <div class="products-counter">
            <span>Total de productos</span>
            <strong><?= count($rows) ?></strong>
        </div>
    </div>

    <div class="products-layout">

        <!-- LISTADO DE PRODUCTOS -->
        <section class="card products-list-card">

            <div class="products-section-heading">
                <div>
                    <h2>Lista de productos</h2>
                    <p>Consulta y administra los artículos registrados.</p>
                </div>
            </div>

            <form method="get" class="products-search">

                <div class="search-field">
                    <label for="search-product">Buscar producto</label>

                    <input
                        type="text"
                        id="search-product"
                        name="q"
                        placeholder="Código, nombre, marca..."
                        value="<?= h($q) ?>"
                    >
                </div>

                <button type="submit">
                    Buscar
                </button>

                <?php if ($q !== ''): ?>
                    <a href="products.php" class="btn sec">
                        Limpiar
                    </a>
                <?php endif; ?>

            </form>

            <div class="products-table-wrapper">

                <table class="products-table">

                    <thead>
                        <tr>
                            <th>Código</th>
                            <th>Producto</th>
                            <th>Marca</th>
                            <th>Presentación</th>
                            <th>Categoría</th>
                            <th>Creado</th>
                            <th class="n">Precio</th>
                            <th class="n">Stock</th>
                            <th class="actions-column">Acciones</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($rows as $r): ?>

                        <tr class="<?= $edit && $edit['codigo'] == $r['codigo'] ? 'sel' : '' ?>">

                            <td class="product-code">
                                #<?= (int)$r['codigo'] ?>
                            </td>

                            <td class="product-name">
                                <?= h($r['nombre']) ?>
                            </td>

                            <td><?= h($r['marca'] ?: '—') ?></td>

                            <td><?= h($r['presentacion'] ?: '—') ?></td>

                            <td>
                                <span class="category-label">
                                    <?= h($r['categoria']) ?>
                                </span>
                            </td>

                            <td>
                                <?= h(date('d/m/Y', strtotime($r['fecha_creacion']))) ?>
                            </td>

                            <td class="n product-price">
                                <?= h(money($r['precio'])) ?>
                            </td>

                            <td class="n">
                                <span class="stock-label">
                                    <?= (int)$r['stock'] ?>
                                </span>
                            </td>

                            <td class="product-actions">

                                <a
                                    class="btn sm sec"
                                    href="products.php?edit=<?= (int)$r['codigo'] ?>"
                                >
                                    Editar
                                </a>

                                <form
                                    method="post"
                                    onsubmit="return confirm('¿Estás seguro de eliminar este producto?')"
                                >
                                    <?= csrf_field() ?>

                                    <input type="hidden" name="action" value="delete">

                                    <input
                                        type="hidden"
                                        name="id"
                                        value="<?= (int)$r['codigo'] ?>"
                                    >

                                    <button type="submit" class="sm bad">
                                        Eliminar
                                    </button>
                                </form>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <?php if (!$rows): ?>

                        <tr>
                            <td colspan="9" class="empty-products">
                                <strong>No se encontraron productos.</strong>
                                <span>Intenta realizar otra búsqueda.</span>
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>
                </table>

            </div>

            <div class="products-table-footer">
                Mostrando <?= count($rows) ?> producto(s).
            </div>

        </section>


        <!-- FORMULARIO DE PRODUCTOS -->
        <section class="card products-form-card">

            <div class="products-section-heading">
                <div>
                    <h2>
                        <?= $edit ? 'Editar producto' : 'Agregar producto' ?>
                    </h2>

                    <p>
                        <?= $edit
                            ? 'Modifica la información del producto seleccionado.'
                            : 'Completa los datos para registrar un nuevo artículo.' ?>
                    </p>
                </div>
            </div>

            <form method="post" class="product-form">

                <?= csrf_field() ?>

                <input
                    type="hidden"
                    name="id"
                    value="<?= $edit ? (int)$edit['codigo'] : 0 ?>"
                >

                <div class="form-group">
                    <label for="product-name">Nombre del producto *</label>

                    <input
                        type="text"
                        id="product-name"
                        name="name"
                        required
                        maxlength="255"
                        placeholder="Ej. Agua mineral"
                        value="<?= h($edit['nombre'] ?? '') ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="product-brand">Marca</label>

                    <input
                        type="text"
                        id="product-brand"
                        name="marca"
                        maxlength="100"
                        placeholder="Ej. Socosani"
                        value="<?= h($edit['marca'] ?? '') ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="product-presentation">Presentación</label>

                    <input
                        type="text"
                        id="product-presentation"
                        name="presentacion"
                        maxlength="100"
                        placeholder="Ej. Botella de 625 ml"
                        value="<?= h($edit['presentacion'] ?? '') ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="product-price">
                        Precio unitario (<?= h(CURRENCY) ?>) *
                    </label>

                    <input
                        type="number"
                        id="product-price"
                        name="price"
                        required
                        min="0.01"
                        step="0.01"
                        placeholder="0.00"
                        value="<?= $edit
                            ? h(number_format((float)$edit['precio'], 2, '.', ''))
                            : '' ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="product-category">Categoría *</label>

                    <select
                        id="product-category"
                        name="class"
                    >
                        <option value="">Seleccionar categoría</option>

                        <?php foreach ($cats as $c): ?>

                            <option
                                value="<?= h($c) ?>"
                                <?= ($edit['categoria'] ?? '') === $c ? 'selected' : '' ?>
                            >
                                <?= h($c) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label for="new-category">O crear una categoría nueva</label>

                    <input
                        type="text"
                        id="new-category"
                        name="class_new"
                        maxlength="255"
                        placeholder="Escribe una nueva categoría"
                    >
                </div>

                <?php if (!$edit): ?>

                    <div class="form-group">
                        <label for="initial-stock">Stock inicial</label>

                        <input
                            type="number"
                            id="initial-stock"
                            name="stock"
                            min="0"
                            value="0"
                        >
                    </div>

                <?php endif; ?>

                <div class="form-actions">

                    <button type="submit" class="product-submit">
                        <?= $edit ? 'Guardar cambios' : 'Agregar producto' ?>
                    </button>

                    <?php if ($edit): ?>

                        <a href="products.php" class="btn sec cancel-button">
                            Cancelar
                        </a>

                    <?php endif; ?>

                </div>

                <p class="required-note">
                    * Los campos marcados son obligatorios.
                </p>

            </form>

        </section>

    </div>

</div>

<?php page_footer(); ?>

