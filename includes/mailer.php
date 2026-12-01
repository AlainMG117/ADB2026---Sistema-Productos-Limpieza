<?php

function validateEmailAddress(string $email): array {
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['valid' => false, 'error' => 'Ingresa un correo electrónico válido.'];
    }

    $parts = explode('@', $email);
    $domain = $parts[1] ?? '';
    if ($domain === '' || !str_contains($domain, '.')) {
        return ['valid' => false, 'error' => 'El dominio del correo no es válido.'];
    }

    // Verificar que el dominio del correo exista realmente (registros MX o A)
    $hasMx = @checkdnsrr($domain, 'MX');
    $hasA  = $hasMx ? true : @checkdnsrr($domain, 'A');

    if (!$hasMx && !$hasA) {
        return [
            'valid' => false,
            'error' => "El dominio \"{$domain}\" no parece existir o no puede recibir correos. Verifica que esté bien escrito.",
        ];
    }

    return ['valid' => true, 'email' => $email];
}

function smtpReadResponse($socket): string {
    $response = '';
    while (($line = fgets($socket, 515)) !== false) {
        $response .= $line;
        if (isset($line[3]) && $line[3] === ' ') {
            break;
        }
    }
    return $response;
}

function smtpCommand($socket, string $command, array $expectedCodes): void {
    fwrite($socket, $command . "\r\n");
    $resp = smtpReadResponse($socket);
    $code = (int)substr($resp, 0, 3);
    if (!in_array($code, $expectedCodes, true)) {
        throw new RuntimeException('Error SMTP (' . $code . '): ' . trim($resp));
    }
}

function sendViaSmtp(array $cfg, string $toEmail, string $toName, string $subject, string $htmlBody): void {
    $host = trim((string)($cfg['host'] ?? 'smtp.gmail.com'));
    $port = (int)($cfg['port'] ?? 587);
    $encryption = strtolower(trim((string)($cfg['encryption'] ?? 'tls')));
    $username = trim((string)($cfg['username'] ?? ''));
    $password = preg_replace('/\s+/', '', (string)($cfg['password'] ?? ''));

    if ($username === '') {
        throw new RuntimeException('Falta tu correo de Gmail en el campo "username" de mail_config.php.');
    }
    if ($password === '') {
        throw new RuntimeException('Falta tu Contraseña de aplicación en el campo "password" de mail_config.php.');
    }

    $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;

    $sslOptions = [
        'verify_peer' => true,
        'verify_peer_name' => true,
        'allow_self_signed' => false,
    ];
    $xamppCaBundle = 'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt';
    if (is_file($xamppCaBundle)) {
        $sslOptions['cafile'] = $xamppCaBundle;
    }

    $context = stream_context_create(['ssl' => $sslOptions]);

    $socket = @stream_socket_client($remote, $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $context);
    if (!$socket) {
        throw new RuntimeException("No se pudo conectar a {$host}:{$port} ({$errno}): {$errstr}");
    }

    stream_set_timeout($socket, 20);

    try {
        $greeting = smtpReadResponse($socket);
        if ((int)substr($greeting, 0, 3) !== 220) {
            throw new RuntimeException('Respuesta inicial SMTP inesperada: ' . trim($greeting));
        }

        $clientHost = 'localhost';
        smtpCommand($socket, 'EHLO ' . $clientHost, [250]);

        if ($encryption === 'tls') {
            smtpCommand($socket, 'STARTTLS', [220]);
            $cryptoMethod = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            }
            $cryptoOk = @stream_socket_enable_crypto($socket, true, $cryptoMethod);
            if (!$cryptoOk) {
                throw new RuntimeException('No se pudo establecer conexión cifrada TLS con Gmail.');
            }
            smtpCommand($socket, 'EHLO ' . $clientHost, [250]);
        }

        smtpCommand($socket, 'AUTH LOGIN', [334]);
        smtpCommand($socket, base64_encode($username), [334]);
        smtpCommand($socket, base64_encode($password), [235]);

        $fromEmail = trim((string)($cfg['from_email'] ?? '')) ?: $username;
        $fromName  = trim((string)($cfg['from_name'] ?? '')) ?: 'Limpia';

        smtpCommand($socket, 'MAIL FROM:<' . $fromEmail . '>', [250]);
        smtpCommand($socket, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
        smtpCommand($socket, 'DATA', [354]);

        $encodedSubject  = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
        $encodedToName   = '=?UTF-8?B?' . base64_encode($toName ?: $toEmail) . '?=';

        $headers = [
            "Date: " . date('r'),
            "From: {$encodedFromName} <{$fromEmail}>",
            "To: {$encodedToName} <{$toEmail}>",
            "Reply-To: {$fromEmail}",
            "Subject: {$encodedSubject}",
            "MIME-Version: 1.0",
            "Content-Type: text/html; charset=UTF-8",
            "Content-Transfer-Encoding: base64",
        ];

        $message = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($htmlBody)) . "\r\n.";
        smtpCommand($socket, $message, [250]);
        smtpCommand($socket, 'QUIT', [221, 250]);
    } finally {
        fclose($socket);
    }
}

