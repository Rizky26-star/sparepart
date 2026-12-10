<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$user = require_permission('purchase.view', 'Barang Masuk (Pembelian)');
$pdo = get_pdo();
$title = 'Barang Masuk & Pembelian';

$canCreate = has_permission('purchase.create');
$canUpdate = has_permission('purchase.update');
$canDelete = has_permission('purchase.delete');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        if (!$canCreate) require_permission('purchase.create');
        $supplierId = (int)($_POST['supplier_id'] ?? 0);
        $purchaseDate = (string)($_POST['purchase_date'] ?? date('Y-m-d'));
        $status = in_array($_POST['status'] ?? '', ['Selesai', 'Draft'], true) ? $_POST['status'] : 'Selesai';
        $notes = trim((string)($_POST['notes'] ?? ''));

        $partIds = $_POST['sparepart_id'] ?? [];
        $qtys = $_POST['qty'] ?? [];
        $costs = $_POST['unit_cost'] ?? [];

        $items = [];
        for ($i = 0; $i < count($partIds); $i++) {
            $spId = (int)($partIds[$i] ?? 0);
            $qty = (int)($qtys[$i] ?? 0);
            $cost = (float)($costs[$i] ?? 0);
            if ($spId > 0 && $qty > 0) {
                $items[] = [
                    'sparepart_id' => $spId,
                    'qty'          => $qty,
                    'unit_cost'    => max(0, $cost),
                    'subtotal'     => $qty * max(0, $cost),
                ];
            }
        }

        if ($supplierId <= 0 || empty($items)) {
            set_flash('danger', 'Pilih supplier dan masukkan minimal 1 item sparepart dengan jumlah > 0.');
            redirect('purchases.php');
        }

        try {
            $pdo->beginTransaction();
            $invoiceNo = generate_doc_number($pdo, 'purchases', 'invoice_no', 'BM');
            $totalAmount = array_sum(array_column($items, 'subtotal'));

            $stmt = $pdo->prepare(
                'INSERT INTO purchases (invoice_no, supplier_id, user_id, purchase_date, status, total_amount, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$invoiceNo, $supplierId, (int)$user['id'], $purchaseDate, $status, $totalAmount, $notes]);
            $purchaseId = (int)$pdo->lastInsertId();

            $itemStmt = $pdo->prepare(
                'INSERT INTO purchase_items (purchase_id, sparepart_id, qty, unit_cost, subtotal) VALUES (?, ?, ?, ?, ?)'
            );
            $stockStmt = $pdo->prepare('UPDATE spareparts SET stock = stock + ?, buy_price = ? WHERE id = ?');

            foreach ($items as $it) {
                $itemStmt->execute([$purchaseId, $it['sparepart_id'], $it['qty'], $it['unit_cost'], $it['subtotal']]);
                if ($status === 'Selesai') {
                    $stockStmt->execute([$it['qty'], $it['unit_cost'], $it['sparepart_id']]);
                }
            }

            $pdo->commit();
            log_activity('CREATE_PURCHASE', 'Barang Masuk', "Mencatat faktur $invoiceNo senilai " . rupiah($totalAmount));
            set_flash('success', "Faktur barang masuk $invoiceNo berhasil disimpan.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            set_flash('danger', 'Gagal menyimpan transaksi barang masuk: ' . $e->getMessage());
        }
        redirect('purchases.php');
    }

    if ($action === 'update') {
        if (!$canUpdate) require_permission('purchase.update');
        $id = (int)($_POST['id'] ?? 0);
        $newStatus = (string)($_POST['status'] ?? '');
        $notes = trim((string)($_POST['notes'] ?? ''));

        if (!in_array($newStatus, ['Selesai', 'Draft', 'Dibatalkan'], true)) {
            set_flash('danger', 'Status tidak valid.');
            redirect('purchases.php');
        }

        try {
            $pdo->beginTransaction();
            $purStmt = $pdo->prepare('SELECT * FROM purchases WHERE id = ? FOR UPDATE');
            $purStmt->execute([$id]);
            $purchase = $purStmt->fetch();

            if (!$purchase) {
                throw new RuntimeException('Data faktur tidak ditemukan.');
            }

            $oldStatus = $purchase['status'];
            $itemsStmt = $pdo->prepare('SELECT sparepart_id, qty FROM purchase_items WHERE purchase_id = ?');
            $itemsStmt->execute([$id]);
            $items = $itemsStmt->fetchAll();

            // Sinkronisasi stok jika berubah antara Selesai <-> Draft/Dibatalkan
            if ($oldStatus !== 'Selesai' && $newStatus === 'Selesai') {
                $addStmt = $pdo->prepare('UPDATE spareparts SET stock = stock + ? WHERE id = ?');
                foreach ($items as $it) {
                    $addStmt->execute([(int)$it['qty'], (int)$it['sparepart_id']]);
                }
            } elseif ($oldStatus === 'Selesai' && $newStatus !== 'Selesai') {
                $subStmt = $pdo->prepare('UPDATE spareparts SET stock = GREATEST(0, stock - ?) WHERE id = ?');
                foreach ($items as $it) {
                    $subStmt->execute([(int)$it['qty'], (int)$it['sparepart_id']]);
                }
            }

            $pdo->prepare('UPDATE purchases SET status = ?, notes = ? WHERE id = ?')->execute([$newStatus, $notes, $id]);
            $pdo->commit();
            log_activity('UPDATE_PURCHASE', 'Barang Masuk', "Mengubah faktur {$purchase['invoice_no']} ($oldStatus -> $newStatus)");
            set_flash('success', "Faktur {$purchase['invoice_no']} berhasil diperbarui.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            set_flash('danger', 'Gagal memperbarui faktur: ' . $e->getMessage());
        }
        redirect('purchases.php');
    }

    if ($action === 'delete') {
        if (!$canDelete) require_permission('purchase.delete');
        $id = (int)($_POST['id'] ?? 0);
        try {
            $pdo->beginTransaction();
            $purStmt = $pdo->prepare('SELECT * FROM purchases WHERE id = ? FOR UPDATE');
            $purStmt->execute([$id]);
            $purchase = $purStmt->fetch();

            if ($purchase) {
                if ($purchase['status'] === 'Selesai') {
                    $itemsStmt = $pdo->prepare('SELECT sparepart_id, qty FROM purchase_items WHERE purchase_id = ?');
                    $itemsStmt->execute([$id]);
                    $subStmt = $pdo->prepare('UPDATE spareparts SET stock = GREATEST(0, stock - ?) WHERE id = ?');
                    foreach ($itemsStmt->fetchAll() as $it) {
                        $subStmt->execute([(int)$it['qty'], (int)$it['sparepart_id']]);
                    }
                }
                $pdo->prepare('DELETE FROM purchases WHERE id = ?')->execute([$id]);
                log_activity('DELETE_PURCHASE', 'Barang Masuk', "Menghapus faktur {$purchase['invoice_no']}");
                set_flash('success', "Faktur {$purchase['invoice_no']} berhasil dihapus.");
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            set_flash('danger', 'Gagal menghapus faktur: ' . $e->getMessage());
        }
        redirect('purchases.php');
    }
}

$purchases = $pdo->query(
    'SELECT p.*, s.name AS supplier_name, u.full_name AS staff_name,
            (SELECT COUNT(*) FROM purchase_items pi WHERE pi.purchase_id = p.id) AS item_count
     FROM purchases p
     INNER JOIN suppliers s ON s.id = p.supplier_id
     INNER JOIN users u ON u.id = p.user_id
     ORDER BY p.purchase_date DESC, p.id DESC'
)->fetchAll();

// Ambil detail item per faktur untuk modal detail
$allItems = $pdo->query(
    'SELECT pi.*, sp.part_code, sp.name AS part_name, sp.unit
     FROM purchase_items pi
     INNER JOIN spareparts sp ON sp.id = pi.sparepart_id'
)->fetchAll();
$itemsByPurchase = [];
foreach ($allItems as $it) {
    $itemsByPurchase[(int)$it['purchase_id']][] = $it;
}

$suppliers = $pdo->query('SELECT id, name FROM suppliers ORDER BY name ASC')->fetchAll();
$spareparts = $pdo->query('SELECT id, part_code, name, buy_price, stock, unit FROM spareparts ORDER BY name ASC')->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Riwayat Faktur Barang Masuk (Pembelian Supplier)</h2>
        </div>
        <?php if ($canCreate): ?>
            <button type="button" class="btn btn-accent" data-modal-open="modalCreatePurchase">+ Catat Barang Masuk</button>
        <?php endif; ?>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>No. Faktur</th>
                    <th>Tanggal</th>
                    <th>Supplier</th>
                    <th>Petugas</th>
                    <th class="num-right">Item</th>
                    <th class="num-right">Total Pembelian</th>
                    <th>Status</th>
                    <th class="num-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($purchases)): ?>
                    <tr><td colspan="8" class="empty-state text-muted">Belum ada catatan barang masuk.</td></tr>
                <?php else: ?>
                    <?php foreach ($purchases as $pur): ?>
                        <?php
                        $badgeClass = $pur['status'] === 'Selesai' ? 'badge-success' : ($pur['status'] === 'Draft' ? 'badge-warning' : 'badge-danger');
                        $purItems = $itemsByPurchase[(int)$pur['id']] ?? [];
                        ?>
                        <tr>
                            <td><span class="mono-pill"><?= e($pur['invoice_no']) ?></span></td>
                            <td><?= e(indo_date($pur['purchase_date'])) ?></td>
                            <td>
                                <div class="fw-600" style="color:var(--text-main);"><?= e($pur['supplier_name']) ?></div>
                                <?php if ($pur['notes']): ?>
                                    <div class="text-muted" style="font-size:12px;"><?= e($pur['notes']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($pur['staff_name']) ?></td>
                            <td class="num-right"><?= (int)$pur['item_count'] ?> jenis</td>
                            <td class="num-right fw-600"><?= e(rupiah($pur['total_amount'])) ?></td>
                            <td><span class="badge <?= $badgeClass ?>"><?= e($pur['status']) ?></span></td>
                            <td>
                                <div class="actions-cell">
                                    <button type="button" class="btn btn-secondary btn-sm"
                                            onclick='openPurchaseDetail(<?= json_encode($pur, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>, <?= json_encode($purItems, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                        Detail
                                    </button>
                                    <?php if ($canUpdate): ?>
                                        <button type="button" class="btn btn-secondary btn-sm"
                                                onclick='openPurchaseEdit(<?= json_encode($pur, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                            Edit
                                        </button>
                                    <?php endif; ?>
                                    <?php if ($canDelete): ?>
                                        <form method="post" style="display:inline;" data-confirm="Hapus faktur <?= e($pur['invoice_no']) ?>? Stok yang pernah ditambahkan akan dikurangi kembali.">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int)$pur['id'] ?>">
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

<!-- Modal Detail -->
<div class="modal-backdrop" id="modalPurchaseDetail">
    <div class="modal-dialog" style="max-width:680px;">
        <div class="modal-header">
            <h3 class="modal-title" id="det_pur_title">Detail Barang Masuk</h3>
            <button type="button" class="modal-close" data-modal-close>&times;</button>
        </div>
        <div class="modal-body">
            <div id="det_pur_meta" class="text-muted" style="margin-bottom:12px;font-size:13px;"></div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Kode Part</th>
                            <th>Nama Sparepart</th>
                            <th class="num-right">Qty</th>
                            <th class="num-right">Harga Beli</th>
                            <th class="num-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody id="det_pur_rows"></tbody>
                </table>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-modal-close>Tutup</button>
        </div>
    </div>
</div>

<?php if ($canCreate): ?>
<div class="modal-backdrop" id="modalCreatePurchase">
    <div class="modal-dialog" style="max-width:780px;">
        <div class="modal-header">
            <h3 class="modal-title">Catat Faktur Barang Masuk Baru</h3>
            <button type="button" class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-body">
                <div class="form-grid" style="margin-bottom:16px;">
                    <div class="form-group">
                        <label class="form-label">Supplier *</label>
                        <select name="supplier_id" class="form-control" required>
                            <option value="">-- Pilih Supplier --</option>
                            <?php foreach ($suppliers as $sup): ?>
                                <option value="<?= (int)$sup['id'] ?>"><?= e($sup['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Tanggal Masuk *</label>
                        <input type="date" name="purchase_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Status Faktur</label>
                        <select name="status" class="form-control">
                            <option value="Selesai">Selesai (Langsung Tambah Stok)</option>
                            <option value="Draft">Draft (Belum Tambah Stok)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Catatan / No. SJ Supplier</label>
                        <input type="text" name="notes" class="form-control" placeholder="Contoh: SJ-8821 / Restok Mingguan">
                    </div>
                </div>

                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                    <strong style="font-size:13px;">Daftar Item Masuk</strong>
                    <button type="button" class="btn btn-secondary btn-sm" onclick="addPurchaseRow()">+ Tambah Baris</button>
                </div>

                <div class="table-wrap" style="border:1px solid var(--border-color);border-radius:6px;">
                    <table class="table" id="purchaseItemsTable">
                        <thead>
                            <tr>
                                <th>Sparepart</th>
                                <th style="width:90px;">Qty</th>
                                <th style="width:150px;">Harga Beli (Rp)</th>
                                <th class="num-right" style="width:130px;">Subtotal</th>
                                <th style="width:45px;"></th>
                            </tr>
                        </thead>
                        <tbody id="purchaseRowsBody"></tbody>
                    </table>
                </div>

                <div style="text-align:right;margin-top:12px;font-size:15px;">
                    Total Faktur: <strong id="purchaseGrandTotal" class="num">Rp 0</strong>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Faktur Masuk</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($canUpdate): ?>
<div class="modal-backdrop" id="modalEditPurchase">
    <div class="modal-dialog" style="max-width:480px;">
        <div class="modal-header">
            <h3 class="modal-title">Edit Status / Catatan Faktur</h3>
            <button type="button" class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit_pur_id">
            <div class="modal-body">
                <p class="text-muted" style="margin-top:0;">Faktur: <strong id="edit_pur_inv" class="mono"></strong></p>
                <div class="form-group" style="margin-bottom:12px;">
                    <label class="form-label">Status</label>
                    <select name="status" id="edit_pur_status" class="form-control">
                        <option value="Selesai">Selesai (Stok Masuk Gudang)</option>
                        <option value="Draft">Draft (Belum Masuk Stok)</option>
                        <option value="Dibatalkan">Dibatalkan (Rollback Stok)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Catatan</label>
                    <input type="text" name="notes" id="edit_pur_notes" class="form-control">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
const sparepartsCatalog = <?= json_encode($spareparts, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

function openPurchaseDetail(pur, items) {
    document.getElementById('det_pur_title').textContent = 'Detail Faktur ' + pur.invoice_no;
    document.getElementById('det_pur_meta').textContent = 'Supplier: ' + pur.supplier_name + ' | Tanggal: ' + pur.purchase_date + ' | Status: ' + pur.status;
    const tbody = document.getElementById('det_pur_rows');
    tbody.innerHTML = '';
    items.forEach((it) => {
        const tr = document.createElement('tr');
        tr.innerHTML =
            `<td><span class="mono-pill">${it.part_code}</span></td>` +
            `<td>${it.part_name}</td>` +
            `<td class="num-right">${it.qty} ${it.unit}</td>` +
            `<td class="num-right">${formatRupiah(it.unit_cost)}</td>` +
            `<td class="num-right fw-600">${formatRupiah(it.subtotal)}</td>`;
        tbody.appendChild(tr);
    });
    document.getElementById('modalPurchaseDetail').classList.add('open');
}

function openPurchaseEdit(pur) {
    document.getElementById('edit_pur_id').value = pur.id;
    document.getElementById('edit_pur_inv').textContent = pur.invoice_no;
    document.getElementById('edit_pur_status').value = pur.status;
    document.getElementById('edit_pur_notes').value = pur.notes || '';
    document.getElementById('modalEditPurchase').classList.add('open');
}

function addPurchaseRow() {
    const tbody = document.getElementById('purchaseRowsBody');
    if (!tbody) return;
    const tr = document.createElement('tr');
    let opts = '<option value="">-- Pilih Sparepart --</option>';
    sparepartsCatalog.forEach((sp) => {
        opts += `<option value="${sp.id}" data-cost="${Math.round(sp.buy_price)}">${sp.part_code} - ${sp.name} (Stok: ${sp.stock})</option>`;
    });
    tr.innerHTML = `
        <td><select name="sparepart_id[]" class="form-control pur-part" required>${opts}</select></td>
        <td><input type="number" name="qty[]" class="form-control pur-qty" min="1" value="1" required></td>
        <td><input type="number" name="unit_cost[]" class="form-control pur-cost" min="0" step="500" value="0" required></td>
        <td class="num-right pur-sub fw-600">Rp 0</td>
        <td><button type="button" class="btn btn-danger btn-sm" onclick="removePurchaseRow(this)">&times;</button></td>
    `;
    tbody.appendChild(tr);
    const sel = tr.querySelector('.pur-part');
    const qtyEl = tr.querySelector('.pur-qty');
    const costEl = tr.querySelector('.pur-cost');
    sel.addEventListener('change', () => {
        const opt = sel.options[sel.selectedIndex];
        costEl.value = opt ? (opt.getAttribute('data-cost') || 0) : 0;
        recalcPurchase();
    });
    qtyEl.addEventListener('input', recalcPurchase);
    costEl.addEventListener('input', recalcPurchase);
}

function removePurchaseRow(btn) {
    const tbody = document.getElementById('purchaseRowsBody');
    if (tbody.children.length > 1) {
        btn.closest('tr').remove();
        recalcPurchase();
    }
}

function recalcPurchase() {
    let total = 0;
    document.querySelectorAll('#purchaseRowsBody tr').forEach((tr) => {
        const qty = Number(tr.querySelector('.pur-qty')?.value || 0);
        const cost = Number(tr.querySelector('.pur-cost')?.value || 0);
        const sub = qty * cost;
        total += sub;
        const subEl = tr.querySelector('.pur-sub');
        if (subEl) subEl.textContent = formatRupiah(sub);
    });
    const totalEl = document.getElementById('purchaseGrandTotal');
    if (totalEl) totalEl.textContent = formatRupiah(total);
}

document.addEventListener('DOMContentLoaded', () => {
    if (document.getElementById('purchaseRowsBody')) {
        addPurchaseRow();
    }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
