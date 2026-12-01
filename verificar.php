<?php
require 'config.php';
require 'includes/mailer.php';

if (isset($_SESSION['user_id'])) {
    header('Location: ventas.php');
    exit;
}

$error = '';
$notice = '';

// 1. Verificación directa mediante enlace con token (?token=...)
if (isset($_GET['token']) && trim($_GET['token']) !== '') {
    $token = trim($_GET['token']);
    $stmt = $pdo->prepare('
        SELECT id, email, email_verified, verification_expires_at
        FROM users
        WHERE verification_token = ?
        LIMIT 1
    ');
    $stmt->execute([$token]);
    $user = $stmt->fetch();

    if (!$user) {
        $error = 'El enlace de verificación no es válido o ya fue utilizado.';
    } elseif ((int)$user['email_verified'] === 1) {
        header('Location: index.php?verified=1');
        exit;
    } elseif ($user['verification_expires_at'] && strtotime($user['verification_expires_at']) < time()) {
        $_SESSION['pending_verify_email'] = $user['email'];
        $error = 'El enlace expiró. Solicita un nuevo código de verificación.';
    } else {
        $pdo->prepare('
            UPDATE users
            SET email_verified = 1, verification_token = NULL, verification_code = NULL, verification_expires_at = NULL
            WHERE id = ?
        ')->execute([$user['id']]);
        unset($_SESSION['pending_verify_email'], $_SESSION['verify_local_preview'], $_SESSION['verify_mail_error']);
        header('Location: index.php?verified=1');
        exit;
    }
}

$pendingEmail = $_SESSION['pending_verify_email'] ?? '';

if (isset($_SESSION['verify_sent_notice'])) {
    $notice = $_SESSION['verify_sent_notice'];
    unset($_SESSION['verify_sent_notice']);
} elseif (isset($_GET['pending'])) {
    $notice = 'Tu cuenta aún no está verificada. Ingresa tu código o reenvía el correo de verificación.';
}

// 2. Verificación por código de 6 dígitos o reenvío de correo
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Sesión expirada. Intenta nuevamente.';
    } else {
        $action = $_POST['action'] ?? 'verify_code';
        $emailInput = strtolower(trim($_POST['email'] ?? $pendingEmail));

        if ($action === 'resend') {
            if (!filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
                $error = 'Ingresa un correo válido para reenviar la verificación.';
            } else {
                $stmt = $pdo->prepare('SELECT id, full_name, email, email_verified FROM users WHERE email = ? LIMIT 1');
                $stmt->execute([$emailInput]);
                $user = $stmt->fetch();

                if (!$user) {
                    $error = 'No existe ninguna cuenta con ese correo.';
                } elseif ((int)$user['email_verified'] === 1) {
                    header('Location: index.php?verified=1');
                    exit;
                } else {
                    $token = bin2hex(random_bytes(32));
                    $code  = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                    $expiresAt = date('Y-m-d H:i:s', time() + 1800);

                    $pdo->prepare('
                        UPDATE users
                        SET verification_token = ?, verification_code = ?, verification_expires_at = ?
                        WHERE id = ?
                    ')->execute([$token, $code, $expiresAt, $user['id']]);

                    $verifyUrl = appBaseUrl() . '/verificar.php?token=' . urlencode($token);
                    $mailResult = sendVerificationEmail($user['email'], $user['full_name'], $code, $verifyUrl);

                    $_SESSION['pending_verify_email'] = $user['email'];
                    $pendingEmail = $user['email'];

                    if (!$mailResult['ok']) {
                        $_SESSION['verify_mail_error'] = $mailResult['error'] ?? 'Error al enviar correo SMTP.';
                        $error = 'No se pudo enviar el correo: ' . $_SESSION['verify_mail_error'];
                    } elseif (($mailResult['mode'] ?? '') === 'local') {
                        $_SESSION['verify_local_preview'] = [
                            'code' => $code,
                            'url'  => $verifyUrl,
                            'file' => $mailResult['file'] ?? '',
                        ];
                        unset($_SESSION['verify_mail_error']);
                        $notice = 'Se generó un nuevo código de verificación.';
                    } else {
                        unset($_SESSION['verify_local_preview'], $_SESSION['verify_mail_error']);
                        $notice = 'Te enviamos un nuevo correo de verificación. Revisa tu bandeja de entrada o spam.';
                    }
                }
            }
        } else {
            $codeInput = preg_replace('/\D/', '', $_POST['code'] ?? '');
            if ($emailInput === '' || strlen($codeInput) !== 6) {
                $error = 'Ingresa tu correo y el código de 6 dígitos.';
            } else {
                $stmt = $pdo->prepare('
                    SELECT id, verification_code, verification_expires_at, email_verified
                    FROM users
                    WHERE email = ?
                    LIMIT 1
                ');
                $stmt->execute([$emailInput]);
                $user = $stmt->fetch();

                if (!$user) {
                    $error = 'No encontramos una cuenta con ese correo.';
                } elseif ((int)$user['email_verified'] === 1) {
                    header('Location: index.php?verified=1');
                    exit;
                } elseif ($user['verification_expires_at'] && strtotime($user['verification_expires_at']) < time()) {
                    $error = 'El código expiró. Haz clic en "Reenviar código".';
                } elseif (!hash_equals((string)$user['verification_code'], $codeInput)) {
                    $error = 'El código ingresado es incorrecto.';
                } else {
                    $pdo->prepare('
                        UPDATE users
                        SET email_verified = 1, verification_token = NULL, verification_code = NULL, verification_expires_at = NULL
                        WHERE id = ?
                    ')->execute([$user['id']]);
                    unset($_SESSION['pending_verify_email'], $_SESSION['verify_local_preview'], $_SESSION['verify_mail_error']);
                    header('Location: index.php?verified=1');
                    exit;
                }
            }
        }
        $pendingEmail = $emailInput;
    }
}

$localPreview = $_SESSION['verify_local_preview'] ?? null;
$mailError = $_SESSION['verify_mail_error'] ?? null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verificar Correo — Limpia</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', system-ui, -apple-system, sans-serif; }
    </style>
</head>
<body class="bg-[#F6F8F8] text-slate-900 min-h-screen flex items-center justify-center p-4 antialiased">
    <div class="w-full max-w-md space-y-5">
        <div class="text-center space-y-2">
            <div class="w-11 h-11 rounded-2xl bg-teal-700 text-white mx-auto flex items-center justify-center shadow-sm">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
            </div>
            <div>
                <h1 class="text-xl font-semibold tracking-tight text-slate-900">Verifica tu correo</h1>
                <p class="text-sm text-slate-500 mt-0.5">
                    Ingresa el código de 6 dígitos que enviamos a <?= $pendingEmail ? '<strong class="text-slate-700">' . e($pendingEmail) . '</strong>' : 'tu correo' ?>.
                </p>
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

            <?php if ($mailError): ?>
                <div class="bg-amber-50 border border-amber-200 text-amber-800 px-3.5 py-2.5 rounded-xl text-xs">
                    <strong>Aviso SMTP:</strong> <?= e($mailError) ?>
                </div>
            <?php endif; ?>

            <?php if ($localPreview): ?>
                <div class="bg-slate-50 border border-slate-200 rounded-xl p-4 space-y-2 text-xs text-slate-600">
                    <div class="flex items-center justify-between">
                        <span class="font-semibold text-slate-800">Modo prueba local (XAMPP)</span>
                        <span class="text-[10px] px-2 py-0.5 rounded-full bg-teal-50 text-teal-700 font-medium">SMTP sin configurar</span>
                    </div>
                    <p>El correo se guardó localmente. Para enviar correos reales a Gmail/Outlook, activa SMTP en <code class="bg-white px-1 py-0.5 rounded border border-slate-200">mail_config.php</code>.</p>
                    <div class="flex items-center justify-between bg-white border border-slate-200 rounded-lg px-3 py-2">
                        <span>Código generado: <strong class="font-mono text-sm text-teal-800 tracking-widest"><?= e($localPreview['code']) ?></strong></span>
                        <a href="<?= e($localPreview['url']) ?>" class="font-medium text-teal-700 hover:underline">Verificar ahora →</a>
                    </div>
                </div>
            <?php endif; ?>

            <form method="POST" action="verificar.php" class="space-y-4">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="verify_code">

                <div>
                    <label for="email" class="block text-xs font-medium text-slate-700 mb-1.5">Correo electrónico</label>
                    <input type="email" id="email" name="email" value="<?= e($pendingEmail) ?>" placeholder="tu@correo.com" required
                           class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-200 rounded-xl text-sm focus:outline-none focus:bg-white focus:border-teal-600 transition">
                </div>

                <div>
                    <label for="code" class="block text-xs font-medium text-slate-700 mb-1.5">Código de 6 dígitos</label>
                    <input type="text" id="code" name="code" inputmode="numeric" maxlength="6" placeholder="000000" required autofocus
                           class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-200 rounded-xl text-center font-mono text-lg tracking-[0.4em] focus:outline-none focus:bg-white focus:border-teal-600 transition">
                </div>

                <button type="submit"
                        class="w-full bg-teal-700 hover:bg-teal-800 text-white font-medium py-2.5 px-4 rounded-xl text-sm transition shadow-sm">
                    Confirmar cuenta
                </button>
            </form>

            <div class="pt-4 border-t border-slate-100 flex items-center justify-between text-xs">
                <form method="POST" action="verificar.php" class="inline">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                    <input type="hidden" name="action" value="resend">
                    <input type="hidden" name="email" value="<?= e($pendingEmail) ?>">
                    <button type="submit" class="font-medium text-teal-700 hover:text-teal-800 hover:underline">
                        Reenviar código
                    </button>
                </form>
                <a href="index.php" class="text-slate-500 hover:text-slate-900">Volver al login</a>
            </div>
        </div>
    </div>
</body>
</html>
