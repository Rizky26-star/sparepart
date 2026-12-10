<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$user = require_permission('sale.view', 'Riwayat Transaksi Penjualan');
$pdo = get_pdo();
$title = 'Riwayat Transaksi Penjualan';

$canCreate = has_permission('sale.create');
$canUpdate = has_permission('sale.update');
$canDelete = has_permission('sale.delete');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update') {
        if (!$canUpdate) require_permission('sale.update');
        $id = (int)($_POST['id'] ?? 0);
        $customerName = trim((string)($_POST['customer_name'] ?? 'Pelanggan Umum'));
        $vehiclePlate = strtoupper(trim((string)($_POST['vehicle_plate'] ?? '')));
        $newStatus = in_array($_POST['status'] ?? '', ['Lunas', 'Dibatalkan'], true) ? $_POST['status'] : 'Lunas';
        $notes = trim((string)($_POST['notes'] ?? ''));

        try {
            $pdo->beginTransaction();
            $saleStmt = $pdo->prepare('SELECT * FROM sales WHERE id = ? FOR UPDATE');
            $saleStmt->execute([$id]);
            $sale = $saleStmt->fetch();
            if (!$sale) {
                throw new RuntimeException('Transaksi tidak ditemukan.');
            }

            $oldStatus = $sale['status'];
            if ($oldStatus !== $newStatus) {
                $itemsStmt = $pdo->prepare('SELECT sparepart_id, qty FROM sale_items WHERE sale_id = ?');
                $itemsStmt->execute([$id]);
                $items = $itemsStmt->fetchAll();

                if ($oldStatus === 'Lunas' && $newStatus === 'Dibatalkan') {
                    $restStmt = $pdo->prepare('UPDATE spareparts SET stock = stock + ? WHERE id = ?');
                    foreach ($items as $it) {
                        $restStmt->execute([(int)$it['qty'], (int)$it['sparepart_id']]);
                    }
                } elseif ($oldStatus === 'Dibatalkan' && $newStatus === 'Lunas') {
                    $chk = $pdo->prepare('SELECT name, stock FROM spareparts WHERE id = ? FOR UPDATE');
                    $ded = $pdo->prepare('UPDATE spareparts SET stock = stock - ? WHERE id = ?');
                    foreach ($items as $it) {
                        $chk->execute([(int)$it['sparepart_id']]);
                        $sp = $chk->fetch();
                        if (!$sp || (int)$sp['stock'] < (int)$it['qty']) {
                            throw new RuntimeException("Stok {$sp['name']} tidak cukup untuk mengaktifkan nota ini.");
                        }
                        $ded->execute([(int)$it['qty'], (int)$it['sparepart_id']]);
                    }
                }
            }

            $pdo->prepare('UPDATE sales SET customer_name = ?, vehicle_plate = ?, status = ?, notes = ? WHERE id = ?')
                ->execute([$customerName ?: 'Pelanggan Umum', $vehiclePlate ?: null, $newStatus, $notes, $id]);
            $pdo->commit();
            log_activity('UPDATE_SALE', 'Penjualan', "Memperbarui nota {$sale['receipt_no']} (Status: $newStatus)");
            set_flash('success', "Transaksi {$sale['receipt_no']} berhasil diperbarui.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            set_flash('danger', $e->getMessage());
        }
        redirect('sales_history.php');
    }

    if ($action === 'delete') {
        if (!$canDelete) require_permission('sale.delete');
        $id = (int)($_POST['id'] ?? 0);
        try {
            $pdo->beginTransaction();
            $saleStmt = $pdo->prepare('SELECT * FROM sales WHERE id = ? FOR UPDATE');
            $saleStmt->execute([$id]);
            $sale = $saleStmt->fetch();

            if ($sale) {
                if ($sale['status'] === 'Lunas') {
                    $itemsStmt = $pdo->prepare('SELECT sparepart_id, qty FROM sale_items WHERE sale_id = ?');
                    $itemsStmt->execute([$id]);
                    $restStmt = $pdo->prepare('UPDATE spareparts SET stock = stock + ? WHERE id = ?');
                    foreach ($itemsStmt->fetchAll() as $it) {
                        $restStmt->execute([(int)$it['qty'], (int)$it['sparepart_id']]);
                    }
                }
                $pdo->prepare('DELETE FROM sales WHERE id = ?')->execute([$id]);
                log_activity('DELETE_SALE', 'Penjualan', "Menghapus transaksi {$sale['receipt_no']}");
                set_flash('success', "Transaksi {$sale['receipt_no']} dihapus dan stok dikembalikan.");
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            set_flash('danger', 'Gagal menghapus transaksi.');
        }
        redirect('sales_history.php');
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$methodFilter = (string)($_GET['method'] ?? '');
$statusFilter = (string)($_GET['status'] ?? '');

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(s.receipt_no LIKE ? OR s.customer_name LIKE ? OR s.vehicle_plate LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if (in_array($methodFilter, ['Tunai', 'QRIS', 'Transfer'], true)) {
    $where[] = 's.payment_method = ?';
    $params[] = $methodFilter;
}
if (in_array($statusFilter, ['Lunas', 'Dibatalkan'], true)) {
    $where[] = 's.status = ?';
    $params[] = $statusFilter;
}

$sql = 'SELECT s.*, u.full_name AS cashier_name,
               (SELECT COALESCE(SUM(qty), 0) FROM sale_items si WHERE si.sale_id = s.id) AS total_qty
        FROM sales s
        INNER JOIN users u ON u.id = s.user_id';
if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY s.sale_date DESC, s.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$sales = $stmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <form method="get" class="filter-bar" style="flex:1;">
            <input type="text" name="q" class="form-control" style="max-width:250px;"
                   value="<?= e($q) ?>" placeholder="Cari no. nota, pelanggan, plat...">
            <select name="method" class="form-control" style="max-width:155px;" onchange="this.form.submit()">
                <option value="">Semua Metode</option>
                <option value="Tunai" <?= $methodFilter === 'Tunai' ? 'selected' : '' ?>>Tunai</option>
                <option value="QRIS" <?= $methodFilter === 'QRIS' ? 'selected' : '' ?>>QRIS</option>
                <option value="Transfer" <?= $methodFilter === 'Transfer' ? 'selected' : '' ?>>Transfer</option>
            </select>
            <select name="status" class="form-control" style="max-width:150px;" onchange="this.form.submit()">
                <option value="">Semua Status</option>
                <option value="Lunas" <?= $statusFilter === 'Lunas' ? 'selected' : '' ?>>Lunas</option>
                <option value="Dibatalkan" <?= $statusFilter === 'Dibatalkan' ? 'selected' : '' ?>>Dibatalkan</option>
            </select>
            <button type="submit" class="btn btn-secondary">Filter</button>
            <?php if ($q !== '' || $methodFilter !== '' || $statusFilter !== ''): ?>
                <a href="sales_history.php" class="btn btn-secondary">Reset</a>
            <?php endif; ?>
        </form>

        <?php if ($canCreate): ?>
            <a href="sales.php" class="btn btn-accent">+ Transaksi Kasir</a>
        <?php endif; ?>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>No. Nota</th>
                    <th>Waktu</th>
                    <th>Pelanggan / Plat</th>
                    <th>Kasir</th>
                    <th>Pembayaran</th>
                    <th class="num-right">Total</th>
                    <th>Status</th>
                    <th class="num-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($sales)): ?>
                    <tr><td colspan="8" class="empty-state text-muted">Belum ada riwayat transaksi penjualan yang sesuai.</td></tr>
                <?php else: ?>
                    <?php foreach ($sales as $s): ?>
                        <tr>
                            <td><span class="mono-pill"><?= e($s['receipt_no']) ?></span></td>
                            <td><?= e(indo_date($s['sale_date'], true)) ?></td>
                            <td>
                                <div class="fw-600" style="color:var(--text-main);"><?= e($s['customer_name']) ?></div>
                                <div class="text-muted" style="font-size:12px;">
                                    <?= $s['vehicle_plate'] ? e($s['vehicle_plate']) . ' &bull; ' : '' ?><?= (int)$s['total_qty'] ?> pcs
                                </div>
                            </td>
                            <td><?= e($s['cashier_name']) ?></td>
                            <td><span class="badge badge-neutral"><?= e($s['payment_method']) ?></span></td>
                            <td class="num-right fw-600"><?= e(rupiah($s['total_amount'])) ?></td>
                            <td>
                                <span class="badge <?= $s['status'] === 'Lunas' ? 'badge-success' : 'badge-danger' ?>">
                                    <?= e($s['status']) ?>
                                </span>
                            </td>
                            <td>
                                <div class="actions-cell">
                                    <a href="receipt.php?id=<?= (int)$s['id'] ?>" class="btn btn-secondary btn-sm">Nota</a>
                                    <?php if ($canUpdate): ?>
                                        <button type="button" class="btn btn-secondary btn-sm"
                                                onclick='openEditSale(<?= json_encode($s, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                            Edit
                                        </button>
                                    <?php endif; ?>
                                    <?php if ($canDelete): ?>
                                        <form method="post" style="display:inline;" data-confirm="Hapus nota <?= e($s['receipt_no']) ?>? Stok barang akan dikembalikan.">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($canUpdate): ?>
<div class="modal-backdrop" id="modalEditSale">
    <div class="modal-dialog" style="max-width:480px;">
        <div class="modal-header">
            <h3 class="modal-title">Edit Data Penjualan</h3>
            <button type="button" class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit_sale_id">
            <div class="modal-body">
                <p class="text-muted" style="margin-top:0;">No. Nota: <strong id="edit_sale_no" class="mono"></strong></p>
                <div class="form-group" style="margin-bottom:12px;">
                    <label class="form-label">Nama Pelanggan</label>
                    <input type="text" name="customer_name" id="edit_sale_customer" class="form-control" required>
                </div>
                <div class="form-group" style="margin-bottom:12px;">
                    <label class="form-label">No. Polisi Motor</label>
                    <input type="text" name="vehicle_plate" id="edit_sale_plate" class="form-control mono">
                </div>
                <div class="form-group" style="margin-bottom:12px;">
                    <label class="form-label">Status Transaksi</label>
                    <select name="status" id="edit_sale_status" class="form-control">
                        <option value="Lunas">Lunas</option>
                        <option value="Dibatalkan">Dibatalkan (Kembalikan Stok)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Catatan</label>
                    <input type="text" name="notes" id="edit_sale_notes" class="form-control">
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
function openEditSale(s) {
    document.getElementById('edit_sale_id').value = s.id;
    document.getElementById('edit_sale_no').textContent = s.receipt_no;
    document.getElementById('edit_sale_customer').value = s.customer_name;
    document.getElementById('edit_sale_plate').value = s.vehicle_plate || '';
    document.getElementById('edit_sale_status').value = s.status;
    document.getElementById('edit_sale_notes').value = s.notes || '';
    document.getElementById('modalEditSale').classList.add('open');
}
</script>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
