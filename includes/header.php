<?php
declare(strict_types=1);

$user = current_user();
$pageTitle = $title ?? APP_NAME;
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> &mdash; <?= e(APP_NAME) ?></title>
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('simspar_theme');
                var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
                var theme = saved || (prefersDark ? 'dark' : 'light');
                document.documentElement.setAttribute('data-theme', theme);
            } catch (e) {}
        })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/app.css?v=<?= e(APP_VERSION) ?>">
</head>
<body>
<div class="ambient-bg" aria-hidden="true">
    <span class="orb orb-1"></span>
    <span class="orb orb-2"></span>
    <span class="orb orb-3"></span>
</div>
<div class="app-layout">
    <aside class="sidebar" id="appSidebar">
        <div class="sidebar-brand">
            <span class="brand-mark" aria-hidden="true">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>
                </svg>
            </span>
            <div>
                <div class="brand-title"><?= e(APP_NAME) ?></div>
                <div class="brand-sub">Sistem Inventori &amp; Kasir</div>
            </div>
        </div>

        <nav class="sidebar-nav">
            <?php if (has_any_permission('dashboard.view', 'sale.view', 'sale.create')): ?>
                <div class="nav-section-label">Operasional</div>
                <?php if (has_permission('dashboard.view')): ?>
                    <a href="dashboard.php" class="nav-link <?= nav_class('dashboard.php') ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="9"/><rect x="14" y="3" width="7" height="5"/><rect x="14" y="12" width="7" height="9"/><rect x="3" y="16" width="7" height="5"/></svg>
                        <span>Dashboard</span>
                    </a>
                <?php endif; ?>
                <?php if (has_permission('sale.create')): ?>
                    <a href="sales.php" class="nav-link <?= nav_class('sales.php') ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                        <span>Kasir (POS)</span>
                    </a>
                <?php endif; ?>
                <?php if (has_permission('sale.view')): ?>
                    <a href="sales_history.php" class="nav-link <?= nav_class('sales_history.php', 'receipt.php') ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                        <span>Riwayat Penjualan</span>
                    </a>
                <?php endif; ?>
            <?php endif; ?>

            <?php if (has_any_permission('sparepart.view', 'category.view', 'supplier.view', 'purchase.view')): ?>
                <div class="nav-section-label">Gudang &amp; Stok</div>
                <?php if (has_permission('sparepart.view')): ?>
                    <a href="spareparts.php" class="nav-link <?= nav_class('spareparts.php') ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
                        <span>Data Sparepart</span>
                    </a>
                <?php endif; ?>
                <?php if (has_permission('category.view')): ?>
                    <a href="categories.php" class="nav-link <?= nav_class('categories.php') ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
                        <span>Kategori Part</span>
                    </a>
                <?php endif; ?>
                <?php if (has_permission('supplier.view')): ?>
                    <a href="suppliers.php" class="nav-link <?= nav_class('suppliers.php') ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
                        <span>Data Supplier</span>
                    </a>
                <?php endif; ?>
                <?php if (has_permission('purchase.view')): ?>
                    <a href="purchases.php" class="nav-link <?= nav_class('purchases.php') ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                        <span>Barang Masuk</span>
                    </a>
                <?php endif; ?>
            <?php endif; ?>

            <?php if (has_any_permission('report.view', 'user.manage', 'rbac.manage', 'audit.view')): ?>
                <div class="nav-section-label">Laporan &amp; Kontrol Akses</div>
                <?php if (has_permission('report.view')): ?>
                    <a href="reports.php" class="nav-link <?= nav_class('reports.php') ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                        <span>Laporan &amp; Rekap</span>
                    </a>
                <?php endif; ?>
                <?php if (has_permission('user.manage')): ?>
                    <a href="users.php" class="nav-link <?= nav_class('users.php') ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        <span>Pengguna</span>
                    </a>
                <?php endif; ?>
                <?php if (has_permission('rbac.manage')): ?>
                    <a href="rbac.php" class="nav-link <?= nav_class('rbac.php') ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                        <span>Role &amp; RBAC</span>
                    </a>
                <?php endif; ?>
                <?php if (has_permission('audit.view')): ?>
                    <a href="activity_logs.php" class="nav-link <?= nav_class('activity_logs.php') ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                        <span>Log Aktivitas</span>
                    </a>
                <?php endif; ?>
            <?php endif; ?>
        </nav>

        <?php if ($user): ?>
            <?php
            $parts = preg_split('/\s+/', trim((string)$user['full_name']));
            $initials = strtoupper(substr($parts[0] ?? 'U', 0, 1) . substr($parts[1] ?? '', 0, 1));
            ?>
            <div class="sidebar-footer">
                <div class="user-box">
                    <div class="user-ident">
                        <span class="avatar-pill"><?= e($initials) ?></span>
                        <div style="min-width:0;">
                            <div class="user-name"><?= e($user['full_name']) ?></div>
                            <div class="user-role"><?= e($user['role_name']) ?></div>
                        </div>
                    </div>
                    <a href="logout.php" class="btn-logout" title="Keluar Sistem">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </aside>

    <div class="main-wrapper">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="menu-toggle" id="sidebarToggle" aria-label="Buka Menu">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                </button>
                <h1 class="page-title"><?= e($pageTitle) ?></h1>
            </div>
            <div class="topbar-right">
                <span class="topbar-meta"><?= e(indo_date(date('Y-m-d'))) ?></span>
                <button type="button" class="theme-toggle" id="themeToggle" title="Ganti Tema Light / Dark">
                    <span class="theme-icon" aria-hidden="true"></span>
                    <span class="theme-label">Light</span>
                </button>
                <?php if (has_permission('sale.create') && current_script() !== 'sales.php'): ?>
                    <a href="sales.php" class="btn btn-accent btn-sm">+ Buka Kasir</a>
                <?php endif; ?>
            </div>
        </header>

        <main class="content">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>">
                    <span><?= e($flash['message']) ?></span>
                </div>
            <?php endif; ?>
