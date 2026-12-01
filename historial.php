<?php
require 'config.php';
require 'includes/layout.php';

requireAuth();
$uid = currentUserId();

$q = trim($_GET['q'] ?? '');
$from = trim($_GET['from'] ?? '');
$to = trim($_GET['to'] ?? '');
$method = trim($_GET['method'] ?? '');

$sql = "
    SELECT s.id, s.customer_name, s.payment_method, s.total_amount, s.amount_paid, s.change_amount, s.created_at
    FROM sales s
    WHERE s.user_id = ?
";
$params = [$uid];

if ($q !== '') {
    $sql .= " AND (CAST(s.id AS CHAR) = ? OR s.customer_name LIKE ?)";
    $params[] = $q;
    $params[] = '%' . $q . '%';
}
if ($from !== '') {
    $sql .= " AND DATE(s.created_at) >= ?";
    $params[] = $from;
}
if ($to !== '') {
    $sql .= " AND DATE(s.created_at) <= ?";
    $params[] = $to;
}
if ($method !== '') {
    $sql .= " AND s.payment_method = ?";
    $params[] = $method;
}
$sql .= " ORDER BY s.id DESC";

$stmtSales = $pdo->prepare($sql);
$stmtSales->execute($params);
$sales = $stmtSales->fetchAll();

// Exportar CSV si se solicita exporta tus ventas 
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ventas_limpia_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, ['Ticket', 'Fecha', 'Cliente', 'Metodo de pago', 'Total (MXN)']);
    foreach ($sales as $s) {
        fputcsv($out, [
            '#' . $s['id'],
            date('Y-m-d H:i', strtotime($s['created_at'])),
            $s['customer_name'] ?: 'Público general',
            $s['payment_method'],
            number_format((float) $s['total_amount'], 2, '.', ''),
        ]);
    }
    fclose($out);
    exit;
}

$totalRevenue = array_reduce($sales, fn($acc, $s) => $acc + (float) $s['total_amount'], 0.0);
$salesCount = count($sales);
$avgTicket = $salesCount > 0 ? $totalRevenue / $salesCount : 0.0;

renderHeader('Historial de Ventas', 'historial');
?>

<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Mi historial de ventas</h1>
        <p class="text-sm text-slate-500 mt-0.5">Consulta tus tickets anteriores, filtra por fecha o exporta en pesos
            (MXN).</p>
    </div>
    <a href="historial.php?<?= e(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>"
        class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 px-3.5 py-2 rounded-xl transition">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round"
                d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
        </svg>
        <span>Exportar CSV</span>
    </a>
</div>

<!-- Filtros -->
<form method="GET" action="historial.php"
    class="bg-white border border-slate-200/80 rounded-2xl p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
    <input type="text" name="q" value="<?= e($q) ?>" placeholder="# Ticket o cliente..."
        class="px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-sm focus:outline-none focus:bg-white focus:border-teal-600">

    <input type="date" name="from" value="<?= e($from) ?>" title="Desde"
        class="px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-sm text-slate-700 focus:outline-none focus:bg-white focus:border-teal-600">

    <input type="date" name="to" value="<?= e($to) ?>" title="Hasta"
        class="px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-sm text-slate-700 focus:outline-none focus:bg-white focus:border-teal-600">

    <select name="method"
        class="px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-sm text-slate-700 focus:outline-none focus:bg-white focus:border-teal-600">
        <option value="">Todos los pagos</option>
        <option value="Efectivo" <?= $method === 'Efectivo' ? 'selected' : '' ?>>Efectivo</option>
        <option value="Tarjeta" <?= $method === 'Tarjeta' ? 'selected' : '' ?>>Tarjeta</option>
        <option value="Transferencia" <?= $method === 'Transferencia' ? 'selected' : '' ?>>Transferencia</option>
    </select>

    <div class="flex items-center gap-2">
        <button type="submit"
            class="flex-1 bg-teal-700 hover:bg-teal-800 text-white text-sm font-medium py-2 px-3 rounded-xl transition">
            Filtrar
        </button>
        <?php if ($q !== '' || $from !== '' || $to !== '' || $method !== ''): ?>
            <a href="historial.php" class="text-xs text-slate-400 hover:text-slate-900 px-2">Limpiar</a>
        <?php endif; ?>
    </div>
