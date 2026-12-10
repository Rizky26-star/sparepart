<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$user = require_permission('report.view', 'Laporan & Rekap');
$pdo = get_pdo();
$title = 'Laporan & Rekap';

$startDate = (string)($_GET['start'] ?? date('Y-m-01'));
$endDate = (string)($_GET['end'] ?? date('Y-m-d'));
$canCost = has_permission('sparepart.cost_view');

// Export CSV penjualan jika diminta
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $expStmt = $pdo->prepare(
        "SELECT s.receipt_no, s.sale_date, s.customer_name, s.vehicle_plate, s.payment_method,
                s.subtotal, s.discount, s.total_amount, s.status, u.full_name AS cashier_name
         FROM sales s
         INNER JOIN users u ON u.id = s.user_id
         WHERE DATE(s.sale_date) BETWEEN ? AND ?
         ORDER BY s.sale_date DESC"
    );
    $expStmt->execute([$startDate, $endDate]);
    $rows = $expStmt->fetchAll();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan_penjualan_' . $startDate . '_' . $endDate . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['No Nota', 'Tanggal', 'Pelanggan', 'Plat Motor', 'Metode', 'Subtotal', 'Diskon', 'Total', 'Status', 'Kasir']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['receipt_no'],
            $r['sale_date'],
            $r['customer_name'],
            $r['vehicle_plate'] ?? '-',
            $r['payment_method'],
            $r['subtotal'],
            $r['discount'],
            $r['total_amount'],
            $r['status'],
            $r['cashier_name'],
        ]);
    }
    fclose($out);
    exit;
}

$saleAggStmt = $pdo->prepare(
    "SELECT COUNT(*) AS trx_count,
            COALESCE(SUM(total_amount), 0) AS total_sales,
            COALESCE(SUM(discount), 0) AS total_discount
     FROM sales
     WHERE status = 'Lunas' AND DATE(sale_date) BETWEEN ? AND ?"
);
$saleAggStmt->execute([$startDate, $endDate]);
$saleAgg = $saleAggStmt->fetch();

$profitStmt = $pdo->prepare(
    "SELECT COALESCE(SUM((si.unit_price - si.cost_price) * si.qty), 0) AS gross_profit
     FROM sale_items si
     INNER JOIN sales s ON s.id = si.sale_id
     WHERE s.status = 'Lunas' AND DATE(s.sale_date) BETWEEN ? AND ?"
);
$profitStmt->execute([$startDate, $endDate]);
$grossProfit = (float)$profitStmt->fetchColumn() - (float)$saleAgg['total_discount'];

$purAggStmt = $pdo->prepare(
    "SELECT COUNT(*) AS pur_count, COALESCE(SUM(total_amount), 0) AS total_purchases
     FROM purchases
     WHERE status = 'Selesai' AND purchase_date BETWEEN ? AND ?"
);
$purAggStmt->execute([$startDate, $endDate]);
$purAgg = $purAggStmt->fetch();

$topPartsStmt = $pdo->prepare(
    "SELECT sp.part_code, sp.name, sp.brand, SUM(si.qty) AS qty_sold, SUM(si.subtotal) AS revenue,
            SUM((si.unit_price - si.cost_price) * si.qty) AS margin
     FROM sale_items si
     INNER JOIN sales s ON s.id = si.sale_id
     INNER JOIN spareparts sp ON sp.id = si.sparepart_id
     WHERE s.status = 'Lunas' AND DATE(s.sale_date) BETWEEN ? AND ?
     GROUP BY sp.id
     ORDER BY qty_sold DESC, revenue DESC
     LIMIT 10"
);
$topPartsStmt->execute([$startDate, $endDate]);
$topParts = $topPartsStmt->fetchAll();

$salesListStmt = $pdo->prepare(
    "SELECT s.*, u.full_name AS cashier_name
     FROM sales s
     INNER JOIN users u ON u.id = s.user_id
     WHERE DATE(s.sale_date) BETWEEN ? AND ?
     ORDER BY s.sale_date DESC"
);
$salesListStmt->execute([$startDate, $endDate]);
$salesList = $salesListStmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="card" style="margin-bottom:18px;">
    <div class="card-header">
        <form method="get" class="filter-bar" style="flex:1;">
            <label class="form-label" style="margin:0;">Periode:</label>
            <input type="date" name="start" class="form-control" style="max-width:160px;" value="<?= e($startDate) ?>">
            <span class="text-muted">s/d</span>
            <input type="date" name="end" class="form-control" style="max-width:160px;" value="<?= e($endDate) ?>">
            <button type="submit" class="btn btn-primary">Terapkan</button>
        </form>
        <div style="display:flex;gap:8px;">
            <a href="reports.php?start=<?= urlencode($startDate) ?>&end=<?= urlencode($endDate) ?>&export=csv" class="btn btn-secondary">
                Ekspor CSV
            </a>
            <button type="button" class="btn btn-secondary no-print" onclick="window.print()">Cetak Laporan</button>
        </div>
    </div>
