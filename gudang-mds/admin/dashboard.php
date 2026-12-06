<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dashboard_data.php';

$user = require_role(['admin']);
$dash = get_dashboard_data($pdo, $user);

$pageTitle   = 'Dashboard Administrator';
$activeMenu  = 'dashboard';
$breadcrumbs = [['label' => 'Dashboard Admin']];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Banner Selamat Datang -->
<div class="card-erp p-4 mb-4" style="background: linear-gradient(135deg, #0f2942 0%, #173a5e 100%); color: #ffffff;">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <span class="badge bg-info bg-opacity-25 text-info mb-2">Panel Kendali Utama</span>
            <h4 class="fw-bold mb-1">Selamat Datang, <?= e($user['nama_lengkap']); ?></h4>
            <p class="mb-0 text-white-50 small">
                Ringkasan operasional gudang pelumas alat berat <?= e($settings['company_name']); ?>.
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('admin/barang_masuk.php')); ?>" class="btn btn-info text-white btn-sm fw-semibold">
                <i class="bi bi-plus-circle me-1"></i> Catat Barang Masuk
            </a>
            <a href="<?= e(url('admin/barang_keluar.php')); ?>" class="btn btn-outline-light btn-sm">
                <i class="bi bi-box-arrow-up me-1"></i> Catat Barang Keluar
            </a>
        </div>
    </div>
</div>

<!-- Notifikasi Peringatan Stok Minimum -->
<?php if ($lowStockCount > 0): ?>
    <div class="alert alert-warning border-warning shadow-sm d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4" role="alert">
        <div class="d-flex align-items-center gap-3">
            <i class="bi bi-exclamation-triangle-fill fs-3 text-warning"></i>
            <div>
                <h6 class="fw-bold mb-1 text-dark">Peringatan Persediaan Stok Minimum</h6>
                <p class="mb-0 small text-dark">
                    Terdapat <strong><?= $dash['total_stok_habis']; ?> barang stok habis</strong> dan
                    <strong><?= $dash['total_stok_menipis']; ?> barang stok menipis</strong> yang perlu segera ditindaklanjuti.
                </p>
            </div>
        </div>
        <a href="<?= e(url('admin/laporan.php?jenis=stok')); ?>" class="btn btn-warning btn-sm fw-semibold text-dark">
            Periksa Stok Sekarang
        </a>
    </div>
<?php endif; ?>

<!-- Kartu Statistik (6 Metrik Utama) -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-4">
        <div class="stat-card d-flex align-items-center justify-content-between">
            <div>
                <div class="stat-label">Total Jenis Oli & Grease</div>
                <div class="stat-value"><?= format_number($dash['total_jenis']); ?></div>
                <div class="stat-sub">Item terdaftar dalam katalog</div>
            </div>
            <div class="stat-icon bg-primary bg-opacity-10 text-primary">
                <i class="bi bi-box-seam"></i>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-4">
        <div class="stat-card d-flex align-items-center justify-content-between">
            <div>
                <div class="stat-label">Total Stok Keseluruhan</div>
                <div class="stat-value"><?= format_number($dash['total_stok']); ?></div>
                <div class="stat-sub">Akumulasi seluruh satuan tersedia</div>
            </div>
            <div class="stat-icon bg-info bg-opacity-10 text-info">
                <i class="bi bi-layers"></i>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-4">
        <div class="stat-card d-flex align-items-center justify-content-between">
            <div>
                <div class="stat-label">Transaksi Barang Masuk</div>
                <div class="stat-value"><?= format_number($dash['total_trx_masuk']); ?></div>
                <div class="stat-sub">Total masuk: <?= format_number($dash['total_unit_masuk']); ?> unit</div>
            </div>
            <div class="stat-icon bg-success bg-opacity-10 text-success">
                <i class="bi bi-box-arrow-in-down"></i>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-4">
        <div class="stat-card d-flex align-items-center justify-content-between">
            <div>
                <div class="stat-label">Transaksi Barang Keluar</div>
                <div class="stat-value"><?= format_number($dash['total_trx_keluar']); ?></div>
                <div class="stat-sub">Total keluar: <?= format_number($dash['total_unit_keluar']); ?> unit</div>
            </div>
            <div class="stat-icon bg-secondary bg-opacity-10 text-secondary">
                <i class="bi bi-box-arrow-up"></i>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-4">
        <div class="stat-card d-flex align-items-center justify-content-between">
            <div>
                <div class="stat-label">Barang Stok Minimum / Habis</div>
                <div class="stat-value text-danger"><?= format_number($dash['total_stok_warning']); ?></div>
                <div class="stat-sub"><?= $dash['total_stok_habis']; ?> habis &bull; <?= $dash['total_stok_menipis']; ?> menipis</div>
            </div>
            <div class="stat-icon bg-danger bg-opacity-10 text-danger">
                <i class="bi bi-exclamation-octagon"></i>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-4">
        <div class="stat-card d-flex align-items-center justify-content-between">
            <div>
                <div class="stat-label">Pengguna Aktif Sistem</div>
                <div class="stat-value"><?= format_number($dash['total_users']); ?></div>
                <div class="stat-sub">Admin, Admin Gudang & Pimpinan</div>
            </div>
            <div class="stat-icon bg-warning bg-opacity-10 text-warning">
                <i class="bi bi-people"></i>
            </div>
        </div>
    </div>
