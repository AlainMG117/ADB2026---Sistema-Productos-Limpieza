# Limpia — Sistema de Productos de Limpieza (POS e Inventario)

Aplicación web minimalista en **PHP + MySQL + Tailwind CSS** para la gestión de una tienda de productos de limpieza en pesos mexicanos (**MXN**), con cuentas independientes por correo electrónico y verificación real por SMTP.

## Características principales

- **Autenticación por correo y verificación real**:
  - Registro con validación de dominio DNS (`MX`/`A`) y código de verificación de 6 dígitos + enlace de confirmación.
  - Envío real de correos mediante cliente **SMTP TLS/SSL** integrado (compatible con Gmail usando Contraseña de aplicación) o modo local de prueba para XAMPP.
- **Inventarios independientes por cuenta**:
  - Cada usuario registrado administra su propio inventario, ventas, métricas e historial sin mezclarse con otras cuentas.
- **Punto de Venta (POS)**:
  - Catálogo visual con buscador, filtros por categoría, carrito interactivo, métodos de pago (`Efectivo`, `Tarjeta`, `Transferencia`), cálculo automático de cambio y ticket imprimible.
- **Resumen y métricas**:
  - Ventas del día, ingresos del mes, valor de inventario, alertas de stock bajo, últimas ventas y productos más vendidos.
- **Historial y exportación**:
  - Filtros por ticket, cliente, rango de fechas y método de pago, con descarga en **CSV**.
- **Auto-configuración de base de datos**:
  - Al abrir la aplicación por primera vez se crean automáticamente la base `limpieza_db`, las tablas y la cuenta demo (`admin@limpia.local` / `admin123`).

## Instalación local con XAMPP

1. Clona o copia este repositorio dentro de `C:\xampp\htdocs\limpieza`.
2. Inicia **Apache** y **MySQL** desde el Panel de Control de XAMPP.
3. (Opcional, para correos reales) Copia `mail_config.example.php` como `mail_config.php`, activa `'enabled' => true` y coloca tu correo de Gmail junto con tu Contraseña de aplicación.
4. Abre `http://localhost/limpieza/` en tu navegador.

## Seguridad

- `mail_config.php` está excluido en `.gitignore` para evitar subir contraseñas SMTP al repositorio.
- Contraseñas cifradas con `password_hash()` y formularios protegidos con tokens CSRF.
