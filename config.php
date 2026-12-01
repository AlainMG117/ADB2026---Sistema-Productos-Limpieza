<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('America/Mexico_City');

$dbHost = 'localhost';
$dbName = 'limpieza_db';
$dbUser = 'root';
$dbPass = '';

function renderDbError(string $message): void {
    http_response_code(503);
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Error de Conexión — Limpia</title>
        <script src="https://cdn.tailwindcss.com"></script>
    </head>
    <body class="bg-slate-50 text-slate-900 min-h-screen flex items-center justify-center p-6 font-sans antialiased">
        <div class="max-w-md w-full bg-white border border-slate-200 rounded-2xl p-8 shadow-sm space-y-5">
            <div class="w-11 h-11 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z"/>
                </svg>
            </div>
            <div>
                <h1 class="text-lg font-semibold tracking-tight">No se pudo conectar a MySQL</h1>
                <p class="text-sm text-slate-500 mt-1">Asegúrate de que el servicio <strong>MySQL</strong> esté iniciado en el panel de control de XAMPP.</p>
            </div>
            <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 text-xs font-mono text-slate-600 break-words">
                <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
            </div>
            <a href="" class="inline-flex w-full justify-center items-center gap-2 bg-teal-700 hover:bg-teal-800 text-white text-sm font-medium py-2.5 px-4 rounded-xl transition">
                Reintentar conexión
            </a>
        </div>
    </body>
    </html>
    <?php
    exit;
}

