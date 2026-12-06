<?php
/** @var array $user */
/** @var array $settings */
/** @var string $activeMenu */

$role       = $user['role'] ?? '';
$activeMenu = $activeMenu ?? 'dashboard';
$homeUrl    = url(dashboard_path_by_role($role));
?>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<aside class="app-sidebar" id="appSidebar">
    <div class="d-flex align-items-center justify-content-between pe-2">
        <a href="<?= e($homeUrl); ?>" class="sidebar-brand flex-grow-1">
            <div class="sidebar-brand-icon">
                <i class="bi bi-droplet-half"></i>
            </div>
            <div class="sidebar-brand-text">
                <span class="sidebar-brand-title">WMS Pelumas</span>
                <span class="sidebar-brand-sub"><?= e($settings['company_name']); ?></span>
            </div>
        </a>
        <button type="button" class="btn btn-sm text-white d-lg-none" id="sidebarCloseBtn" aria-label="Tutup Menu">
            <i class="bi bi-x-lg"></i>
        </button>
    </div>

    <nav class="sidebar-nav">
        <div class="sidebar-section-label">Menu Utama</div>
        <a href="<?= e($homeUrl); ?>" class="sidebar-link <?= $activeMenu === 'dashboard' ? 'active' : ''; ?>">
            <i class="bi bi-speedometer2"></i>
            <span>Dashboard</span>
        </a>

        <?php if ($role === 'admin'): ?>
            <div class="sidebar-section-label">Master Data</div>
            <a href="<?= e(url('admin/users.php')); ?>" class="sidebar-link <?= $activeMenu === 'users' ? 'active' : ''; ?>">
                <i class="bi bi-people"></i>
                <span>Kelola Pengguna</span>
            </a>
            <a href="<?= e(url('admin/jenis_barang.php')); ?>" class="sidebar-link <?= $activeMenu === 'jenis_barang' ? 'active' : ''; ?>">
                <i class="bi bi-box-seam"></i>
                <span>Data Jenis Oli & Grease</span>
            </a>

            <div class="sidebar-section-label">Transaksi Gudang</div>
            <a href="<?= e(url('admin/barang_masuk.php')); ?>" class="sidebar-link <?= $activeMenu === 'barang_masuk' ? 'active' : ''; ?>">
                <i class="bi bi-box-arrow-in-down"></i>
                <span>Barang Masuk</span>
            </a>
            <a href="<?= e(url('admin/barang_keluar.php')); ?>" class="sidebar-link <?= $activeMenu === 'barang_keluar' ? 'active' : ''; ?>">
                <i class="bi bi-box-arrow-up"></i>
                <span>Barang Keluar</span>
            </a>

            <div class="sidebar-section-label">Laporan & Audit</div>
            <a href="<?= e(url('admin/laporan.php?jenis=masuk')); ?>" class="sidebar-link <?= $activeMenu === 'laporan_masuk' ? 'active' : ''; ?>">
                <i class="bi bi-file-earmark-arrow-down"></i>
                <span>Laporan Barang Masuk</span>
            </a>
            <a href="<?= e(url('admin/laporan.php?jenis=stok')); ?>" class="sidebar-link <?= $activeMenu === 'laporan_stok' ? 'active' : ''; ?>">
                <i class="bi bi-clipboard-data"></i>
                <span>Laporan Stok Barang</span>
            </a>
            <a href="<?= e(url('admin/activity_logs.php')); ?>" class="sidebar-link <?= $activeMenu === 'activity_logs' ? 'active' : ''; ?>">
                <i class="bi bi-clock-history"></i>
                <span>Riwayat Aktivitas</span>
            </a>

            <div class="sidebar-section-label">Sistem</div>
            <a href="<?= e(url('admin/settings.php')); ?>" class="sidebar-link <?= $activeMenu === 'settings' ? 'active' : ''; ?>">
                <i class="bi bi-gear"></i>
                <span>Pengaturan Aplikasi</span>
            </a>

        <?php elseif ($role === 'admin_gudang'): ?>
            <div class="sidebar-section-label">Persediaan Gudang</div>
            <a href="<?= e(url('gudang/jenis_barang.php')); ?>" class="sidebar-link <?= $activeMenu === 'jenis_barang' ? 'active' : ''; ?>">
                <i class="bi bi-box-seam"></i>
                <span>Data Jenis Oli & Grease</span>
            </a>
            <a href="<?= e(url('gudang/barang_masuk.php')); ?>" class="sidebar-link <?= $activeMenu === 'barang_masuk' ? 'active' : ''; ?>">
                <i class="bi bi-box-arrow-in-down"></i>
                <span>Barang Masuk</span>
            </a>
            <a href="<?= e(url('gudang/barang_keluar.php')); ?>" class="sidebar-link <?= $activeMenu === 'barang_keluar' ? 'active' : ''; ?>">
                <i class="bi bi-box-arrow-up"></i>
                <span>Barang Keluar</span>
            </a>

            <div class="sidebar-section-label">Laporan & Riwayat</div>
            <a href="<?= e(url('gudang/laporan.php?jenis=masuk')); ?>" class="sidebar-link <?= $activeMenu === 'laporan_masuk' ? 'active' : ''; ?>">
                <i class="bi bi-file-earmark-arrow-down"></i>
                <span>Laporan Barang Masuk</span>
            </a>
            <a href="<?= e(url('gudang/laporan.php?jenis=stok')); ?>" class="sidebar-link <?= $activeMenu === 'laporan_stok' ? 'active' : ''; ?>">
                <i class="bi bi-clipboard-data"></i>
                <span>Laporan Stok Barang</span>
            </a>
            <a href="<?= e(url('gudang/activity_logs.php')); ?>" class="sidebar-link <?= $activeMenu === 'activity_logs' ? 'active' : ''; ?>">
                <i class="bi bi-clock-history"></i>
                <span>Aktivitas Saya</span>
            </a>

        <?php elseif ($role === 'pimpinan'): ?>
            <div class="sidebar-section-label">Monitoring & Laporan</div>
            <a href="<?= e(url('pimpinan/laporan_masuk.php')); ?>" class="sidebar-link <?= $activeMenu === 'laporan_masuk' ? 'active' : ''; ?>">
                <i class="bi bi-file-earmark-arrow-down"></i>
                <span>Laporan Barang Masuk</span>
            </a>
            <a href="<?= e(url('pimpinan/laporan_stok.php')); ?>" class="sidebar-link <?= $activeMenu === 'laporan_stok' ? 'active' : ''; ?>">
                <i class="bi bi-clipboard-data"></i>
                <span>Laporan Stok Barang</span>
            </a>
        <?php endif; ?>
    </nav>

    <div class="sidebar-footer">
        <div class="d-flex align-items-center gap-2 mb-2">
            <div class="rounded-circle bg-info bg-opacity-25 text-info d-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                <i class="bi bi-person-fill"></i>
            </div>
            <div class="overflow-hidden">
                <div class="text-white fw-semibold text-truncate" style="font-size: 13px;">
                    <?= e($user['nama_lengkap']); ?>
                </div>
                <div class="text-white-50 text-truncate" style="font-size: 11px;">
                    <?= e(role_label($role)); ?>
                </div>
            </div>
        </div>
        <a href="<?= e(url('auth/logout.php')); ?>" class="btn btn-sm btn-outline-light w-100" data-confirm="Apakah Anda yakin ingin keluar dari sistem?">
            <i class="bi bi-box-arrow-right me-1"></i> Logout
        </a>
    </div>
</aside>