<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$user = require_permission('user.manage', 'Manajemen Pengguna');
$pdo = get_pdo();
$title = 'Manajemen Pengguna';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $username = strtolower(trim((string)($_POST['username'] ?? '')));
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $roleId = (int)($_POST['role_id'] ?? 0);
        $password = (string)($_POST['password'] ?? '');
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($username === '' || $fullName === '' || $roleId <= 0 || strlen($password) < 5) {
            set_flash('danger', 'Username, Nama Lengkap, Role, dan Password (min. 5 karakter) wajib diisi.');
        } else {
            try {
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $pdo->prepare(
                    'INSERT INTO users (role_id, username, full_name, email, phone, password_hash, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)'
                )->execute([$roleId, $username, $fullName, $email ?: null, $phone ?: null, $hash, $isActive]);
                log_activity('CREATE_USER', 'Pengguna', "Membuat akun pengguna $username ($fullName)");
                set_flash('success', "Pengguna \"$fullName\" berhasil ditambahkan.");
            } catch (PDOException $e) {
                set_flash('danger', $e->getCode() === '23000' ? "Username \"$username\" sudah terdaftar." : 'Gagal membuat pengguna.');
            }
        }
        redirect('users.php');
    }

    if ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $username = strtolower(trim((string)($_POST['username'] ?? '')));
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $roleId = (int)($_POST['role_id'] ?? 0);
        $password = (string)($_POST['password'] ?? '');
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($id === (int)$user['id'] && $isActive === 0) {
            set_flash('danger', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
            redirect('users.php');
        }

        if ($id <= 0 || $username === '' || $fullName === '' || $roleId <= 0) {
            set_flash('danger', 'Data pengguna tidak lengkap.');
        } else {
            try {
                if ($password !== '') {
                    $hash = password_hash($password, PASSWORD_BCRYPT);
                    $pdo->prepare(
                        'UPDATE users SET role_id = ?, username = ?, full_name = ?, email = ?, phone = ?, password_hash = ?, is_active = ? WHERE id = ?'
                    )->execute([$roleId, $username, $fullName, $email ?: null, $phone ?: null, $hash, $isActive, $id]);
                } else {
                    $pdo->prepare(
                        'UPDATE users SET role_id = ?, username = ?, full_name = ?, email = ?, phone = ?, is_active = ? WHERE id = ?'
                    )->execute([$roleId, $username, $fullName, $email ?: null, $phone ?: null, $isActive, $id]);
                }
                log_activity('UPDATE_USER', 'Pengguna', "Memperbarui akun $username ($fullName)");
                set_flash('success', "Data pengguna \"$fullName\" berhasil diperbarui.");
            } catch (PDOException $e) {
                set_flash('danger', 'Username sudah digunakan akun lain.');
            }
        }
        redirect('users.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === (int)$user['id']) {
            set_flash('danger', 'Tidak dapat menghapus akun yang sedang digunakan.');
            redirect('users.php');
        }
        $stmt = $pdo->prepare('SELECT username, full_name FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $target = $stmt->fetch();
        if ($target) {
            try {
                $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
                log_activity('DELETE_USER', 'Pengguna', "Menghapus akun {$target['username']}");
                set_flash('success', "Akun \"{$target['full_name']}\" berhasil dihapus.");
            } catch (PDOException $e) {
                set_flash('danger', 'Akun tidak dapat dihapus karena sudah memiliki riwayat transaksi. Nonaktifkan saja statusnya.');
            }
        }
        redirect('users.php');
    }
}

$users = $pdo->query(
    'SELECT u.*, r.name AS role_name, r.slug AS role_slug
     FROM users u
     INNER JOIN roles r ON r.id = u.role_id
     ORDER BY r.id ASC, u.full_name ASC'
)->fetchAll();