function columnExists(PDO $pdo, string $dbName, string $table, string $column): bool {
    $stmt = $pdo->prepare('
        SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?
    ');
    $stmt->execute([$dbName, $table, $column]);
    return (int)$stmt->fetchColumn() > 0;
}

function indexExists(PDO $pdo, string $dbName, string $table, string $indexName): bool {
    $stmt = $pdo->prepare('
        SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ?
    ');
    $stmt->execute([$dbName, $table, $indexName]);
    return (int)$stmt->fetchColumn() > 0;
}

function seedStarterProductsForUser(PDO $pdo, int $userId): void {
    $seedProducts = [
        ['CL-001', 'Cloro en Gel 1L', 'Desinfección', 'Fórmula concentrada blanqueadora y desinfectante para pisos y baños.', 32.50, 28, 6],
        ['DT-002', 'Detergente Líquido 3L', 'Lavandería', 'Limpieza profunda para ropa blanca y de color, aroma fresco.', 115.00, 18, 5],
        ['DS-003', 'Desinfectante Pino 1L', 'Pisos', 'Limpiador multiusos con aceite natural de pino, elimina 99.9% de bacterias.', 28.00, 35, 8],
        ['JB-004', 'Lavatrastes Limón 750ml', 'Cocina', 'Arrancagrasa concentrado suave con las manos.', 36.00, 22, 6],
        ['LV-005', 'Limpiavidrios Spray 500ml', 'Superficies', 'Secado rápido sin marcas para cristales y espejos.', 42.00, 14, 5],
        ['SV-006', 'Suavizante de Telas 2L', 'Lavandería', 'Aroma floral duradero y protección de fibras.', 68.00, 12, 4],
        ['DG-007', 'Desengrasante Multiusos 1L', 'Cocina', 'Ideal para estufas, campanas y superficies difíciles.', 54.00, 4, 5],
        ['AC-008', 'Bolsas para Basura Jumbo (20 pzas)', 'Accesorios', 'Alta resistencia calibre reforzado, 90x120 cm.', 49.00, 3, 5],
    ];
    $stmtSeed = $pdo->prepare('
        INSERT INTO products (user_id, sku, name, category, description, price, stock, min_stock)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ');
    foreach ($seedProducts as $item) {
        $stmtSeed->execute(array_merge([$userId], $item));
    }
}

function initializeDatabase(PDO $pdo, string $dbName): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(50) NOT NULL UNIQUE,
            email VARCHAR(160) NOT NULL UNIQUE,
            full_name VARCHAR(100) NOT NULL DEFAULT '',
            password VARCHAR(255) NOT NULL,
            role ENUM('admin', 'vendedor') NOT NULL DEFAULT 'vendedor',
            email_verified TINYINT(1) NOT NULL DEFAULT 0,
            verification_token VARCHAR(128) DEFAULT NULL,
            verification_code VARCHAR(10) DEFAULT NULL,
            verification_expires_at DATETIME DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS products (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            sku VARCHAR(40) DEFAULT NULL,
            name VARCHAR(150) NOT NULL,
            category VARCHAR(60) NOT NULL DEFAULT 'General',
            description TEXT,
            price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            stock INT NOT NULL DEFAULT 0,
            min_stock INT NOT NULL DEFAULT 5,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_products_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS sales (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            customer_name VARCHAR(120) DEFAULT NULL,
            payment_method VARCHAR(30) NOT NULL DEFAULT 'Efectivo',
            total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            amount_paid DECIMAL(10,2) DEFAULT NULL,
            change_amount DECIMAL(10,2) DEFAULT NULL,
            notes VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_sales_user (user_id),
            INDEX idx_sales_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS sale_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            sale_id INT NOT NULL,
            product_id INT DEFAULT NULL,
            product_name VARCHAR(150) NOT NULL DEFAULT '',
            quantity INT NOT NULL,
            unit_price DECIMAL(10,2) NOT NULL,
            subtotal DECIMAL(10,2) NOT NULL,
            INDEX idx_items_sale (sale_id),
            INDEX idx_items_product (product_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // Migraciones seguras para bases de datos existentes
    $migrations = [
        ['users', 'email', "ALTER TABLE users ADD COLUMN email VARCHAR(160) DEFAULT NULL AFTER username"],
        ['users', 'full_name', "ALTER TABLE users ADD COLUMN full_name VARCHAR(100) NOT NULL DEFAULT '' AFTER email"],
        ['users', 'role', "ALTER TABLE users ADD COLUMN role ENUM('admin','vendedor') NOT NULL DEFAULT 'vendedor' AFTER password"],
        ['users', 'email_verified', "ALTER TABLE users ADD COLUMN email_verified TINYINT(1) NOT NULL DEFAULT 0 AFTER role"],
        ['users', 'verification_token', "ALTER TABLE users ADD COLUMN verification_token VARCHAR(128) DEFAULT NULL AFTER email_verified"],
        ['users', 'verification_code', "ALTER TABLE users ADD COLUMN verification_code VARCHAR(10) DEFAULT NULL AFTER verification_token"],
        ['users', 'verification_expires_at', "ALTER TABLE users ADD COLUMN verification_expires_at DATETIME DEFAULT NULL AFTER verification_code"],
        ['users', 'created_at', "ALTER TABLE users ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP"],
        ['products', 'user_id', "ALTER TABLE products ADD COLUMN user_id INT NOT NULL DEFAULT 0 AFTER id"],
        ['products', 'sku', "ALTER TABLE products ADD COLUMN sku VARCHAR(40) DEFAULT NULL AFTER user_id"],
        ['products', 'category', "ALTER TABLE products ADD COLUMN category VARCHAR(60) NOT NULL DEFAULT 'General' AFTER name"],
        ['products', 'min_stock', "ALTER TABLE products ADD COLUMN min_stock INT NOT NULL DEFAULT 5 AFTER stock"],
        ['products', 'created_at', "ALTER TABLE products ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP"],
        ['sales', 'customer_name', "ALTER TABLE sales ADD COLUMN customer_name VARCHAR(120) DEFAULT NULL AFTER user_id"],
        ['sales', 'payment_method', "ALTER TABLE sales ADD COLUMN payment_method VARCHAR(30) NOT NULL DEFAULT 'Efectivo' AFTER customer_name"],
        ['sales', 'amount_paid', "ALTER TABLE sales ADD COLUMN amount_paid DECIMAL(10,2) DEFAULT NULL AFTER total_amount"],
        ['sales', 'change_amount', "ALTER TABLE sales ADD COLUMN change_amount DECIMAL(10,2) DEFAULT NULL AFTER amount_paid"],
        ['sales', 'notes', "ALTER TABLE sales ADD COLUMN notes VARCHAR(255) DEFAULT NULL AFTER change_amount"],
        ['sale_items', 'product_name', "ALTER TABLE sale_items ADD COLUMN product_name VARCHAR(150) NOT NULL DEFAULT '' AFTER product_id"],
    ];

    foreach ($migrations as [$table, $col, $sql]) {
        if (!columnExists($pdo, $dbName, $table, $col)) {
            $pdo->exec($sql);
        }
    }

    // Asignar correos a usuarios antiguos sin correo y marcar existentes como verificados
    $pdo->exec("UPDATE users SET email = CONCAT(username, '@limpia.local'), email_verified = 1 WHERE email IS NULL OR email = ''");

    if (!indexExists($pdo, $dbName, 'users', 'uniq_users_email')) {
        try {
            $pdo->exec("ALTER TABLE users ADD UNIQUE INDEX uniq_users_email (email)");
        } catch (PDOException $e) {
            // Ya existe un índice único sobre email
        }
    }

    if (!indexExists($pdo, $dbName, 'products', 'idx_products_user')) {
        $pdo->exec("ALTER TABLE products ADD INDEX idx_products_user (user_id)");
    }

    // Asegurar que exista el usuario administrador demo por defecto
    $stmtAdmin = $pdo->prepare('SELECT id, role FROM users WHERE email = ? OR username = ? LIMIT 1');
    $stmtAdmin->execute(['admin@limpia.local', 'admin']);
    $admin = $stmtAdmin->fetch(PDO::FETCH_ASSOC);

    if (!$admin) {
        $hash = password_hash('admin123', PASSWORD_DEFAULT);
        $stmtInsert = $pdo->prepare('
            INSERT INTO users (username, email, full_name, password, role, email_verified)
            VALUES (?, ?, ?, ?, ?, 1)
        ');
        $stmtInsert->execute(['admin', 'admin@limpia.local', 'Administrador', $hash, 'admin']);
        $adminId = (int)$pdo->lastInsertId();
    } else {
        $adminId = (int)$admin['id'];
        $pdo->prepare("
            UPDATE users
            SET role = 'admin',
                email = IF(email IS NULL OR email = '', 'admin@limpia.local', email),
                full_name = IF(full_name = '', 'Administrador', full_name),
                email_verified = 1
            WHERE id = ?
        ")->execute([$adminId]);
    }

    // Asignar productos antiguos sin propietario al administrador
    $pdo->prepare('UPDATE products SET user_id = ? WHERE user_id = 0')->execute([$adminId]);

    // Sembrar productos iniciales para el admin solo si no tiene ninguno
    $stmtAdminProducts = $pdo->prepare('SELECT COUNT(*) FROM products WHERE user_id = ?');
    $stmtAdminProducts->execute([$adminId]);
    if ((int)$stmtAdminProducts->fetchColumn() === 0) {
        seedStarterProductsForUser($pdo, $adminId);
    }
}

try {
    $pdoServer = new PDO("mysql:host=$dbHost;charset=utf8mb4", $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $pdoServer->exec("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdoServer = null;

    $pdo = new PDO("mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    if (empty($_SESSION['_db_schema_v2'])) {
        initializeDatabase($pdo, $dbName);
        $_SESSION['_db_schema_v2'] = true;
    }
} catch (PDOException $e) {
    renderDbError($e->getMessage());
}

function e(?string $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function currentUserId(): int {
    return (int)($_SESSION['user_id'] ?? 0);
}

function requireAuth(): void {
    if (!isset($_SESSION['user_id'])) {
        header('Location: index.php');
        exit;
    }
}

function isAdmin(): bool {
    return ($_SESSION['role'] ?? '') === 'admin';
}

function csrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(?string $token): bool {
    return is_string($token) && isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function setFlash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array {
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function productCategories(): array {
    return ['Desinfección', 'Lavandería', 'Pisos', 'Cocina', 'Superficies', 'Accesorios', 'General'];
}

function formatPesos(float $amount): string {
    return '$' . number_format($amount, 2) . ' MXN';
}

function appBaseUrl(): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/limpieza/index.php')), '/');
    return $scheme . '://' . $host . $dir;
}
