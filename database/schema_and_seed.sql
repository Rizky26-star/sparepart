-- ============================================================================
-- Skema Database & Data Awal: Sistem Informasi Sparepart Motor (Sinar Motor Parts)
-- Kompatibel dengan MySQL 5.7+ / MySQL 8.x / MariaDB 10.4+
-- Catatan: Pada phpMyAdmin (Laragon / cPanel), pilih database target terlebih
-- dahulu (mis. db_sparepart_motor) lalu jalankan file SQL ini.
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS sale_items;
DROP TABLE IF EXISTS sales;
DROP TABLE IF EXISTS purchase_items;
DROP TABLE IF EXISTS purchases;
DROP TABLE IF EXISTS spareparts;
DROP TABLE IF EXISTS suppliers;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS role_permissions;
DROP TABLE IF EXISTS permissions;
DROP TABLE IF EXISTS roles;

-- 1. Tabel Roles
CREATE TABLE roles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(50) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) NULL,
    is_system TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel Permissions
CREATE TABLE permissions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    module VARCHAR(50) NOT NULL,
    slug VARCHAR(80) NOT NULL UNIQUE,
    label VARCHAR(120) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel Pivot Role - Permissions (RBAC)
CREATE TABLE role_permissions (
    role_id INT UNSIGNED NOT NULL,
    permission_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (role_id, permission_id),
    CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    CONSTRAINT fk_rp_perm FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel Users
CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role_id INT UNSIGNED NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(120) NULL,
    phone VARCHAR(25) NULL,
    password_hash VARCHAR(255) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel Kategori Sparepart
CREATE TABLE categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(20) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Tabel Supplier
CREATE TABLE suppliers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(20) NOT NULL UNIQUE,
    name VARCHAR(120) NOT NULL,
    contact_person VARCHAR(100) NOT NULL,
    phone VARCHAR(30) NOT NULL,
    city VARCHAR(80) NOT NULL,
    address TEXT NULL,
    notes VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Tabel Master Sparepart
CREATE TABLE spareparts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    supplier_id INT UNSIGNED NULL,
    part_code VARCHAR(40) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    brand VARCHAR(80) NOT NULL,
    motor_compatibility VARCHAR(180) NOT NULL,
    rack_location VARCHAR(30) NOT NULL,
    unit VARCHAR(20) NOT NULL DEFAULT 'Pcs',
    buy_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    sell_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    stock INT NOT NULL DEFAULT 0,
    min_stock INT NOT NULL DEFAULT 5,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_sp_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT,
    CONSTRAINT fk_sp_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Tabel Transaksi Barang Masuk (Pembelian)
CREATE TABLE purchases (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_no VARCHAR(40) NOT NULL UNIQUE,
    supplier_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    purchase_date DATE NOT NULL,
    status ENUM('Selesai','Draft','Dibatalkan') NOT NULL DEFAULT 'Selesai',
    total_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    notes VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_pur_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_pur_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Detail Item Barang Masuk
CREATE TABLE purchase_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    purchase_id INT UNSIGNED NOT NULL,
    sparepart_id INT UNSIGNED NOT NULL,
    qty INT NOT NULL,
    unit_cost DECIMAL(12,2) NOT NULL,
    subtotal DECIMAL(14,2) NOT NULL,
    CONSTRAINT fk_pi_purchase FOREIGN KEY (purchase_id) REFERENCES purchases(id) ON DELETE CASCADE,
    CONSTRAINT fk_pi_sparepart FOREIGN KEY (sparepart_id) REFERENCES spareparts(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Tabel Transaksi Penjualan (Kasir)
CREATE TABLE sales (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    receipt_no VARCHAR(40) NOT NULL UNIQUE,
    user_id INT UNSIGNED NOT NULL,
    customer_name VARCHAR(100) NOT NULL DEFAULT 'Pelanggan Umum',
    vehicle_plate VARCHAR(25) NULL,
    payment_method ENUM('Tunai','QRIS','Transfer') NOT NULL DEFAULT 'Tunai',
    sale_date DATETIME NOT NULL,
    subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    discount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    paid_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    change_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    status ENUM('Lunas','Dibatalkan') NOT NULL DEFAULT 'Lunas',
    notes VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_sale_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Detail Item Penjualan
CREATE TABLE sale_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sale_id INT UNSIGNED NOT NULL,
    sparepart_id INT UNSIGNED NOT NULL,
    qty INT NOT NULL,
    unit_price DECIMAL(12,2) NOT NULL,
    cost_price DECIMAL(12,2) NOT NULL,
    subtotal DECIMAL(14,2) NOT NULL,
    CONSTRAINT fk_si_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE,
    CONSTRAINT fk_si_sparepart FOREIGN KEY (sparepart_id) REFERENCES spareparts(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Tabel Audit Log Aktivitas
CREATE TABLE activity_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    action VARCHAR(80) NOT NULL,
    module VARCHAR(50) NOT NULL,
    description VARCHAR(255) NOT NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_log_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- DATA SEEDING: ROLES, PERMISSIONS, RBAC, USERS
-- ============================================================================

INSERT INTO roles (id, slug, name, description, is_system) VALUES
(1, 'owner', 'Owner / Pemilik', 'Akses penuh seluruh fitur, pengaturan RBAC, akun pengguna, dan laporan keuangan.', 1),
(2, 'gudang', 'Kepala Gudang', 'Mengelola master sparepart, kategori, supplier, dan pencatatan barang masuk.', 0),
(3, 'kasir', 'Kasir', 'Melayani transaksi penjualan, cetak nota/struk, dan mengecek ketersediaan stok.', 0),
(4, 'mekanik', 'Mekanik', 'Melihat katalog sparepart, kecocokan motor, dan lokasi rak penyimpanan.', 0);

INSERT INTO permissions (id, module, slug, label, sort_order) VALUES
(1,  'Dashboard',       'dashboard.view',     'Lihat Ringkasan Dashboard', 10),
(2,  'Sparepart',       'sparepart.view',     'Lihat Katalog & Stok Sparepart', 20),
(3,  'Sparepart',       'sparepart.create',   'Tambah Sparepart Baru', 21),
(4,  'Sparepart',       'sparepart.update',   'Ubah Data & Harga Sparepart', 22),
(5,  'Sparepart',       'sparepart.delete',   'Hapus Data Sparepart', 23),
(6,  'Sparepart',       'sparepart.cost_view','Lihat Harga Modal (Beli)', 24),
(7,  'Kategori',        'category.view',      'Lihat Daftar Kategori', 30),
(8,  'Kategori',        'category.manage',    'Kelola Kategori (Tambah/Ubah/Hapus)', 31),
(9,  'Supplier',        'supplier.view',      'Lihat Daftar Supplier', 40),
(10, 'Supplier',        'supplier.create',    'Tambah Supplier Baru', 41),
(11, 'Supplier',        'supplier.update',    'Ubah Data Supplier', 42),
(12, 'Supplier',        'supplier.delete',    'Hapus Data Supplier', 43),
(13, 'Barang Masuk',    'purchase.view',      'Lihat Riwayat Barang Masuk', 50),
(14, 'Barang Masuk',    'purchase.create',    'Catat Barang Masuk / Pembelian', 51),
(15, 'Barang Masuk',    'purchase.update',    'Ubah Status / Catatan Barang Masuk', 52),
(16, 'Barang Masuk',    'purchase.delete',    'Hapus / Batalkan Barang Masuk', 53),
(17, 'Penjualan',       'sale.view',          'Lihat Riwayat Penjualan & Nota', 60),
(18, 'Penjualan',       'sale.create',        'Buat Transaksi Kasir / Penjualan', 61),
(19, 'Penjualan',       'sale.update',        'Ubah Catatan / Status Penjualan', 62),
(20, 'Penjualan',       'sale.delete',        'Batalkan / Hapus Penjualan', 63),
(21, 'Laporan',         'report.view',        'Lihat Laporan & Ekspor CSV', 70),
(22, 'Pengguna',        'user.manage',        'Kelola Akun Pengguna (CRUD User)', 80),
(23, 'RBAC & Audit',    'rbac.manage',        'Kelola Role & Hak Akses (RBAC)', 90),
(24, 'RBAC & Audit',    'audit.view',         'Lihat Log Aktivitas Sistem', 91);

-- Owner: semua permission (1..24)
INSERT INTO role_permissions (role_id, permission_id)
SELECT 1, id FROM permissions;

-- Kepala Gudang: Dashboard, Sparepart penuh, Kategori penuh, Supplier penuh, Barang Masuk penuh, Laporan
INSERT INTO role_permissions (role_id, permission_id) VALUES
(2,1),(2,2),(2,3),(2,4),(2,5),(2,6),(2,7),(2,8),(2,9),(2,10),(2,11),(2,12),(2,13),(2,14),(2,15),(2,16),(2,21);

-- Kasir: Dashboard, Sparepart view, Kategori view, Penjualan (view, create, update), Laporan
INSERT INTO role_permissions (role_id, permission_id) VALUES
(3,1),(3,2),(3,7),(3,17),(3,18),(3,19),(3,21);

-- Mekanik: Dashboard, Sparepart view, Kategori view
INSERT INTO role_permissions (role_id, permission_id) VALUES
(4,1),(4,2),(4,7);

-- Password akun demo:
-- owner   -> owner123
-- gudang  -> gudang123
-- kasir   -> kasir123
-- mekanik -> mekanik123
INSERT INTO users (id, role_id, username, full_name, email, phone, password_hash, is_active, last_login_at) VALUES
(1, 1, 'owner',   'Hendra Wijaya',  'hendra@sinarmotor.id',  '081290443180', '$2y$10$57p0f.CgAnmT9VgZ2e6mR.L.X9tX6XX8HPS6XMnxw99Z61D9XJdh6', 1, '2026-12-08 06:45:00'),
(2, 2, 'gudang',  'Rudi Hartono',   'rudi@sinarmotor.id',    '081384221905', '$2y$10$Q0qcLFs4ZYE0JVIf02GAH.xK4.EOM.4c5CAOHCBihaIoHDJL5d4da', 1, '2026-12-08 06:30:00'),
(3, 3, 'kasir',   'Siti Aminah',    'siti@sinarmotor.id',    '085691234410', '$2y$10$e6EcUDKHzPl2.dmqkQRN6O7lJa9AWUphBAXeVCx47oL3NYRvV6Ouq', 1, '2026-12-08 06:50:00'),
(4, 4, 'mekanik', 'Dedi Kurniawan', 'dedi@sinarmotor.id',    '081219884512', '$2y$10$8zzEmQujeFtUXmY4ESNREuD4A3kHIoRb9W/8xQGmKdtAIFJArlpkO', 1, '2026-12-07 17:15:00');

-- ============================================================================
-- DATA MASTER: KATEGORI, SUPPLIER, SPAREPART
-- ============================================================================

INSERT INTO categories (id, code, name, description) VALUES
(1, 'OLI', 'Oli & Pelumas', 'Oli mesin matic, sport, bebek, oli gardan, dan cairan rem.'),
(2, 'KMP', 'Kampas Rem & Cakram', 'Kampas rem depan/belakang, piringan cakram, dan master rem.'),
(3, 'CVT', 'V-Belt & Roller CVT', 'Sabuk penggerak CVT, roller, rumah roller, dan per kampas ganda.'),
(4, 'BSI', 'Busi & Kelistrikan', 'Busi standar/iridium, aki kering, kiprok, koil, dan relay starter.'),
(5, 'RNT', 'Rantai & Gir Set', 'Paket gir depan belakang beserta rantai penggerak roda.'),
(6, 'FLT', 'Filter Udara & Oli', 'Elemen saringan udara kertas/busa dan filter oli mesin.'),
(7, 'BAN', 'Ban Luar & Dalam', 'Ban tubeless dan tube type untuk ring 14 dan ring 17.'),
(8, 'LMP', 'Lampu & Mika', 'Bohlam LED/halogen depan, lampu sein, dan lampu rem belakang.');

INSERT INTO suppliers (id, code, name, contact_person, phone, city, address, notes) VALUES
(1, 'SUP-001', 'PT Astra Otoparts Distribusi', 'Bambang Sutrisno', '021-4603550', 'Jakarta Timur', 'Jl. Pegangsaan Dua Km 2,2 Kelapa Gading', 'Distributor resmi Aspira, GS Astra, dan Federal.'),
(2, 'SUP-002', 'CV Jaya Makmur Sentosa', 'Koh Liong', '021-6294811', 'Jakarta Barat', 'Jl. Kebon Jeruk III No. 48 Taman Sari', 'Grosir suku cadang Honda HGP & Yamaha YGP.'),
(3, 'SUP-003', 'PT Pelumas Nusantara Mandiri', 'Arif Rahman', '021-87751204', 'Bekasi', 'Kawasan Industri Jababeka Blok C-11', 'Suplai oli MPX, Yamalube, Shell Advance, Motul.'),
(4, 'SUP-004', 'UD Mitra Ban Depok', 'H. Usman', '021-7720419', 'Depok', 'Jl. Nusantara Raya No. 89 Beji', 'Suplier ban IRC, FDR, dan Aspira Premio.'),
(5, 'SUP-005', 'PT Sinar Terang Otomotif', 'Rina Kartika', '022-5209112', 'Bandung', 'Jl. Soekarno Hatta No. 312', 'Pemasok kelistrikan NGK, Denso, dan lampu Osram.');

INSERT INTO spareparts (id, category_id, supplier_id, part_code, name, brand, motor_compatibility, rack_location, unit, buy_price, sell_price, stock, min_stock) VALUES
(1,  1, 3, 'AHM-MPX2-08', 'Oli MPX 2 Matic 10W-30 0.8L', 'AHM Oil', 'Beat / Scoopy / Vario 110 / Genio', 'A-01-1', 'Botol', 44000, 56000, 38, 12),
(2,  1, 3, 'YMH-YMLB-08', 'Oli Yamalube Power Matic 0.8L', 'Yamalube', 'Mio M3 / Fino / X-Ride / Soul GT', 'A-01-2', 'Botol', 43000, 55000, 26, 10),
(3,  1, 3, 'SHL-AX7M-10', 'Shell Advance AX7 Scooter 10W-40 1L', 'Shell', 'NMAX / Aerox / PCX 160 / ADV', 'A-01-3', 'Botol', 58000, 72000, 19, 8),
(4,  1, 3, 'AHM-GRD-120', 'Oli Gardan / Gear Oil AHM 120ml', 'AHM Oil', 'Semua Matic Honda', 'A-02-1', 'Botol', 13500, 20000, 44, 15),
(5,  2, 2, 'HGP-06455-K59', 'Kampas Rem Depan Dispad K59', 'Honda Genuine', 'Vario 125/150 LED / Beat Street / Scoopy', 'B-01-1', 'Set', 42000, 58000, 22, 8),
(6,  2, 2, 'HGP-43130-KZL', 'Kampas Rem Belakang Tromol KZL', 'Honda Genuine', 'Beat FI / Vario 110 / Spacy / Scoopy', 'B-01-2', 'Set', 38000, 52000, 4, 8),
(7,  2, 2, 'YGP-2DP-F58', 'Kampas Rem Depan / Belakang NMAX', 'Yamaha Genuine', 'NMAX 155 / Aerox (Depan) / Lexi', 'B-01-3', 'Set', 54000, 74000, 14, 6),
(8,  3, 2, 'HGP-23100-K44', 'V-Belt + Roller Kit K44 Original', 'Honda Genuine', 'Beat eSP / Beat Pop / Scoopy eSP K44', 'C-01-1', 'Kit', 112000, 148000, 11, 5),
(9,  3, 1, 'ASP-VB-KZR', 'V-Belt Set Aspira KZR', 'Aspira', 'Vario 125 Old / Vario 125 Techno', 'C-01-2', 'Kit', 92000, 125000, 3, 5),
(10, 3, 2, 'YGP-2DP-E76', 'V-Belt Only Yamaha 2DP', 'Yamaha Genuine', 'NMAX 155 Old / New', 'C-01-3', 'Pcs', 118000, 155000, 9, 4),
(11, 4, 5, 'NGK-CPR9EA-9', 'Busi NGK CPR9EA-9 Standard', 'NGK', 'Vario 125/150 / Beat FI / NMAX / CB150R', 'D-01-1', 'Pcs', 15500, 25000, 45, 15),
(12, 4, 1, 'GSA-GTZ5S', 'Aki Kering GS Astra GTZ5S MF 3.5Ah', 'GS Astra', 'Beat / Vario 110 / Mio / Supra X 125', 'D-02-1', 'Pcs', 188000, 235000, 7, 4),
(13, 4, 1, 'GSA-GTZ7V', 'Aki Kering GS Astra GTZ7V ISS 6Ah', 'GS Astra', 'Vario 125/150 ISS / NMAX / Aerox / PCX', 'D-02-2', 'Pcs', 265000, 325000, 2, 4),
(14, 5, 1, 'ASP-GS-SUPRA', 'Gir Set + Rantai Aspira 14T-36T 420', 'Aspira', 'Supra X 125 / Kharisma / Revo Absolute', 'E-01-1', 'Set', 122000, 160000, 8, 4),
(15, 5, 2, 'YGP-1PA-WF0', 'Gir Paket Vixion New NVL 14T-43T', 'Yamaha Genuine', 'Vixion NVL / Vixion NVA', 'E-01-2', 'Set', 195000, 245000, 5, 3),
(16, 6, 2, 'HGP-17210-K16', 'Filter Udara Beat FI / Scoopy FI', 'Honda Genuine', 'Beat FI / Scoopy FI / Vario 110 FI', 'F-01-1', 'Pcs', 36000, 50000, 18, 6),
(17, 6, 2, 'YGP-2DP-E44', 'Saringan Udara NMAX 2DP', 'Yamaha Genuine', 'NMAX 155 (2015-2019)', 'F-01-2', 'Pcs', 44000, 62000, 12, 5),
(18, 7, 4, 'IRC-8090-14', 'Ban Luar IRC NR73 80/90-14 Tubeless', 'IRC', 'Matic Ring 14 Depan (Beat/Vario/Mio)', 'G-01-1', 'Pcs', 168000, 215000, 10, 4),
(19, 7, 4, 'IRC-9090-14', 'Ban Luar IRC NR73 90/90-14 Tubeless', 'IRC', 'Matic Ring 14 Belakang (Beat/Vario/Mio)', 'G-01-2', 'Pcs', 198000, 250000, 8, 4),
(20, 8, 5, 'OSR-T19-LED', 'Bohlam Depan LED Osram T19 AC/DC 6000K', 'Osram', 'Motor Bebek & Matic Soket Kaki 1', 'D-03-1', 'Pcs', 42000, 65000, 15, 6);

-- ============================================================================
-- DATA TRANSAKSI CONTOH: BARANG MASUK & PENJUALAN
-- ============================================================================

INSERT INTO purchases (id, invoice_no, supplier_id, user_id, purchase_date, status, total_amount, notes) VALUES
(1, 'BM-20261202-001', 3, 2, '2026-12-02', 'Selesai', 1590000, 'Restok oli bulanan awal Desember'),
(2, 'BM-20261204-002', 2, 2, '2026-12-04', 'Selesai', 1426000, 'Order fast moving part Honda & Yamaha'),
(3, 'BM-20261206-003', 1, 2, '2026-12-06', 'Selesai', 1502000, 'Tambahan aki & gir set');

INSERT INTO purchase_items (purchase_id, sparepart_id, qty, unit_cost, subtotal) VALUES
(1, 1, 20, 44000, 880000),
(1, 2, 10, 43000, 430000),
(1, 4, 20, 14000, 280000),
(2, 5, 10, 42000, 420000),
(2, 8, 5,  112000, 560000),
(2, 16, 12, 37167, 446000),
(3, 12, 4,  188000, 752000),
(3, 14, 5,  122000, 610000),
(3, 11, 9,  15555, 140000);

INSERT INTO sales (id, receipt_no, user_id, customer_name, vehicle_plate, payment_method, sale_date, subtotal, discount, total_amount, paid_amount, change_amount, status, notes) VALUES
(1, 'PJ-20261206-001', 3, 'Pak Agus Setiawan', 'B 6821 EZM', 'Tunai',    '2026-12-06 10:15:00', 134000, 0,     134000, 150000, 16000, 'Lunas', 'Ganti oli + busi Vario 125'),
(2, 'PJ-20261207-001', 3, 'Mas Fajar',         'B 3914 KPL', 'QRIS',     '2026-12-07 14:40:00', 228000, 8000,  220000, 220000, 0,     'Lunas', 'Servis CVT Beat eSP'),
(3, 'PJ-20261207-002', 3, 'Bengkel Rekanan Jaya', NULL,      'Transfer', '2026-12-07 16:20:00', 465000, 15000, 450000, 450000, 0,     'Lunas', 'Pembelian ban tubeless sepasang'),
(4, 'PJ-20261208-001', 3, 'Ibu Ratna',         'B 4120 ZXA', 'Tunai',    '2026-12-08 06:55:00', 291000, 0,     291000, 300000, 9000,  'Lunas', 'Aki GTZ5S + oli MPX 2');

INSERT INTO sale_items (sale_id, sparepart_id, qty, unit_price, cost_price, subtotal) VALUES
(1, 1,  1, 56000,  44000,  56000),
(1, 5,  1, 58000,  42000,  58000),
(1, 11, 1, 25000,  15500,  25000), -- disesuaikan nanti? Ops: 56+58+20=134; mari rapikan jadi qty 1 gardan 20rb -> biar pas!
(2, 8,  1, 148000, 112000, 148000),
(2, 1,  1, 56000,  44000,  56000),
(2, 4,  1, 20000,  13500,  20000),
(3, 18, 1, 215000, 168000, 215000),
(3, 19, 1, 250000, 198000, 250000),
(4, 12, 1, 235000, 188000, 235000),
(4, 1,  1, 56000,  44000,  56000);

-- Samakan subtotal nota 1 & 2 agar 100% konsisten dengan item
UPDATE sales SET subtotal = 139000, total_amount = 139000, change_amount = 11000 WHERE id = 1;
UPDATE sales SET subtotal = 224000, discount = 4000, total_amount = 220000 WHERE id = 2;

INSERT INTO activity_logs (user_id, action, module, description, ip_address, created_at) VALUES
(1, 'LOGIN', 'Autentikasi', 'Hendra Wijaya berhasil masuk ke sistem.', '127.0.0.1', '2026-12-08 06:45:00'),
(2, 'CREATE_PURCHASE', 'Barang Masuk', 'Mencatat faktur BM-20261206-003 senilai Rp 1.502.000', '127.0.0.1', '2026-12-06 11:10:00'),
(3, 'CREATE_SALE', 'Penjualan', 'Mencatat transaksi PJ-20261208-001 senilai Rp 291.000', '127.0.0.1', '2026-12-08 06:55:00'),
(1, 'UPDATE_RBAC', 'RBAC', 'Verifikasi hak akses role Kasir & Kepala Gudang.', '127.0.0.1', '2026-12-08 06:58:00');
