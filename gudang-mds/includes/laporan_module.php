<?php
/** @var PDO $pdo */
/** @var array $user */
/** @var string $reportType */ // 'masuk' atau 'stok'
/** @var string $baseRoute */

require_once __DIR__ . '/laporan_data.php';

$reportType = ($reportType === 'stok') ? 'stok' : 'masuk';

if ($reportType === 'masuk') {
    $report      = get_laporan_masuk_data($pdo, $_GET);
    $pageTitle   = 'Laporan Barang Masuk';
    $activeMenu  = 'laporan_masuk';
    $breadcrumbs = [
        ['label' => 'Laporan'],
        ['label' => 'Laporan Barang Masuk'],
    ];

    $exportParams = array_filter([
        'type'          => 'masuk',
        'q'             => $report['filters']['q'],
        'tanggal_mulai' => $report['filters']['tanggal_mulai'],
        'tanggal_akhir' => $report['filters']['tanggal_akhir'],
        'barang_id'     => $report['filters']['barang_id'] > 0 ? $report['filters']['barang_id'] : null,
    ], static fn($v) => $v !== null && $v !== '');
} else {
    $report      = get_laporan_stok_data($pdo, $_GET);
    $pageTitle   = 'Laporan Stok Barang';
    $activeMenu  = 'laporan_stok';
    $breadcrumbs = [
        ['label' => 'Laporan'],
        ['label' => 'Laporan Stok Barang'],
    ];

    $exportParams = array_filter([
        'type'         => 'stok',
        'q'            => $report['filters']['q'],
        'jenis_barang' => $report['filters']['jenis_barang'],
        'status'       => $report['filters']['status'],
    ], static fn($v) => $v !== null && $v !== '');
}

$pdfUrl   = url('exports/pdf.php?' . http_build_query(array_merge($exportParams, ['auto' => '1'])));
$excelUrl = url('exports/excel.php?' . http_build_query($exportParams));

require_once __DIR__ . '/header.php';
?>

<!-- Kop Surat Khusus Saat Tombol Cetak Browser Ditekan -->
<div class="d-none d-print-block mb-4 pb-3 border-bottom border-dark">
    <div class="text-center">
        <h5 class="fw-bold mb-0 text-uppercase"><?= e($settings['company_name']); ?></h5>
        <div class="small"><?= e($settings['company_address']); ?> &bull; Telp: <?= e($settings['company_phone']); ?> &bull; Email: <?= e($settings['company_email']); ?></div>
        <hr class="my-2 border-dark">
        <h6 class="fw-bold text-uppercase mb-1"><?= e($pageTitle); ?></h6>
        <div class="small text-muted">Dicetak pada: <?= date('d-m-Y H:i'); ?> WIB oleh <?= e($user['nama_lengkap']); ?> (<?= e(role_label($user['role'])); ?>)</div>
    </div>
</div>

<!-- Header & Tombol Aksi Export -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
    <div>
        <h5 class="fw-bold mb-1"><?= e($pageTitle); ?></h5>
        <p class="text-muted small mb-0">
            <?= $reportType === 'masuk'
                ? 'Pantau dan unduh rekap transaksi pemasukan oli dan grease berdasarkan periode dan nama barang.'
                : 'Pantau dan unduh kondisi persediaan pelumas beserta status keamanan stok gudang.'; ?>
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e($pdfUrl); ?>" target="_blank" class="btn btn-danger btn-sm">
            <i class="bi bi-file-earmark-pdf me-1"></i> Export PDF
        </a>
        <a href="<?= e($excelUrl); ?>" class="btn btn-success btn-sm">
            <i class="bi bi-file-earmark-excel me-1"></i> Export Excel
        </a>
        <button type="button" class="btn btn-navy btn-sm" onclick="window.print();">
            <i class="bi bi-printer me-1"></i> Cetak Laporan
        </button>
    </div>
</div>

