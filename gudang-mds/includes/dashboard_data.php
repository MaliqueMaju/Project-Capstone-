<?php
/**
 * Mengambil seluruh ringkasan statistik, data grafik, stok terbaru, dan transaksi terbaru
 * untuk digunakan oleh Dashboard Admin, Admin Gudang, dan Pimpinan.
 */
function get_dashboard_data(PDO $pdo, array $user): array
{
    $data = [
        'total_jenis'         => 0,
        'total_stok'          => 0,
        'total_trx_masuk'     => 0,
        'total_unit_masuk'    => 0,
        'total_trx_keluar'    => 0,
        'total_unit_keluar'   => 0,
        'total_stok_menipis'  => 0,
        'total_stok_habis'    => 0,
        'total_stok_warning'  => 0,
        'total_users'         => 0,
        'chart_months_labels' => [],
        'chart_masuk_values'  => [],
        'chart_keluar_values' => [],
        'chart_stok_labels'   => [],
        'chart_stok_values'   => [],
        'latest_stocks'       => [],
        'recent_transactions' => [],
        'recent_logs'         => [],
    ];

    // 1. Ringkasan tabel jenis_barang
    $summaryBarang = $pdo->query("
        SELECT
            COUNT(*) AS total_jenis,
            COALESCE(SUM(stok_tersedia), 0) AS total_stok,
            COALESCE(SUM(CASE WHEN stok_tersedia = 0 THEN 1 ELSE 0 END), 0) AS total_habis,
            COALESCE(SUM(CASE WHEN stok_tersedia > 0 AND stok_tersedia <= stok_minimum THEN 1 ELSE 0 END), 0) AS total_menipis
        FROM jenis_barang
    ")->fetch();

    $data['total_jenis']        = (int) ($summaryBarang['total_jenis'] ?? 0);
    $data['total_stok']         = (int) ($summaryBarang['total_stok'] ?? 0);
    $data['total_stok_habis']   = (int) ($summaryBarang['total_habis'] ?? 0);
    $data['total_stok_menipis'] = (int) ($summaryBarang['total_menipis'] ?? 0);
    $data['total_stok_warning'] = $data['total_stok_habis'] + $data['total_stok_menipis'];

    // 2. Ringkasan transaksi barang masuk & keluar
    $summaryMasuk = $pdo->query("
        SELECT COUNT(*) AS total_trx, COALESCE(SUM(jumlah), 0) AS total_unit
        FROM barang_masuk
    ")->fetch();
    $data['total_trx_masuk']  = (int) ($summaryMasuk['total_trx'] ?? 0);
    $data['total_unit_masuk'] = (int) ($summaryMasuk['total_unit'] ?? 0);

    $summaryKeluar = $pdo->query("
        SELECT COUNT(*) AS total_trx, COALESCE(SUM(jumlah), 0) AS total_unit
        FROM barang_keluar
    ")->fetch();
    $data['total_trx_keluar']  = (int) ($summaryKeluar['total_trx'] ?? 0);
    $data['total_unit_keluar'] = (int) ($summaryKeluar['total_unit'] ?? 0);

    // 3. Total pengguna aktif (khusus statistik admin)
    if ($user['role'] === 'admin') {
        $data['total_users'] = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE is_active = 1")->fetchColumn();
    }

    // 4. Data grafik Barang Masuk vs Barang Keluar (6 bulan terakhir)
    $namaBulan = [
        '01' => 'Jan', '02' => 'Feb', '03' => 'Mar', '04' => 'Apr',
        '05' => 'Mei', '06' => 'Jun', '07' => 'Jul', '08' => 'Agu',
        '09' => 'Sep', '10' => 'Okt', '11' => 'Nov', '12' => 'Des',
    ];

    $monthKeys = [];
    for ($i = 5; $i >= 0; $i--) {
        $ts  = strtotime(date('Y-m-01') . " -{$i} months");
        $key = date('Y-m', $ts);
        $monthKeys[$key] = $namaBulan[date('m', $ts)] . ' ' . date('Y', $ts);
    }

    $masukPerBulan = [];
    $stmtChartMasuk = $pdo->query("
        SELECT DATE_FORMAT(tanggal_masuk, '%Y-%m') AS bulan, COALESCE(SUM(jumlah), 0) AS total
        FROM barang_masuk
        WHERE tanggal_masuk >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
        GROUP BY bulan
    ");
    foreach ($stmtChartMasuk->fetchAll() as $row) {
        $masukPerBulan[$row['bulan']] = (int) $row['total'];
    }

    $keluarPerBulan = [];
    $stmtChartKeluar = $pdo->query("
        SELECT DATE_FORMAT(tanggal_keluar, '%Y-%m') AS bulan, COALESCE(SUM(jumlah), 0) AS total
        FROM barang_keluar
        WHERE tanggal_keluar >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
        GROUP BY bulan
    ");
    foreach ($stmtChartKeluar->fetchAll() as $row) {
        $keluarPerBulan[$row['bulan']] = (int) $row['total'];
    }

    foreach ($monthKeys as $key => $label) {
        $data['chart_months_labels'][] = $label;
        $data['chart_masuk_values'][]  = $masukPerBulan[$key] ?? 0;
        $data['chart_keluar_values'][] = $keluarPerBulan[$key] ?? 0;
    }

    // 5. Data grafik Persediaan Barang berdasarkan kategori jenis barang
    $stmtChartStok = $pdo->query("
        SELECT jenis_barang, COALESCE(SUM(stok_tersedia), 0) AS total_stok
        FROM jenis_barang
        GROUP BY jenis_barang
        ORDER BY total_stok DESC, jenis_barang ASC
    ");
    foreach ($stmtChartStok->fetchAll() as $row) {
        $data['chart_stok_labels'][] = $row['jenis_barang'];
        $data['chart_stok_values'][] = (int) $row['total_stok'];
    }

    // 6. Tabel stok terbaru (prioritaskan barang yang diperbarui terakhir / stok rendah)
    $data['latest_stocks'] = $pdo->query("
        SELECT id, kode_barang, nama_barang, jenis_barang, merek, satuan, stok_tersedia, stok_minimum, updated_at
        FROM jenis_barang
        ORDER BY updated_at DESC, id DESC
        LIMIT 8
    ")->fetchAll();

    // 7. Aktivitas transaksi masuk & keluar terbaru
    $data['recent_transactions'] = $pdo->query("
        (SELECT 'Masuk' AS tipe, bm.no_transaksi, bm.tanggal_masuk AS tanggal, jb.nama_barang,
                bm.jumlah, jb.satuan, bm.supplier AS pihak, u.nama_lengkap AS petugas, bm.created_at
         FROM barang_masuk bm
         INNER JOIN jenis_barang jb ON jb.id = bm.jenis_barang_id
         INNER JOIN users u ON u.id = bm.user_id)
        UNION ALL
        (SELECT 'Keluar' AS tipe, bk.no_transaksi, bk.tanggal_keluar AS tanggal, jb.nama_barang,
                bk.jumlah, jb.satuan, bk.tujuan AS pihak, u.nama_lengkap AS petugas, bk.created_at
         FROM barang_keluar bk
         INNER JOIN jenis_barang jb ON jb.id = bk.jenis_barang_id
         INNER JOIN users u ON u.id = bk.user_id)
        ORDER BY created_at DESC
        LIMIT 6
    ")->fetchAll();

    // 8. Riwayat log aktivitas terbaru (Admin lihat semua, Admin Gudang lihat miliknya sendiri)
    if ($user['role'] === 'admin') {
        $data['recent_logs'] = $pdo->query("
            SELECT nama_pengguna, role, aktivitas, keterangan, created_at
            FROM activity_logs
            ORDER BY created_at DESC
            LIMIT 6
        ")->fetchAll();
    } elseif ($user['role'] === 'admin_gudang') {
        $stmtLogs = $pdo->prepare("
            SELECT nama_pengguna, role, aktivitas, keterangan, created_at
            FROM activity_logs
            WHERE user_id = :uid
            ORDER BY created_at DESC
            LIMIT 6
        ");
        $stmtLogs->execute([':uid' => (int) $user['id']]);
        $data['recent_logs'] = $stmtLogs->fetchAll();
    }

    return $data;
}

/**
 * Menghasilkan script Chart.js yang siap ditaruh di $extraScripts pada halaman dashboard.
 */
function render_dashboard_charts_script(array $dash): string
{
    $labelsBulan = json_encode($dash['chart_months_labels']);
    $dataMasuk   = json_encode($dash['chart_masuk_values']);
    $dataKeluar  = json_encode($dash['chart_keluar_values']);
    $labelsStok  = json_encode($dash['chart_stok_labels']);
    $dataStok    = json_encode($dash['chart_stok_values']);

    return <<<HTML
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const ctxTrx = document.getElementById('chartTransaksi');
    if (ctxTrx) {
        new Chart(ctxTrx, {
            type: 'bar',
            data: {
                labels: {$labelsBulan},
                datasets: [
                    {
                        label: 'Barang Masuk (Unit)',
                        data: {$dataMasuk},
                        backgroundColor: 'rgba(14, 165, 233, 0.85)',
                        borderRadius: 6
                    },
                    {
                        label: 'Barang Keluar (Unit)',
                        data: {$dataKeluar},
                        backgroundColor: 'rgba(15, 41, 66, 0.85)',
                        borderRadius: 6
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'top' }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0 }
                    }
                }
            }
        });
    }

    const ctxStok = document.getElementById('chartPersediaan');
    if (ctxStok) {
        new Chart(ctxStok, {
            type: 'doughnut',
            data: {
                labels: {$labelsStok},
                datasets: [{
                    data: {$dataStok},
                    backgroundColor: [
                        '#0f2942',
                        '#0ea5e9',
                        '#0284c7',
                        '#38bdf8',
                        '#64748b',
                        '#10b981'
                    ],
                    borderWidth: 2,
                    borderColor: '#ffffff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' }
                }
            }
        });
    }
});
</script>
HTML;
}