$roles = $pdo->query('SELECT id, name, slug FROM roles ORDER BY id ASC')->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Daftar Akun Pengguna &amp; Penugasan Role</h2>
        </div>
        <button type="button" class="btn btn-accent" data-modal-open="modalCreateUser">+ Tambah Pengguna</button>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Username</th>
                    <th>Nama Lengkap</th>
                    <th>Role</th>
                    <th>Kontak</th>
                    <th>Login Terakhir</th>
                    <th>Status</th>
                    <th class="num-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <?php
                    $uParts = preg_split('/\s+/', trim((string)$u['full_name']));
                    $uInit = strtoupper(substr($uParts[0] ?? 'U', 0, 1) . substr($uParts[1] ?? '', 0, 1));
                    ?>
                    <tr>
                        <td><span class="mono-pill"><?= e($u['username']) ?></span></td>
                        <td>
                            <div style="display:flex;align-items:center;gap:10px;">
                                <span class="avatar-pill" style="width:30px;height:30px;font-size:11px;"><?= e($uInit) ?></span>
                                <span class="fw-600" style="color:var(--text-main);"><?= e($u['full_name']) ?></span>
                            </div>
                        </td>
                        <td><span class="badge badge-info"><?= e($u['role_name']) ?></span></td>
                        <td>
                            <div style="font-size:12.5px;"><?= e($u['email'] ?: '-') ?></div>
                            <div class="text-muted mono" style="font-size:11.5px;"><?= e($u['phone'] ?: '') ?></div>
                        </td>
                        <td class="text-muted"><?= e(indo_date($u['last_login_at'], true)) ?></td>
                        <td>
                            <span class="badge <?= (int)$u['is_active'] === 1 ? 'badge-success' : 'badge-danger' ?>">
                                <?= (int)$u['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?>
                            </span>
                        </td>
                        <td>
                            <div class="actions-cell">
                                <button type="button" class="btn btn-secondary btn-sm"
                                        onclick='openEditUser(<?= json_encode($u, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                    Edit
                                </button>
                                <?php if ((int)$u['id'] !== (int)$user['id']): ?>
                                    <form method="post" style="display:inline;" data-confirm="Hapus pengguna <?= e($u['full_name']) ?>?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-backdrop" id="modalCreateUser">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title">Tambah Pengguna Baru</h3>
            <button type="button" class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Username *</label>
                        <input type="text" name="username" class="form-control mono" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Role RBAC *</label>
                        <select name="role_id" class="form-control" required>
                            <?php foreach ($roles as $r): ?>
                                <option value="<?= (int)$r['id'] ?>"><?= e($r['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group full">
                        <label class="form-label">Nama Lengkap *</label>
                        <input type="text" name="full_name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">No. HP</label>
                        <input type="text" name="phone" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Password * (min. 5 karakter)</label>
                        <input type="password" name="password" class="form-control" minlength="5" required>
                    </div>
                    <div class="form-group" style="justify-content:center;">
                        <label class="perm-check" style="margin-top:18px;">
                            <input type="checkbox" name="is_active" value="1" checked>
                            <span>Akun Aktif</span>
                        </label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Pengguna</button>
            </div>
        </form>
    </div>
</div>

<div class="modal-backdrop" id="modalEditUser">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title">Edit Pengguna</h3>
            <button type="button" class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit_u_id">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Username *</label>
                        <input type="text" name="username" id="edit_u_username" class="form-control mono" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Role RBAC *</label>
                        <select name="role_id" id="edit_u_role_id" class="form-control" required>
                            <?php foreach ($roles as $r): ?>
                                <option value="<?= (int)$r['id'] ?>"><?= e($r['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group full">
                        <label class="form-label">Nama Lengkap *</label>
                        <input type="text" name="full_name" id="edit_u_full_name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" id="edit_u_email" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">No. HP</label>
                        <input type="text" name="phone" id="edit_u_phone" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Password Baru (opsional)</label>
                        <input type="password" name="password" class="form-control" placeholder="Kosongkan jika tidak diubah">
                    </div>
                    <div class="form-group" style="justify-content:center;">
                        <label class="perm-check" style="margin-top:18px;">
                            <input type="checkbox" name="is_active" id="edit_u_active" value="1">
                            <span>Akun Aktif</span>
                        </label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<script>
function openEditUser(u) {
    document.getElementById('edit_u_id').value = u.id;
    document.getElementById('edit_u_username').value = u.username;
    document.getElementById('edit_u_role_id').value = u.role_id;
    document.getElementById('edit_u_full_name').value = u.full_name;
    document.getElementById('edit_u_email').value = u.email || '';
    document.getElementById('edit_u_phone').value = u.phone || '';
    document.getElementById('edit_u_active').checked = Number(u.is_active) === 1;
    document.getElementById('modalEditUser').classList.add('open');
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