function loadMailConfig(): array {
    $localFile = __DIR__ . '/../mail_config.php';
    if (is_file($localFile)) {
        return require $localFile;
    }
    $exampleFile = __DIR__ . '/../mail_config.example.php';
    if (is_file($exampleFile)) {
        return require $exampleFile;
    }
    return ['enabled' => false];
}

function sendVerificationEmail(string $toEmail, string $fullName, string $code, string $verifyUrl): array {
    $cfg = loadMailConfig();
    $subject = 'Tu código de verificación (' . $code . ') — Limpia';
    $safeName = htmlspecialchars($fullName ?: 'usuario', ENT_QUOTES, 'UTF-8');
    $safeUrl  = htmlspecialchars($verifyUrl, ENT_QUOTES, 'UTF-8');
    $safeCode = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');

    $html = <<<HTML
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"></head>
<body style="margin:0;padding:32px;background:#F6F8F8;font-family:Inter,Arial,sans-serif;color:#0f172a;">
  <div style="max-width:460px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:16px;padding:32px;">
    <div style="font-size:18px;font-weight:700;color:#0f766e;margin-bottom:8px;">Limpia</div>
    <h1 style="font-size:20px;margin:0 0 12px;color:#0f172a;">Confirma tu correo electrónico</h1>
    <p style="font-size:14px;line-height:1.6;color:#475569;margin:0 0 20px;">
      Hola <strong>{$safeName}</strong>, gracias por registrarte. Para activar tu cuenta y acceder a tu inventario privado, ingresa el siguiente código en la página:
    </p>
    <div style="background:#f0fdfa;border:1px solid #ccfbf1;border-radius:12px;padding:18px;text-align:center;margin-bottom:20px;">
      <div style="font-size:11px;text-transform:uppercase;letter-spacing:1px;color:#0f766e;margin-bottom:6px;">Código de verificación</div>
      <div style="font-size:32px;font-weight:700;letter-spacing:8px;color:#115e59;">{$safeCode}</div>
    </div>
    <div style="text-align:center;margin-bottom:20px;">
      <a href="{$safeUrl}" style="display:inline-block;background:#0f766e;color:#ffffff;text-decoration:none;font-size:14px;font-weight:600;padding:12px 24px;border-radius:10px;">
        O verificar con un clic
      </a>
    </div>
    <p style="font-size:12px;color:#94a3b8;margin:0;">
      Este código expira en 30 minutos. Si no creaste esta cuenta, puedes ignorar este mensaje.
    </p>
  </div>
</body>
</html>
HTML;

    // Si SMTP está activado, SIEMPRE enviar de forma real (nunca caer a modo local)
    if (!empty($cfg['enabled'])) {
        try {
            sendViaSmtp($cfg, $toEmail, $fullName, $subject, $html);
            return ['ok' => true, 'mode' => 'smtp'];
        } catch (Throwable $e) {
            return ['ok' => false, 'mode' => 'smtp', 'error' => $e->getMessage()];
        }
    }

    // Modo prueba local solo cuando enabled => false
    $dir = __DIR__ . '/../storage/emails';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $filename = date('Ymd_His') . '_' . preg_replace('/[^a-zA-Z0-9]/', '_', $toEmail) . '.html';
    @file_put_contents($dir . '/' . $filename, $html);

    return [
        'ok' => true,
        'mode' => 'local',
        'code' => $code,
        'verify_url' => $verifyUrl,
        'file' => 'storage/emails/' . $filename,
    ];
}
