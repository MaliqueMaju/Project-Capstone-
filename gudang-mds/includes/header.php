<?php
/** @var PDO $pdo */
/** @var array $user */

// Pastikan $user dan $pdo sudah tersedia sebelum memuat header.php
$settings    = get_app_settings($pdo);
$pageTitle   = $pageTitle ?? 'Dashboard';
$activeMenu  = $activeMenu ?? 'dashboard';
$breadcrumbs = $breadcrumbs ?? [['label' => $pageTitle]];
$flash       = get_flash();

// Ambil data notifikasi stok minimum / habis secara real-time
$lowStockItems = [];
try {
    $stmtNotif = $pdo->query("
        SELECT id, kode_barang, nama_barang, satuan, stok_tersedia, stok_minimum
        FROM jenis_barang
        WHERE stok_tersedia <= stok_minimum
        ORDER BY stok_tersedia ASC, nama_barang ASC
    ");
    $lowStockItems = $stmtNotif->fetchAll();
} catch (PDOException $e) {
    $lowStockItems = [];
}

$lowStockCount = count($lowStockItems);
$stockPageLink = match ($user['role']) {
    'admin'        => url('admin/laporan.php?jenis=stok&status=menipis'),
    'admin_gudang' => url('gudang/laporan.php?jenis=stok&status=menipis'),
    'pimpinan'     => url('pimpinan/laporan_stok.php?status=menipis'),
    default        => '#',
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle); ?> - <?= e($settings['app_name']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')); ?>" rel="stylesheet">
</head>
<body>
<div class="app-wrapper">
    <?php require __DIR__ . '/sidebar.php'; ?>

    <div class="app-main">
        <!-- TOP NAVBAR -->
        <header class="app-topbar">
            <div class="d-flex align-items-center gap-3">
                <button type="button" class="btn btn-outline-secondary btn-sm d-lg-none" id="sidebarToggleBtn" aria-label="Buka Menu">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div>
                    <h6 class="mb-0 fw-bold text-dark"><?= e($pageTitle); ?></h6>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb mb-0" style="font-size: 12px;">
                            <li class="breadcrumb-item">
                                <a href="<?= e(url(dashboard_path_by_role($user['role']))); ?>" class="text-decoration-none">Beranda</a>
                            </li>
                            <?php foreach ($breadcrumbs as $index => $crumb): ?>
                                <?php $isLast = ($index === count($breadcrumbs) - 1); ?>
                                <?php if ($isLast || empty($crumb['url'])): ?>
                                    <li class="breadcrumb-item active" aria-current="page"><?= e($crumb['label']); ?></li>
                                <?php else: ?>
                                    <li class="breadcrumb-item">
                                        <a href="<?= e($crumb['url']); ?>" class="text-decoration-none"><?= e($crumb['label']); ?></a>
                                    </li>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </ol>
                    </nav>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2">
                <!-- Dropdown Notifikasi Stok Minimum -->
                <div class="dropdown">
                    <button class="btn btn-light border position-relative btn-sm px-2 py-1" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Notifikasi Stok Minimum">
                        <i class="bi bi-bell fs-6 text-dark"></i>
                        <?php if ($lowStockCount > 0): ?>
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size: 10px;">
                                <?= $lowStockCount; ?>
                            </span>
                        <?php endif; ?>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end shadow notif-dropdown p-0">
                        <div class="px-3 py-2 border-bottom bg-light d-flex justify-content-between align-items-center">
                            <span class="fw-semibold small">Notifikasi Stok Minimum</span>
                            <span class="badge bg-danger"><?= $lowStockCount; ?> Peringatan</span>
                        </div>
                        <?php if ($lowStockCount === 0): ?>
                            <div class="p-3 text-center text-muted small">
                                <i class="bi bi-check-circle text-success fs-4 d-block mb-1"></i>
                                Seluruh stok pelumas dalam kondisi aman.
                            </div>
                        <?php else: ?>
                            <div class="list-group list-group-flush">
                                <?php foreach ($lowStockItems as $item): ?>
                                    <?php $status = get_stock_status((int) $item['stok_tersedia'], (int) $item['stok_minimum']); ?>
                                    <div class="list-group-item px-3 py-2">
                                        <div class="d-flex justify-content-between align-items-start gap-2">
                                            <div>
                                                <div class="fw-semibold small text-dark"><?= e($item['nama_barang']); ?></div>
                                                <div class="text-muted" style="font-size: 12px;">
                                                    Kode: <?= e($item['kode_barang']); ?> &bull;
                                                    Sisa: <strong><?= format_number((int) $item['stok_tersedia']); ?> <?= e($item['satuan']); ?></strong>
                                                    (Min: <?= format_number((int) $item['stok_minimum']); ?>)
                                                </div>
                                            </div>
                                            <span class="badge bg-<?= e($status['badge']); ?>"><?= e($status['label']); ?></span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="p-2 border-top text-center bg-light">
                                <a href="<?= e($stockPageLink); ?>" class="small text-decoration-none fw-semibold">
                                    Lihat Laporan Stok Lengkap
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Dropdown Profil Pengguna -->
                <div class="dropdown">
                    <button class="btn btn-light border btn-sm d-flex align-items-center gap-2 py-1 px-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="rounded-circle bg-primary text-white d-inline-flex align-items-center justify-content-center" style="width: 28px; height: 28px; font-size: 12px; font-weight: 700;">
                            <?= e(strtoupper(substr($user['nama_lengkap'], 0, 1))); ?>
                        </span>
                        <span class="d-none d-md-inline text-start lh-1">
                            <span class="d-block fw-semibold text-dark" style="font-size: 13px;"><?= e($user['nama_lengkap']); ?></span>
                            <span class="d-block text-muted" style="font-size: 11px;"><?= e(role_label($user['role'])); ?></span>
                        </span>
                        <i class="bi bi-chevron-down small text-muted"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                        <li class="px-3 py-2 border-bottom">
                            <div class="fw-semibold small"><?= e($user['nama_lengkap']); ?></div>
                            <div class="text-muted" style="font-size: 12px;">@<?= e($user['username']); ?> &bull; <?= e(role_label($user['role'])); ?></div>
                        </li>
                        <li>
                            <a class="dropdown-item small py-2" href="<?= e(url('auth/change_password.php')); ?>">
                                <i class="bi bi-key me-2 text-primary"></i> Ganti Password
                            </a>
                        </li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li>
                            <a class="dropdown-item small py-2 text-danger" href="<?= e(url('auth/logout.php')); ?>" data-confirm="Apakah Anda yakin ingin keluar dari sistem?">
                                <i class="bi bi-box-arrow-right me-2"></i> Logout
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        <!-- MAIN CONTENT -->
        <main class="app-content">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']); ?> alert-dismissible fade show shadow-sm" role="alert">
                    <?= e($flash['message']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                </div>
            <?php endif; ?>