</form>

<!-- Resumen filtrado -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
    <div class="bg-white border border-slate-200/80 rounded-2xl px-5 py-4">
        <div class="text-xs text-slate-500">Ventas encontradas</div>
        <div class="text-xl font-semibold text-slate-900 mt-1"><?= $salesCount ?></div>
    </div>
    <div class="bg-white border border-slate-200/80 rounded-2xl px-5 py-4">
        <div class="text-xs text-slate-500">Total acumulado</div>
        <div class="text-xl font-semibold text-slate-900 mt-1"><?= formatPesos($totalRevenue) ?></div>
    </div>
    <div class="bg-white border border-slate-200/80 rounded-2xl px-5 py-4">
        <div class="text-xs text-slate-500">Ticket promedio</div>
        <div class="text-xl font-semibold text-slate-900 mt-1"><?= formatPesos($avgTicket) ?></div>
    </div>
</div>

<!-- Tabla -->
<div class="bg-white border border-slate-200/80 rounded-2xl overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="border-b border-slate-100 text-[11px] font-medium text-slate-400 uppercase tracking-wider">
                    <th class="px-5 py-3.5">Ticket</th>
                    <th class="px-4 py-3.5">Fecha</th>
                    <th class="px-4 py-3.5">Cliente</th>
                    <th class="px-4 py-3.5">Productos</th>
                    <th class="px-4 py-3.5">Pago</th>
                    <th class="px-5 py-3.5 text-right">Total</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 text-sm">
                <?php if (empty($sales)): ?>
                    <tr>
                        <td colspan="6" class="px-5 py-12 text-center text-slate-400">
                            No hay ventas registradas para los filtros seleccionados.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php
                    $stmtItems = $pdo->prepare('
                        SELECT si.quantity, si.unit_price, si.subtotal,
                               COALESCE(NULLIF(si.product_name, ""), p.name, "Producto eliminado") AS name
                        FROM sale_items si
                        LEFT JOIN products p ON si.product_id = p.id
                        WHERE si.sale_id = ?
                    ');
                    ?>
                    <?php foreach ($sales as $s): ?>
                        <?php
                        $stmtItems->execute([$s['id']]);
                        $items = $stmtItems->fetchAll();
                        ?>
                        <tr class="hover:bg-slate-50/70 transition align-top">
                            <td class="px-5 py-4 font-semibold text-slate-900 whitespace-nowrap">#<?= (int) $s['id'] ?></td>
                            <td class="px-4 py-4 text-xs text-slate-500 whitespace-nowrap">
                                <?= date('d/m/Y', strtotime($s['created_at'])) ?><br>
                                <span class="text-slate-400"><?= date('h:i A', strtotime($s['created_at'])) ?></span>
                            </td>
                            <td class="px-4 py-4">
                                <div class="text-sm font-medium text-slate-800">
                                    <?= e($s['customer_name'] ?: 'Público general') ?></div>
                            </td>
                            <td class="px-4 py-4">
                                <ul class="text-xs space-y-1 text-slate-600">
                                    <?php foreach ($items as $item): ?>
                                        <li>
                                            <span class="font-medium text-slate-900"><?= (int) $item['quantity'] ?>×</span>
                                            <?= e($item['name']) ?>
                                            <span class="text-slate-400">(<?= formatPesos((float) $item['unit_price']) ?>)</span>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </td>
                            <td class="px-4 py-4 whitespace-nowrap">
                                <span class="text-xs px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 font-medium">
                                    <?= e($s['payment_method']) ?>
                                </span>
                            </td>
                            <td class="px-5 py-4 text-right font-semibold text-slate-900 whitespace-nowrap">
                                <?= formatPesos((float) $s['total_amount']) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php renderFooter(); ?>