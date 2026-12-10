<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

if (!has_permission('sale.create')) {
    if (has_permission('sale.view')) {
        redirect('sales_history.php');
    }
    require_permission('sale.create', 'Kasir (POS)');
}

$user = require_login();
$pdo = get_pdo();
$title = 'Kasir (POS)';
$canViewHistory = has_permission('sale.view');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $customerName = trim((string)($_POST['customer_name'] ?? 'Pelanggan Umum'));
        $vehiclePlate = strtoupper(trim((string)($_POST['vehicle_plate'] ?? '')));
        $paymentMethod = in_array($_POST['payment_method'] ?? '', ['Tunai', 'QRIS', 'Transfer'], true) ? $_POST['payment_method'] : 'Tunai';
        $discount = max(0, (float)($_POST['discount'] ?? 0));
        $paidAmount = max(0, (float)($_POST['paid_amount'] ?? 0));
        $notes = trim((string)($_POST['notes'] ?? ''));

        $partIds = $_POST['sparepart_id'] ?? [];
        $qtys = $_POST['qty'] ?? [];

        $requested = [];
        for ($i = 0; $i < count($partIds); $i++) {
            $spId = (int)($partIds[$i] ?? 0);
            $qty = (int)($qtys[$i] ?? 0);
            if ($spId > 0 && $qty > 0) {
                $requested[$spId] = ($requested[$spId] ?? 0) + $qty;
            }
        }

        if (empty($requested)) {
            set_flash('danger', 'Keranjang kasir masih kosong. Pilih minimal 1 sparepart.');
            redirect('sales.php');
        }

        try {
            $pdo->beginTransaction();

            $lineItems = [];
            $subtotal = 0.0;
            $checkStmt = $pdo->prepare('SELECT id, part_code, name, stock, buy_price, sell_price FROM spareparts WHERE id = ? FOR UPDATE');
            $deductStmt = $pdo->prepare('UPDATE spareparts SET stock = stock - ? WHERE id = ?');

            foreach ($requested as $spId => $qty) {
                $checkStmt->execute([$spId]);
                $sp = $checkStmt->fetch();
                if (!$sp) {
                    throw new RuntimeException('Sparepart tidak ditemukan.');
                }
                if ((int)$sp['stock'] < $qty) {
                    throw new RuntimeException("Stok {$sp['name']} tidak mencukupi (sisa {$sp['stock']}).");
                }
                $lineSub = $qty * (float)$sp['sell_price'];
                $subtotal += $lineSub;
                $lineItems[] = [
                    'sparepart_id' => $spId,
                    'qty'          => $qty,
                    'unit_price'   => (float)$sp['sell_price'],
                    'cost_price'   => (float)$sp['buy_price'],
                    'subtotal'     => $lineSub,
                ];
                $deductStmt->execute([$qty, $spId]);
            }

            $discount = min($discount, $subtotal);
            $totalAmount = max(0, $subtotal - $discount);
            if ($paymentMethod !== 'Tunai' && $paidAmount <= 0) {
                $paidAmount = $totalAmount;
            }
            if ($paidAmount < $totalAmount) {
                throw new RuntimeException('Nominal bayar (' . rupiah($paidAmount) . ') kurang dari total tagihan (' . rupiah($totalAmount) . ').');
            }
            $changeAmount = max(0, $paidAmount - $totalAmount);
            $receiptNo = generate_doc_number($pdo, 'sales', 'receipt_no', 'PJ');

            $saleStmt = $pdo->prepare(
                'INSERT INTO sales (receipt_no, user_id, customer_name, vehicle_plate, payment_method, sale_date, subtotal, discount, total_amount, paid_amount, change_amount, status, notes)
                 VALUES (?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?)'
            );
            $saleStmt->execute([
                $receiptNo,
                (int)$user['id'],
                $customerName ?: 'Pelanggan Umum',
                $vehiclePlate ?: null,
                $paymentMethod,
                $subtotal,
                $discount,
                $totalAmount,
                $paidAmount,
                $changeAmount,
                'Lunas',
                $notes,
            ]);
            $saleId = (int)$pdo->lastInsertId();

            $itemStmt = $pdo->prepare(
                'INSERT INTO sale_items (sale_id, sparepart_id, qty, unit_price, cost_price, subtotal) VALUES (?, ?, ?, ?, ?, ?)'
            );
            foreach ($lineItems as $li) {
                $itemStmt->execute([$saleId, $li['sparepart_id'], $li['qty'], $li['unit_price'], $li['cost_price'], $li['subtotal']]);
            }

            $pdo->commit();
            log_activity('CREATE_SALE', 'Penjualan', "Transaksi kasir $receiptNo senilai " . rupiah($totalAmount));
            set_flash('success', "Transaksi $receiptNo berhasil disimpan. Kembalian: " . rupiah($changeAmount));
            redirect('receipt.php?id=' . $saleId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            set_flash('danger', $e->getMessage());
            redirect('sales.php');
        }
    }
}

