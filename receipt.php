<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$user = require_permission('sale.view', 'Nota Penjualan');
$pdo = get_pdo();
$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare(
    'SELECT s.*, u.full_name AS cashier_name
     FROM sales s
     INNER JOIN users u ON u.id = s.user_id
     WHERE s.id = ? LIMIT 1'
);
$stmt->execute([$id]);
$sale = $stmt->fetch();

if (!$sale) {
    set_flash('danger', 'Nota penjualan tidak ditemukan.');
    redirect('sales.php');
}

$itemStmt = $pdo->prepare(
    'SELECT si.*, sp.part_code, sp.name AS part_name, sp.unit
     FROM sale_items si
     INNER JOIN spareparts sp ON sp.id = si.sparepart_id
     WHERE si.sale_id = ?'
);
$itemStmt->execute([$id]);
$items = $itemStmt->fetchAll();

$title = 'Nota ' . $sale['receipt_no'];
include __DIR__ . '/includes/header.php';
?>

<div class="no-print" style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;gap:10px;flex-wrap:wrap;">
    <a href="sales_history.php" class="btn btn-secondary">&larr; Kembali ke Riwayat Penjualan</a>
    <div style="display:flex;gap:8px;">
        <?php if (has_permission('sale.create')): ?>
            <a href="sales.php" class="btn btn-accent">+ Transaksi Kasir Baru</a>
        <?php endif; ?>
        <button type="button" class="btn btn-primary" onclick="window.print()">Cetak Nota / Struk</button>
    </div>
</div>

<div class="card" style="max-width:680px;margin:0 auto;">
    <div class="card-body" style="padding:26px 28px;">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;border-bottom:2px solid var(--text-main);padding-bottom:14px;margin-bottom:16px;">
            <div>
                <h2 style="margin:0;font-size:18px;color:var(--text-main);"><?= e(STORE_NAME) ?></h2>
                <div class="text-muted" style="font-size:12.5px;"><?= e(STORE_ADDRESS) ?></div>
                <div class="text-muted" style="font-size:12.5px;">Telp: <?= e(STORE_PHONE) ?></div>
            </div>
            <div style="text-align:right;">
                <div style="font-size:12px;text-transform:uppercase;color:var(--text-muted);font-weight:700;">Nota Penjualan</div>
                <div class="mono fw-700" style="font-size:16px;color:var(--text-main);"><?= e($sale['receipt_no']) ?></div>
                <span class="badge <?= $sale['status'] === 'Lunas' ? 'badge-success' : 'badge-danger' ?>">
                    <?= e($sale['status']) ?>
                </span>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px 18px;font-size:13px;margin-bottom:16px;">
            <div><span class="text-muted">Tanggal:</span> <strong><?= e(indo_date($sale['sale_date'], true)) ?></strong></div>
            <div><span class="text-muted">Kasir:</span> <strong><?= e($sale['cashier_name']) ?></strong></div>
            <div><span class="text-muted">Pelanggan:</span> <strong><?= e($sale['customer_name']) ?></strong></div>
            <div><span class="text-muted">No. Polisi:</span> <strong class="mono"><?= e($sale['vehicle_plate'] ?: '-') ?></strong></div>
        </div>

        <div class="table-wrap" style="border:1px solid var(--border-color);border-radius:6px;margin-bottom:16px;">
            <table class="table">
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Nama Barang</th>
                        <th class="num-right">Qty</th>
                        <th class="num-right">Harga</th>
                        <th class="num-right">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $it): ?>
                        <tr>
                            <td class="mono" style="font-size:12px;"><?= e($it['part_code']) ?></td>
                            <td><?= e($it['part_name']) ?></td>
                            <td class="num-right"><?= (int)$it['qty'] ?> <?= e($it['unit']) ?></td>
                            <td class="num-right"><?= e(rupiah($it['unit_price'])) ?></td>
                            <td class="num-right fw-600"><?= e(rupiah($it['subtotal'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div style="max-width:290px;margin-left:auto;font-size:13.5px;">
            <div style="display:flex;justify-content:space-between;padding:4px 0;">
                <span class="text-muted">Subtotal</span>
                <span class="mono"><?= e(rupiah($sale['subtotal'])) ?></span>
            </div>
            <?php if ((float)$sale['discount'] > 0): ?>
                <div style="display:flex;justify-content:space-between;padding:4px 0;">
                    <span class="text-muted">Diskon</span>
                    <span class="mono text-danger">- <?= e(rupiah($sale['discount'])) ?></span>
                </div>
            <?php endif; ?>
            <div style="display:flex;justify-content:space-between;padding:7px 0;border-top:1px solid var(--border-strong);border-bottom:1px solid var(--border-strong);font-size:15px;font-weight:700;color:var(--text-main);">
                <span>Total</span>
                <span class="mono"><?= e(rupiah($sale['total_amount'])) ?></span>
            </div>
            <div style="display:flex;justify-content:space-between;padding:4px 0;margin-top:4px;">
                <span class="text-muted">Bayar (<?= e($sale['payment_method']) ?>)</span>
                <span class="mono"><?= e(rupiah($sale['paid_amount'])) ?></span>
            </div>
            <div style="display:flex;justify-content:space-between;padding:4px 0;">
                <span class="text-muted">Kembalian</span>
                <span class="mono fw-600"><?= e(rupiah($sale['change_amount'])) ?></span>
            </div>
        </div>

        <?php if ($sale['notes']): ?>
            <div style="margin-top:14px;font-size:12.5px;" class="text-muted">
                Catatan: <?= e($sale['notes']) ?>
            </div>
        <?php endif; ?>

        <div style="margin-top:22px;padding-top:12px;border-top:1px dashed var(--border-strong);text-align:center;font-size:12px;color:var(--text-muted);">
            Terima kasih telah berbelanja di <?= e(STORE_NAME) ?>. Barang yang sudah dibeli dan dipasang tidak dapat ditukar.
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
