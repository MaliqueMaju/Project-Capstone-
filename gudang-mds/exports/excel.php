<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/laporan_data.php';
/** @var PDO $pdo */

$user       = require_role(['admin', 'admin_gudang', 'pimpinan']);
$settings   = get_app_settings($pdo);
$reportType = (($_GET['type'] ?? 'masuk') === 'stok') ? 'stok' : 'masuk';

/**
 * Mencegah Excel Formula Injection jika teks diawali =, +, -, atau @.
 */
function excel_safe(?string $value): string
{
    $str = (string) $value;
    if ($str !== '' && in_array($str[0], ['=', '+', '-', '@'], true)) {
        $str = "'" . $str;
    }
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

if ($reportType === 'masuk') {
    $report   = get_laporan_masuk_data($pdo, $_GET);
    $judul    = 'LAPORAN BARANG MASUK';
    $filename = 'Laporan_Barang_Masuk_MDS_' . date('Ymd_His') . '.xls';
} else {
    $report   = get_laporan_stok_data($pdo, $_GET);
    $judul    = 'LAPORAN STOK BARANG';
    $filename = 'Laporan_Stok_Barang_MDS_' . date('Ymd_His') . '.xls';
}

log_activity(
    $pdo,
    (int) $user['id'],
    $user['nama_lengkap'],
    $user['role'],
    'Export Excel',
    'Mengunduh ' . ucwords(strtolower($judul)) . ' dalam format Excel (' . $filename . ').'
);

header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

// BOM UTF-8 agar karakter rapi di Microsoft Excel
echo "\xEF\xBB\xBF";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: Arial, sans-serif; font-size: 12px; }
        .title { font-size: 16px; font-weight: bold; color: #0f2942; }
        .subtitle { font-size: 13px; font-weight: bold; color: #1e293b; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; vertical-align: middle; }
        th { background-color: #0f2942; color: #ffffff; font-weight: bold; text-align: center; }
        .num { text-align: right; }
        .center { text-align: center; }
        .total-row td { background-color: #e2e8f0; font-weight: bold; }
        .no-border td { border: none; padding: 2px 4px; }
    </style>
</head>
<body>
    <table class="no-border">
        <tr>
            <td colspan="<?= $reportType === 'masuk' ? 8 : 9; ?>" class="title">
                <?= excel_safe(strtoupper($settings['company_name'])); ?>
            </td>
        </tr>
        <tr>
            <td colspan="<?= $reportType === 'masuk' ? 8 : 9; ?>">
                <?= excel_safe($settings['company_address']); ?> | Telp: <?= excel_safe($settings['company_phone']); ?> | Email: <?= excel_safe($settings['company_email']); ?>
            </td>
        </tr>
        <tr>
            <td colspan="<?= $reportType === 'masuk' ? 8 : 9; ?>">&nbsp;</td>
        </tr>
        <tr>
            <td colspan="<?= $reportType === 'masuk' ? 8 : 9; ?>" class="subtitle"><?= excel_safe($judul); ?></td>
        </tr>
        <?php if ($reportType === 'masuk'): ?>
            <tr>
                <td colspan="8">
                    Periode: <?= excel_safe($report['filter_labels']['periode']); ?> |
                    Barang: <?= excel_safe($report['filter_labels']['barang']); ?> |
                    Dicetak: <?= date('d-m-Y H:i'); ?> WIB oleh <?= excel_safe($user['nama_lengkap']); ?>
                </td>
            </tr>
        <?php else: ?>
            <tr>
                <td colspan="9">
                    Jenis: <?= excel_safe($report['filter_labels']['jenis']); ?> |
                    Status: <?= excel_safe($report['filter_labels']['status']); ?> |
                    Dicetak: <?= date('d-m-Y H:i'); ?> WIB oleh <?= excel_safe($user['nama_lengkap']); ?>
                </td>
            </tr>
        <?php endif; ?>
        <tr><td colspan="<?= $reportType === 'masuk' ? 8 : 9; ?>">&nbsp;</td></tr>
    </table>

    <?php if ($reportType === 'masuk'): ?>
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Nomor Transaksi</th>
                    <th>Tanggal Masuk</th>
                    <th>Nama Barang</th>
                    <th>Jumlah Masuk</th>
                    <th>Satuan</th>
                    <th>Supplier</th>
                    <th>Petugas</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($report['rows'])): ?>
                    <tr><td colspan="8" class="center">Tidak ada data barang masuk.</td></tr>
                <?php else: ?>
                    <?php foreach ($report['rows'] as $idx => $row): ?>
                        <tr>
                            <td class="center"><?= $idx + 1; ?></td>
                            <td><?= excel_safe($row['no_transaksi']); ?></td>
                            <td class="center"><?= excel_safe(format_date($row['tanggal_masuk'])); ?></td>
                            <td><?= excel_safe('[' . $row['kode_barang'] . '] ' . $row['nama_barang']); ?></td>
                            <td class="num"><?= (int) $row['jumlah']; ?></td>
                            <td class="center"><?= excel_safe($row['satuan']); ?></td>
                            <td><?= excel_safe($row['supplier']); ?></td>
                            <td><?= excel_safe($row['nama_petugas']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="total-row">
                        <td colspan="4" class="num">TOTAL KUANTITAS MASUK</td>
                        <td class="num"><?= (int) $report['summary']['total_unit']; ?></td>
                        <td colspan="3">Total <?= (int) $report['summary']['total_transaksi']; ?> transaksi</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Kode Barang</th>
                    <th>Nama Barang</th>
                    <th>Jenis Barang</th>
                    <th>Merek</th>
                    <th>Stok Tersedia</th>
                    <th>Satuan</th>
                    <th>Stok Minimum</th>
                    <th>Status Stok</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($report['rows'])): ?>
                    <tr><td colspan="9" class="center">Tidak ada data stok barang.</td></tr>
                <?php else: ?>
                    <?php foreach ($report['rows'] as $idx => $row): ?>
                        <?php
                        $st = get_stock_status((int) $row['stok_tersedia'], (int) $row['stok_minimum']);
                        $statusBg = match ($st['code']) {
                            'habis'   => '#fee2e2',
                            'menipis' => '#fef3c7',
                            default   => '#dcfce7',
                        };
                        ?>
                        <tr>
                            <td class="center"><?= $idx + 1; ?></td>
                            <td><?= excel_safe($row['kode_barang']); ?></td>
                            <td><?= excel_safe($row['nama_barang']); ?></td>
                            <td><?= excel_safe($row['jenis_barang']); ?></td>
                            <td><?= excel_safe($row['merek']); ?></td>
                            <td class="num"><?= (int) $row['stok_tersedia']; ?></td>
                            <td class="center"><?= excel_safe($row['satuan']); ?></td>
                            <td class="num"><?= (int) $row['stok_minimum']; ?></td>
                            <td class="center" style="background-color: <?= $statusBg; ?>; font-weight: bold;">
                                <?= excel_safe($st['label']); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="total-row">
                        <td colspan="5" class="num">TOTAL KESELURUHAN STOK</td>
                        <td class="num"><?= (int) $report['summary']['total_stok']; ?></td>
                        <td colspan="3">
                            Aman: <?= (int) $report['summary']['total_aman']; ?> |
                            Menipis: <?= (int) $report['summary']['total_menipis']; ?> |
                            Habis: <?= (int) $report['summary']['total_habis']; ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    <?php endif; ?>
</body>
</html>