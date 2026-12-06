<?php
/**
 * Fungsi terpusat pengambilan data Laporan Barang Masuk & Laporan Stok Barang
 * agar hasil di layar, Export PDF, dan Export Excel selalu konsisten.
 */

if (!function_exists('is_valid_date_ymd')) {
    function is_valid_date_ymd(string $date): bool
    {
        $dt = DateTime::createFromFormat('Y-m-d', $date);
        return $dt !== false && $dt->format('Y-m-d') === $date;
    }
}

/**
 * Mengambil data Laporan Barang Masuk sesuai filter GET.
 */
function get_laporan_masuk_data(PDO $pdo, array $query): array
{
    $search       = trim((string) ($query['q'] ?? ''));
    $tanggalMulai = trim((string) ($query['tanggal_mulai'] ?? ''));
    $tanggalAkhir = trim((string) ($query['tanggal_akhir'] ?? ''));
    $barangId     = (int) ($query['barang_id'] ?? 0);

    if ($tanggalMulai !== '' && !is_valid_date_ymd($tanggalMulai)) {
        $tanggalMulai = '';
    }
    if ($tanggalAkhir !== '' && !is_valid_date_ymd($tanggalAkhir)) {
        $tanggalAkhir = '';
    }

    $whereClauses = [];
    $params       = [];

    if ($search !== '') {
        $whereClauses[] = "(bm.no_transaksi LIKE :q1 OR bm.supplier LIKE :q2 OR bm.keterangan LIKE :q3 OR jb.nama_barang LIKE :q4 OR jb.kode_barang LIKE :q5 OR u.nama_lengkap LIKE :q6)";
        $like           = '%' . $search . '%';
        $params[':q1']  = $like;
        $params[':q2']  = $like;
        $params[':q3']  = $like;
        $params[':q4']  = $like;
        $params[':q5']  = $like;
        $params[':q6']  = $like;
    }

    if ($tanggalMulai !== '') {
        $whereClauses[]       = "bm.tanggal_masuk >= :tgl_mulai";
        $params[':tgl_mulai'] = $tanggalMulai;
    }

    if ($tanggalAkhir !== '') {
        $whereClauses[]       = "bm.tanggal_masuk <= :tgl_akhir";
        $params[':tgl_akhir'] = $tanggalAkhir;
    }

    if ($barangId > 0) {
        $whereClauses[]       = "bm.jenis_barang_id = :barang_id";
        $params[':barang_id'] = $barangId;
    }

    $sql = "
        SELECT bm.id,
               bm.no_transaksi,
               bm.tanggal_masuk,
               bm.jumlah,
               bm.supplier,
               bm.keterangan,
               bm.created_at,
               jb.kode_barang,
               jb.nama_barang,
               jb.jenis_barang,
               jb.merek,
               jb.satuan,
               u.nama_lengkap AS nama_petugas
        FROM barang_masuk bm
        INNER JOIN jenis_barang jb ON jb.id = bm.jenis_barang_id
        INNER JOIN users u ON u.id = bm.user_id
    ";
    if (!empty($whereClauses)) {
        $sql .= " WHERE " . implode(' AND ', $whereClauses);
    }
    $sql .= " ORDER BY bm.tanggal_masuk DESC, bm.id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $barangOptions = $pdo->query("
        SELECT id, kode_barang, nama_barang
        FROM jenis_barang
        ORDER BY nama_barang ASC
    ")->fetchAll();

    $selectedBarangLabel = 'Semua Barang';
    foreach ($barangOptions as $b) {
        if ((int) $b['id'] === $barangId) {
            $selectedBarangLabel = '[' . $b['kode_barang'] . '] ' . $b['nama_barang'];
            break;
        }
    }

    $totalUnit = 0;
    foreach ($rows as $r) {
        $totalUnit += (int) $r['jumlah'];
    }

    if ($tanggalMulai !== '' && $tanggalAkhir !== '') {
        $periodeLabel = format_date($tanggalMulai) . ' s/d ' . format_date($tanggalAkhir);
    } elseif ($tanggalMulai !== '') {
        $periodeLabel = 'Mulai ' . format_date($tanggalMulai);
    } elseif ($tanggalAkhir !== '') {
        $periodeLabel = 'Sampai ' . format_date($tanggalAkhir);
    } else {
        $periodeLabel = 'Semua Periode';
    }

    return [
        'rows'           => $rows,
        'barang_options' => $barangOptions,
        'filters'        => [
            'q'             => $search,
            'tanggal_mulai' => $tanggalMulai,
            'tanggal_akhir' => $tanggalAkhir,
            'barang_id'     => $barangId,
        ],
        'filter_labels'  => [
            'periode' => $periodeLabel,
            'barang'  => $selectedBarangLabel,
            'cari'    => $search !== '' ? $search : '-',
        ],
        'summary'        => [
            'total_transaksi' => count($rows),
            'total_unit'      => $totalUnit,
        ],
    ];
}

