# Limpia — Sistema de Productos de Limpieza (PHP + MySQL)

Aplicación web minimalista para gestionar inventario, punto de venta (POS) e historial de ventas en pesos mexicanos (**MXN**), con cuentas independientes por correo electrónico y verificación real vía SMTP.

## Características
- **Autenticación por correo y contraseña** con validación de dominio DNS y código de verificación de 6 dígitos.
- **Inventarios independientes por cuenta**: cada usuario administra sus propios productos, stock y ventas.
- **Punto de Venta (POS)** con catálogo visual, buscador, filtros por categoría, métodos de pago, cálculo de cambio y ticket imprimible.
- **Panel de Resumen** con métricas diarias, mensuales, valor de inventario y alertas de stock bajo.
- **Historial de ventas** con filtros por fecha, cliente, método de pago y exportación a CSV.
- **Base de datos automática**: al abrir el proyecto con MySQL activo se crea `limpieza_db` y sus tablas automáticamente.

## Instalación en XAMPP
1. Copia la carpeta del proyecto dentro de `C:\xampp\htdocs\limpieza`.
2. Inicia **Apache** y **MySQL** en XAMPP Control Panel.
3. Abre `http://localhost/limpieza/`.
   - Cuenta demo inicial: `admin@limpia.local` / `admin123`.

## Configurar envío real de correos (Gmail SMTP)
1. Copia `mail_config.example.php` como `mail_config.php` (ignorado por Git para proteger tus credenciales).
2. Activa la verificación en 2 pasos en tu cuenta de Google y crea una **Contraseña de aplicación**.
3. En `mail_config.php`, establece `'enabled' => true` y completa `username`, `password` y `from_email`.
