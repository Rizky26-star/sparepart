<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$user = require_permission('audit.view', 'Log Aktivitas Sistem');
$pdo = get_pdo();
$title = 'Log Aktivitas Sistem';

$moduleFilter = trim((string)($_GET['module'] ?? ''));
$sql = 'SELECT l.*, u.username, u.full_name, r.name AS role_name
        FROM activity_logs l
        LEFT JOIN users u ON u.id = l.user_id
        LEFT JOIN roles r ON r.id = u.role_id';
$params = [];
if ($moduleFilter !== '') {
    $sql .= ' WHERE l.module = ?';
    $params[] = $moduleFilter;
}
$sql .= ' ORDER BY l.created_at DESC, l.id DESC LIMIT 100';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$modules = $pdo->query('SELECT DISTINCT module FROM activity_logs ORDER BY module ASC')->fetchAll(PDO::FETCH_COLUMN);

include __DIR__ . '/includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <form method="get" class="filter-bar">
            <select name="module" class="form-control" style="max-width:210px;" onchange="this.form.submit()">
                <option value="">Semua Modul</option>
                <?php foreach ($modules as $mod): ?>
                    <option value="<?= e($mod) ?>" <?= $moduleFilter === $mod ? 'selected' : '' ?>><?= e($mod) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if ($moduleFilter !== ''): ?>
                <a href="activity_logs.php" class="btn btn-secondary">Reset</a>
            <?php endif; ?>
        </form>
        <span class="text-muted" style="font-size:12.5px;">Menampilkan maks. 100 aktivitas terbaru</span>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Pengguna</th>
                    <th>Modul</th>
                    <th>Aksi</th>
                    <th>Keterangan</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr><td colspan="5" class="empty-state text-muted">Belum ada catatan aktivitas.</td></tr>
                <?php else: ?>
                    <?php foreach ($logs as $l): ?>
                        <tr>
                            <td class="text-muted" style="white-space:nowrap;"><?= e(indo_date($l['created_at'], true)) ?></td>
                            <td>
                                <div class="fw-600"><?= e($l['full_name'] ?: 'Sistem') ?></div>
                                <div class="text-muted" style="font-size:11.5px;"><?= e($l['role_name'] ?: '-') ?></div>
                            </td>
                            <td><span class="badge badge-neutral"><?= e($l['module']) ?></span></td>
                            <td><span class="mono-pill"><?= e($l['action']) ?></span></td>
                            <td><?= e($l['description']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
