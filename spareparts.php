<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$user = require_permission('sparepart.view', 'Data Sparepart');
$pdo = get_pdo();
$title = 'Data Sparepart';

$canCreate = has_permission('sparepart.create');
$canUpdate = has_permission('sparepart.update');
$canDelete = has_permission('sparepart.delete');
$canViewCost = has_permission('sparepart.cost_view');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        if (!$canCreate) {
            require_permission('sparepart.create');
        }
        $partCode = strtoupper(trim((string)($_POST['part_code'] ?? '')));
        $name = trim((string)($_POST['name'] ?? ''));
        $brand = trim((string)($_POST['brand'] ?? ''));
        $categoryId = (int)($_POST['category_id'] ?? 0);
        $supplierId = (int)($_POST['supplier_id'] ?? 0);
        $motorCompat = trim((string)($_POST['motor_compatibility'] ?? ''));
        $rack = strtoupper(trim((string)($_POST['rack_location'] ?? '')));
        $unit = trim((string)($_POST['unit'] ?? 'Pcs'));
        $buyPrice = (float)($_POST['buy_price'] ?? 0);
        $sellPrice = (float)($_POST['sell_price'] ?? 0);
        $stock = (int)($_POST['stock'] ?? 0);
        $minStock = (int)($_POST['min_stock'] ?? 5);

        if ($partCode === '' || $name === '' || $categoryId <= 0) {
            set_flash('danger', 'Kode Part, Nama Barang, dan Kategori wajib diisi.');
        } else {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO spareparts (category_id, supplier_id, part_code, name, brand, motor_compatibility, rack_location, unit, buy_price, sell_price, stock, min_stock)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $categoryId,
                    $supplierId > 0 ? $supplierId : null,
                    $partCode,
                    $name,
                    $brand ?: 'OEM',
                    $motorCompat ?: 'Universal',
                    $rack ?: 'A-00',
                    $unit ?: 'Pcs',
                    max(0, $buyPrice),
                    max(0, $sellPrice),
                    max(0, $stock),
                    max(0, $minStock),
                ]);
                log_activity('CREATE_SPAREPART', 'Sparepart', "Menambahkan sparepart $partCode - $name");
                set_flash('success', "Sparepart \"$name\" berhasil ditambahkan.");
            } catch (PDOException $e) {
                set_flash('danger', $e->getCode() === '23000' ? "Kode Part \"$partCode\" sudah terdaftar." : 'Gagal menyimpan data: ' . $e->getMessage());
            }
        }
        redirect('spareparts.php');
    }

    if ($action === 'update') {
        if (!$canUpdate) {
            require_permission('sparepart.update');
        }
        $id = (int)($_POST['id'] ?? 0);
        $partCode = strtoupper(trim((string)($_POST['part_code'] ?? '')));
        $name = trim((string)($_POST['name'] ?? ''));
        $brand = trim((string)($_POST['brand'] ?? ''));
        $categoryId = (int)($_POST['category_id'] ?? 0);
        $supplierId = (int)($_POST['supplier_id'] ?? 0);
        $motorCompat = trim((string)($_POST['motor_compatibility'] ?? ''));
        $rack = strtoupper(trim((string)($_POST['rack_location'] ?? '')));
        $unit = trim((string)($_POST['unit'] ?? 'Pcs'));
        $sellPrice = (float)($_POST['sell_price'] ?? 0);
        $stock = (int)($_POST['stock'] ?? 0);
        $minStock = (int)($_POST['min_stock'] ?? 5);

        $existing = $pdo->prepare('SELECT buy_price FROM spareparts WHERE id = ?');
        $existing->execute([$id]);
        $oldRow = $existing->fetch();

        if (!$oldRow || $partCode === '' || $name === '' || $categoryId <= 0) {
            set_flash('danger', 'Data sparepart tidak valid.');
        } else {
            $buyPrice = $canViewCost ? max(0, (float)($_POST['buy_price'] ?? 0)) : (float)$oldRow['buy_price'];
            try {
                $stmt = $pdo->prepare(
                    'UPDATE spareparts
                     SET category_id = ?, supplier_id = ?, part_code = ?, name = ?, brand = ?,
                         motor_compatibility = ?, rack_location = ?, unit = ?, buy_price = ?, sell_price = ?, stock = ?, min_stock = ?
                     WHERE id = ?'
                );
                $stmt->execute([
                    $categoryId,
                    $supplierId > 0 ? $supplierId : null,
                    $partCode,
                    $name,
                    $brand ?: 'OEM',
                    $motorCompat ?: 'Universal',
                    $rack ?: 'A-00',
                    $unit ?: 'Pcs',
                    $buyPrice,
                    max(0, $sellPrice),
                    max(0, $stock),
                    max(0, $minStock),
                    $id,
                ]);
                log_activity('UPDATE_SPAREPART', 'Sparepart', "Memperbarui sparepart $partCode - $name");
                set_flash('success', "Data sparepart \"$name\" berhasil diperbarui.");
            } catch (PDOException $e) {
                set_flash('danger', $e->getCode() === '23000' ? "Kode Part \"$partCode\" sudah digunakan barang lain." : 'Gagal memperbarui data.');
            }
        }
        redirect('spareparts.php');
    }

    if ($action === 'delete') {
        if (!$canDelete) {
            require_permission('sparepart.delete');
        }
        $id = (int)($_POST['id'] ?? 0);
        $rowStmt = $pdo->prepare('SELECT part_code, name FROM spareparts WHERE id = ?');
        $rowStmt->execute([$id]);
        $row = $rowStmt->fetch();
        if ($row) {
            try {
                $pdo->prepare('DELETE FROM spareparts WHERE id = ?')->execute([$id]);
                log_activity('DELETE_SPAREPART', 'Sparepart', "Menghapus sparepart {$row['part_code']} - {$row['name']}");
                set_flash('success', "Sparepart \"{$row['name']}\" berhasil dihapus.");
            } catch (PDOException $e) {
                set_flash('danger', 'Sparepart tidak dapat dihapus karena sudah tercatat dalam transaksi pembelian atau penjualan.');
            }
        }
        redirect('spareparts.php');
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$catFilter = (int)($_GET['category_id'] ?? 0);
$stockFilter = (string)($_GET['stock_filter'] ?? 'all');

$where = [];
$params = [];

if ($q !== '') {
    $where[] = '(sp.part_code LIKE ? OR sp.name LIKE ? OR sp.brand LIKE ? OR sp.motor_compatibility LIKE ? OR sp.rack_location LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($catFilter > 0) {
    $where[] = 'sp.category_id = ?';
    $params[] = $catFilter;
}
if ($stockFilter === 'low') {
    $where[] = 'sp.stock <= sp.min_stock';
} elseif ($stockFilter === 'safe') {
    $where[] = 'sp.stock > sp.min_stock';
}

$sql = 'SELECT sp.*, c.name AS category_name, s.name AS supplier_name
        FROM spareparts sp
        INNER JOIN categories c ON c.id = sp.category_id
        LEFT JOIN suppliers s ON s.id = sp.supplier_id';
if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY sp.name ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$spareparts = $stmt->fetchAll();

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();
$suppliers = $pdo->query('SELECT id, name FROM suppliers ORDER BY name ASC')->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <form method="get" class="filter-bar" style="flex:1;">
            <input type="text" name="q" class="form-control" style="max-width:290px;"
                   value="<?= e($q) ?>" placeholder="Cari kode part, nama, motor, atau rak...">
            <select name="category_id" class="form-control" style="max-width:190px;" onchange="this.form.submit()">
                <option value="0">Semua Kategori</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int)$cat['id'] ?>" <?= $catFilter === (int)$cat['id'] ? 'selected' : '' ?>>
                        <?= e($cat['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="stock_filter" class="form-control" style="max-width:165px;" onchange="this.form.submit()">
                <option value="all" <?= $stockFilter === 'all' ? 'selected' : '' ?>>Semua Status Stok</option>
                <option value="low" <?= $stockFilter === 'low' ? 'selected' : '' ?>>Stok Menipis</option>
                <option value="safe" <?= $stockFilter === 'safe' ? 'selected' : '' ?>>Stok Aman</option>
            </select>
            <button type="submit" class="btn btn-secondary">Filter</button>
            <?php if ($q !== '' || $catFilter > 0 || $stockFilter !== 'all'): ?>
                <a href="spareparts.php" class="btn btn-secondary">Reset</a>
            <?php endif; ?>
        </form>

        <?php if ($canCreate): ?>
            <button type="button" class="btn btn-accent" data-modal-open="modalCreatePart">+ Tambah Sparepart</button>
        <?php endif; ?>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Kode Part</th>
                    <th>Nama Sparepart &amp; Kecocokan Motor</th>
                    <th>Kategori</th>
                    <th>Rak</th>
                    <?php if ($canViewCost): ?>
                        <th class="num-right">Harga Modal</th>
                    <?php endif; ?>
                    <th class="num-right">Harga Jual</th>
                    <th class="num-right">Stok</th>
                    <?php if ($canUpdate || $canDelete): ?>
                        <th class="num-right">Aksi</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($spareparts)): ?>
                    <tr>
                        <td colspan="8" class="empty-state text-muted">Tidak ada data sparepart yang cocok dengan pencarian.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($spareparts as $sp): ?>
                        <?php $isLow = (int)$sp['stock'] <= (int)$sp['min_stock']; ?>
                        <tr>
                            <td><span class="mono-pill"><?= e($sp['part_code']) ?></span></td>
                            <td>
                                <div class="fw-600" style="color:var(--text-main);"><?= e($sp['name']) ?></div>
                                <div class="text-muted" style="font-size:12px;">
                                    <?= e($sp['brand']) ?> &bull; Motor: <?= e($sp['motor_compatibility']) ?>
                                </div>
                            </td>
                            <td><?= e($sp['category_name']) ?></td>
                            <td><span class="mono" style="white-space:nowrap;"><?= e($sp['rack_location']) ?></span></td>
                            <?php if ($canViewCost): ?>
                                <td class="num-right text-muted"><?= e(rupiah($sp['buy_price'])) ?></td>
                            <?php endif; ?>
                            <td class="num-right fw-600"><?= e(rupiah($sp['sell_price'])) ?></td>
                            <td class="num-right">
                                <span class="badge <?= (int)$sp['stock'] === 0 ? 'badge-danger' : ($isLow ? 'badge-warning' : 'badge-success') ?>">
                                    <?= (int)$sp['stock'] ?> <?= e($sp['unit']) ?>
                                </span>
                            </td>
                            <?php if ($canUpdate || $canDelete): ?>
                                <td>
                                    <div class="actions-cell">
                                        <?php if ($canUpdate): ?>
                                            <button type="button" class="btn btn-secondary btn-sm"
                                                    onclick='openEditPart(<?= json_encode($sp, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                                Edit
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($canDelete): ?>
                                            <form method="post" style="display:inline;" data-confirm="Hapus sparepart <?= e($sp['name']) ?>?">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int)$sp['id'] ?>">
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
<div class="modal-backdrop" id="modalCreatePart">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title">Tambah Data Sparepart</h3>
            <button type="button" class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Kode Part / SKU *</label>
                        <input type="text" name="part_code" class="form-control mono" placeholder="Mis. HGP-23100-K44" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Merek</label>
                        <input type="text" name="brand" class="form-control" placeholder="Honda Genuine / Aspira / NGK" required>
                    </div>
                    <div class="form-group full">
                        <label class="form-label">Nama Sparepart *</label>
                        <input type="text" name="name" class="form-control" placeholder="Nama lengkap suku cadang" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Kategori *</label>
                        <select name="category_id" class="form-control" required>
                            <option value="">-- Pilih Kategori --</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int)$cat['id'] ?>"><?= e($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Supplier Utama</label>
                        <select name="supplier_id" class="form-control">
                            <option value="0">-- Opsional --</option>
                            <?php foreach ($suppliers as $sup): ?>
                                <option value="<?= (int)$sup['id'] ?>"><?= e($sup['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group full">
                        <label class="form-label">Kecocokan Motor</label>
                        <input type="text" name="motor_compatibility" class="form-control" placeholder="Contoh: Beat FI / Scoopy eSP / Vario 110">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Lokasi Rak</label>
                        <input type="text" name="rack_location" class="form-control mono" placeholder="Contoh: B-01-2" value="A-01-1">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Satuan</label>
                        <select name="unit" class="form-control">
                            <option value="Pcs">Pcs</option>
                            <option value="Set">Set</option>
                            <option value="Kit">Kit</option>
                            <option value="Botol">Botol</option>
                            <option value="Pasang">Pasang</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Harga Modal (Rp)</label>
                        <input type="number" name="buy_price" class="form-control" min="0" step="500" value="0" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Harga Jual (Rp) *</label>
                        <input type="number" name="sell_price" class="form-control" min="0" step="500" value="0" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Stok Awal</label>
                        <input type="number" name="stock" class="form-control" min="0" value="0" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Batas Stok Minimum</label>
                        <input type="number" name="min_stock" class="form-control" min="0" value="5" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Sparepart</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($canUpdate): ?>
<div class="modal-backdrop" id="modalEditPart">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title">Edit Data Sparepart</h3>
            <button type="button" class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit_id">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Kode Part / SKU *</label>
                        <input type="text" name="part_code" id="edit_part_code" class="form-control mono" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Merek</label>
                        <input type="text" name="brand" id="edit_brand" class="form-control" required>
                    </div>
                    <div class="form-group full">
                        <label class="form-label">Nama Sparepart *</label>
                        <input type="text" name="name" id="edit_name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Kategori *</label>
                        <select name="category_id" id="edit_category_id" class="form-control" required>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int)$cat['id'] ?>"><?= e($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Supplier Utama</label>
                        <select name="supplier_id" id="edit_supplier_id" class="form-control">
                            <option value="0">-- Opsional --</option>
                            <?php foreach ($suppliers as $sup): ?>
                                <option value="<?= (int)$sup['id'] ?>"><?= e($sup['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group full">
                        <label class="form-label">Kecocokan Motor</label>
                        <input type="text" name="motor_compatibility" id="edit_motor_compatibility" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Lokasi Rak</label>
                        <input type="text" name="rack_location" id="edit_rack_location" class="form-control mono">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Satuan</label>
                        <select name="unit" id="edit_unit" class="form-control">
                            <option value="Pcs">Pcs</option>
                            <option value="Set">Set</option>
                            <option value="Kit">Kit</option>
                            <option value="Botol">Botol</option>
                            <option value="Pasang">Pasang</option>
                        </select>
                    </div>
                    <?php if ($canViewCost): ?>
                        <div class="form-group">
                            <label class="form-label">Harga Modal (Rp)</label>
                            <input type="number" name="buy_price" id="edit_buy_price" class="form-control" min="0" step="500" required>
                        </div>
                    <?php endif; ?>
                    <div class="form-group">
                        <label class="form-label">Harga Jual (Rp) *</label>
                        <input type="number" name="sell_price" id="edit_sell_price" class="form-control" min="0" step="500" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Stok</label>
                        <input type="number" name="stock" id="edit_stock" class="form-control" min="0" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Batas Stok Minimum</label>
                        <input type="number" name="min_stock" id="edit_min_stock" class="form-control" min="0" required>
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
function openEditPart(sp) {
    document.getElementById('edit_id').value = sp.id;
    document.getElementById('edit_part_code').value = sp.part_code;
    document.getElementById('edit_brand').value = sp.brand;
    document.getElementById('edit_name').value = sp.name;
    document.getElementById('edit_category_id').value = sp.category_id;
    document.getElementById('edit_supplier_id').value = sp.supplier_id || 0;
    document.getElementById('edit_motor_compatibility').value = sp.motor_compatibility;
    document.getElementById('edit_rack_location').value = sp.rack_location;
    document.getElementById('edit_unit').value = sp.unit;
    const buyEl = document.getElementById('edit_buy_price');
    if (buyEl) buyEl.value = Math.round(sp.buy_price);
    document.getElementById('edit_sell_price').value = Math.round(sp.sell_price);
    document.getElementById('edit_stock').value = sp.stock;
    document.getElementById('edit_min_stock').value = sp.min_stock;
    document.getElementById('modalEditPart').classList.add('open');
}
</script>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
