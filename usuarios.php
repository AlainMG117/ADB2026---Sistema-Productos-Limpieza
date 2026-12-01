<?php
require 'config.php';
require 'includes/layout.php';

requireAuth();

if (!isAdmin()) {
    setFlash('error', 'Solo los administradores pueden acceder a la gestión de usuarios.');
    header('Location: ventas.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token de seguridad inválido.');
        header('Location: usuarios.php');
        exit;
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $fullName = trim($_POST['full_name'] ?? '');
        $email    = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';
        $role     = ($_POST['role'] ?? 'vendedor') === 'admin' ? 'admin' : 'vendedor';

        if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            setFlash('error', 'Ingresa nombre, correo válido y contraseña de al menos 6 caracteres.');
        } else {
            $check = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $check->execute([$email]);
            if ($check->fetch()) {
                setFlash('error', 'El correo "' . $email . '" ya está registrado.');
            } else {
                $baseUser = preg_replace('/[^a-zA-Z0-9]/', '', strstr($email, '@', true) ?: 'user');
                $username = substr($baseUser ?: 'user', 0, 24) . '_' . bin2hex(random_bytes(3));
                $stmt = $pdo->prepare('
                    INSERT INTO users (username, email, full_name, password, role, email_verified)
                    VALUES (?, ?, ?, ?, ?, 1)
                ');
                $stmt->execute([$username, $email, $fullName, password_hash($password, PASSWORD_DEFAULT), $role]);
                setFlash('success', 'Usuario creado y verificado correctamente.');
            }
        }
        header('Location: usuarios.php');
        exit;
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === currentUserId()) {
            setFlash('error', 'No puedes eliminar tu propia cuenta activa.');
        } elseif ($id > 0) {
            $pdo->prepare('DELETE FROM products WHERE user_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
            setFlash('success', 'Usuario y su inventario eliminados.');
        }
        header('Location: usuarios.php');
        exit;
    }
}

$users = $pdo->query('
    SELECT u.id, u.email, u.full_name, u.role, u.email_verified, u.created_at,
           (SELECT COUNT(*) FROM products p WHERE p.user_id = u.id) AS product_count
    FROM users u
    ORDER BY u.id ASC
')->fetchAll();

renderHeader('Usuarios', 'usuarios');
?>

<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Usuarios</h1>
        <p class="text-sm text-slate-500 mt-0.5">Cada correo cuenta con su propio inventario independiente.</p>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
    <div class="bg-white border border-slate-200/80 rounded-2xl p-6 space-y-5">
        <h2 class="text-sm font-semibold text-slate-900 pb-3 border-b border-slate-100">Nuevo usuario</h2>
        <form method="POST" action="usuarios.php" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="create">

            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1.5">Nombre completo</label>
                <input type="text" name="full_name" placeholder="Ej. Carlos Ruiz" required
                       class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-sm focus:outline-none focus:bg-white focus:border-teal-600">
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1.5">Correo electrónico</label>
                <input type="email" name="email" placeholder="carlos@correo.com" required
                       class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-sm focus:outline-none focus:bg-white focus:border-teal-600">
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1.5">Contraseña</label>
                <input type="password" name="password" placeholder="Mínimo 6 caracteres" minlength="6" required
                       class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-sm focus:outline-none focus:bg-white focus:border-teal-600">
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1.5">Rol</label>
                <select name="role"
                        class="w-full px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl text-sm focus:outline-none focus:bg-white focus:border-teal-600">
                    <option value="vendedor">Vendedor</option>
                    <option value="admin">Administrador</option>
                </select>
            </div>

            <button type="submit"
                    class="w-full bg-teal-700 hover:bg-teal-800 text-white font-medium py-2.5 px-4 rounded-xl text-sm transition shadow-sm">
                Crear usuario
            </button>
        </form>
    </div>

    <div class="lg:col-span-2 bg-white border border-slate-200/80 rounded-2xl overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-100 text-[11px] font-medium text-slate-400 uppercase tracking-wider">
                        <th class="px-5 py-3.5">Cuenta</th>
                        <th class="px-4 py-3.5">Estado</th>
                        <th class="px-4 py-3.5">Inventario</th>
                        <th class="px-5 py-3.5 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-sm">
                    <?php foreach ($users as $u): ?>
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-2">
                                    <span class="font-medium text-slate-900"><?= e($u['full_name'] ?: $u['email']) ?></span>
                                    <span class="text-[10px] px-2 py-0.5 rounded-full font-medium <?= $u['role'] === 'admin' ? 'bg-teal-700 text-white' : 'bg-slate-100 text-slate-600' ?>">
                                        <?= $u['role'] === 'admin' ? 'Admin' : 'Vendedor' ?>
                                    </span>
                                </div>
                                <div class="text-xs text-slate-400"><?= e($u['email']) ?></div>
                            </td>
                            <td class="px-4 py-4">
                                <?php if ((int)$u['email_verified'] === 1): ?>
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-teal-50 text-teal-800 font-medium">Verificado</span>
                                <?php else: ?>
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-amber-50 text-amber-700 font-medium">Pendiente</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-4 text-xs text-slate-600">
                                <?= (int)$u['product_count'] ?> producto(s)
                            </td>
                            <td class="px-5 py-4 text-right">
                                <?php if ((int)$u['id'] === currentUserId()): ?>
                                    <span class="text-xs text-slate-400">Sesión actual</span>
                                <?php else: ?>
                                    <form method="POST" action="usuarios.php" class="inline" onsubmit="return confirm('¿Eliminar esta cuenta y todos sus productos?')">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                        <button type="submit" class="text-xs font-medium text-rose-500 hover:text-rose-700 transition">Eliminar</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php renderFooter(); ?>
