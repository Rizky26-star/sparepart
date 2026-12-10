<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params([
        'httponly' => true,
        'secure'   => $isHttps,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!$token || !hash_equals(csrf_token(), (string)$token)) {
        http_response_code(403);
        die('Permintaan tidak valid (CSRF token tidak cocok). Silakan muat ulang halaman.');
    }
}

/**
 * Mengambil data user aktif + daftar permission RBAC terbaru langsung dari database,
 * sehingga perubahan matriks RBAC langsung berlaku real-time.
 */
function current_user(): ?array
{
    static $cached = false;
    static $user = null;

    if ($cached) {
        return $user;
    }
    $cached = true;

    if (empty($_SESSION['user_id'])) {
        return null;
    }

    try {
        $pdo = get_pdo();
        $stmt = $pdo->prepare(
            'SELECT u.id, u.role_id, u.username, u.full_name, u.email, u.phone, u.is_active,
                    r.slug AS role_slug, r.name AS role_name
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.id = ? LIMIT 1'
        );
        $stmt->execute([(int)$_SESSION['user_id']]);
        $row = $stmt->fetch();

        if (!$row || (int)$row['is_active'] !== 1) {
            unset($_SESSION['user_id']);
            return null;
        }

        $permStmt = $pdo->prepare(
            'SELECT p.slug
             FROM role_permissions rp
             INNER JOIN permissions p ON p.id = rp.permission_id
             WHERE rp.role_id = ?'
        );
        $permStmt->execute([(int)$row['role_id']]);
        $row['permissions'] = $permStmt->fetchAll(PDO::FETCH_COLUMN);

        $user = $row;
        return $user;
    } catch (Throwable $e) {
        return null;
    }
}

function has_permission(string $slug): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    return in_array($slug, $user['permissions'] ?? [], true);
}

function has_any_permission(string ...$slugs): bool
{
    foreach ($slugs as $slug) {
        if (has_permission($slug)) {
            return true;
        }
    }
    return false;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        redirect('login.php');
    }
    return $user;
}

function require_permission(string $slug, ?string $pageTitle = null): array
{
    $user = require_login();
    if (!has_permission($slug)) {
        http_response_code(403);
        $title = $pageTitle ?? 'Akses Ditolak';
        $permLabel = $slug;
        try {
            $lblStmt = get_pdo()->prepare('SELECT label FROM permissions WHERE slug = ? LIMIT 1');
            $lblStmt->execute([$slug]);
            $foundLabel = $lblStmt->fetchColumn();
            if ($foundLabel) {
                $permLabel = (string)$foundLabel;
            }
        } catch (Throwable $e) {
        }
        include __DIR__ . '/header.php';
        ?>
        <div class="card empty-state" style="max-width:560px;margin:48px auto;padding:36px 28px;">
            <div class="badge badge-danger" style="margin-bottom:12px;">403 &mdash; Akses Dibatasi RBAC</div>
            <h2 style="margin:0 0 8px;font-size:20px;">Anda Tidak Memiliki Izin Membuka Fitur Ini</h2>
            <p class="text-muted" style="margin:0 0 18px;line-height:1.6;">
                Akun Anda login sebagai <strong><?= e($user['role_name']) ?></strong>.
                Fitur ini memerlukan izin <strong>&ldquo;<?= e($permLabel) ?>&rdquo;</strong> yang saat ini tidak diaktifkan untuk role Anda.
            </p>
            <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">
                <a href="dashboard.php" class="btn btn-primary">Kembali ke Dashboard</a>
                <a href="spareparts.php" class="btn btn-secondary">Lihat Katalog Sparepart</a>
            </div>
        </div>
        <?php
        include __DIR__ . '/footer.php';
        exit;
    }
    return $user;
}

function log_activity(string $action, string $module, string $description): void
{
    try {
        $pdo = get_pdo();
        $userId = $_SESSION['user_id'] ?? null;
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $stmt = $pdo->prepare(
            'INSERT INTO activity_logs (user_id, action, module, description, ip_address) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$userId ? (int)$userId : null, $action, $module, $description, $ip]);
    } catch (Throwable $e) {
        // Jangan gagalkan operasi bisnis hanya karena audit log
    }
}
