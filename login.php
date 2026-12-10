<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

if (current_user()) {
    redirect('dashboard.php');
}

$error = '';
$dbNotReady = false;

try {
    $pdo = get_pdo();
    $pdo->query('SELECT 1 FROM users LIMIT 1');
} catch (Throwable $e) {
    $dbNotReady = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$dbNotReady) {
    verify_csrf();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        $stmt = $pdo->prepare(
            'SELECT u.id, u.username, u.full_name, u.password_hash, u.is_active, r.name AS role_name
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.username = ? LIMIT 1'
        );
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $error = 'Username atau password tidak sesuai.';
        } elseif ((int)$user['is_active'] !== 1) {
            $error = 'Akun ini sedang dinonaktifkan oleh Owner.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];
            $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([(int)$user['id']]);
            log_activity('LOGIN', 'Autentikasi', $user['full_name'] . ' (' . $user['role_name'] . ') masuk ke sistem.');
            redirect('dashboard.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk &mdash; <?= e(APP_NAME) ?></title>
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('simspar_theme');
                var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
                document.documentElement.setAttribute('data-theme', saved || (prefersDark ? 'dark' : 'light'));
            } catch (e) {}
        })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/app.css?v=<?= e(APP_VERSION) ?>">
</head>
<body class="login-page">
    <div class="ambient-bg" aria-hidden="true">
        <span class="orb orb-1"></span>
        <span class="orb orb-2"></span>
        <span class="orb orb-3"></span>
    </div>
    <div class="login-theme-float">
        <button type="button" class="theme-toggle" id="themeToggle" title="Ganti Tema Light / Dark">
            <span class="theme-icon" aria-hidden="true"></span>
            <span class="theme-label">Light</span>
        </button>
    </div>
    <div class="login-shell">
        <div class="login-form-pane">
            <div style="display:flex;align-items:center;gap:12px;margin-bottom:22px;">
                <span class="brand-mark" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
                </span>
                <div>
                    <div style="font-size:17px;font-weight:700;color:var(--text-main);letter-spacing:-0.02em;line-height:1.2;"><?= e(APP_NAME) ?></div>
                    <div class="text-muted" style="font-size:12px;margin-top:2px;">Masuk ke Sistem</div>
                </div>
            </div>

            <?php if ($dbNotReady): ?>
                <div class="alert alert-warning" style="flex-direction:column;align-items:flex-start;">
                    <strong>Database belum siap.</strong>
                    <span>Tabel aplikasi belum ditemukan di database target.</span>
                    <a href="setup.php" class="btn btn-accent btn-sm" style="margin-top:6px;">Buka Halaman Setup Database</a>
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post" autocomplete="off">
                <?= csrf_field() ?>
                <div class="form-group" style="margin-bottom:14px;">
                    <label class="form-label" for="username">Username</label>
                    <input type="text" id="username" name="username" class="form-control"
                           value="<?= e($_POST['username'] ?? '') ?>" placeholder="Masukkan username" required autofocus>
                </div>
                <div class="form-group" style="margin-bottom:22px;">
                    <label class="form-label" for="password">Password</label>
                    <div class="password-wrap">
                        <input type="password" id="password" name="password" class="form-control"
                               placeholder="Masukkan password" required>
                        <button type="button" class="pw-toggle" onclick="togglePassword()" aria-label="Tampilkan Password" title="Lihat/Sembunyikan Password">
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                </div>
                <button type="submit" class="btn btn-accent" style="width:100%;padding:11px 14px;" <?= $dbNotReady ? 'disabled' : '' ?>>
                    Masuk
                </button>
            </form>
        </div>
    </div>

    <script src="assets/js/app.js?v=<?= e(APP_VERSION) ?>"></script>
    <script>
        function togglePassword() {
            var pw = document.getElementById('password');
            if (pw) pw.type = pw.type === 'password' ? 'text' : 'password';
        }
    </script>
</body>
</html>
