<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$user = require_permission('category.view', 'Kategori Sparepart');
$pdo = get_pdo();
$title = 'Kategori Sparepart';
$canManage = has_permission('category.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!$canManage) {
        require_permission('category.manage');
    }
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $code = strtoupper(trim((string)($_POST['code'] ?? '')));
        $name = trim((string)($_POST['name'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));

        if ($code === '' || $name === '') {
            set_flash('danger', 'Kode dan nama kategori wajib diisi.');
        } else {
            try {
                $pdo->prepare('INSERT INTO categories (code, name, description) VALUES (?, ?, ?)')->execute([$code, $name, $desc]);
                log_activity('CREATE_CATEGORY', 'Kategori', "Menambah kategori $code - $name");
                set_flash('success', "Kategori \"$name\" berhasil ditambahkan.");
            } catch (PDOException $e) {
                set_flash('danger', $e->getCode() === '23000' ? "Kode kategori \"$code\" sudah digunakan." : 'Gagal menambah kategori.');
            }
        }
        redirect('categories.php');
    }

    if ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $code = strtoupper(trim((string)($_POST['code'] ?? '')));
        $name = trim((string)($_POST['name'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));

        if ($id <= 0 || $code === '' || $name === '') {
            set_flash('danger', 'Data kategori tidak valid.');
        } else {
            try {
                $pdo->prepare('UPDATE categories SET code = ?, name = ?, description = ? WHERE id = ?')->execute([$code, $name, $desc, $id]);
                log_activity('UPDATE_CATEGORY', 'Kategori', "Memperbarui kategori $code - $name");
                set_flash('success', "Kategori \"$name\" berhasil diperbarui.");
            } catch (PDOException $e) {
                set_flash('danger', 'Kode kategori sudah dipakai kategori lain.');
            }
        }
        redirect('categories.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT name FROM categories WHERE id = ?');
        $stmt->execute([$id]);
        $cat = $stmt->fetch();
        if ($cat) {
            try {
                $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
                log_activity('DELETE_CATEGORY', 'Kategori', "Menghapus kategori {$cat['name']}");
                set_flash('success', "Kategori \"{$cat['name']}\" berhasil dihapus.");
            } catch (PDOException $e) {
                set_flash('danger', 'Kategori masih digunakan oleh data sparepart dan tidak dapat dihapus.');
            }
        }
        redirect('categories.php');
    }
}

$categories = $pdo->query(
    'SELECT c.*, COUNT(sp.id) AS total_items, COALESCE(SUM(sp.stock), 0) AS total_stock
     FROM categories c
     LEFT JOIN spareparts sp ON sp.category_id = c.id
     GROUP BY c.id
     ORDER BY c.name ASC'
)->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Daftar Kategori Suku Cadang</h2>
        <?php if ($canManage): ?>
            <button type="button" class="btn btn-accent" data-modal-open="modalCreateCat">+ Tambah Kategori</button>
        <?php endif; ?>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama Kategori</th>
                    <th>Keterangan</th>
                    <th class="num-right">Jumlah SKU</th>
                    <th class="num-right">Total Unit Stok</th>
                    <?php if ($canManage): ?>
                        <th class="num-right">Aksi</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($categories as $c): ?>
                    <tr>
                        <td><span class="mono-pill"><?= e($c['code']) ?></span></td>
                        <td class="fw-600" style="color:var(--text-main);"><?= e($c['name']) ?></td>
                        <td class="text-muted"><?= e($c['description'] ?: '-') ?></td>
                        <td class="num-right"><?= (int)$c['total_items'] ?></td>
                        <td class="num-right"><?= number_format((int)$c['total_stock']) ?></td>
                        <?php if ($canManage): ?>
                            <td>
                                <div class="actions-cell">
                                    <button type="button" class="btn btn-secondary btn-sm"
                                            onclick='openEditCat(<?= json_encode($c, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                        Edit
                                    </button>
                                    <form method="post" style="display:inline;" data-confirm="Hapus kategori <?= e($c['name']) ?>?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($canManage): ?>
<div class="modal-backdrop" id="modalCreateCat">
    <div class="modal-dialog" style="max-width:480px;">
        <div class="modal-header">
            <h3 class="modal-title">Tambah Kategori</h3>
            <button type="button" class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-body">
                <div class="form-group" style="margin-bottom:12px;">
                    <label class="form-label">Kode Kategori *</label>
                    <input type="text" name="code" class="form-control mono" maxlength="20" placeholder="Mis. KBL / BTR" required>
                </div>
                <div class="form-group" style="margin-bottom:12px;">
                    <label class="form-label">Nama Kategori *</label>
                    <input type="text" name="name" class="form-control" placeholder="Contoh: Kabel Gas & Kopling" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Keterangan</label>
                    <textarea name="description" class="form-control" rows="2" placeholder="Deskripsi singkat kategori"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
        </form>
    </div>
</div>

<div class="modal-backdrop" id="modalEditCat">
    <div class="modal-dialog" style="max-width:480px;">
        <div class="modal-header">
            <h3 class="modal-title">Edit Kategori</h3>
            <button type="button" class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit_cat_id">
            <div class="modal-body">
                <div class="form-group" style="margin-bottom:12px;">
                    <label class="form-label">Kode Kategori *</label>
                    <input type="text" name="code" id="edit_cat_code" class="form-control mono" maxlength="20" required>
                </div>
                <div class="form-group" style="margin-bottom:12px;">
                    <label class="form-label">Nama Kategori *</label>
                    <input type="text" name="name" id="edit_cat_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Keterangan</label>
                    <textarea name="description" id="edit_cat_desc" class="form-control" rows="2"></textarea>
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
function openEditCat(c) {
    document.getElementById('edit_cat_id').value = c.id;
    document.getElementById('edit_cat_code').value = c.code;
    document.getElementById('edit_cat_name').value = c.name;
    document.getElementById('edit_cat_desc').value = c.description || '';
    document.getElementById('modalEditCat').classList.add('open');
}
</script>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
