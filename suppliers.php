<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$user = require_permission('supplier.view', 'Data Supplier');
$pdo = get_pdo();
$title = 'Data Supplier';

$canCreate = has_permission('supplier.create');
$canUpdate = has_permission('supplier.update');
$canDelete = has_permission('supplier.delete');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        if (!$canCreate) require_permission('supplier.create');
        $code = strtoupper(trim((string)($_POST['code'] ?? '')));
        $name = trim((string)($_POST['name'] ?? ''));
        $pic = trim((string)($_POST['contact_person'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $city = trim((string)($_POST['city'] ?? ''));
        $address = trim((string)($_POST['address'] ?? ''));
        $notes = trim((string)($_POST['notes'] ?? ''));

        if ($code === '' || $name === '' || $pic === '' || $phone === '') {
            set_flash('danger', 'Kode, Nama Supplier, PIC, dan Telepon wajib diisi.');
        } else {
            try {
                $pdo->prepare(
                    'INSERT INTO suppliers (code, name, contact_person, phone, city, address, notes) VALUES (?, ?, ?, ?, ?, ?, ?)'
                )->execute([$code, $name, $pic, $phone, $city ?: '-', $address, $notes]);
                log_activity('CREATE_SUPPLIER', 'Supplier', "Menambah supplier $code - $name");
                set_flash('success', "Supplier \"$name\" berhasil ditambahkan.");
            } catch (PDOException $e) {
                set_flash('danger', $e->getCode() === '23000' ? "Kode supplier \"$code\" sudah terdaftar." : 'Gagal menambah supplier.');
            }
        }
        redirect('suppliers.php');
    }

    if ($action === 'update') {
        if (!$canUpdate) require_permission('supplier.update');
        $id = (int)($_POST['id'] ?? 0);
        $code = strtoupper(trim((string)($_POST['code'] ?? '')));
        $name = trim((string)($_POST['name'] ?? ''));
        $pic = trim((string)($_POST['contact_person'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $city = trim((string)($_POST['city'] ?? ''));
        $address = trim((string)($_POST['address'] ?? ''));
        $notes = trim((string)($_POST['notes'] ?? ''));

        if ($id <= 0 || $code === '' || $name === '' || $pic === '') {
            set_flash('danger', 'Data supplier tidak lengkap.');
        } else {
            try {
                $pdo->prepare(
                    'UPDATE suppliers SET code = ?, name = ?, contact_person = ?, phone = ?, city = ?, address = ?, notes = ? WHERE id = ?'
                )->execute([$code, $name, $pic, $phone, $city ?: '-', $address, $notes, $id]);
                log_activity('UPDATE_SUPPLIER', 'Supplier', "Memperbarui supplier $code - $name");
                set_flash('success', "Supplier \"$name\" berhasil diperbarui.");
            } catch (PDOException $e) {
                set_flash('danger', 'Kode supplier sudah digunakan.');
            }
        }
        redirect('suppliers.php');
    }

    if ($action === 'delete') {
        if (!$canDelete) require_permission('supplier.delete');
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT name FROM suppliers WHERE id = ?');
        $stmt->execute([$id]);
        $sup = $stmt->fetch();
        if ($sup) {
            try {
                $pdo->prepare('DELETE FROM suppliers WHERE id = ?')->execute([$id]);
                log_activity('DELETE_SUPPLIER', 'Supplier', "Menghapus supplier {$sup['name']}");
                set_flash('success', "Supplier \"{$sup['name']}\" berhasil dihapus.");
            } catch (PDOException $e) {
                set_flash('danger', 'Supplier tidak dapat dihapus karena sudah tercatat pada transaksi barang masuk.');
            }
        }
        redirect('suppliers.php');
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$sql = 'SELECT s.*, COUNT(p.id) AS total_purchases
        FROM suppliers s
        LEFT JOIN purchases p ON p.supplier_id = s.id';
$params = [];
if ($q !== '') {
    $sql .= ' WHERE (s.code LIKE ? OR s.name LIKE ? OR s.contact_person LIKE ? OR s.city LIKE ?)';
    $like = '%' . $q . '%';
    $params = [$like, $like, $like, $like];
}
$sql .= ' GROUP BY s.id ORDER BY s.name ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$suppliers = $stmt->fetchAll();

// Saran kode supplier otomatis
$nextCode = sprintf('SUP-%03d', count($suppliers) + 1);

include __DIR__ . '/includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <form method="get" class="filter-bar" style="flex:1;">
            <input type="text" name="q" class="form-control" style="max-width:280px;"
                   value="<?= e($q) ?>" placeholder="Cari nama supplier, PIC, atau kota...">
            <button type="submit" class="btn btn-secondary">Cari</button>
            <?php if ($q !== ''): ?>
                <a href="suppliers.php" class="btn btn-secondary">Reset</a>
            <?php endif; ?>
        </form>
        <?php if ($canCreate): ?>
            <button type="button" class="btn btn-accent" data-modal-open="modalCreateSup">+ Tambah Supplier</button>
        <?php endif; ?>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama Supplier / Distributor</th>
                    <th>PIC &amp; Kontak</th>
                    <th>Kota</th>
                    <th>Alamat &amp; Catatan</th>
                    <th class="num-right">Faktur Masuk</th>
                    <?php if ($canUpdate || $canDelete): ?>
                        <th class="num-right">Aksi</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($suppliers)): ?>
                    <tr>
                        <td colspan="7" class="empty-state text-muted">Data supplier tidak ditemukan.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($suppliers as $sup): ?>
                        <tr>
                            <td><span class="mono-pill"><?= e($sup['code']) ?></span></td>
                            <td class="fw-600" style="color:var(--text-main);"><?= e($sup['name']) ?></td>
                            <td>
                                <div><?= e($sup['contact_person']) ?></div>
                                <div class="mono text-muted" style="font-size:12px;"><?= e($sup['phone']) ?></div>
                            </td>
                            <td><?= e($sup['city']) ?></td>
                            <td style="max-width:260px;">
                                <div style="font-size:12.5px;"><?= e($sup['address'] ?: '-') ?></div>
                                <?php if ($sup['notes']): ?>
                                    <div class="text-muted" style="font-size:11.5px;"><?= e($sup['notes']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="num-right"><?= (int)$sup['total_purchases'] ?></td>
                            <?php if ($canUpdate || $canDelete): ?>
                                <td>
                                    <div class="actions-cell">
                                        <?php if ($canUpdate): ?>
                                            <button type="button" class="btn btn-secondary btn-sm"
                                                    onclick='openEditSup(<?= json_encode($sup, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                                Edit
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($canDelete): ?>
                                            <form method="post" style="display:inline;" data-confirm="Hapus supplier <?= e($sup['name']) ?>?">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int)$sup['id'] ?>">
                                                <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($canCreate): ?>
<div class="modal-backdrop" id="modalCreateSup">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title">Tambah Supplier Baru</h3>
            <button type="button" class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Kode Supplier *</label>
                        <input type="text" name="code" class="form-control mono" value="<?= e($nextCode) ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Kota</label>
                        <input type="text" name="city" class="form-control" placeholder="Jakarta / Bekasi / Bandung">
                    </div>
                    <div class="form-group full">
                        <label class="form-label">Nama Perusahaan / Toko *</label>
                        <input type="text" name="name" class="form-control" placeholder="Contoh: PT Mandiri Part Nusantara" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Nama PIC / Sales *</label>
                        <input type="text" name="contact_person" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">No. Telepon / WA *</label>
                        <input type="text" name="phone" class="form-control" required>
                    </div>
                    <div class="form-group full">
                        <label class="form-label">Alamat Lengkap</label>
                        <textarea name="address" class="form-control" rows="2"></textarea>
                    </div>
                    <div class="form-group full">
                        <label class="form-label">Catatan Produk / Termin</label>
                        <input type="text" name="notes" class="form-control" placeholder="Mis. Tempo 14 hari, khusus komponen CVT">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Supplier</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($canUpdate): ?>
<div class="modal-backdrop" id="modalEditSup">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title">Edit Data Supplier</h3>
            <button type="button" class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit_sup_id">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Kode Supplier *</label>
                        <input type="text" name="code" id="edit_sup_code" class="form-control mono" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Kota</label>
                        <input type="text" name="city" id="edit_sup_city" class="form-control">
                    </div>
                    <div class="form-group full">
                        <label class="form-label">Nama Perusahaan / Toko *</label>
                        <input type="text" name="name" id="edit_sup_name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Nama PIC / Sales *</label>
                        <input type="text" name="contact_person" id="edit_sup_pic" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">No. Telepon / WA *</label>
                        <input type="text" name="phone" id="edit_sup_phone" class="form-control" required>
                    </div>
                    <div class="form-group full">
                        <label class="form-label">Alamat Lengkap</label>
                        <textarea name="address" id="edit_sup_address" class="form-control" rows="2"></textarea>
                    </div>
                    <div class="form-group full">
                        <label class="form-label">Catatan Produk / Termin</label>
                        <input type="text" name="notes" id="edit_sup_notes" class="form-control">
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
function openEditSup(s) {
    document.getElementById('edit_sup_id').value = s.id;
    document.getElementById('edit_sup_code').value = s.code;
    document.getElementById('edit_sup_city').value = s.city;
    document.getElementById('edit_sup_name').value = s.name;
    document.getElementById('edit_sup_pic').value = s.contact_person;
    document.getElementById('edit_sup_phone').value = s.phone;
    document.getElementById('edit_sup_address').value = s.address || '';
    document.getElementById('edit_sup_notes').value = s.notes || '';
    document.getElementById('modalEditSup').classList.add('open');
}
</script>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
