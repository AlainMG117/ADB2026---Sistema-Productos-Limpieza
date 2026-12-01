<?php
/**
 * Plantilla de configuración SMTP.
 * Copia este archivo como "mail_config.php" y coloca tus credenciales de Gmail/SMTP.
 * El archivo "mail_config.php" está ignorado en .gitignore para proteger tu contraseña.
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
