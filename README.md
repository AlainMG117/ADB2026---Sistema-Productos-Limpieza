# Limpia — Sistema de Inventario y Punto de Venta

Aplicación web minimalista en PHP y MySQL (XAMPP) para la gestión de productos de limpieza con inventario independiente por cuenta, punto de venta en pesos mexicanos (MXN) y verificación de correo electrónico por SMTP.

## Características principales

- **Autenticación por correo y contraseña** con verificación de dominio (DNS MX/A) y código de 6 dígitos enviado por correo real vía Gmail SMTP (TLS).
- **Cuentas independientes**: cada usuario gestiona su propio inventario, ventas, métricas e historial.
- **Punto de Venta (POS)** en pesos mexicanos (`MXN`) con catálogo visual, buscador, filtros por categoría, cálculo automático de cambio y ticket imprimible.
- **Inventario** con ajuste rápido de existencias (`−` / `+`), alertas de stock bajo, búsqueda por nombre/SKU y carga opcional de productos de ejemplo.
- **Resumen e Historial** con KPIs diarios/mensuales, filtros por fecha/método de pago y exportación a CSV.
- **Diseño minimalista** en paleta Slate + Teal sobrio con Tailwind CSS.

## Instalación en XAMPP

1. Clona este repositorio dentro de `C:\xampp\htdocs\limpieza`.
2. Inicia **Apache** y **MySQL** desde el Panel de Control de XAMPP.
3. Abre `http://localhost/limpieza/` en tu navegador (la base de datos `limpieza_db`, las tablas y la cuenta demo `admin@limpia.local` / `admin123` se crean automáticamente).

## Configurar envío real de correos (Gmail SMTP)

1. Copia `mail_config.example.php` como `mail_config.php`.
2. Activa la verificación en 2 pasos en tu cuenta de Google y genera una **Contraseña de aplicación**.
3. En `mail_config.php`, cambia `'enabled' => true` y coloca tu correo en `username` y `from_email`, junto con la contraseña de aplicación en `password`.
