<?php
require 'config.php';
require 'includes/layout.php';

requireAuth();
$uid = currentUserId();

// KPIs estrictamente de la cuenta actual
$stmtToday = $pdo->prepare("
    SELECT COUNT(*) AS cnt, COALESCE(SUM(total_amount), 0) AS total
    FROM sales
    WHERE user_id = ? AND DATE(created_at) = CURDATE()
");
$stmtToday->execute([$uid]);
$todayStats = $stmtToday->fetch();

$stmtMonth = $pdo->prepare("
    SELECT COUNT(*) AS cnt, COALESCE(SUM(total_amount), 0) AS total
    FROM sales
    WHERE user_id = ? AND YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE())
");
$stmtMonth->execute([$uid]);
$monthStats = $stmtMonth->fetch();

$stmtInv = $pdo->prepare("
    SELECT COUNT(*) AS total_products,
           COALESCE(SUM(stock), 0) AS total_units,
           COALESCE(SUM(price * stock), 0) AS inventory_value,
           COALESCE(SUM(CASE WHEN stock <= min_stock THEN 1 ELSE 0 END), 0) AS low_stock_count
    FROM products
    WHERE user_id = ?
");
$stmtInv->execute([$uid]);
$inventoryStats = $stmtInv->fetch();

$stmtLow = $pdo->prepare("
    SELECT id, sku, name, category, stock, min_stock
    FROM products
    WHERE user_id = ? AND stock <= min_stock
    ORDER BY stock ASC, name ASC
    LIMIT 6
");
$stmtLow->execute([$uid]);
$lowStockProducts = $stmtLow->fetchAll();

$stmtRecent = $pdo->prepare("
    SELECT id, customer_name, payment_method, total_amount, created_at
    FROM sales
    WHERE user_id = ?
    ORDER BY id DESC
    LIMIT 6
");
$stmtRecent->execute([$uid]);
$recentSales = $stmtRecent->fetchAll();

$stmtTop = $pdo->prepare("
    SELECT COALESCE(NULLIF(si.product_name, ''), p.name, 'Producto eliminado') AS name,
           SUM(si.quantity) AS units_sold,
           SUM(si.subtotal) AS revenue
    FROM sale_items si
    INNER JOIN sales s ON si.sale_id = s.id
    LEFT JOIN products p ON si.product_id = p.id
    WHERE s.user_id = ?
    GROUP BY name
    ORDER BY units_sold DESC
    LIMIT 5
");
$stmtTop->execute([$uid]);
$topProducts = $stmtTop->fetchAll();

renderHeader('Resumen', 'resumen');
?>

<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-2xl font-semibold tracking-tight text-slate-900">
            Hola, <?= e($_SESSION['full_name'] ?: $_SESSION['email']) ?>
        </h1>
        <p class="text-sm text-slate-500 mt-0.5">Resumen privado de tu inventario y tus ventas.</p>
    </div>
    <div class="flex items-center gap-2">
        <a href="dashboard.php"
           class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 px-3.5 py-2 rounded-xl transition">
            <span>Mi inventario</span>
        </a>
        <a href="ventas.php"
           class="inline-flex items-center gap-1.5 text-sm font-medium text-white bg-teal-700 hover:bg-teal-800 px-4 py-2 rounded-xl transition shadow-sm">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
            </svg>
            <span>Nueva venta</span>
        </a>
    </div>
</div>

<!-- KPI Cards -->
<section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="bg-white border border-slate-200/80 rounded-2xl p-5">
        <div class="text-xs font-medium text-slate-500">Ventas de hoy</div>
        <div class="text-xl font-semibold tracking-tight text-slate-900 mt-2"><?= formatPesos((float)$todayStats['total']) ?></div>
        <div class="text-xs text-slate-400 mt-1"><?= (int)$todayStats['cnt'] ?> transacción(es)</div>
    </div>

    <div class="bg-white border border-slate-200/80 rounded-2xl p-5">
        <div class="text-xs font-medium text-slate-500">Ingresos del mes</div>
        <div class="text-xl font-semibold tracking-tight text-slate-900 mt-2"><?= formatPesos((float)$monthStats['total']) ?></div>
        <div class="text-xs text-slate-400 mt-1"><?= (int)$monthStats['cnt'] ?> ventas acumuladas</div>
    </div>

    <div class="bg-white border border-slate-200/80 rounded-2xl p-5">
        <div class="text-xs font-medium text-slate-500">Valor en inventario</div>
        <div class="text-xl font-semibold tracking-tight text-slate-900 mt-2"><?= formatPesos((float)$inventoryStats['inventory_value']) ?></div>
        <div class="text-xs text-slate-400 mt-1"><?= (int)$inventoryStats['total_products'] ?> productos · <?= (int)$inventoryStats['total_units'] ?> uds.</div>
    </div>

    <div class="bg-white border border-slate-200/80 rounded-2xl p-5">
        <div class="text-xs font-medium text-slate-500">Alertas de stock bajo</div>
        <div class="text-xl font-semibold tracking-tight mt-2 <?= (int)$inventoryStats['low_stock_count'] > 0 ? 'text-amber-600' : 'text-teal-700' ?>">
            <?= (int)$inventoryStats['low_stock_count'] ?>
        </div>
        <div class="text-xs text-slate-400 mt-1">
            <?= (int)$inventoryStats['low_stock_count'] > 0 ? 'Productos por reabastecer' : 'Todo el stock saludable' ?>
        </div>
    </div>
</section>

<section class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Últimas ventas -->
    <div class="lg:col-span-2 bg-white border border-slate-200/80 rounded-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <h2 class="text-sm font-semibold text-slate-900">Últimas ventas</h2>
            <a href="historial.php" class="text-xs font-medium text-teal-700 hover:text-teal-800 transition">Ver historial →</a>
        </div>
        <?php if (empty($recentSales)): ?>
            <div class="p-10 text-center space-y-2">
                <p class="text-sm text-slate-500">Aún no hay ventas registradas en tu cuenta.</p>
                <a href="ventas.php" class="inline-block text-xs font-medium text-teal-700 underline">Registrar la primera venta</a>
            </div>
        <?php else: ?>
            <div class="divide-y divide-slate-100">
                <?php foreach ($recentSales as $sale): ?>
                    <div class="px-5 py-3.5 flex items-center justify-between gap-4 hover:bg-slate-50/70 transition">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="text-sm font-medium text-slate-900">Ticket #<?= (int)$sale['id'] ?></span>
                                <span class="text-[11px] px-2 py-0.5 rounded-full bg-slate-100 text-slate-600"><?= e($sale['payment_method']) ?></span>
                            </div>
                            <div class="text-xs text-slate-400 mt-0.5 truncate">
                                <?= $sale['customer_name'] ? e($sale['customer_name']) . ' · ' : 'Público general · ' ?>
                                <?= date('d/m H:i', strtotime($sale['created_at'])) ?>
                            </div>
                        </div>
                        <div class="text-sm font-semibold text-slate-900 shrink-0">
                            <?= formatPesos((float)$sale['total_amount']) ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Stock bajo y más vendidos -->
    <div class="space-y-6">
        <div class="bg-white border border-slate-200/80 rounded-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                <h2 class="text-sm font-semibold text-slate-900">Stock bajo</h2>
                <a href="dashboard.php?low_stock=1" class="text-xs font-medium text-teal-700 hover:text-teal-800 transition">Gestionar</a>
            </div>
            <?php if (empty($lowStockProducts)): ?>
                <div class="p-6 text-center text-xs text-slate-400">
                    Todos tus productos están por encima del mínimo.
                </div>
            <?php else: ?>
                <div class="divide-y divide-slate-100">
                    <?php foreach ($lowStockProducts as $lp): ?>
                        <div class="px-5 py-3 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="text-sm font-medium text-slate-800 truncate"><?= e($lp['name']) ?></div>
                                <div class="text-[11px] text-slate-400"><?= e($lp['category']) ?> · Mín: <?= (int)$lp['min_stock'] ?></div>
                            </div>
                            <a href="dashboard.php?edit=<?= (int)$lp['id'] ?>"
                               class="shrink-0 text-xs font-medium px-2.5 py-1 rounded-lg <?= (int)$lp['stock'] === 0 ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-700' ?>">
                                <?= (int)$lp['stock'] ?> uds.
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="bg-white border border-slate-200/80 rounded-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100">
                <h2 class="text-sm font-semibold text-slate-900">Más vendidos</h2>
            </div>
            <?php if (empty($topProducts)): ?>
                <div class="p-6 text-center text-xs text-slate-400">Sin datos de ventas todavía.</div>
            <?php else: ?>
                <div class="divide-y divide-slate-100">
                    <?php foreach ($topProducts as $tp): ?>
                        <div class="px-5 py-3 flex items-center justify-between gap-3">
                            <div class="text-sm text-slate-800 truncate"><?= e($tp['name']) ?></div>
                            <div class="text-right shrink-0">
                                <div class="text-xs font-semibold text-slate-900"><?= (int)$tp['units_sold'] ?> uds.</div>
                                <div class="text-[11px] text-slate-400"><?= formatPesos((float)$tp['revenue']) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php renderFooter(); ?>