/**
 * Mengambil data Laporan Stok Barang sesuai filter GET.
 */
function get_laporan_stok_data(PDO $pdo, array $query): array
{
    $search       = trim((string) ($query['q'] ?? ''));
    $jenisBarang  = trim((string) ($query['jenis_barang'] ?? ''));
    $filterStatus = trim((string) ($query['status'] ?? ''));

    $allowedStatus = ['aman', 'menipis', 'habis', 'peringatan'];
    if (!in_array($filterStatus, $allowedStatus, true)) {
        $filterStatus = '';
    }

    $whereClauses = [];
    $params       = [];

    if ($search !== '') {
        $whereClauses[] = "(kode_barang LIKE :q1 OR nama_barang LIKE :q2 OR merek LIKE :q3 OR jenis_barang LIKE :q4)";
        $like           = '%' . $search . '%';
        $params[':q1']  = $like;
        $params[':q2']  = $like;
        $params[':q3']  = $like;
        $params[':q4']  = $like;
    }

    if ($jenisBarang !== '') {
        $whereClauses[]   = "jenis_barang = :jenis";
        $params[':jenis'] = $jenisBarang;
    }

    if ($filterStatus === 'aman') {
        $whereClauses[] = "stok_tersedia > stok_minimum";
    } elseif ($filterStatus === 'menipis') {
        $whereClauses[] = "(stok_tersedia > 0 AND stok_tersedia <= stok_minimum)";
    } elseif ($filterStatus === 'habis') {
        $whereClauses[] = "stok_tersedia <= 0";
    } elseif ($filterStatus === 'peringatan') {
        $whereClauses[] = "stok_tersedia <= stok_minimum";
    }

    $sql = "
        SELECT id, kode_barang, nama_barang, jenis_barang, merek, satuan,
               stok_tersedia, stok_minimum, keterangan, updated_at
        FROM jenis_barang
    ";
    if (!empty($whereClauses)) {
        $sql .= " WHERE " . implode(' AND ', $whereClauses);
    }
    $sql .= " ORDER BY kode_barang ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $jenisOptions = $pdo->query("
        SELECT DISTINCT jenis_barang
        FROM jenis_barang
        ORDER BY jenis_barang ASC
    ")->fetchAll(PDO::FETCH_COLUMN);

    $totalStok    = 0;
    $countAman    = 0;
    $countMenipis = 0;
    $countHabis   = 0;

    foreach ($rows as $r) {
        $stok = (int) $r['stok_tersedia'];
        $min  = (int) $r['stok_minimum'];
        $totalStok += $stok;

        $st = get_stock_status($stok, $min);
        if ($st['code'] === 'habis') {
            $countHabis++;
        } elseif ($st['code'] === 'menipis') {
            $countMenipis++;
        } else {
            $countAman++;
        }
    }

    $statusLabelMap = [
        ''           => 'Semua Status',
        'aman'       => 'Aman',
        'menipis'    => 'Stok Menipis',
        'habis'      => 'Stok Habis',
        'peringatan' => 'Stok Menipis & Habis',
    ];

    return [
        'rows'          => $rows,
        'jenis_options' => $jenisOptions,
        'filters'       => [
            'q'            => $search,
            'jenis_barang' => $jenisBarang,
            'status'       => $filterStatus,
        ],
        'filter_labels' => [
            'jenis'  => $jenisBarang !== '' ? $jenisBarang : 'Semua Jenis',
            'status' => $statusLabelMap[$filterStatus] ?? 'Semua Status',
            'cari'   => $search !== '' ? $search : '-',
        ],
        'summary'       => [
            'total_item'    => count($rows),
            'total_stok'    => $totalStok,
            'total_aman'    => $countAman,
            'total_menipis' => $countMenipis,
            'total_habis'   => $countHabis,
        ],
    ];
}