<?php if ($reportType === 'masuk'): ?>
    <!-- ================= LAPORAN BARANG MASUK ================= -->

    <!-- Filter Laporan Masuk -->
    <div class="card-erp mb-3 no-print">
        <div class="card-body py-3">
            <form method="GET" action="" class="row g-2 align-items-end">
                <?php if (str_contains($baseRoute, 'laporan.php')): ?>
                    <input type="hidden" name="jenis" value="masuk">
                <?php endif; ?>

                <div class="col-md-3">
                    <label for="q" class="form-label small fw-semibold mb-1">Pencarian</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                        <input type="text" class="form-control" id="q" name="q" value="<?= e($report['filters']['q']); ?>" placeholder="No. transaksi, supplier, petugas...">
                    </div>
                </div>
                <div class="col-md-2">
                    <label for="tanggal_mulai" class="form-label small fw-semibold mb-1">Tanggal Awal</label>
                    <input type="date" class="form-control form-control-sm" id="tanggal_mulai" name="tanggal_mulai" value="<?= e($report['filters']['tanggal_mulai']); ?>">
                </div>
                <div class="col-md-2">
                    <label for="tanggal_akhir" class="form-label small fw-semibold mb-1">Tanggal Akhir</label>
                    <input type="date" class="form-control form-control-sm" id="tanggal_akhir" name="tanggal_akhir" value="<?= e($report['filters']['tanggal_akhir']); ?>">
                </div>
                <div class="col-md-3">
                    <label for="barang_id" class="form-label small fw-semibold mb-1">Nama Barang</label>
                    <select class="form-select form-select-sm" id="barang_id" name="barang_id">
                        <option value="0">-- Semua Barang --</option>
                        <?php foreach ($report['barang_options'] as $brg): ?>
                            <option value="<?= (int) $brg['id']; ?>" <?= (int) $report['filters']['barang_id'] === (int) $brg['id'] ? 'selected' : ''; ?>>
                                [<?= e($brg['kode_barang']); ?>] <?= e($brg['nama_barang']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                        <i class="bi bi-funnel me-1"></i> Tampilkan
                    </button>
                    <a href="<?= e(url($baseRoute)); ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Ringkasan Laporan Masuk -->
    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-lg-4">
            <div class="stat-card py-3">
                <div class="stat-label">Periode Laporan</div>
                <div class="fw-bold text-dark fs-6"><?= e($report['filter_labels']['periode']); ?></div>
                <div class="stat-sub">Barang: <?= e($report['filter_labels']['barang']); ?></div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-4">
            <div class="stat-card py-3">
                <div class="stat-label">Jumlah Transaksi Masuk</div>
                <div class="stat-value"><?= format_number($report['summary']['total_transaksi']); ?></div>
                <div class="stat-sub">Sesuai filter yang diterapkan</div>
            </div>
        </div>
        <div class="col-sm-12 col-lg-4">
            <div class="stat-card py-3">
                <div class="stat-label">Total Kuantitas Masuk</div>
                <div class="stat-value text-success"><?= format_number($report['summary']['total_unit']); ?></div>
                <div class="stat-sub">Akumulasi seluruh satuan masuk</div>
            </div>
        </div>
    </div>

    <!-- Tabel Laporan Barang Masuk -->
    <div class="card-erp">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span class="fw-semibold small">Rekapitulasi Barang Masuk</span>
            <span class="badge bg-primary"><?= $report['summary']['total_transaksi']; ?> Baris Data</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover table-erp mb-0">
                <thead>
                    <tr>
                        <th style="width: 45px;">No</th>
                        <th>Nomor Transaksi</th>
                        <th>Tanggal Masuk</th>
                        <th>Nama Barang</th>
                        <th class="text-end">Jumlah Masuk</th>
                        <th>Satuan</th>
                        <th>Supplier</th>
                        <th>Petugas</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($report['rows'])): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">Tidak ada data barang masuk untuk filter yang dipilih.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($report['rows'] as $idx => $row): ?>
                            <tr>
                                <td><?= $idx + 1; ?></td>
                                <td class="fw-semibold text-primary text-nowrap"><?= e($row['no_transaksi']); ?></td>
                                <td class="text-nowrap"><?= e(format_date($row['tanggal_masuk'])); ?></td>
                                <td>
                                    <div class="fw-semibold"><?= e($row['nama_barang']); ?></div>
                                    <div class="text-muted small"><?= e($row['kode_barang']); ?> &bull; <?= e($row['merek']); ?></div>
                                </td>
                                <td class="text-end fw-bold text-success"><?= format_number((int) $row['jumlah']); ?></td>
                                <td><?= e($row['satuan']); ?></td>
                                <td><?= e($row['supplier']); ?></td>
                                <td><?= e($row['nama_petugas']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="table-light fw-bold">
                            <td colspan="4" class="text-end">TOTAL KUANTITAS MASUK</td>
                            <td class="text-end text-success"><?= format_number($report['summary']['total_unit']); ?></td>
                            <td colspan="3">Unit (<?= $report['summary']['total_transaksi']; ?> transaksi)</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php else: ?>
    <!-- ================= LAPORAN STOK BARANG ================= -->

    <!-- Notifikasi Stok Minimum di Halaman Laporan Stok -->
    <?php if ($lowStockCount > 0): ?>
        <div class="alert alert-warning border-warning d-flex align-items-center gap-3 shadow-sm mb-3 no-print" role="alert">
            <i class="bi bi-exclamation-triangle-fill fs-4 text-warning"></i>
            <div class="small text-dark">
                <strong>Notifikasi Stok Minimum:</strong> Terdapat <strong><?= $lowStockCount; ?> item pelumas</strong> dalam kondisi
                <strong>Stok Menipis</strong> atau <strong>Stok Habis</strong> yang membutuhkan pengadaan ulang.
            </div>
        </div>
    <?php endif; ?>

    <!-- Filter Laporan Stok -->
    <div class="card-erp mb-3 no-print">
        <div class="card-body py-3">
            <form method="GET" action="" class="row g-2 align-items-end">
                <?php if (str_contains($baseRoute, 'laporan.php')): ?>
                    <input type="hidden" name="jenis" value="stok">
                <?php endif; ?>

                <div class="col-md-4">
                    <label for="q" class="form-label small fw-semibold mb-1">Cari Nama / Kode / Merek</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                        <input type="text" class="form-control" id="q" name="q" value="<?= e($report['filters']['q']); ?>" placeholder="Ketik nama barang, kode, atau merek...">
                    </div>
                </div>
                <div class="col-md-3">
                    <label for="jenis_barang" class="form-label small fw-semibold mb-1">Filter Jenis Barang</label>
                    <select class="form-select form-select-sm" id="jenis_barang" name="jenis_barang">
                        <option value="">-- Semua Jenis --</option>
                        <?php foreach ($report['jenis_options'] as $jOpt): ?>
                            <option value="<?= e($jOpt); ?>" <?= $report['filters']['jenis_barang'] === $jOpt ? 'selected' : ''; ?>>
                                <?= e($jOpt); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="status" class="form-label small fw-semibold mb-1">Filter Status Stok</label>
                    <select class="form-select form-select-sm" id="status" name="status">
                        <option value="">-- Semua Status --</option>
                        <option value="aman" <?= $report['filters']['status'] === 'aman' ? 'selected' : ''; ?>>Aman</option>
                        <option value="menipis" <?= $report['filters']['status'] === 'menipis' ? 'selected' : ''; ?>>Stok Menipis</option>
                        <option value="habis" <?= $report['filters']['status'] === 'habis' ? 'selected' : ''; ?>>Stok Habis</option>
                        <option value="peringatan" <?= $report['filters']['status'] === 'peringatan' ? 'selected' : ''; ?>>Menipis &amp; Habis (Perlu Restock)</option>
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                        <i class="bi bi-funnel me-1"></i> Tampilkan
                    </button>
                    <a href="<?= e(url($baseRoute)); ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Ringkasan Laporan Stok -->
    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3">
            <div class="stat-card py-3">
                <div class="stat-label">Total Jenis Barang</div>
                <div class="stat-value"><?= format_number($report['summary']['total_item']); ?></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card py-3">
                <div class="stat-label">Total Stok Tersedia</div>
                <div class="stat-value text-primary"><?= format_number($report['summary']['total_stok']); ?></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card py-3">
                <div class="stat-label">Stok Aman</div>
                <div class="stat-value text-success"><?= format_number($report['summary']['total_aman']); ?></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card py-3">
                <div class="stat-label">Menipis / Habis</div>
                <div class="stat-value text-danger">
                    <?= format_number($report['summary']['total_menipis'] + $report['summary']['total_habis']); ?>
                </div>
                <div class="stat-sub"><?= $report['summary']['total_menipis']; ?> menipis &bull; <?= $report['summary']['total_habis']; ?> habis</div>
            </div>
        </div>
    </div>

    <!-- Tabel Laporan Stok Barang -->
    <div class="card-erp">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span class="fw-semibold small">Rekapitulasi Persediaan Stok Barang</span>
            <span class="badge bg-primary"><?= $report['summary']['total_item']; ?> Item</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover table-erp mb-0">
                <thead>
                    <tr>
                        <th style="width: 45px;">No</th>
                        <th>Kode Barang</th>
                        <th>Nama Barang</th>
                        <th>Jenis Barang</th>
                        <th>Merek</th>
                        <th class="text-end">Stok Tersedia</th>
                        <th>Satuan</th>
                        <th class="text-end">Stok Minimum</th>
                        <th>Status Stok</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($report['rows'])): ?>
                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">Tidak ada data stok barang untuk filter yang dipilih.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($report['rows'] as $idx => $row): ?>
                            <?php $st = get_stock_status((int) $row['stok_tersedia'], (int) $row['stok_minimum']); ?>
                            <tr>
                                <td><?= $idx + 1; ?></td>
                                <td class="fw-semibold text-primary text-nowrap"><?= e($row['kode_barang']); ?></td>
                                <td class="fw-semibold"><?= e($row['nama_barang']); ?></td>
                                <td><?= e($row['jenis_barang']); ?></td>
                                <td><?= e($row['merek']); ?></td>
                                <td class="text-end fw-bold"><?= format_number((int) $row['stok_tersedia']); ?></td>
                                <td><?= e($row['satuan']); ?></td>
                                <td class="text-end"><?= format_number((int) $row['stok_minimum']); ?></td>
                                <td><span class="badge bg-<?= e($st['badge']); ?>"><?= e($st['label']); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="table-light fw-bold">
                            <td colspan="5" class="text-end">TOTAL KESELURUHAN STOK</td>
                            <td class="text-end text-primary"><?= format_number($report['summary']['total_stok']); ?></td>
                            <td colspan="3">Unit (<?= $report['summary']['total_item']; ?> jenis barang)</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php
require_once __DIR__ . '/footer.php';