$availableParts = $pdo->query(
    'SELECT sp.id, sp.part_code, sp.name, sp.brand, sp.motor_compatibility, sp.rack_location, sp.unit, sp.sell_price, sp.stock, c.name AS category_name
     FROM spareparts sp
     INNER JOIN categories c ON c.id = sp.category_id
     WHERE sp.stock > 0
     ORDER BY sp.name ASC'
)->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;gap:12px;flex-wrap:wrap;">
    <div class="text-muted" style="font-size:13px;">
        Pilih suku cadang dari katalog sebelah kiri untuk ditambahkan ke nota pembayaran.
    </div>
    <?php if ($canViewHistory): ?>
        <a href="sales_history.php" class="btn btn-secondary btn-sm">Lihat Riwayat Penjualan &rarr;</a>
    <?php endif; ?>
</div>

<div class="grid-pos">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Pilih Suku Cadang (Stok Tersedia)</h2>
            <input type="text" id="posSearchInput" class="form-control" style="max-width:250px;"
                   placeholder="Cari kode / nama / motor...">
        </div>
        <div class="table-wrap" style="max-height:540px;overflow-y:auto;">
            <table class="table" id="posCatalogTable">
                <thead>
                    <tr>
                        <th>Part &amp; Kecocokan</th>
                        <th>Rak</th>
                        <th class="num-right">Stok</th>
                        <th class="num-right">Harga</th>
                        <th class="num-right"></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($availableParts as $sp): ?>
                        <tr data-search="<?= e(strtolower($sp['part_code'] . ' ' . $sp['name'] . ' ' . $sp['brand'] . ' ' . $sp['motor_compatibility'])) ?>">
                            <td>
                                <div class="fw-600" style="color:var(--text-main);"><?= e($sp['name']) ?></div>
                                <div class="text-muted" style="font-size:11.5px;">
                                    <span class="mono"><?= e($sp['part_code']) ?></span> &bull; <?= e($sp['motor_compatibility']) ?>
                                </div>
                            </td>
                            <td><span class="mono-pill"><?= e($sp['rack_location']) ?></span></td>
                            <td class="num-right"><?= (int)$sp['stock'] ?> <?= e($sp['unit']) ?></td>
                            <td class="num-right fw-600"><?= e(rupiah($sp['sell_price'])) ?></td>
                            <td class="num-right">
                                <button type="button" class="btn btn-secondary btn-sm"
                                        onclick='addToCart(<?= (int)$sp["id"] ?>, <?= json_encode($sp["part_code"]) ?>, <?= json_encode($sp["name"]) ?>, <?= (float)$sp["sell_price"] ?>, <?= (int)$sp["stock"] ?>)'>
                                    + Pilih
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Keranjang Kasir</h2>
            <button type="button" class="btn btn-secondary btn-sm" onclick="clearCart()">Kosongkan</button>
        </div>
        <form method="post" id="posForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="card-body">
                <div class="table-wrap" style="border:1px solid var(--border-color);border-radius:8px;margin-bottom:14px;">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Item</th>
                                <th style="width:74px;">Qty</th>
                                <th class="num-right">Subtotal</th>
                                <th style="width:36px;"></th>
                            </tr>
                        </thead>
                        <tbody id="cartBody">
                            <tr id="cartEmptyRow">
                                <td colspan="4" class="empty-state text-muted" style="padding:18px;">Belum ada item dipilih.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Nama Pelanggan</label>
                        <input type="text" name="customer_name" class="form-control" value="Pelanggan Umum">
                    </div>
                    <div class="form-group">
                        <label class="form-label">No. Polisi Motor</label>
                        <input type="text" name="vehicle_plate" class="form-control mono" placeholder="Opsional (mis. B 4128 KXY)">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Metode Pembayaran</label>
                        <select name="payment_method" id="posMethod" class="form-control" onchange="syncPosPayment()">
                            <option value="Tunai">Tunai</option>
                            <option value="QRIS">QRIS</option>
                            <option value="Transfer">Transfer Bank</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Diskon (Rp)</label>
                        <input type="number" name="discount" id="posDiscount" class="form-control" min="0" step="500" value="0" oninput="recalcCart()">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Uang Bayar (Rp)</label>
                        <input type="number" name="paid_amount" id="posPaid" class="form-control" min="0" step="500" value="0" oninput="recalcCart()">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Catatan</label>
                        <input type="text" name="notes" class="form-control" placeholder="Opsional">
                    </div>
                </div>

                <div style="margin-top:14px;padding:13px 15px;background:var(--bg-glass-subtle);border:1px solid var(--border-color);border-radius:10px;">
                    <div style="display:flex;justify-content:space-between;margin-bottom:4px;">
                        <span class="text-muted">Subtotal</span>
                        <span id="posSubtotalLabel" class="mono">Rp 0</span>
                    </div>
                    <div style="display:flex;justify-content:space-between;margin-bottom:6px;font-size:16px;font-weight:700;color:var(--text-main);">
                        <span>Total Tagihan</span>
                        <span id="posTotalLabel" class="mono">Rp 0</span>
                    </div>
                    <div style="display:flex;justify-content:space-between;font-size:13px;">
                        <span class="text-muted">Kembalian</span>
                        <span id="posChangeLabel" class="mono fw-600 text-success">Rp 0</span>
                    </div>
                </div>

                <button type="submit" class="btn btn-accent" style="width:100%;margin-top:14px;padding:11px;">
                    Simpan Transaksi &amp; Cetak Nota
                </button>
            </div>
        </form>
    </div>
