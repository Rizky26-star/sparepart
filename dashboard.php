<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$user = require_permission('dashboard.view', 'Dashboard');
$pdo = get_pdo();
$title = 'Dashboard';

// Statistik dasar inventori
$invStats = $pdo->query(
    'SELECT
        COUNT(*) AS total_sku,
        COALESCE(SUM(stock), 0) AS total_units,
        SUM(CASE WHEN stock <= min_stock THEN 1 ELSE 0 END) AS low_stock_count,
        COALESCE(SUM(stock * buy_price), 0) AS stock_valuation
     FROM spareparts'
)->fetch();

$today = date('Y-m-d');
$monthStart = date('Y-m-01');

$salesToday = $pdo->prepare(
    "SELECT COUNT(*) AS trx_count, COALESCE(SUM(total_amount), 0) AS omzet
     FROM sales WHERE status = 'Lunas' AND DATE(sale_date) = ?"
);
$salesToday->execute([$today]);
$todayStats = $salesToday->fetch();

$salesMonth = $pdo->prepare(
    "SELECT COUNT(*) AS trx_count, COALESCE(SUM(total_amount), 0) AS omzet
     FROM sales WHERE status = 'Lunas' AND DATE(sale_date) >= ?"
);
$salesMonth->execute([$monthStart]);
$monthStats = $salesMonth->fetch();

$lowStocks = $pdo->query(
    'SELECT sp.id, sp.part_code, sp.name, sp.brand, sp.rack_location, sp.stock, sp.min_stock, sp.unit, c.name AS category_name
     FROM spareparts sp
     INNER JOIN categories c ON c.id = sp.category_id
     WHERE sp.stock <= sp.min_stock
     ORDER BY (sp.stock - sp.min_stock) ASC, sp.name ASC
     LIMIT 8'
)->fetchAll();

$recentSales = [];
$recentPurchases = [];
$quickParts = [];

if (has_permission('sale.view')) {
    $recentSales = $pdo->query(
        'SELECT s.id, s.receipt_no, s.customer_name, s.vehicle_plate, s.payment_method, s.total_amount, s.sale_date, s.status, u.full_name AS cashier_name
         FROM sales s
         INNER JOIN users u ON u.id = s.user_id
         ORDER BY s.sale_date DESC, s.id DESC
         LIMIT 7'
    )->fetchAll();
} elseif (has_permission('purchase.view')) {
    $recentPurchases = $pdo->query(
        'SELECT p.id, p.invoice_no, p.purchase_date, p.total_amount, p.status, s.name AS supplier_name
         FROM purchases p
         INNER JOIN suppliers s ON s.id = p.supplier_id
         ORDER BY p.purchase_date DESC, p.id DESC
         LIMIT 7'
    )->fetchAll();
} else {
    $quickParts = $pdo->query(
        'SELECT sp.part_code, sp.name, sp.motor_compatibility, sp.rack_location, sp.sell_price, sp.stock, sp.unit
         FROM spareparts sp
         ORDER BY sp.stock DESC, sp.name ASC
         LIMIT 6'
    )->fetchAll();
}

$catDistribution = $pdo->query(
    'SELECT c.name, COUNT(sp.id) AS sku_count, COALESCE(SUM(sp.stock), 0) AS unit_sum
     FROM categories c
     LEFT JOIN spareparts sp ON sp.category_id = c.id
     GROUP BY c.id
     ORDER BY unit_sum DESC
     LIMIT 6'
)->fetchAll();
$maxCatUnits = max(1, (int)max(array_column($catDistribution, 'unit_sum') ?: [1]));

include __DIR__ . '/includes/header.php';
?>

<div class="hero-glass">
    <div>
        <div class="hero-eyebrow"><?= e(STORE_NAME) ?> &bull; <?= e($user['role_name']) ?></div>
        <h2 class="hero-title">Selamat datang, <?= e($user['full_name']) ?></h2>
        <p class="hero-sub">Pantau ketersediaan suku cadang, stok rak menipis, dan aktivitas transaksi bengkel secara real-time.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <?php if (has_permission('sparepart.view')): ?>
            <a href="spareparts.php" class="btn btn-secondary">Katalog Sparepart</a>
        <?php endif; ?>
        <?php if (has_permission('purchase.create')): ?>
            <a href="purchases.php" class="btn btn-secondary">+ Barang Masuk</a>
        <?php endif; ?>
        <?php if (has_permission('sale.create')): ?>
            <a href="sales.php" class="btn btn-accent">+ Transaksi Kasir</a>
        <?php endif; ?>
    </div>
