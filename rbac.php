<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$user = require_permission('rbac.manage', 'Pengelolaan Role & RBAC');
$pdo = get_pdo();
$title = 'Pengelolaan Role & RBAC';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_role') {
        $name = trim((string)($_POST['name'] ?? ''));
        $slug = strtolower(preg_replace('/[^a-zA-Z0-9_]+/', '_', trim((string)($_POST['slug'] ?? ''))));
        $desc = trim((string)($_POST['description'] ?? ''));

        if ($name === '' || $slug === '') {
            set_flash('danger', 'Nama dan slug role wajib diisi.');
        } else {
            try {
                $pdo->prepare('INSERT INTO roles (slug, name, description, is_system) VALUES (?, ?, ?, 0)')
                    ->execute([$slug, $name, $desc]);
                $newId = (int)$pdo->lastInsertId();
                // Beri izin dasar dashboard.view secara default
                $dashPerm = $pdo->query("SELECT id FROM permissions WHERE slug = 'dashboard.view'")->fetchColumn();
                if ($dashPerm) {
                    $pdo->prepare('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)')->execute([$newId, $dashPerm]);
                }
                log_activity('CREATE_ROLE', 'RBAC', "Membuat role baru: $name ($slug)");
                set_flash('success', "Role \"$name\" berhasil dibuat. Silakan atur hak aksesnya.");
                redirect('rbac.php?role_id=' . $newId);
            } catch (PDOException $e) {
                set_flash('danger', 'Slug role sudah digunakan.');
            }
        }
        redirect('rbac.php');
    }

    if ($action === 'update_role') {
        $roleId = (int)($_POST['role_id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));
        if ($roleId > 0 && $name !== '') {
            $pdo->prepare('UPDATE roles SET name = ?, description = ? WHERE id = ?')->execute([$name, $desc, $roleId]);
            log_activity('UPDATE_ROLE', 'RBAC', "Memperbarui info role #$roleId ($name)");
            set_flash('success', "Informasi role \"$name\" diperbarui.");
        }
        redirect('rbac.php?role_id=' . $roleId);
    }

    if ($action === 'delete_role') {
        $roleId = (int)($_POST['role_id'] ?? 0);
        $roleStmt = $pdo->prepare('SELECT * FROM roles WHERE id = ?');
        $roleStmt->execute([$roleId]);
        $targetRole = $roleStmt->fetch();

        if (!$targetRole) {
            set_flash('danger', 'Role tidak ditemukan.');
        } elseif ((int)$targetRole['is_system'] === 1) {
            set_flash('danger', 'Role sistem utama tidak boleh dihapus.');
        } else {
            try {
                $pdo->prepare('DELETE FROM roles WHERE id = ?')->execute([$roleId]);
                log_activity('DELETE_ROLE', 'RBAC', "Menghapus role {$targetRole['name']}");
                set_flash('success', "Role \"{$targetRole['name']}\" berhasil dihapus.");
            } catch (PDOException $e) {
                set_flash('danger', 'Role masih dipakai oleh akun pengguna aktif dan tidak dapat dihapus.');
            }
        }
        redirect('rbac.php');
    }

    if ($action === 'save_permissions') {
        $roleId = (int)($_POST['role_id'] ?? 0);
        $permIds = array_map('intval', $_POST['permissions'] ?? []);

        $roleStmt = $pdo->prepare('SELECT * FROM roles WHERE id = ?');
        $roleStmt->execute([$roleId]);
        $targetRole = $roleStmt->fetch();

        if (!$targetRole) {
            set_flash('danger', 'Role tidak ditemukan.');
            redirect('rbac.php');
        }

        // Pastikan role owner tetap mempertahankan rbac.manage agar tidak terkunci dari sistem
        if ($targetRole['slug'] === 'owner') {
            $rbacPermId = (int)$pdo->query("SELECT id FROM permissions WHERE slug = 'rbac.manage'")->fetchColumn();
            if ($rbacPermId > 0 && !in_array($rbacPermId, $permIds, true)) {
                $permIds[] = $rbacPermId;
            }
        }

        try {
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM role_permissions WHERE role_id = ?')->execute([$roleId]);
            $ins = $pdo->prepare('INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)');
            foreach (array_unique($permIds) as $pid) {
                if ($pid > 0) {
                    $ins->execute([$roleId, $pid]);
                }
            }
            $pdo->commit();
            log_activity('UPDATE_RBAC', 'RBAC', "Memperbarui " . count($permIds) . " izin akses untuk role {$targetRole['name']}");
            set_flash('success', "Matriks hak akses untuk role \"{$targetRole['name']}\" berhasil disimpan dan langsung aktif.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            set_flash('danger', 'Gagal menyimpan matriks hak akses.');
        }
        redirect('rbac.php?role_id=' . $roleId);
    }
}

$roles = $pdo->query(
    'SELECT r.*,
            (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id) AS user_count,
            (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id) AS perm_count
     FROM roles r
     ORDER BY r.id ASC'
)->fetchAll();

$selectedRoleId = (int)($_GET['role_id'] ?? ($roles[0]['id'] ?? 0));
$selectedRole = null;
foreach ($roles as $r) {
    if ((int)$r['id'] === $selectedRoleId) {
        $selectedRole = $r;
        break;
    }
}
if (!$selectedRole && !empty($roles)) {
    $selectedRole = $roles[0];
    $selectedRoleId = (int)$selectedRole['id'];
}

$allPermissions = $pdo->query('SELECT * FROM permissions ORDER BY sort_order ASC, id ASC')->fetchAll();
$permsByModule = [];
foreach ($allPermissions as $p) {
    $permsByModule[$p['module']][] = $p;
}

$activePermStmt = $pdo->prepare('SELECT permission_id FROM role_permissions WHERE role_id = ?');
$activePermStmt->execute([$selectedRoleId]);
$activePermIds = array_map('intval', $activePermStmt->fetchAll(PDO::FETCH_COLUMN));

include __DIR__ . '/includes/header.php';
?>

<div class="rbac-layout">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Daftar Role</h2>
            <button type="button" class="btn btn-accent btn-sm" data-modal-open="modalCreateRole">+ Role Baru</button>
        </div>
        <div>
            <?php foreach ($roles as $r): ?>
                <a href="rbac.php?role_id=<?= (int)$r['id'] ?>" class="role-item <?= (int)$r['id'] === $selectedRoleId ? 'active' : '' ?>">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
                        <strong style="color:var(--text-main);"><?= e($r['name']) ?></strong>
                        <span class="badge badge-neutral"><?= (int)$r['user_count'] ?> user</span>
                    </div>
                    <div class="text-muted" style="font-size:12px;margin-top:4px;">
                        <?= (int)$r['perm_count'] ?> hak akses aktif
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if ($selectedRole): ?>
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Konfigurasi Hak Akses: <?= e($selectedRole['name']) ?></h2>
                <div class="text-muted" style="font-size:12.5px;margin-top:2px;"><?= e($selectedRole['description'] ?: 'Tidak ada deskripsi.') ?></div>
            </div>
            <div style="display:flex;gap:8px;">
                <button type="button" class="btn btn-secondary btn-sm" data-modal-open="modalEditRole">Edit Info Role</button>
                <?php if ((int)$selectedRole['is_system'] === 0): ?>
                    <form method="post" style="display:inline;" data-confirm="Hapus role <?= e($selectedRole['name']) ?>?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_role">
                        <input type="hidden" name="role_id" value="<?= (int)$selectedRole['id'] ?>">
                        <button type="submit" class="btn btn-danger btn-sm">Hapus Role</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_permissions">
            <input type="hidden" name="role_id" value="<?= (int)$selectedRole['id'] ?>">

            <div class="card-body">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;flex-wrap:wrap;gap:8px;">
                    <span class="text-muted" style="font-size:13px;">
                        Centang modul dan aksi yang diizinkan untuk role <strong><?= e($selectedRole['name']) ?></strong>. Perubahan langsung diterapkan.
                    </span>
                    <div style="display:flex;gap:8px;">
                        <button type="button" class="btn btn-secondary btn-sm" onclick="toggleAllPerms(true)">Centang Semua</button>
                        <button type="button" class="btn btn-secondary btn-sm" onclick="toggleAllPerms(false)">Kosongkan</button>
                    </div>
                </div>

                <?php foreach ($permsByModule as $moduleName => $modPerms): ?>
                    <div class="perm-group">
                        <div class="perm-group-head">
                            <span><?= e($moduleName) ?></span>
                            <button type="button" class="btn btn-secondary btn-sm" style="padding:2px 8px;font-size:11px;"
                                    onclick="toggleModulePerms(this)">Toggle Modul</button>
                        </div>
                        <div class="perm-list">
                            <?php foreach ($modPerms as $perm): ?>
                                <?php $checked = in_array((int)$perm['id'], $activePermIds, true); ?>
                                <label class="perm-check">
                                    <input type="checkbox" name="permissions[]" value="<?= (int)$perm['id'] ?>" <?= $checked ? 'checked' : '' ?>>
                                    <span style="color:var(--text-main);font-weight:500;"><?= e($perm['label']) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="modal-footer" style="border-radius:0 0 var(--radius) var(--radius);">
                <button type="submit" class="btn btn-primary">Simpan Hak Akses Role</button>
            </div>
        </form>
    </div>
    <?php endif; ?>
</div>

<div class="modal-backdrop" id="modalCreateRole">
    <div class="modal-dialog" style="max-width:460px;">
        <div class="modal-header">
            <h3 class="modal-title">Tambah Role RBAC Baru</h3>
            <button type="button" class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_role">
            <div class="modal-body">
                <div class="form-group" style="margin-bottom:12px;">
                    <label class="form-label">Nama Role *</label>
                    <input type="text" name="name" class="form-control" placeholder="Contoh: Admin Pembelian / Supervisor" required>
                </div>
                <div class="form-group" style="margin-bottom:12px;">
                    <label class="form-label">Kode Slug *</label>
                    <input type="text" name="slug" class="form-control mono" placeholder="Contoh: supervisor" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Deskripsi Tugas</label>
                    <textarea name="description" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-primary">Buat Role</button>
            </div>
        </form>
    </div>
</div>

<?php if ($selectedRole): ?>
<div class="modal-backdrop" id="modalEditRole">
    <div class="modal-dialog" style="max-width:460px;">
        <div class="modal-header">
            <h3 class="modal-title">Edit Informasi Role</h3>
            <button type="button" class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_role">
            <input type="hidden" name="role_id" value="<?= (int)$selectedRole['id'] ?>">
            <div class="modal-body">
                <div class="form-group" style="margin-bottom:12px;">
                    <label class="form-label">Nama Role *</label>
                    <input type="text" name="name" class="form-control" value="<?= e($selectedRole['name']) ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Deskripsi</label>
                    <textarea name="description" class="form-control" rows="2"><?= e($selectedRole['description']) ?></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
function toggleAllPerms(state) {
    document.querySelectorAll('input[name="permissions[]"]').forEach((cb) => {
        cb.checked = state;
    });
}
function toggleModulePerms(btn) {
    const group = btn.closest('.perm-group');
    const boxes = group.querySelectorAll('input[name="permissions[]"]');
    const allChecked = Array.from(boxes).every((cb) => cb.checked);
    boxes.forEach((cb) => { cb.checked = !allChecked; });
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
