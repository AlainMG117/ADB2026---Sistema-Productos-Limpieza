<?php
/**
 * Configuración SMTP para envío real de correos de verificación.
 * Cambia 'enabled' => true y completa 'username', 'password' y 'from_email'.
 *
 * Mientras 'enabled' sea false, el sistema funcionará en modo local de prueba
 * guardando el correo generado y mostrando el enlace/código para probar sin bloqueo.
 */
return [
    'enabled' => true,
    'host' => 'smtp.gmail.com',
    'port' => 587,          // 587 para STARTTLS, 465 para SSL
    'encryption' => 'tls',        // 'tls' o 'ssl'
    'username' => '',           // tu_correo@gmail.com
    'password' => '',           // contraseña de aplicación de 16 caracteres
    'from_email' => '',           // tu_correo@gmail.com
    'from_name' => 'Limpia',
];
