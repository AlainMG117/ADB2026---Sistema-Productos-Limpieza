<?php
/**
 * Plantilla de configuración SMTP para envío real de correos de verificación.
 *
 * Pasos para activar el envío real (ejemplo con Gmail):
 * 1. Copia este archivo como "mail_config.php" en la raíz del proyecto.
 * 2. Activa la verificación en 2 pasos en tu cuenta de Google.
 * 3. Crea una "Contraseña de aplicación" en https://myaccount.google.com/apppasswords.
 * 4. Cambia 'enabled' => true y coloca tu correo y contraseña de aplicación.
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