</div>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-head">
            <div class="kpi-label">Total Omzet Penjualan</div>
            <span class="kpi-icon info" aria-hidden="true">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
            </span>
        </div>
        <div class="kpi-value"><?= e(rupiah($saleAgg['total_sales'])) ?></div>
        <div class="kpi-sub"><?= (int)$saleAgg['trx_count'] ?> transaksi lunas</div>
    </div>
    <?php if ($canCost): ?>
        <div class="kpi-card">
            <div class="kpi-head">
                <div class="kpi-label">Estimasi Laba Kotor</div>
                <span class="kpi-icon success" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                </span>
            </div>
            <div class="kpi-value text-success"><?= e(rupiah($grossProfit)) ?></div>
            <div class="kpi-sub">Setelah dikurangi HPP &amp; diskon</div>
        </div>
    <?php else: ?>
        <div class="kpi-card">
            <div class="kpi-head">
                <div class="kpi-label">Total Diskon Diberikan</div>
                <span class="kpi-icon" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/></svg>
                </span>
            </div>
            <div class="kpi-value"><?= e(rupiah($saleAgg['total_discount'])) ?></div>
            <div class="kpi-sub">Pada periode terpilih</div>
        </div>
    <?php endif; ?>
    <div class="kpi-card">
        <div class="kpi-head">
            <div class="kpi-label">Belanja Stok Supplier</div>
            <span class="kpi-icon" aria-hidden="true">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
            </span>
        </div>
        <div class="kpi-value"><?= e(rupiah($purAgg['total_purchases'])) ?></div>
        <div class="kpi-sub"><?= (int)$purAgg['pur_count'] ?> faktur barang masuk</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-head">
            <div class="kpi-label">Rata-rata Nilai Nota</div>
            <span class="kpi-icon" aria-hidden="true">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>
            </span>
        </div>
        <?php $avg = (int)$saleAgg['trx_count'] > 0 ? ((float)$saleAgg['total_sales'] / (int)$saleAgg['trx_count']) : 0; ?>
        <div class="kpi-value"><?= e(rupiah($avg)) ?></div>
        <div class="kpi-sub">Per transaksi penjualan</div>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Sparepart Terlaris (Periode Terpilih)</h2>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Sparepart</th>
                        <th class="num-right">Terjual</th>
                        <th class="num-right">Omzet</th>
                        <?php if ($canCost): ?>
                            <th class="num-right">Laba</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($topParts)): ?>
                        <tr><td colspan="4" class="empty-state text-muted">Belum ada penjualan pada periode ini.</td></tr>
                    <?php else: ?>
                        <?php foreach ($topParts as $tp): ?>
                            <tr>
                                <td>
                                    <div class="fw-600"><?= e($tp['name']) ?></div>
                                    <div class="text-muted mono" style="font-size:11.5px;"><?= e($tp['part_code']) ?> &bull; <?= e($tp['brand']) ?></div>
                                </td>
                                <td class="num-right fw-600"><?= (int)$tp['qty_sold'] ?></td>
                                <td class="num-right"><?= e(rupiah($tp['revenue'])) ?></td>
                                <?php if ($canCost): ?>
                                    <td class="num-right text-success fw-600"><?= e(rupiah($tp['margin'])) ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Daftar Transaksi Periode Ini</h2>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>No. Nota</th>
                        <th>Tanggal</th>
                        <th>Pelanggan</th>
                        <th class="num-right">Total</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($salesList)): ?>
                        <tr><td colspan="5" class="empty-state text-muted">Tidak ada transaksi pada rentang tanggal ini.</td></tr>
                    <?php else: ?>
                        <?php foreach ($salesList as $sl): ?>
                            <tr>
                                <td><a href="receipt.php?id=<?= (int)$sl['id'] ?>" class="mono-pill"><?= e($sl['receipt_no']) ?></a></td>
                                <td><?= e(indo_date($sl['sale_date'], true)) ?></td>
                                <td><?= e($sl['customer_name']) ?></td>
                                <td class="num-right fw-600"><?= e(rupiah($sl['total_amount'])) ?></td>
                                <td>
                                    <span class="badge <?= $sl['status'] === 'Lunas' ? 'badge-success' : 'badge-danger' ?>">
                                        <?= e($sl['status']) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
