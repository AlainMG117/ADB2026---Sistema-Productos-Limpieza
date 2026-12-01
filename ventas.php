<?php
require 'config.php';
require 'includes/layout.php';

requireAuth();
$uid = currentUserId();

$error = '';
$saleSuccess = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cart_data'])) {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Sesión de formulario expirada. Intenta nuevamente.';
    } else {
        $cartItems = json_decode($_POST['cart_data'], true);
        $customerName = trim($_POST['customer_name'] ?? '');
        $paymentMethod = trim($_POST['payment_method'] ?? 'Efectivo');
        $allowedMethods = ['Efectivo', 'Tarjeta', 'Transferencia'];
        if (!in_array($paymentMethod, $allowedMethods, true)) {
            $paymentMethod = 'Efectivo';
        }
        $amountPaidRaw = $_POST['amount_paid'] ?? '';
        $amountPaid = $amountPaidRaw !== '' ? (float)$amountPaidRaw : null;

        if (!is_array($cartItems) || empty($cartItems)) {
            $error = 'El carrito está vacío.';
        } else {
            try {
                $pdo->beginTransaction();

                $totalAmount = 0.0;
                $verifiedItems = [];

                foreach ($cartItems as $item) {
                    $pid = (int)($item['id'] ?? 0);
                    $qty = (int)($item['quantity'] ?? 0);
                    if ($pid <= 0 || $qty <= 0) {
                        throw new Exception('Cantidad inválida en el carrito.');
                    }

                    $stmt = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = ? AND user_id = ? FOR UPDATE');
                    $stmt->execute([$pid, $uid]);
                    $product = $stmt->fetch();

                    if (!$product) {
                        throw new Exception('Uno de los productos no pertenece a tu inventario o ya no existe.');
                    }
                    if ((int)$product['stock'] < $qty) {
                        throw new Exception("Stock insuficiente para {$product['name']} (disponible: {$product['stock']}).");
                    }

                    $unitPrice = (float)$product['price'];
                    $subtotal = $unitPrice * $qty;
                    $totalAmount += $subtotal;

                    $verifiedItems[] = [
                        'id' => $pid,
                        'name' => $product['name'],
                        'quantity' => $qty,
                        'unit_price' => $unitPrice,
                        'subtotal' => $subtotal,
                    ];
                }

                $changeAmount = null;
                if ($paymentMethod === 'Efectivo' && $amountPaid !== null) {
                    if ($amountPaid < $totalAmount) {
                        throw new Exception('El monto recibido es menor al total a pagar.');
                    }
                    $changeAmount = $amountPaid - $totalAmount;
                }

                $stmtSale = $pdo->prepare('
                    INSERT INTO sales (user_id, customer_name, payment_method, total_amount, amount_paid, change_amount)
                    VALUES (?, ?, ?, ?, ?, ?)
                ');
                $stmtSale->execute([
                    $uid,
                    $customerName !== '' ? $customerName : null,
                    $paymentMethod,
                    $totalAmount,
                    $amountPaid,
                    $changeAmount,
                ]);
                $saleId = (int)$pdo->lastInsertId();

                $stmtItem = $pdo->prepare('
                    INSERT INTO sale_items (sale_id, product_id, product_name, quantity, unit_price, subtotal)
                    VALUES (?, ?, ?, ?, ?, ?)
                ');
                $stmtStock = $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ? AND user_id = ?');

                foreach ($verifiedItems as $vi) {
                    $stmtItem->execute([$saleId, $vi['id'], $vi['name'], $vi['quantity'], $vi['unit_price'], $vi['subtotal']]);
                    $stmtStock->execute([$vi['quantity'], $vi['id'], $uid]);
                }

                $pdo->commit();

                $saleSuccess = [
                    'id' => $saleId,
                    'customer' => $customerName ?: 'Público general',
                    'payment_method' => $paymentMethod,
                    'total' => $totalAmount,
                    'amount_paid' => $amountPaid,
                    'change' => $changeAmount,
                    'items' => $verifiedItems,
                    'date' => date('d/m/Y H:i'),
                ];
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = $e->getMessage();
            }
        }
    }
}

$stmtProds = $pdo->prepare('SELECT id, sku, name, category, price, stock FROM products WHERE user_id = ? ORDER BY name ASC');
$stmtProds->execute([$uid]);
$products = $stmtProds->fetchAll();
$categories = array_values(array_unique(array_map(fn($p) => $p['category'], $products)));

renderHeader('Punto de Venta', 'ventas');
?>

<div class="no-print flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Punto de Venta</h1>
        <p class="text-sm text-slate-500 mt-0.5">Haz clic en los productos de tu inventario para agregarlos al ticket (MXN).</p>
    </div>
</div>

<?php if ($saleSuccess): ?>
    <div class="bg-white border border-teal-200 rounded-2xl p-6 shadow-sm max-w-md mx-auto space-y-4">
        <div class="flex items-center justify-between border-b border-slate-100 pb-4">
            <div>
                <span class="text-[11px] uppercase tracking-wider font-semibold text-teal-700">Venta completada</span>
                <h2 class="text-lg font-semibold text-slate-900">Ticket #<?= (int)$saleSuccess['id'] ?></h2>
                <p class="text-xs text-slate-400"><?= e($saleSuccess['date']) ?> · <?= e($saleSuccess['customer']) ?></p>
            </div>
            <span class="text-xs font-medium px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700">
                <?= e($saleSuccess['payment_method']) ?>
            </span>
        </div>

        <div class="divide-y divide-slate-100 text-sm">
            <?php foreach ($saleSuccess['items'] as $si): ?>
                <div class="py-2 flex justify-between gap-2">
                    <div>
                        <span class="font-medium text-slate-900"><?= (int)$si['quantity'] ?>×</span>
                        <span class="text-slate-700"><?= e($si['name']) ?></span>
                    </div>
                    <span class="font-medium text-slate-900"><?= formatPesos((float)$si['subtotal']) ?></span>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="border-t border-slate-100 pt-3 space-y-1 text-sm">
            <div class="flex justify-between font-semibold text-base text-slate-900">
                <span>Total</span>
                <span><?= formatPesos((float)$saleSuccess['total']) ?></span>
            </div>
            <?php if ($saleSuccess['amount_paid'] !== null): ?>
                <div class="flex justify-between text-xs text-slate-500">
                    <span>Recibido</span>
                    <span><?= formatPesos((float)$saleSuccess['amount_paid']) ?></span>
                </div>
                <div class="flex justify-between text-xs font-medium text-teal-700">
                    <span>Cambio</span>
                    <span><?= formatPesos((float)$saleSuccess['change']) ?></span>
                </div>
            <?php endif; ?>
        </div>

        <div class="no-print pt-2 flex gap-2">
            <button type="button" onclick="window.print()"
                    class="flex-1 bg-white hover:bg-slate-50 border border-slate-200 text-slate-800 text-xs font-medium py-2.5 rounded-xl transition">
                Imprimir ticket
            </button>
            <a href="ventas.php"
               class="flex-1 text-center bg-teal-700 hover:bg-teal-800 text-white text-xs font-medium py-2.5 rounded-xl transition">
                Nueva venta
            </a>
        </div>
    </div>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <div class="no-print bg-rose-50 border border-rose-200 text-rose-700 px-4 py-3 rounded-xl text-sm">
        <?= e($error) ?>
    </div>
<?php endif; ?>

<div class="no-print grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
    <!-- Catálogo visual -->
    <div class="lg:col-span-2 space-y-4">
        <?php if (empty($products)): ?>
            <div class="bg-white border border-slate-200/80 rounded-2xl p-10 text-center space-y-3">
                <h2 class="text-base font-semibold text-slate-900">Tu inventario aún está vacío</h2>
                <p class="text-sm text-slate-500 max-w-sm mx-auto">Cada cuenta maneja sus propios productos de forma independiente. Agrega tus primeros productos o carga los de ejemplo.</p>
                <div class="pt-1">
                    <a href="dashboard.php" class="inline-flex items-center gap-1.5 bg-teal-700 hover:bg-teal-800 text-white text-sm font-medium px-4 py-2.5 rounded-xl transition">
                        Ir a Mi Inventario
                    </a>
                </div>
            </div>
        <?php else: ?>
            <div class="bg-white border border-slate-200/80 rounded-2xl p-4 space-y-3">
                <div class="relative">
                    <input type="text" id="pos_search" oninput="filterCatalog()" placeholder="Buscar producto por nombre o SKU..."
                           class="w-full pl-9 pr-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-sm focus:outline-none focus:bg-white focus:border-teal-600 transition">
                    <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/>
                    </svg>
                </div>

                <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5" id="category_pills">
                    <button type="button" onclick="setCategory('')" data-cat=""
                            class="cat-pill shrink-0 px-3 py-1 rounded-full text-xs font-medium bg-teal-700 text-white transition">
                        Todos
                    </button>
                    <?php foreach ($categories as $cat): ?>
                        <button type="button" onclick="setCategory('<?= e($cat) ?>')" data-cat="<?= e($cat) ?>"
                                class="cat-pill shrink-0 px-3 py-1 rounded-full text-xs font-medium bg-slate-100 text-slate-600 hover:bg-slate-200/70 transition">
                            <?= e($cat) ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <div id="catalog_grid" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <?php foreach ($products as $prod): ?>
                    <?php $outOfStock = (int)$prod['stock'] <= 0; ?>
                    <button type="button"
                            onclick='addProductToCart(<?= (int)$prod['id'] ?>, <?= json_encode($prod['name']) ?>, <?= (float)$prod['price'] ?>, <?= (int)$prod['stock'] ?>)'
                            <?= $outOfStock ? 'disabled' : '' ?>
                            data-name="<?= e(strtolower($prod['name'] . ' ' . ($prod['sku'] ?? ''))) ?>"
                            data-category="<?= e($prod['category']) ?>"
                            class="catalog-card text-left bg-white border border-slate-200/80 rounded-2xl p-4 transition flex flex-col justify-between gap-3 <?= $outOfStock ? 'opacity-45 cursor-not-allowed' : 'hover:border-teal-600 hover:shadow-sm active:scale-[0.99]' ?>">
                        <div class="flex items-start justify-between gap-2 w-full">
                            <div class="min-w-0">
                                <span class="text-[10px] font-medium text-slate-400 uppercase tracking-wider"><?= e($prod['category']) ?></span>
                                <div class="font-medium text-sm text-slate-900 mt-0.5 leading-snug"><?= e($prod['name']) ?></div>
                            </div>
                            <span class="text-sm font-semibold text-slate-900 shrink-0"><?= formatPesos((float)$prod['price']) ?></span>
                        </div>
                        <div class="flex items-center justify-between w-full pt-1 border-t border-slate-100">
                            <span class="text-[11px] <?= $outOfStock ? 'text-rose-600 font-medium' : 'text-slate-400' ?>">
                                <?= $outOfStock ? 'Sin existencias' : 'Disponible: ' . (int)$prod['stock'] ?>
                            </span>
                            <?php if (!$outOfStock): ?>
                                <span class="text-[11px] font-medium text-teal-700">+ Agregar</span>
                            <?php endif; ?>
                        </div>
                    </button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Ticket / Carrito -->
    <div class="bg-white border border-slate-200/80 rounded-2xl overflow-hidden sticky top-20">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <h2 class="text-sm font-semibold text-slate-900">Ticket actual</h2>
            <div class="flex items-center gap-2">
                <span id="cart_count" class="text-xs text-slate-400">0 uds.</span>
                <button type="button" onclick="clearCart()" id="btn_clear" class="hidden text-xs text-rose-500 hover:text-rose-700">Vaciar</button>
            </div>
        </div>

        <div id="cart_list" class="divide-y divide-slate-100 max-h-80 overflow-y-auto">
            <div class="p-8 text-center text-xs text-slate-400">
                Selecciona productos del catálogo para comenzar una venta.
            </div>
        </div>

        <form method="POST" action="ventas.php" onsubmit="return submitSale(event)" class="p-5 border-t border-slate-100 bg-slate-50/50 space-y-4">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="cart_data" id="cart_data_input">

            <div>
                <label class="block text-[11px] font-medium text-slate-500 mb-1">Cliente (opcional)</label>
                <input type="text" name="customer_name" placeholder="Público general"
                       class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-teal-600">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-medium text-slate-500 mb-1">Método de pago</label>
                    <select name="payment_method" id="payment_method" onchange="toggleCashInput()"
                            class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-teal-600">
                        <option value="Efectivo">Efectivo</option>
                        <option value="Tarjeta">Tarjeta</option>
                        <option value="Transferencia">Transferencia</option>
                    </select>
                </div>
                <div id="cash_received_wrap">
                    <label class="block text-[11px] font-medium text-slate-500 mb-1">Recibido (MXN)</label>
                    <input type="number" step="0.01" min="0" name="amount_paid" id="amount_paid" oninput="updateChange()" placeholder="0.00"
                           class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-teal-600">
                </div>
            </div>

            <div class="pt-2 border-t border-slate-200/70 space-y-1">
                <div class="flex items-center justify-between">
                    <span class="text-xs text-slate-500">Total a cobrar</span>
                    <span class="text-xl font-semibold tracking-tight text-slate-900" id="cart_total">$0.00 MXN</span>
                </div>
                <div id="change_row" class="hidden flex items-center justify-between text-xs">
                    <span class="text-slate-500">Cambio</span>
                    <span class="font-semibold text-teal-700" id="change_value">$0.00 MXN</span>
                </div>
            </div>

            <button type="submit" id="btn_confirm" disabled
                    class="w-full bg-teal-700 hover:bg-teal-800 disabled:bg-slate-200 disabled:text-slate-400 disabled:cursor-not-allowed text-white font-medium py-3 px-4 rounded-xl text-sm transition shadow-sm">
                Cobrar venta
            </button>
        </form>
    </div>
</div>

<script>
    let cart = [];
    let activeCategory = '';

    function formatMXN(value) {
        return '$' + value.toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' MXN';
    }

    function setCategory(cat) {
        activeCategory = cat;
        document.querySelectorAll('.cat-pill').forEach(btn => {
            const isMatch = btn.dataset.cat === cat;
            btn.className = isMatch
                ? 'cat-pill shrink-0 px-3 py-1 rounded-full text-xs font-medium bg-teal-700 text-white transition'
                : 'cat-pill shrink-0 px-3 py-1 rounded-full text-xs font-medium bg-slate-100 text-slate-600 hover:bg-slate-200/70 transition';
        });
        filterCatalog();
    }

    function filterCatalog() {
        const q = (document.getElementById('pos_search').value || '').toLowerCase().trim();
        document.querySelectorAll('.catalog-card').forEach(card => {
            const matchText = !q || card.dataset.name.includes(q);
            const matchCat = !activeCategory || card.dataset.category === activeCategory;
            card.style.display = (matchText && matchCat) ? '' : 'none';
        });
    }

    function addProductToCart(id, name, price, stock) {
        const existing = cart.find(i => i.id === id);
        if (existing) {
            if (existing.quantity + 1 > stock) {
                alert(`Stock máximo alcanzado para ${name} (${stock} disponibles).`);
                return;
            }
            existing.quantity += 1;
        } else {
            cart.push({ id, name, price, quantity: 1, stock });
        }
        renderCart();
    }

    function changeQty(index, delta) {
        const item = cart[index];
        if (!item) return;
        const nextQty = item.quantity + delta;
        if (nextQty <= 0) {
            cart.splice(index, 1);
        } else if (nextQty > item.stock) {
            alert(`Solo hay ${item.stock} unidades disponibles.`);
            return;
        } else {
            item.quantity = nextQty;
        }
        renderCart();
    }

    function clearCart() {
        cart = [];
        renderCart();
    }

    function getCartTotal() {
        return cart.reduce((sum, item) => sum + item.price * item.quantity, 0);
    }

    function renderCart() {
        const list = document.getElementById('cart_list');
        const totalEl = document.getElementById('cart_total');
        const countEl = document.getElementById('cart_count');
        const btnConfirm = document.getElementById('btn_confirm');
        const btnClear = document.getElementById('btn_clear');

        if (cart.length === 0) {
            list.innerHTML = `<div class="p-8 text-center text-xs text-slate-400">Selecciona productos del catálogo para comenzar una venta.</div>`;
            totalEl.textContent = formatMXN(0);
            countEl.textContent = '0 uds.';
            btnConfirm.disabled = true;
            btnClear.classList.add('hidden');
            updateChange();
            return;
        }

        const total = getCartTotal();
        const totalUnits = cart.reduce((sum, i) => sum + i.quantity, 0);

        list.innerHTML = cart.map((item, idx) => `
            <div class="px-5 py-3 flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <div class="text-sm font-medium text-slate-900 truncate">${escapeHtml(item.name)}</div>
                    <div class="text-xs text-slate-400">${formatMXN(item.price)} c/u</div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <div class="inline-flex items-center border border-slate-200 rounded-lg overflow-hidden">
                        <button type="button" onclick="changeQty(${idx}, -1)" class="w-6 h-6 text-xs text-slate-600 hover:bg-slate-100">−</button>
                        <span class="w-7 text-center text-xs font-medium text-slate-900">${item.quantity}</span>
                        <button type="button" onclick="changeQty(${idx}, 1)" class="w-6 h-6 text-xs text-slate-600 hover:bg-slate-100">+</button>
                    </div>
                    <div class="w-24 text-right text-xs font-semibold text-slate-900">${formatMXN(item.price * item.quantity)}</div>
                </div>
            </div>
        `).join('');

        totalEl.textContent = formatMXN(total);
        countEl.textContent = `${totalUnits} ud(s).`;
        btnConfirm.disabled = false;
        btnClear.classList.remove('hidden');
        updateChange();
    }

    function toggleCashInput() {
        const isCash = document.getElementById('payment_method').value === 'Efectivo';
        document.getElementById('cash_received_wrap').style.display = isCash ? '' : 'none';
        if (!isCash) {
            document.getElementById('amount_paid').value = '';
        }
        updateChange();
    }

    function updateChange() {
        const isCash = document.getElementById('payment_method').value === 'Efectivo';
        const paid = parseFloat(document.getElementById('amount_paid').value);
        const total = getCartTotal();
        const row = document.getElementById('change_row');
        const val = document.getElementById('change_value');

        if (isCash && !isNaN(paid) && total > 0) {
            const diff = paid - total;
            row.classList.remove('hidden');
            val.textContent = diff >= 0 ? formatMXN(diff) : `Faltan ${formatMXN(Math.abs(diff))}`;
            val.className = diff >= 0 ? 'font-semibold text-teal-700' : 'font-semibold text-rose-600';
        } else {
            row.classList.add('hidden');
        }
    }

    function submitSale(e) {
        if (cart.length === 0) {
            e.preventDefault();
            return false;
        }
        document.getElementById('cart_data_input').value = JSON.stringify(cart);
        return true;
    }

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }
</script>

<?php renderFooter(); ?>
