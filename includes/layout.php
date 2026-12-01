<?php
function renderHeader(string $title, string $activePage): void {
    $displayName = $_SESSION['full_name'] ?: ($_SESSION['email'] ?? $_SESSION['username'] ?? 'Usuario');
    $displayEmail = $_SESSION['email'] ?? (isAdmin() ? 'Admin' : 'Vendedor');
    $initials = strtoupper(substr(trim($displayName), 0, 2));
    $flash = getFlash();

    $navItems = [
        ['key' => 'ventas', 'label' => 'Punto de Venta', 'href' => 'ventas.php'],
        ['key' => 'resumen', 'label' => 'Resumen', 'href' => 'resumen.php'],
        ['key' => 'inventario', 'label' => 'Inventario', 'href' => 'dashboard.php'],
        ['key' => 'historial', 'label' => 'Historial', 'href' => 'historial.php'],
    ];

    if (isAdmin()) {
        $navItems[] = ['key' => 'usuarios', 'label' => 'Usuarios', 'href' => 'usuarios.php'];
    }
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> — Limpia</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'system-ui', '-apple-system', 'sans-serif'],
                    },
                }
            }
        }
    </script>
    <style>
        body { font-family: 'Inter', system-ui, -apple-system, sans-serif; }
        @media print {
            .no-print { display: none !important; }
            body { background: #fff !important; }
        }
    </style>
</head>
<body class="bg-[#F6F8F8] text-slate-900 min-h-screen antialiased selection:bg-teal-700 selection:text-white">
    <header class="no-print sticky top-0 z-30 bg-white/90 backdrop-blur-md border-b border-slate-200/80">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-4">
            <a href="ventas.php" class="flex items-center gap-2.5 group">
                <div class="w-8 h-8 rounded-lg bg-teal-700 text-white flex items-center justify-center shadow-sm group-hover:bg-teal-800 transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456z"/>
                    </svg>
                </div>
                <div class="leading-tight">
                    <span class="font-semibold text-sm tracking-tight text-slate-900 block">Limpia</span>
                    <span class="text-[11px] text-slate-400 block">Gestión comercial</span>
                </div>
            </a>

            <nav class="hidden md:flex items-center gap-1">
                <?php foreach ($navItems as $item): ?>
                    <?php $isActive = $activePage === $item['key']; ?>
                    <a href="<?= $item['href'] ?>"
                       class="px-3 py-1.5 rounded-lg text-sm font-medium transition <?= $isActive ? 'bg-teal-700 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100' ?>">
                        <?= e($item['label']) ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="flex items-center gap-3">
                <div class="hidden sm:flex items-center gap-2.5 pr-1">
                    <div class="w-7 h-7 rounded-full bg-teal-50 border border-teal-200/70 text-teal-800 text-xs font-semibold flex items-center justify-center">
                        <?= e($initials) ?>
                    </div>
                    <div class="leading-tight">
                        <div class="text-xs font-medium text-slate-800"><?= e($displayName) ?></div>
                        <div class="text-[10px] text-slate-400"><?= e($displayEmail) ?></div>
                    </div>
                </div>
                <a href="logout.php"
                   title="Cerrar sesión"
                   class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-500 hover:text-rose-600 bg-slate-100/80 hover:bg-rose-50 px-2.5 py-1.5 rounded-lg transition">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9"/>
                    </svg>
                    <span>Salir</span>
                </a>
            </div>
        </div>

        <nav class="md:hidden border-t border-slate-100 px-4 py-2 flex items-center gap-1 overflow-x-auto">
            <?php foreach ($navItems as $item): ?>
                <?php $isActive = $activePage === $item['key']; ?>
                <a href="<?= $item['href'] ?>"
                   class="shrink-0 px-3 py-1.5 rounded-lg text-xs font-medium transition <?= $isActive ? 'bg-teal-700 text-white' : 'text-slate-600 hover:bg-slate-100' ?>">
                    <?= e($item['label']) ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </header>

    <main class="max-w-6xl mx-auto px-4 sm:px-6 py-8 space-y-6">
        <?php if ($flash): ?>
            <?php
            $styles = match ($flash['type']) {
                'success' => 'bg-teal-50 border-teal-200 text-teal-800',
                'error'   => 'bg-rose-50 border-rose-200 text-rose-800',
                default   => 'bg-slate-100 border-slate-200 text-slate-800',
            };
            ?>
            <div id="flash-alert" class="no-print <?= $styles ?> border rounded-xl px-4 py-3 text-sm flex items-center justify-between gap-3">
                <span><?= e($flash['message']) ?></span>
                <button type="button" onclick="document.getElementById('flash-alert').remove()" class="text-xs opacity-60 hover:opacity-100">✕</button>
            </div>
        <?php endif; ?>
    <?php
}

function renderFooter(): void {
    ?>
    </main>
    <footer class="no-print max-w-6xl mx-auto px-4 sm:px-6 py-8 mt-4 border-t border-slate-200/70 flex flex-wrap justify-between items-center gap-2 text-xs text-slate-400">
        <span>Limpia — Sistema de Inventario y Punto de Venta (MXN)</span>
        <span><?= date('Y') ?></span>
    </footer>
</body>
</html>
    <?php
}
