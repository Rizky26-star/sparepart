<?php
declare(strict_types=1);
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';

$cfg = db_config();
$status = '';
$error = '';
$alreadyInstalled = false;

try {
    $pdo = get_pdo();
    $check = $pdo->query("SHOW TABLES LIKE 'roles'")->fetchColumn();
    if ($check) {
        $alreadyInstalled = true;
    }
} catch (Throwable $e) {
    $error = 'Koneksi ke database gagal: ' . $e->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$alreadyInstalled && $error === '') {
    try {
        $sqlFile = __DIR__ . '/database/schema_and_seed.sql';
        if (!is_file($sqlFile)) {
            throw new RuntimeException('File schema_and_seed.sql tidak ditemukan.');
        }
        $sql = file_get_contents($sqlFile);
        $pdo->exec($sql);
        $alreadyInstalled = true;
        $status = 'Skema database dan data awal berhasil diimpor. Silakan lanjut ke halaman login.';
    } catch (Throwable $e) {
        $error = 'Gagal mengimpor SQL: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup Database &mdash; <?= e(APP_NAME) ?></title>
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('simspar_theme');
                var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
                document.documentElement.setAttribute('data-theme', saved || (prefersDark ? 'dark' : 'light'));
            } catch (e) {}
        })();
    </script>
    <link rel="stylesheet" href="assets/css/app.css?v=<?= e(APP_VERSION) ?>">
</head>
<body class="login-page">
    <div class="ambient-bg" aria-hidden="true">
        <span class="orb orb-1"></span>
        <span class="orb orb-2"></span>
        <span class="orb orb-3"></span>
    </div>
    <div class="card" style="position:relative;z-index:2;width:100%;max-width:540px;">
        <div class="card-header">
            <h2 class="card-title">Inisialisasi Database <?= e(APP_NAME) ?></h2>
        </div>
        <div class="card-body">
            <p class="text-muted" style="margin-top:0;">
                Konfigurasi target saat ini:
                <span class="mono-pill"><?= e($cfg['host']) ?>:<?= e($cfg['port']) ?></span>
                Database: <span class="mono-pill"><?= e($cfg['dbname']) ?></span>
            </p>

            <?php if ($status): ?>
                <div class="alert alert-success"><?= e($status) ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-danger"><?= e($error) ?></div>
            <?php endif; ?>

            <?php if ($alreadyInstalled): ?>
                <div class="alert alert-info">
                    Database sudah terpasang dan siap digunakan. Untuk keamanan, fitur instalasi otomatis dinonaktifkan.
                </div>
                <a href="login.php" class="btn btn-primary">Lanjut ke Halaman Login</a>
            <?php elseif ($error === ''): ?>
                <p>Klik tombol di bawah untuk membuat 12 tabel sistem beserta data awal sparepart, kategori, supplier, role, dan akun demo.</p>
                <form method="post">
                    <button type="submit" class="btn btn-accent">Impor Skema &amp; Data Awal Sekarang</button>
                </form>
            <?php else: ?>
                <p class="form-hint">Pastikan database sudah dibuat dan kredensial di <code>config/database.php</code> atau <code>config/database.local.php</code> sesuai.</p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
