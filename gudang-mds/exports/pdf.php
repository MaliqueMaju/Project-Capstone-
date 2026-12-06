<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/laporan_data.php';
/** @var PDO $pdo */

$user         = require_role(['admin', 'admin_gudang', 'pimpinan']);
$settings     = get_app_settings($pdo);
$reportType   = (($_GET['type'] ?? 'masuk') === 'stok') ? 'stok' : 'masuk';
$autoDownload = (($_GET['auto'] ?? '0') === '1');

if ($reportType === 'masuk') {
    $report   = get_laporan_masuk_data($pdo, $_GET);
    $judul    = 'LAPORAN BARANG MASUK';
    $filename = 'Laporan_Barang_Masuk_MDS_' . date('Ymd_His') . '.pdf';
} else {
    $report   = get_laporan_stok_data($pdo, $_GET);
    $judul    = 'LAPORAN STOK BARANG';
    $filename = 'Laporan_Stok_Barang_MDS_' . date('Ymd_His') . '.pdf';
}

log_activity(
    $pdo,
    (int) $user['id'],
    $user['nama_lengkap'],
    $user['role'],
    'Export PDF',
    'Mengekspor ' . ucwords(strtolower($judul)) . ' ke format PDF (' . $filename . ').'
);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($judul); ?> - <?= e($settings['company_name']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            background: #e2e8f0;
            font-family: 'Segoe UI', Arial, sans-serif;
            color: #1e293b;
            padding: 20px;
        }
        .toolbar {
            max-width: 1020px;
            margin: 0 auto 16px;
            background: #0f2942;
            color: #ffffff;
            padding: 12px 18px;
            border-radius: 10px;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
        }
        .pdf-sheet {
            max-width: 1020px;
            margin: 0 auto;
            background: #ffffff;
            padding: 28px 32px;
            border-radius: 6px;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.14);
        }
        .kop-surat {
            border-bottom: 3px double #0f2942;
            padding-bottom: 12px;
            margin-bottom: 18px;
            text-align: center;
        }
        .kop-surat h4 {
            margin: 0 0 4px;
            font-weight: 800;
            color: #0f2942;
            letter-spacing: 0.03em;
        }
        .kop-surat p {
            margin: 0;
            font-size: 12px;
            color: #475569;
        }
        .meta-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 10px 14px;
            font-size: 12px;
            margin-bottom: 16px;
        }
        .table-pdf {
            width: 100%;
            border-collapse: collapse;
            font-size: 12px;
        }
        .table-pdf th {
            background: #0f2942;
            color: #ffffff;
            padding: 8px 7px;
            border: 1px solid #0f2942;
            text-align: left;
            font-weight: 600;
        }
        .table-pdf td {
            padding: 7px;
            border: 1px solid #cbd5e1;
            vertical-align: top;
        }
        .table-pdf tr:nth-child(even) td {
            background: #f8fafc;
        }
        .table-pdf tr.total-row td {
            background: #e2e8f0;
            font-weight: 700;
        }
        .pill {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 700;
        }
        .pill-aman { background: #dcfce7; color: #166534; }
        .pill-menipis { background: #fef3c7; color: #92400e; }
        .pill-habis { background: #fee2e2; color: #991b1b; }
        .ttd-area {
            margin-top: 32px;
            display: flex;
            justify-content: space-between;
            font-size: 12px;
            page-break-inside: avoid;
        }
        .ttd-box {
            width: 240px;
            text-align: center;
        }
        .ttd-space {
            height: 64px;
        }
        @media print {
            body { background: #ffffff; padding: 0; }
            .toolbar { display: none !important; }
            .pdf-sheet { box-shadow: none; padding: 0; max-width: 100%; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div>
            <strong class="d-block"><?= e($judul); ?></strong>
            <small class="text-white-50" id="pdfStatusText">
                <?= $autoDownload ? 'Sedang menyiapkan unduhan file PDF...' : 'Pratinjau siap diunduh atau dicetak.'; ?>
            </small>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-danger btn-sm fw-semibold" id="btnDownloadPdf">
                <i class="bi bi-download me-1"></i> Unduh PDF
            </button>
            <button type="button" class="btn btn-info text-white btn-sm fw-semibold" onclick="window.print();">
                <i class="bi bi-printer me-1"></i> Cetak / Save PDF
            </button>
            <button type="button" class="btn btn-outline-light btn-sm" onclick="window.close();">
                Tutup
            </button>
        </div>
    </div>

    <div class="pdf-sheet" id="pdfContent">
        <div class="kop-surat">
            <h4><?= e(strtoupper($settings['company_name'])); ?></h4>
            <p><?= e($settings['company_address']); ?></p>
            <p>Telp: <?= e($settings['company_phone']); ?> &bull; Email: <?= e($settings['company_email']); ?></p>
        </div>

        <div class="text-center mb-3">
            <h5 class="fw-bold mb-1" style="color: #0f2942;"><?= e($judul); ?></h5>
            <div style="font-size: 12px; color: #64748b;"><?= e($settings['app_name']); ?></div>
        </div>

        <div class="meta-box">
            <div class="row g-1">
                <?php if ($reportType === 'masuk'): ?>
                    <div class="col-6"><strong>Periode:</strong> <?= e($report['filter_labels']['periode']); ?></div>
                    <div class="col-6"><strong>Tanggal Cetak:</strong> <?= date('d-m-Y H:i'); ?> WIB</div>
                    <div class="col-6"><strong>Filter Barang:</strong> <?= e($report['filter_labels']['barang']); ?></div>
                    <div class="col-6"><strong>Dicetak Oleh:</strong> <?= e($user['nama_lengkap']); ?> (<?= e(role_label($user['role'])); ?>)</div>
                <?php else: ?>
                    <div class="col-6"><strong>Filter Jenis:</strong> <?= e($report['filter_labels']['jenis']); ?></div>
                    <div class="col-6"><strong>Tanggal Cetak:</strong> <?= date('d-m-Y H:i'); ?> WIB</div>
                    <div class="col-6"><strong>Filter Status:</strong> <?= e($report['filter_labels']['status']); ?></div>
                    <div class="col-6"><strong>Dicetak Oleh:</strong> <?= e($user['nama_lengkap']); ?> (<?= e(role_label($user['role'])); ?>)</div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($reportType === 'masuk'): ?>
            <table class="table-pdf">
                <thead>
                    <tr>
                        <th style="width: 35px; text-align: center;">No</th>
                        <th>No. Transaksi</th>
                        <th>Tanggal</th>
                        <th>Nama Barang</th>
                        <th style="text-align: right;">Jumlah</th>
                        <th>Satuan</th>
                        <th>Supplier</th>
                        <th>Petugas</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($report['rows'])): ?>
                        <tr><td colspan="8" style="text-align: center; padding: 18px;">Tidak ada data barang masuk.</td></tr>
                    <?php else: ?>
                        <?php foreach ($report['rows'] as $idx => $row): ?>
                            <tr>
                                <td style="text-align: center;"><?= $idx + 1; ?></td>
                                <td><strong><?= e($row['no_transaksi']); ?></strong></td>
                                <td><?= e(format_date($row['tanggal_masuk'])); ?></td>
                                <td>
                                    <strong><?= e($row['nama_barang']); ?></strong><br>
                                    <span style="color: #64748b; font-size: 11px;"><?= e($row['kode_barang']); ?> &bull; <?= e($row['merek']); ?></span>
                                </td>
                                <td style="text-align: right; font-weight: 700;"><?= format_number((int) $row['jumlah']); ?></td>
                                <td><?= e($row['satuan']); ?></td>
                                <td><?= e($row['supplier']); ?></td>
                                <td><?= e($row['nama_petugas']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="total-row">
                            <td colspan="4" style="text-align: right;">TOTAL KUANTITAS MASUK</td>
                            <td style="text-align: right;"><?= format_number($report['summary']['total_unit']); ?></td>
                            <td colspan="3">Total <?= format_number($report['summary']['total_transaksi']); ?> transaksi</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        <?php else: ?>
            <table class="table-pdf">
                <thead>
                    <tr>
                        <th style="width: 35px; text-align: center;">No</th>
                        <th>Kode</th>
                        <th>Nama Barang</th>
                        <th>Jenis</th>
                        <th>Merek</th>
                        <th style="text-align: right;">Stok</th>
                        <th>Satuan</th>
                        <th style="text-align: right;">Min.</th>
                        <th style="text-align: center;">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($report['rows'])): ?>
                        <tr><td colspan="9" style="text-align: center; padding: 18px;">Tidak ada data stok barang.</td></tr>
                    <?php else: ?>
                        <?php foreach ($report['rows'] as $idx => $row): ?>
                            <?php
                            $st = get_stock_status((int) $row['stok_tersedia'], (int) $row['stok_minimum']);
                            $pillClass = match ($st['code']) {
                                'habis'   => 'pill-habis',
                                'menipis' => 'pill-menipis',
                                default   => 'pill-aman',
                            };
                            ?>
                            <tr>
                                <td style="text-align: center;"><?= $idx + 1; ?></td>
                                <td><strong><?= e($row['kode_barang']); ?></strong></td>
                                <td><?= e($row['nama_barang']); ?></td>
                                <td><?= e($row['jenis_barang']); ?></td>
                                <td><?= e($row['merek']); ?></td>
                                <td style="text-align: right; font-weight: 700;"><?= format_number((int) $row['stok_tersedia']); ?></td>
                                <td><?= e($row['satuan']); ?></td>
                                <td style="text-align: right;"><?= format_number((int) $row['stok_minimum']); ?></td>
                                <td style="text-align: center;">
                                    <span class="pill <?= $pillClass; ?>"><?= e($st['label']); ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="total-row">
                            <td colspan="5" style="text-align: right;">TOTAL KESELURUHAN STOK</td>
                            <td style="text-align: right;"><?= format_number($report['summary']['total_stok']); ?></td>
                            <td colspan="3">
                                Aman: <?= (int) $report['summary']['total_aman']; ?> &bull;
                                Menipis: <?= (int) $report['summary']['total_menipis']; ?> &bull;
                                Habis: <?= (int) $report['summary']['total_habis']; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <div class="ttd-area">
            <div class="ttd-box">
                <div>Mengetahui,</div>
                <div><strong>Pimpinan Perusahaan</strong></div>
                <div class="ttd-space"></div>
                <div style="border-top: 1px solid #334155; padding-top: 4px;">
                    <?= e($settings['company_name']); ?>
                </div>
            </div>
            <div class="ttd-box">
                <div>Jakarta, <?= date('d-m-Y'); ?></div>
                <div><strong>Dicetak Oleh</strong></div>
                <div class="ttd-space"></div>
                <div style="border-top: 1px solid #334155; padding-top: 4px;">
                    <?= e($user['nama_lengkap']); ?>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script>
        const pdfFilename = <?= json_encode($filename); ?>;
        const autoDownload = <?= $autoDownload ? 'true' : 'false'; ?>;
        const statusText = document.getElementById('pdfStatusText');
        const btnDownload = document.getElementById('btnDownloadPdf');

        function generatePdfFile() {
            const element = document.getElementById('pdfContent');
            if (typeof html2pdf === 'undefined') {
                statusText.textContent = 'Pustaka PDF tidak termuat. Gunakan tombol "Cetak / Save PDF" di kanan.';
                return;
            }
            statusText.textContent = 'Membuat file PDF...';
            const options = {
                margin: [8, 8, 8, 8],
                filename: pdfFilename,
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { scale: 2, useCORS: true },
                jsPDF: { unit: 'mm', format: 'a4', orientation: 'landscape' }
            };
            html2pdf().set(options).from(element).save().then(function () {
                statusText.textContent = 'File PDF (' + pdfFilename + ') berhasil diunduh.';
            }).catch(function () {
                statusText.textContent = 'Gagal mengunduh otomatis. Gunakan tombol "Cetak / Save PDF".';
            });
        }

        if (btnDownload) {
            btnDownload.addEventListener('click', generatePdfFile);
        }

        if (autoDownload) {
            window.addEventListener('load', function () {
                setTimeout(generatePdfFile, 400);
            });
        }
    </script>
</body>
</html>