<?php
require 'config.php';
require 'includes/layout.php';

requireAuth();
$uid = currentUserId();

if (isset($_GET['logout'])) {
    header('Location: logout.php');
    exit;
}

$categories = productCategories();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token de seguridad inválido. Intenta nuevamente.');
        header('Location: dashboard.php');
        exit;
    }

    $action = $_POST['action'] ?? 'save';

    if ($action === 'seed_demo') {
        $stmtCount = $pdo->prepare('SELECT COUNT(*) FROM products WHERE user_id = ?');
        $stmtCount->execute([$uid]);
        if ((int)$stmtCount->fetchColumn() === 0) {
            seedStarterProductsForUser($pdo, $uid);
            setFlash('success', 'Se cargaron 8 productos de ejemplo en tu inventario personal.');
        }
        header('Location: dashboard.php');
        exit;
    }

    if ($action === 'delete') {
        $idToDelete = (int)($_POST['id'] ?? 0);
        if ($idToDelete > 0) {
            $stmt = $pdo->prepare('DELETE FROM products WHERE id = ? AND user_id = ?');
            $stmt->execute([$idToDelete, $uid]);
            setFlash('success', 'Producto eliminado de tu inventario.');
        }
        header('Location: dashboard.php');
        exit;
    }

    if ($action === 'adjust_stock') {
        $id = (int)($_POST['id'] ?? 0);
        $delta = (int)($_POST['delta'] ?? 0);
        if ($id > 0 && $delta !== 0) {
            $stmt = $pdo->prepare('UPDATE products SET stock = GREATEST(0, stock + ?) WHERE id = ? AND user_id = ?');
            $stmt->execute([$delta, $id, $uid]);
        }
        header('Location: dashboard.php?' . http_build_query([
            'q' => $_POST['return_q'] ?? '',
            'category' => $_POST['return_category'] ?? '',
            'low_stock' => $_POST['return_low_stock'] ?? '',
        ]));
        exit;
    }

    // Guardar o actualizar producto del usuario actual
    $id          = isset($_POST['id']) && $_POST['id'] !== '' ? (int)$_POST['id'] : null;
    $sku         = trim($_POST['sku'] ?? '');
    $name        = trim($_POST['name'] ?? '');
    $category    = trim($_POST['category'] ?? 'General');
    $description = trim($_POST['description'] ?? '');
    $price       = (float)($_POST['price'] ?? 0);
    $stock       = max(0, (int)($_POST['stock'] ?? 0));
    $minStock    = max(0, (int)($_POST['min_stock'] ?? 5));

    if ($name === '' || $price < 0) {
        setFlash('error', 'El nombre y un precio válido son obligatorios.');
        header('Location: dashboard.php' . ($id ? '?edit=' . $id : ''));
        exit;
    }

    if ($id) {
        $stmt = $pdo->prepare('
            UPDATE products
            SET sku = ?, name = ?, category = ?, description = ?, price = ?, stock = ?, min_stock = ?
            WHERE id = ? AND user_id = ?
        ');
        $stmt->execute([$sku ?: null, $name, $category, $description, $price, $stock, $minStock, $id, $uid]);
        setFlash('success', 'Producto actualizado correctamente.');
    } else {
        $stmt = $pdo->prepare('
            INSERT INTO products (user_id, sku, name, category, description, price, stock, min_stock)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ');
        $stmt->execute([$uid, $sku ?: null, $name, $category, $description, $price, $stock, $minStock]);
        setFlash('success', 'Producto agregado a tu inventario.');
    }
    header('Location: dashboard.php');
    exit;
}

// Total sin filtros para saber si el usuario aún no tiene productos
$stmtTotalAll = $pdo->prepare('SELECT COUNT(*) FROM products WHERE user_id = ?');
$stmtTotalAll->execute([$uid]);
$totalUserProducts = (int)$stmtTotalAll->fetchColumn();

// Filtros
$search = trim($_GET['q'] ?? '');
$selectedCategory = trim($_GET['category'] ?? '');
$onlyLowStock = !empty($_GET['low_stock']);

$sql = 'SELECT * FROM products WHERE user_id = ?';
$params = [$uid];

if ($search !== '') {
    $sql .= ' AND (name LIKE ? OR description LIKE ? OR sku LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($selectedCategory !== '') {
    $sql .= ' AND category = ?';
    $params[] = $selectedCategory;
}
if ($onlyLowStock) {
    $sql .= ' AND stock <= min_stock';
}
$sql .= ' ORDER BY id DESC';

$stmtProducts = $pdo->prepare($sql);
$stmtProducts->execute($params);
$products = $stmtProducts->fetchAll();

$editProduct = null;
if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    if ($editId > 0) {
        $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ? AND user_id = ?');
        $stmt->execute([$editId, $uid]);
        $editProduct = $stmt->fetch() ?: null;
    }
}

