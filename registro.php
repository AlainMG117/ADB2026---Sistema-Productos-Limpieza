<?php
require 'config.php';
require 'includes/mailer.php';

if (isset($_SESSION['user_id'])) {
    header('Location: ventas.php');
    exit;
}

$error = '';
$fullName = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim($_POST['full_name'] ?? '');
    $emailRaw = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Sesión de formulario expirada. Intenta de nuevo.';
    } elseif ($fullName === '' || $emailRaw === '' || $password === '') {
        $error = 'Todos los campos son obligatorios.';
    } elseif (strlen($password) < 6) {
        $error = 'La contraseña debe tener al menos 6 caracteres.';
    } elseif ($password !== $confirm) {
        $error = 'Las contraseñas no coinciden.';
    } else {
        $validation = validateEmailAddress($emailRaw);
        if (!$validation['valid']) {
            $error = $validation['error'];
        } else {
            $email = $validation['email'];
            $stmtCheck = $pdo->prepare('SELECT id, email_verified FROM users WHERE email = ? LIMIT 1');
            $stmtCheck->execute([$email]);
            $existing = $stmtCheck->fetch();

            if ($existing) {
                $error = 'Ese correo electrónico ya está registrado. Inicia sesión o usa otro correo.';
            } else {
                // Generar username interno único basado en el correo
                $baseUser = preg_replace('/[^a-zA-Z0-9]/', '', strstr($email, '@', true) ?: 'user');
                $baseUser = substr($baseUser ?: 'user', 0, 24);
                $username = $baseUser . '_' . bin2hex(random_bytes(3));

                $token = bin2hex(random_bytes(32));
                $code  = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $expiresAt = date('Y-m-d H:i:s', time() + 1800); // 30 minutos
                $hash = password_hash($password, PASSWORD_DEFAULT);

                $stmt = $pdo->prepare('
                    INSERT INTO users (username, email, full_name, password, role, email_verified, verification_token, verification_code, verification_expires_at)
                    VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?)
                ');
                $stmt->execute([$username, $email, $fullName, $hash, 'vendedor', $token, $code, $expiresAt]);

                $verifyUrl = appBaseUrl() . '/verificar.php?token=' . urlencode($token);
                $mailResult = sendVerificationEmail($email, $fullName, $code, $verifyUrl);

                if (!$mailResult['ok']) {
                    // No dejar una cuenta creada a medias si falló el envío real del correo
                    $pdo->prepare('DELETE FROM users WHERE email = ? AND email_verified = 0')->execute([$email]);
                    $error = 'No se pudo enviar el correo de verificación: ' . ($mailResult['error'] ?? 'Error SMTP.');
                } else {
                    $_SESSION['pending_verify_email'] = $email;
                    unset($_SESSION['verify_mail_error']);
                    if (($mailResult['mode'] ?? '') === 'local') {
                        $_SESSION['verify_local_preview'] = [
                            'code' => $code,
                            'url'  => $verifyUrl,
                            'file' => $mailResult['file'] ?? '',
                        ];
                    } else {
                        unset($_SESSION['verify_local_preview']);
                        $_SESSION['verify_sent_notice'] = 'Te enviamos un correo real con tu código de 6 dígitos. Revisa tu bandeja de entrada (o carpeta de Spam).';
                    }
                    header('Location: verificar.php');
                    exit;
                }
            }
        }
    }
    $email = $emailRaw;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Crear Cuenta — Limpia</title>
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
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75"/>
                </svg>
            </div>
            <div>
                <h1 class="text-xl font-semibold tracking-tight text-slate-900">Crear cuenta</h1>
                <p class="text-sm text-slate-500 mt-0.5">Tendrás tu propio inventario independiente</p>
            </div>
        </div>

        <div class="bg-white border border-slate-200/80 rounded-2xl p-6 sm:p-7 shadow-sm space-y-5">
            <?php if ($error !== ''): ?>
                <div class="bg-rose-50 border border-rose-200 text-rose-700 px-3.5 py-2.5 rounded-xl text-xs font-medium">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="registro.php" class="space-y-4">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

                <div>
                    <label for="full_name" class="block text-xs font-medium text-slate-700 mb-1.5">Nombre completo</label>
                    <input type="text" id="full_name" name="full_name" value="<?= e($fullName) ?>"
                           placeholder="Ej. María López" required autofocus
                           class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-200 rounded-xl text-sm focus:outline-none focus:bg-white focus:border-teal-600 focus:ring-2 focus:ring-teal-600/15 transition">
                </div>

                <div>
                    <label for="email" class="block text-xs font-medium text-slate-700 mb-1.5">Correo electrónico</label>
                    <input type="email" id="email" name="email" value="<?= e($email) ?>"
                           placeholder="maria@gmail.com" autocomplete="email" required
                           class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-200 rounded-xl text-sm focus:outline-none focus:bg-white focus:border-teal-600 focus:ring-2 focus:ring-teal-600/15 transition">
                    <p class="text-[11px] text-slate-400 mt-1">Te enviaremos un código para confirmar que el correo existe.</p>
                </div>

                <div>
                    <label for="password" class="block text-xs font-medium text-slate-700 mb-1.5">Contraseña</label>
                    <input type="password" id="password" name="password" placeholder="Mínimo 6 caracteres" minlength="6" required
                           class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-200 rounded-xl text-sm focus:outline-none focus:bg-white focus:border-teal-600 focus:ring-2 focus:ring-teal-600/15 transition">
                </div>

                <div>
                    <label for="confirm_password" class="block text-xs font-medium text-slate-700 mb-1.5">Confirmar contraseña</label>
                    <input type="password" id="confirm_password" name="confirm_password" placeholder="Repite tu contraseña" minlength="6" required
                           class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-200 rounded-xl text-sm focus:outline-none focus:bg-white focus:border-teal-600 focus:ring-2 focus:ring-teal-600/15 transition">
                </div>

                <button type="submit"
                        class="w-full bg-teal-700 hover:bg-teal-800 text-white font-medium py-2.5 px-4 rounded-xl text-sm transition shadow-sm">
                    Crear cuenta y enviar verificación
                </button>
            </form>

            <div class="pt-4 border-t border-slate-100 flex items-center justify-between text-xs">
                <span class="text-slate-500">¿Ya tienes cuenta?</span>
                <a href="index.php" class="font-medium text-teal-700 hover:text-teal-800 hover:underline">Iniciar sesión</a>
            </div>
        </div>
    </div>
</body>
</html>
