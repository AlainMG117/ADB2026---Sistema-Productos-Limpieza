<?php
/**
 * Plantilla de configuración SMTP para envío real de correos de verificación.
 *
 * Copia este archivo como "mail_config.php" y completa tus datos:
 * 1. Activa la verificación en 2 pasos en tu cuenta de Google.
 * 2. Crea una "Contraseña de aplicación" en myaccount.google.com/apppasswords.
 * 3. Cambia 'enabled' => true y completa 'username', 'password' y 'from_email'.
 */
return [
    'enabled'    => false,
    'host'       => 'smtp.gmail.com',
    'port'       => 587,          // 587 para STARTTLS, 465 para SSL
    'encryption' => 'tls',        // 'tls' o 'ssl'
    'username'   => '',           // tu_correo@gmail.com
    'password'   => '',           // contraseña de aplicación de 16 caracteres
    'from_email' => '',           // tu_correo@gmail.com
    'from_name'  => 'Limpia',
];