</div>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-head">
            <div class="kpi-label">Total Katalog Part</div>
            <span class="kpi-icon info" aria-hidden="true">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
            </span>
        </div>
        <div class="kpi-value"><?= number_format((int)$invStats['total_sku']) ?> <span style="font-size:13px;font-weight:500;color:var(--text-muted);">SKU</span></div>
        <div class="kpi-sub">Total stok fisik: <?= number_format((int)$invStats['total_units']) ?> unit</div>
    </div>

    <div class="kpi-card">
        <div class="kpi-head">
            <div class="kpi-label">Perlu Restok</div>
            <span class="kpi-icon <?= (int)$invStats['low_stock_count'] > 0 ? 'danger' : 'success' ?>" aria-hidden="true">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            </span>
        </div>
        <div class="kpi-value <?= (int)$invStats['low_stock_count'] > 0 ? 'text-danger' : 'text-success' ?>">
            <?= number_format((int)$invStats['low_stock_count']) ?> <span style="font-size:13px;font-weight:500;">Item</span>
        </div>
        <div class="kpi-sub">Stok &le; batas minimum rak</div>
    </div>

    <?php if (has_any_permission('sale.view', 'report.view')): ?>
        <div class="kpi-card">
            <div class="kpi-head">
                <div class="kpi-label">Penjualan Hari Ini</div>
                <span class="kpi-icon success" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
                </span>
            </div>
            <div class="kpi-value"><?= e(rupiah($todayStats['omzet'])) ?></div>
            <div class="kpi-sub"><?= (int)$todayStats['trx_count'] ?> transaksi lunas (<?= e(indo_date($today)) ?>)</div>
        </div>
    <?php else: ?>
        <div class="kpi-card">
            <div class="kpi-head">
                <div class="kpi-label">Role Aktif Anda</div>
                <span class="kpi-icon" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                </span>
            </div>
            <div class="kpi-value" style="font-size:18px;padding-top:4px;"><?= e($user['role_name']) ?></div>
            <div class="kpi-sub"><?= count($user['permissions']) ?> izin akses aktif</div>
        </div>
    <?php endif; ?>

    <?php if (has_permission('sparepart.cost_view')): ?>
        <div class="kpi-card">
            <div class="kpi-head">
                <div class="kpi-label">Nilai Aset Persediaan</div>
                <span class="kpi-icon" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>
                </span>
            </div>
            <div class="kpi-value"><?= e(rupiah($invStats['stock_valuation'])) ?></div>
            <div class="kpi-sub">Berdasarkan harga modal &times; stok</div>
        </div>
    <?php elseif (has_any_permission('sale.view', 'report.view')): ?>
        <div class="kpi-card">
            <div class="kpi-head">
                <div class="kpi-label">Omzet Bulan Berjalan</div>
                <span class="kpi-icon" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                </span>
            </div>
            <div class="kpi-value"><?= e(rupiah($monthStats['omzet'])) ?></div>
            <div class="kpi-sub"><?= (int)$monthStats['trx_count'] ?> transaksi bulan ini</div>
        </div>
    <?php else: ?>
        <div class="kpi-card">
            <div class="kpi-head">
                <div class="kpi-label">Lokasi Toko</div>
                <span class="kpi-icon" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                </span>
            </div>
            <div class="kpi-value" style="font-size:16px;padding-top:4px;">Sinar Motor</div>
            <div class="kpi-sub">Cek lokasi rak sebelum ambil barang</div>
        </div>
    <?php endif; ?>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Peringatan Stok Menipis</h2>
            <?php if (has_permission('purchase.create')): ?>
                <a href="purchases.php" class="btn btn-secondary btn-sm">+ Catat Barang Masuk</a>
            <?php elseif (has_permission('sparepart.view')): ?>
                <a href="spareparts.php?stock_filter=low" class="btn btn-secondary btn-sm">Lihat Semua</a>
            <?php endif; ?>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Kode / Barang</th>
                        <th>Rak</th>
                        <th class="num-right">Stok</th>
                        <th class="num-right">Min.</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($lowStocks)): ?>
                        <tr>
                            <td colspan="4" class="empty-state text-muted">Semua stok sparepart dalam kondisi aman.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($lowStocks as $row): ?>
                            <tr>
                                <td>
                                    <div class="fw-600" style="color:var(--text-main);"><?= e($row['name']) ?></div>
                                    <div class="text-muted" style="font-size:12px;">
                                        <span class="mono"><?= e($row['part_code']) ?></span> &bull; <?= e($row['category_name']) ?>
                                    </div>
                                </td>
                                <td><span class="mono-pill"><?= e($row['rack_location']) ?></span></td>
                                <td class="num-right">
                                    <span class="badge <?= (int)$row['stock'] === 0 ? 'badge-danger' : 'badge-warning' ?>">
                                        <?= (int)$row['stock'] ?> <?= e($row['unit']) ?>
                                    </span>
                                </td>
                                <td class="num-right text-muted"><?= (int)$row['min_stock'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if (has_permission('sale.view')): ?>
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Penjualan Terbaru</h2>
                <a href="sales_history.php" class="btn btn-secondary btn-sm">Lihat Semua Riwayat</a>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>No. Nota / Pelanggan</th>
                            <th>Metode</th>
                            <th class="num-right">Total</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentSales)): ?>
                            <tr>
                                <td colspan="4" class="empty-state text-muted">Belum ada transaksi penjualan.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recentSales as $sale): ?>
                                <tr>
                                    <td>
                                        <div class="fw-600 mono" style="font-size:12.5px;color:var(--text-main);"><?= e($sale['receipt_no']) ?></div>
                                        <div class="text-muted" style="font-size:12px;">
                                            <?= e($sale['customer_name']) ?>
                                            <?= $sale['vehicle_plate'] ? ' &bull; ' . e($sale['vehicle_plate']) : '' ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge badge-neutral"><?= e($sale['payment_method']) ?></span>
                                        <?php if ($sale['status'] === 'Dibatalkan'): ?>
                                            <span class="badge badge-danger">Batal</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="num-right fw-600"><?= e(rupiah($sale['total_amount'])) ?></td>
                                    <td class="num-right">
                                        <a href="receipt.php?id=<?= (int)$sale['id'] ?>" class="btn btn-secondary btn-sm">Nota</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php elseif (has_permission('purchase.view')): ?>
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Barang Masuk Terbaru</h2>
                <a href="purchases.php" class="btn btn-secondary btn-sm">Lihat Semua Faktur</a>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>No. Faktur / Supplier</th>
                            <th>Tanggal</th>
                            <th>Status</th>
                            <th class="num-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentPurchases)): ?>
                            <tr>
                                <td colspan="4" class="empty-state text-muted">Belum ada catatan barang masuk.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recentPurchases as $pur): ?>
                                <?php $bClass = $pur['status'] === 'Selesai' ? 'badge-success' : ($pur['status'] === 'Draft' ? 'badge-warning' : 'badge-danger'); ?>
                                <tr>
                                    <td>
                                        <div class="fw-600 mono" style="font-size:12.5px;color:var(--text-main);"><?= e($pur['invoice_no']) ?></div>
                                        <div class="text-muted" style="font-size:12px;"><?= e($pur['supplier_name']) ?></div>
                                    </td>
                                    <td><?= e(indo_date($pur['purchase_date'])) ?></td>
                                    <td><span class="badge <?= $bClass ?>"><?= e($pur['status']) ?></span></td>
                                    <td class="num-right fw-600"><?= e(rupiah($pur['total_amount'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php else: ?>
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Referensi Cepat Lokasi Rak &amp; Harga</h2>
                <a href="spareparts.php" class="btn btn-secondary btn-sm">Buka Katalog</a>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Sparepart &amp; Motor</th>
                            <th>Rak</th>
                            <th class="num-right">Harga Jual</th>
                            <th class="num-right">Stok</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($quickParts as $qp): ?>
                            <tr>
                                <td>
                                    <div class="fw-600" style="color:var(--text-main);"><?= e($qp['name']) ?></div>
                                    <div class="text-muted" style="font-size:12px;"><?= e($qp['motor_compatibility']) ?></div>
                                </td>
                                <td><span class="mono-pill"><?= e($qp['rack_location']) ?></span></td>
                                <td class="num-right fw-600"><?= e(rupiah($qp['sell_price'])) ?></td>
                                <td class="num-right"><?= (int)$qp['stock'] ?> <?= e($qp['unit']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<div class="card" style="margin-top:18px;">
    <div class="card-header">
        <h2 class="card-title">Distribusi Stok per Kategori Suku Cadang</h2>
        <?php if (has_permission('sparepart.view')): ?>
            <a href="spareparts.php" class="btn btn-secondary btn-sm">Jelajahi Katalog</a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <div class="dist-list" style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px 28px;">
            <?php foreach ($catDistribution as $cd): ?>
                <?php $pct = round(((int)$cd['unit_sum'] / $maxCatUnits) * 100); ?>
                <div>
                    <div class="dist-item-head">
                        <span class="fw-600" style="color:var(--text-main);"><?= e($cd['name']) ?></span>
                        <span class="text-muted mono" style="font-size:12px;">
                            <?= (int)$cd['unit_sum'] ?> unit &bull; <?= (int)$cd['sku_count'] ?> SKU
                        </span>
                    </div>
                    <div class="dist-track">
                        <div class="dist-fill" style="width:<?= $pct ?>%;"></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