</div>

<script>
const cart = new Map();

const searchInput = document.getElementById('posSearchInput');
if (searchInput) {
    searchInput.addEventListener('input', () => {
        const term = searchInput.value.trim().toLowerCase();
        document.querySelectorAll('#posCatalogTable tbody tr').forEach((tr) => {
            const hay = tr.getAttribute('data-search') || '';
            tr.style.display = hay.includes(term) ? '' : 'none';
        });
    });
}

function addToCart(id, code, name, price, maxStock) {
    if (cart.has(id)) {
        const item = cart.get(id);
        if (item.qty < maxStock) {
            item.qty += 1;
        } else {
            alert('Stok maksimal untuk ' + name + ' adalah ' + maxStock);
        }
    } else {
        cart.set(id, { id, code, name, price, maxStock, qty: 1 });
    }
    renderCart();
}

function updateCartQty(id, val) {
    const item = cart.get(id);
    if (!item) return;
    let qty = parseInt(val, 10) || 1;
    if (qty < 1) qty = 1;
    if (qty > item.maxStock) qty = item.maxStock;
    item.qty = qty;
    renderCart();
}

function removeFromCart(id) {
    cart.delete(id);
    renderCart();
}

function clearCart() {
    cart.clear();
    renderCart();
}

function renderCart() {
    const body = document.getElementById('cartBody');
    if (!body) return;
    body.innerHTML = '';
    if (cart.size === 0) {
        body.innerHTML = '<tr><td colspan="4" class="empty-state text-muted" style="padding:18px;">Belum ada item dipilih.</td></tr>';
        recalcCart();
        return;
    }
    cart.forEach((item) => {
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>
                <div class="fw-600" style="font-size:12.5px;">${item.name}</div>
                <div class="text-muted mono" style="font-size:11px;">${item.code} &bull; ${formatRupiah(item.price)}</div>
                <input type="hidden" name="sparepart_id[]" value="${item.id}">
            </td>
            <td>
                <input type="number" name="qty[]" class="form-control" style="padding:4px 6px;" min="1" max="${item.maxStock}"
                       value="${item.qty}" onchange="updateCartQty(${item.id}, this.value)">
            </td>
            <td class="num-right fw-600">${formatRupiah(item.qty * item.price)}</td>
            <td><button type="button" class="btn btn-danger btn-sm" onclick="removeFromCart(${item.id})">&times;</button></td>
        `;
        body.appendChild(tr);
    });
    recalcCart();
}

function recalcCart() {
    let subtotal = 0;
    cart.forEach((item) => { subtotal += item.qty * item.price; });
    const disc = Math.min(subtotal, Math.max(0, Number(document.getElementById('posDiscount')?.value || 0)));
    const total = Math.max(0, subtotal - disc);
    const method = document.getElementById('posMethod')?.value || 'Tunai';
    const paidEl = document.getElementById('posPaid');
    if (method !== 'Tunai' && paidEl) {
        paidEl.value = Math.round(total);
    }
    const paid = Number(paidEl?.value || 0);
    const change = Math.max(0, paid - total);

    const subLbl = document.getElementById('posSubtotalLabel');
    const totLbl = document.getElementById('posTotalLabel');
    const chgLbl = document.getElementById('posChangeLabel');
    if (subLbl) subLbl.textContent = formatRupiah(subtotal);
    if (totLbl) totLbl.textContent = formatRupiah(total);
    if (chgLbl) {
        chgLbl.textContent = paid < total && cart.size > 0 ? 'Kurang ' + formatRupiah(total - paid) : formatRupiah(change);
        chgLbl.className = 'mono fw-600 ' + (paid < total && cart.size > 0 ? 'text-danger' : 'text-success');
    }
}

function syncPosPayment() {
    recalcCart();
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