</div>

<!-- Grafik Visual -->
<div class="row g-3 mb-4">
    <div class="col-lg-8">
        <div class="card-erp h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h6 class="fw-bold mb-0"><i class="bi bi-bar-chart-line me-2 text-info"></i>Grafik Barang Masuk & Keluar (6 Bulan Terakhir)</h6>
            </div>
            <div class="card-body">
                <div style="height: 280px;">
                    <canvas id="chartTransaksi"></canvas>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card-erp h-100">
            <div class="card-header">
                <h6 class="fw-bold mb-0"><i class="bi bi-pie-chart me-2 text-primary"></i>Persediaan per Jenis Barang</h6>
            </div>
            <div class="card-body">
                <div style="height: 280px;">
                    <canvas id="chartPersediaan"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Tabel Stok Terbaru & Aktivitas Transaksi / Log -->
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card-erp h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h6 class="fw-bold mb-0"><i class="bi bi-table me-2 text-primary"></i>Status Stok Barang Terbaru</h6>
                <a href="<?= e(url('admin/jenis_barang.php')); ?>" class="btn btn-sm btn-outline-primary">Kelola Barang</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-erp mb-0">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Nama Barang</th>
                            <th>Stok</th>
                            <th>Minimum</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($dash['latest_stocks'])): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">Belum ada data barang.</td></tr>
                        <?php else: ?>
                            <?php foreach ($dash['latest_stocks'] as $item): ?>
                                <?php $st = get_stock_status((int) $item['stok_tersedia'], (int) $item['stok_minimum']); ?>
                                <tr>
                                    <td><span class="fw-semibold text-primary"><?= e($item['kode_barang']); ?></span></td>
                                    <td>
                                        <div class="fw-semibold"><?= e($item['nama_barang']); ?></div>
                                        <div class="text-muted small"><?= e($item['jenis_barang']); ?> &bull; <?= e($item['merek']); ?></div>
                                    </td>
                                    <td><strong><?= format_number((int) $item['stok_tersedia']); ?></strong> <?= e($item['satuan']); ?></td>
                                    <td><?= format_number((int) $item['stok_minimum']); ?> <?= e($item['satuan']); ?></td>
                                    <td><span class="badge bg-<?= e($st['badge']); ?>"><?= e($st['label']); ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card-erp mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h6 class="fw-bold mb-0"><i class="bi bi-arrow-left-right me-2 text-info"></i>Transaksi Terbaru</h6>
            </div>
            <div class="list-group list-group-flush">
                <?php if (empty($dash['recent_transactions'])): ?>
                    <div class="p-4 text-center text-muted small">Belum ada transaksi barang masuk atau keluar.</div>
                <?php else: ?>
                    <?php foreach ($dash['recent_transactions'] as $trx): ?>
                        <div class="list-group-item px-3 py-2">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="badge bg-<?= $trx['tipe'] === 'Masuk' ? 'success' : 'secondary'; ?>">
                                    <?= e($trx['tipe']); ?>: <?= format_number((int) $trx['jumlah']); ?> <?= e($trx['satuan']); ?>
                                </span>
                                <small class="text-muted"><?= e(format_date($trx['tanggal'])); ?></small>
                            </div>
                            <div class="fw-semibold small mt-1"><?= e($trx['nama_barang']); ?></div>
                            <div class="text-muted" style="font-size: 12px;">
                                <?= e($trx['no_transaksi']); ?> &bull; <?= e($trx['pihak']); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="card-erp">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h6 class="fw-bold mb-0"><i class="bi bi-clock-history me-2 text-warning"></i>Aktivitas Pengguna Terbaru</h6>
                <a href="<?= e(url('admin/activity_logs.php')); ?>" class="small text-decoration-none">Lihat Semua</a>
            </div>
            <div class="list-group list-group-flush">
                <?php if (empty($dash['recent_logs'])): ?>
                    <div class="p-4 text-center text-muted small">Belum ada riwayat aktivitas.</div>
                <?php else: ?>
                    <?php foreach ($dash['recent_logs'] as $log): ?>
                        <div class="list-group-item px-3 py-2">
                            <div class="d-flex justify-content-between">
                                <span class="fw-semibold small"><?= e($log['aktivitas']); ?></span>
                                <small class="text-muted" style="font-size: 11px;"><?= e(format_datetime($log['created_at'])); ?></small>
                            </div>
                            <div class="text-muted" style="font-size: 12px;">
                                <strong><?= e($log['nama_pengguna']); ?></strong> &mdash; <?= e($log['keterangan']); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = render_dashboard_charts_script($dash);
require_once __DIR__ . '/../includes/footer.php';