renderHeader('Inventario', 'inventario');
?>

<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Mi inventario</h1>
        <p class="text-sm text-slate-500 mt-0.5">Inventario privado de tu cuenta. Precios en pesos mexicanos (MXN).</p>
    </div>
    <div class="flex items-center gap-2">
        <?php if ($totalUserProducts === 0): ?>
            <form method="POST" action="dashboard.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="seed_demo">
                <button type="submit"
                        class="text-xs font-medium text-teal-800 bg-teal-50 hover:bg-teal-100 border border-teal-200 px-3 py-1.5 rounded-xl transition">
                    + Cargar 8 productos de ejemplo
                </button>
            </form>
        <?php endif; ?>
        <div class="text-xs text-slate-500 bg-white border border-slate-200/80 px-3 py-1.5 rounded-xl">
            Mostrando <strong class="text-slate-900"><?= count($products) ?></strong> producto(s)
        </div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
    <!-- Formulario agregar / editar -->
    <div class="bg-white border border-slate-200/80 rounded-2xl p-6 space-y-5">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100">
            <h2 class="text-sm font-semibold text-slate-900">
                <?= $editProduct ? 'Editar producto' : 'Nuevo producto' ?>
            </h2>
            <?php if ($editProduct): ?>
                <a href="dashboard.php" class="text-xs text-slate-400 hover:text-slate-800 transition">Cancelar</a>
            <?php endif; ?>
        </div>

        <form method="POST" action="dashboard.php" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= e((string)($editProduct['id'] ?? '')) ?>">

            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1.5">Nombre del producto</label>
                <input type="text" name="name" value="<?= e($editProduct['name'] ?? '') ?>" placeholder="Ej. Cloro Gel 1L" required
                       class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-sm focus:outline-none focus:bg-white focus:border-teal-600 transition">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1.5">Categoría</label>
                    <select name="category"
                            class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-sm focus:outline-none focus:bg-white focus:border-teal-600 transition">
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= e($cat) ?>" <?= ($editProduct['category'] ?? 'General') === $cat ? 'selected' : '' ?>>
                                <?= e($cat) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1.5">Código / SKU</label>
                    <input type="text" name="sku" value="<?= e($editProduct['sku'] ?? '') ?>" placeholder="CL-001"
                           class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-sm focus:outline-none focus:bg-white focus:border-teal-600 transition">
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1.5">Descripción</label>
                <textarea name="description" rows="2" placeholder="Detalles breves..."
                          class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-sm focus:outline-none focus:bg-white focus:border-teal-600 transition"><?= e($editProduct['description'] ?? '') ?></textarea>
            </div>

            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1.5">Precio (MXN)</label>
                    <input type="number" step="0.01" min="0" name="price" value="<?= e((string)($editProduct['price'] ?? '')) ?>" placeholder="0.00" required
                           class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-sm focus:outline-none focus:bg-white focus:border-teal-600 transition">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1.5">Stock</label>
                    <input type="number" min="0" name="stock" value="<?= e((string)($editProduct['stock'] ?? '0')) ?>" required
                           class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-sm focus:outline-none focus:bg-white focus:border-teal-600 transition">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1.5">Mínimo</label>
                    <input type="number" min="0" name="min_stock" value="<?= e((string)($editProduct['min_stock'] ?? '5')) ?>" required
                           class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-sm focus:outline-none focus:bg-white focus:border-teal-600 transition">
                </div>
            </div>

            <button type="submit"
                    class="w-full bg-teal-700 hover:bg-teal-800 text-white font-medium py-2.5 px-4 rounded-xl text-sm transition shadow-sm">
                <?= $editProduct ? 'Guardar cambios' : 'Agregar producto' ?>
            </button>
        </form>
    </div>

    <!-- Listado y filtros -->
    <div class="lg:col-span-2 space-y-4">
        <form method="GET" action="dashboard.php" class="bg-white border border-slate-200/80 rounded-2xl p-4 flex flex-wrap items-center gap-3">
            <div class="flex-1 min-w-[180px] relative">
                <input type="text" name="q" value="<?= e($search) ?>" placeholder="Buscar por nombre o SKU..."
                       class="w-full pl-9 pr-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-sm focus:outline-none focus:bg-white focus:border-teal-600 transition">
                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/>
                </svg>
            </div>

            <select name="category" onchange="this.form.submit()"
                    class="px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-sm text-slate-700 focus:outline-none focus:border-teal-600">
                <option value="">Todas las categorías</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= e($cat) ?>" <?= $selectedCategory === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
                <?php endforeach; ?>
            </select>

            <label class="inline-flex items-center gap-1.5 text-xs text-slate-600 cursor-pointer select-none px-2">
                <input type="checkbox" name="low_stock" value="1" <?= $onlyLowStock ? 'checked' : '' ?> onchange="this.form.submit()"
                       class="rounded border-slate-300 text-teal-700 focus:ring-teal-600">
                Stock bajo
            </label>

            <?php if ($search !== '' || $selectedCategory !== '' || $onlyLowStock): ?>
                <a href="dashboard.php" class="text-xs text-slate-400 hover:text-slate-900 transition">Limpiar</a>
            <?php endif; ?>
        </form>

        <div class="bg-white border border-slate-200/80 rounded-2xl overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-slate-100 text-[11px] font-medium text-slate-400 uppercase tracking-wider">
                            <th class="px-5 py-3.5">Producto</th>
                            <th class="px-4 py-3.5">Precio</th>
                            <th class="px-4 py-3.5">Existencia</th>
                            <th class="px-5 py-3.5 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-sm">
                        <?php if (empty($products)): ?>
                            <tr>
                                <td colspan="4" class="px-5 py-12 text-center text-slate-400 text-sm">
                                    <?= $totalUserProducts === 0
                                        ? 'Tu inventario está vacío. Agrega tu primer producto desde el formulario o carga los productos de ejemplo.'
                                        : 'No se encontraron productos con estos filtros.' ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($products as $p): ?>
                                <?php
                                $isLow = (int)$p['stock'] <= (int)$p['min_stock'];
                                $isZero = (int)$p['stock'] === 0;
                                ?>
                                <tr class="hover:bg-slate-50/70 transition">
                                    <td class="px-5 py-4">
                                        <div class="flex items-center gap-2">
                                            <span class="font-medium text-slate-900"><?= e($p['name']) ?></span>
                                            <span class="text-[10px] px-2 py-0.5 rounded-full bg-slate-100 text-slate-500"><?= e($p['category']) ?></span>
                                        </div>
                                        <div class="text-xs text-slate-400 mt-0.5 line-clamp-1">
                                            <?= $p['sku'] ? '<span class="font-mono text-slate-500">' . e($p['sku']) . '</span> · ' : '' ?>
                                            <?= e($p['description'] ?: 'Sin descripción') ?>
                                        </div>
                                    </td>
                                    <td class="px-4 py-4 font-medium text-slate-900 whitespace-nowrap">
                                        <?= formatPesos((float)$p['price']) ?>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1.5">
                                            <form method="POST" action="dashboard.php" class="inline">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                                <input type="hidden" name="action" value="adjust_stock">
                                                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                                <input type="hidden" name="delta" value="-1">
                                                <input type="hidden" name="return_q" value="<?= e($search) ?>">
                                                <input type="hidden" name="return_category" value="<?= e($selectedCategory) ?>">
                                                <input type="hidden" name="return_low_stock" value="<?= $onlyLowStock ? '1' : '' ?>">
                                                <button type="submit" title="Restar 1" class="w-6 h-6 rounded-md border border-slate-200 text-slate-500 hover:bg-slate-100 hover:text-slate-900 text-xs transition">−</button>
                                            </form>

                                            <span class="min-w-[3.2rem] text-center text-xs font-medium px-2 py-0.5 rounded-md <?= $isZero ? 'bg-rose-50 text-rose-700' : ($isLow ? 'bg-amber-50 text-amber-700' : 'bg-teal-50 text-teal-800') ?>">
                                                <?= (int)$p['stock'] ?>
                                            </span>

                                            <form method="POST" action="dashboard.php" class="inline">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                                <input type="hidden" name="action" value="adjust_stock">
                                                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                                <input type="hidden" name="delta" value="1">
                                                <input type="hidden" name="return_q" value="<?= e($search) ?>">
                                                <input type="hidden" name="return_category" value="<?= e($selectedCategory) ?>">
                                                <input type="hidden" name="return_low_stock" value="<?= $onlyLowStock ? '1' : '' ?>">
                                                <button type="submit" title="Sumar 1" class="w-6 h-6 rounded-md border border-slate-200 text-slate-500 hover:bg-slate-100 hover:text-slate-900 text-xs transition">+</button>
                                            </form>
                                        </div>
                                    </td>
                                    <td class="px-5 py-4 text-right whitespace-nowrap space-x-2">
                                        <a href="dashboard.php?edit=<?= (int)$p['id'] ?>"
                                           class="text-xs font-medium text-teal-700 hover:text-teal-900 transition">Editar</a>
                                        <form method="POST" action="dashboard.php" class="inline" onsubmit="return confirm('¿Eliminar este producto de tu inventario?')">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                            <button type="submit" class="text-xs font-medium text-rose-500 hover:text-rose-700 transition">Eliminar</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php renderFooter(); ?>
