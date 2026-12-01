<?php
require 'config.php';

if (isset($_SESSION['user_id'])) {
    header('Location: ventas.php');
    exit;
}

$error = '';
$notice = '';
if (isset($_GET['logged_out'])) {
    $notice = 'Has cerrado sesión correctamente.';
} elseif (isset($_GET['verified'])) {
    $notice = '¡Correo verificado! Ya puedes iniciar sesión con tu contraseña.';
}

$rememberedEmail = $_COOKIE['limpia_remember_email'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailInput = strtolower(trim($_POST['email'] ?? ''));
    $passInput  = $_POST['password'] ?? '';
    $remember   = !empty($_POST['remember']);

    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Sesión de formulario expirada. Intenta de nuevo.';
    } elseif ($emailInput === '' || $passInput === '') {
        $error = 'Ingresa tu correo electrónico y contraseña.';
    } elseif (!filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
        $error = 'Ingresa un correo electrónico válido.';
    } else {
        $stmt = $pdo->prepare('
            SELECT id, username, email, full_name, password, role, email_verified
            FROM users
            WHERE email = ?
            LIMIT 1
        ');
        $stmt->execute([$emailInput]);
        $user = $stmt->fetch();

        if ($user && password_verify($passInput, $user['password'])) {
            if ((int)$user['email_verified'] !== 1) {
                $_SESSION['pending_verify_email'] = $user['email'];
                header('Location: verificar.php?pending=1');
                exit;
            }

            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['full_name'] = $user['full_name'] ?: $user['email'];
            $_SESSION['role'] = $user['role'] ?: 'vendedor';

            if ($remember) {
                setcookie('limpia_remember_email', $user['email'], time() + (86400 * 30), '/');
            } else {
                setcookie('limpia_remember_email', '', time() - 3600, '/');
            }

            header('Location: ventas.php');
            exit;
        } else {
            $error = 'Correo o contraseña incorrectos.';
        }
    }
    $rememberedEmail = $emailInput;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión — Limpia</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', system-ui, -apple-system, sans-serif; }
    </style>
</head>
<body class="bg-[#F6F8F8] text-slate-900 min-h-screen flex items-center justify-center p-4 antialiased">
    <div class="w-full max-w-sm space-y-6">
        <div class="text-center space-y-2">
            <div class="w-11 h-11 rounded-2xl bg-teal-700 text-white mx-auto flex items-center justify-center shadow-sm">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09z"/>
                </svg>
            </div>
            <div>
                <h1 class="text-xl font-semibold tracking-tight text-slate-900">Bienvenido a Limpia</h1>
                <p class="text-sm text-slate-500 mt-0.5">Accede con tu correo para gestionar tu inventario</p>
            </div>
        </div>

        <div class="bg-white border border-slate-200/80 rounded-2xl p-6 sm:p-7 shadow-sm space-y-5">
            <?php if ($notice !== ''): ?>
                <div class="bg-teal-50 border border-teal-200 text-teal-800 px-3.5 py-2.5 rounded-xl text-xs font-medium">
                    <?= e($notice) ?>
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="bg-rose-50 border border-rose-200 text-rose-700 px-3.5 py-2.5 rounded-xl text-xs font-medium">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="index.php" class="space-y-4">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

                <div>
                    <label for="email" class="block text-xs font-medium text-slate-700 mb-1.5">Correo electrónico</label>
                    <input type="email" id="email" name="email" value="<?= e($rememberedEmail) ?>"
                           placeholder="tu@correo.com" autocomplete="email" required autofocus
                           class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-200 rounded-xl text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:bg-white focus:border-teal-600 focus:ring-2 focus:ring-teal-600/15 transition">
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label for="password" class="block text-xs font-medium text-slate-700">Contraseña</label>
                        <button type="button" onclick="togglePassword()" id="togglePassBtn"
                                class="text-[11px] font-medium text-slate-400 hover:text-teal-700 transition">
                            Mostrar
                        </button>
                    </div>
                    <input type="password" id="password" name="password"
                           placeholder="••••••••" autocomplete="current-password" required
                           class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-200 rounded-xl text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:bg-white focus:border-teal-600 focus:ring-2 focus:ring-teal-600/15 transition">
                </div>

                <label class="flex items-center gap-2 text-xs text-slate-600 select-none cursor-pointer">
                    <input type="checkbox" name="remember" value="1" <?= $rememberedEmail !== '' ? 'checked' : '' ?>
                           class="rounded border-slate-300 text-teal-700 focus:ring-teal-600">
                    Recordar mi correo
                </label>

                <button type="submit"
                        class="w-full bg-teal-700 hover:bg-teal-800 active:scale-[0.99] text-white font-medium py-2.5 px-4 rounded-xl text-sm transition shadow-sm">
                    Iniciar sesión
                </button>
            </form>

            <div class="pt-4 border-t border-slate-100 flex items-center justify-between text-xs">
                <span class="text-slate-500">¿Aún no tienes cuenta?</span>
                <a href="registro.php" class="font-medium text-teal-700 hover:text-teal-800 hover:underline">Crear cuenta</a>
            </div>
        </div>

        <div class="bg-white/80 border border-slate-200/70 rounded-xl px-4 py-3 flex items-center justify-between gap-2 text-xs text-slate-500">
            <div class="truncate">
                Demo: <span class="font-medium text-slate-800">admin@limpia.local</span> / <span class="font-medium text-slate-800">admin123</span>
            </div>
            <button type="button" onclick="fillDemo()"
                    class="shrink-0 text-[11px] font-medium text-teal-800 hover:text-teal-900 bg-teal-50 hover:bg-teal-100/80 px-2.5 py-1 rounded-lg transition">
                Usar
            </button>
        </div>
    </div>

    <script>
        function togglePassword() {
            const input = document.getElementById('password');
            const btn = document.getElementById('togglePassBtn');
            if (input.type === 'password') {
                input.type = 'text';
                btn.textContent = 'Ocultar';
            } else {
                input.type = 'password';
                btn.textContent = 'Mostrar';
            }
        }

        function fillDemo() {
            document.getElementById('email').value = 'admin@limpia.local';
            document.getElementById('password').value = 'admin123';
            document.getElementById('password').focus();
        }
    </script>
</body>
</html>
