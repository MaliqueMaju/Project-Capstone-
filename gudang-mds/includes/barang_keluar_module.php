<?php
/** @var PDO $pdo */
/** @var array $user */
/** @var string $baseRoute */

$isAdmin = ($user['role'] === 'admin');

if (!function_exists('is_valid_date_ymd')) {
    /**
     * Validasi format tanggal YYYY-MM-DD yang benar-benar valid di kalender.
     */
    function is_valid_date_ymd(string $date): bool
    {
        $dt = DateTime::createFromFormat('Y-m-d', $date);
        return $dt !== false && $dt->format('Y-m-d') === $date;
    }
}

/**
 * Membuat nomor transaksi barang keluar otomatis & unik (BK-YYYYMMDD-0001).
 */
function generate_no_transaksi_keluar(PDO $pdo, string $tanggalKeluar): string
{
    $datePart = date('Ymd', strtotime($tanggalKeluar));
    $prefix   = 'BK-' . $datePart . '-';

    $stmt = $pdo->prepare("SELECT no_transaksi FROM barang_keluar WHERE no_transaksi LIKE :prefix");
    $stmt->execute([':prefix' => $prefix . '%']);
    $existing = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $maxSeq = 0;
    foreach ($existing as $code) {
        if (preg_match('/^' . preg_quote($prefix, '/') . '(\d+)$/', (string) $code, $m)) {
            $seq = (int) $m[1];
            if ($seq > $maxSeq) {
                $maxSeq = $seq;
            }
        }
    }

    $nextSeq = $maxSeq + 1;
    $cekStmt = $pdo->prepare("SELECT COUNT(*) FROM barang_keluar WHERE no_transaksi = :no");

    do {
        $candidate = sprintf('%s%04d', $prefix, $nextSeq);
        $cekStmt->execute([':no' => $candidate]);
        $exists = ((int) $cekStmt->fetchColumn() > 0);
        if ($exists) {
            $nextSeq++;
        }
    } while ($exists);

    return $candidate;
}

// Proses aksi POST (Tambah, Edit, Hapus)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Token keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.');
        redirect($baseRoute);
    }

    $action = (string) ($_POST['action'] ?? '');

    // 1. TAMBAH TRANSAKSI BARANG KELUAR
    if ($action === 'create') {
        $tanggalKeluar = trim((string) ($_POST['tanggal_keluar'] ?? ''));
        $jenisBarangId = filter_var($_POST['jenis_barang_id'] ?? '', FILTER_VALIDATE_INT);
        $jumlah        = filter_var($_POST['jumlah'] ?? '', FILTER_VALIDATE_INT);
        $tujuan        = trim((string) ($_POST['tujuan'] ?? ''));
        $keterangan    = trim((string) ($_POST['keterangan'] ?? ''));

        if (!is_valid_date_ymd($tanggalKeluar)) {
            set_flash('danger', 'Tanggal keluar tidak valid.');
        } elseif ($jenisBarangId === false || $jenisBarangId <= 0) {
            set_flash('danger', 'Silakan pilih jenis barang terlebih dahulu.');
        } elseif ($jumlah === false || $jumlah <= 0) {
            set_flash('danger', 'Jumlah barang keluar harus berupa angka bulat lebih dari 0.');
        } elseif ($tujuan === '') {
            set_flash('danger', 'Tujuan atau penerima barang wajib diisi.');
        } else {
            try {
                $pdo->beginTransaction();

                // Kunci baris barang terkait agar pengecekan dan pengurangan stok konsisten
                $stmtBarang = $pdo->prepare("
                    SELECT id, kode_barang, nama_barang, satuan, stok_tersedia, stok_minimum
                    FROM jenis_barang
                    WHERE id = :id
                    FOR UPDATE
                ");
                $stmtBarang->execute([':id' => (int) $jenisBarangId]);
                $barang = $stmtBarang->fetch();

                if (!$barang) {
                    $pdo->rollBack();
                    set_flash('danger', 'Data barang yang dipilih tidak ditemukan.');
                    redirect($baseRoute);
                }

                $stokLama    = (int) $barang['stok_tersedia'];
                $jumlahKeluar = (int) $jumlah;

                // Validasi ketat: dilarang mengeluarkan barang melebihi stok tersedia
                if ($stokLama <= 0) {
                    $pdo->rollBack();
                    set_flash(
                        'danger',
                        "Transaksi ditolak! Stok {$barang['nama_barang']} saat ini HABIS (0 {$barang['satuan']})."
                    );
                    redirect($baseRoute);
                }

                if ($jumlahKeluar > $stokLama) {
                    $pdo->rollBack();
                    set_flash(
                        'danger',
                        "Transaksi ditolak! Jumlah keluar (" . format_number($jumlahKeluar) . " {$barang['satuan']}) melebihi stok tersedia {$barang['nama_barang']} (" . format_number($stokLama) . " {$barang['satuan']}). Stok tidak boleh negatif."
                    );
                    redirect($baseRoute);
                }

                $stokBaru    = $stokLama - $jumlahKeluar;
                $noTransaksi = generate_no_transaksi_keluar($pdo, $tanggalKeluar);

                // Simpan transaksi barang keluar
                $stmtIns = $pdo->prepare("
                    INSERT INTO barang_keluar
                        (no_transaksi, tanggal_keluar, jenis_barang_id, jumlah, tujuan, keterangan, user_id)
                    VALUES
                        (:no_transaksi, :tanggal_keluar, :jenis_barang_id, :jumlah, :tujuan, :keterangan, :user_id)
                ");
                $stmtIns->execute([
                    ':no_transaksi'    => $noTransaksi,
                    ':tanggal_keluar'  => $tanggalKeluar,
                    ':jenis_barang_id' => (int) $jenisBarangId,
                    ':jumlah'          => $jumlahKeluar,
                    ':tujuan'          => $tujuan,
                    ':keterangan'      => $keterangan !== '' ? $keterangan : null,
                    ':user_id'         => (int) $user['id'],
                ]);

                // Kurangi stok barang secara otomatis
                $stmtUpdStok = $pdo->prepare("
                    UPDATE jenis_barang
                    SET stok_tersedia = :stok_baru
                    WHERE id = :id
                ");
                $stmtUpdStok->execute([
                    ':stok_baru' => $stokBaru,
                    ':id'        => (int) $jenisBarangId,
                ]);

                $pdo->commit();

                log_activity(
                    $pdo,
                    (int) $user['id'],
                    $user['nama_lengkap'],
                    $user['role'],
                    'Barang Keluar',
                    "Mencatat transaksi {$noTransaksi}: [{$barang['kode_barang']}] {$barang['nama_barang']} sebanyak {$jumlahKeluar} {$barang['satuan']} untuk {$tujuan} (stok: {$stokLama} -> {$stokBaru})."
                );

                // Beri peringatan tambahan jika stok langsung menyentuh batas minimum atau habis
                $statusBaru = get_stock_status($stokBaru, (int) $barang['stok_minimum']);
                if ($statusBaru['code'] === 'habis') {
                    set_flash('warning', "Transaksi {$noTransaksi} berhasil disimpan. PERINGATAN: Stok {$barang['nama_barang']} sekarang HABIS (0 {$barang['satuan']}).");
                } elseif ($statusBaru['code'] === 'menipis') {
                    set_flash('warning', "Transaksi {$noTransaksi} berhasil disimpan. PERINGATAN: Stok {$barang['nama_barang']} kini MENIPIS (" . format_number($stokBaru) . " {$barang['satuan']}, minimum " . format_number((int) $barang['stok_minimum']) . ").");
                } else {
                    set_flash('success', "Transaksi {$noTransaksi} berhasil disimpan. Sisa stok {$barang['nama_barang']}: " . format_number($stokBaru) . " {$barang['satuan']}.");
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                set_flash('danger', 'Gagal mencatat transaksi barang keluar: ' . $e->getMessage());
            }
        }
        redirect($baseRoute);
    }

    // 2. EDIT TRANSAKSI BARANG KELUAR (DENGAN PENYESUAIAN STOK OTOMATIS)
    if ($action === 'update') {
        $trxId            = (int) ($_POST['id'] ?? 0);
        $tanggalKeluar    = trim((string) ($_POST['tanggal_keluar'] ?? ''));
        $newJenisBarangId = filter_var($_POST['jenis_barang_id'] ?? '', FILTER_VALIDATE_INT);
        $newJumlah        = filter_var($_POST['jumlah'] ?? '', FILTER_VALIDATE_INT);
        $tujuan           = trim((string) ($_POST['tujuan'] ?? ''));
        $keterangan       = trim((string) ($_POST['keterangan'] ?? ''));

        if ($trxId <= 0 || !is_valid_date_ymd($tanggalKeluar)) {
            set_flash('danger', 'Data transaksi atau tanggal keluar tidak valid.');
        } elseif ($newJenisBarangId === false || $newJenisBarangId <= 0) {
            set_flash('danger', 'Silakan pilih jenis barang terlebih dahulu.');
        } elseif ($newJumlah === false || $newJumlah <= 0) {
            set_flash('danger', 'Jumlah barang keluar harus berupa angka bulat lebih dari 0.');
        } elseif ($tujuan === '') {
            set_flash('danger', 'Tujuan atau penerima barang wajib diisi.');
        } else {
            try {
                $pdo->beginTransaction();

                // Kunci transaksi lama
                $stmtOldTrx = $pdo->prepare("SELECT * FROM barang_keluar WHERE id = :id FOR UPDATE");
                $stmtOldTrx->execute([':id' => $trxId]);
                $oldTrx = $stmtOldTrx->fetch();

                if (!$oldTrx) {
                    $pdo->rollBack();
                    set_flash('danger', 'Data transaksi barang keluar tidak ditemukan.');
                    redirect($baseRoute);
                }

                $oldJenisBarangId = (int) $oldTrx['jenis_barang_id'];
                $oldJumlah        = (int) $oldTrx['jumlah'];
                $newJenisBarangId = (int) $newJenisBarangId;
                $newJumlah        = (int) $newJumlah;

                if ($oldJenisBarangId === $newJenisBarangId) {
                    // Barang tetap sama: kembalikan jumlah lama lalu kurangi jumlah baru
                    $stmtB = $pdo->prepare("
                        SELECT id, kode_barang, nama_barang, satuan, stok_tersedia
                        FROM jenis_barang
                        WHERE id = :id
                        FOR UPDATE
                    ");
                    $stmtB->execute([':id' => $oldJenisBarangId]);
                    $barang = $stmtB->fetch();

                    if (!$barang) {
                        $pdo->rollBack();
                        set_flash('danger', 'Data barang terkait tidak ditemukan.');
                        redirect($baseRoute);
                    }

                    $stokSekarang = (int) $barang['stok_tersedia'];
                    $maksDiizinkan = $stokSekarang + $oldJumlah;
                    $stokSetelah  = $maksDiizinkan - $newJumlah;

                    if ($stokSetelah < 0) {
                        $pdo->rollBack();
                        set_flash(
                            'danger',
                            "Perubahan ditolak! Jumlah keluar baru (" . format_number($newJumlah) . " {$barang['satuan']}) melebihi batas maksimal yang tersedia untuk transaksi ini (" . format_number($maksDiizinkan) . " {$barang['satuan']})."
                        );
                        redirect($baseRoute);
                    }

                    $stmtUpdStok = $pdo->prepare("UPDATE jenis_barang SET stok_tersedia = :stok WHERE id = :id");
                    $stmtUpdStok->execute([':stok' => $stokSetelah, ':id' => $oldJenisBarangId]);

                    $ketLog = "Mengedit transaksi {$oldTrx['no_transaksi']} ({$barang['nama_barang']}): jumlah {$oldJumlah} -> {$newJumlah} {$barang['satuan']}, tujuan: {$tujuan} (stok: {$stokSekarang} -> {$stokSetelah}).";
                } else {
                    // Barang diganti: kunci kedua barang urut berdasarkan ID agar bebas deadlock
                    $firstId  = min($oldJenisBarangId, $newJenisBarangId);
                    $secondId = max($oldJenisBarangId, $newJenisBarangId);

                    $stmtLock = $pdo->prepare("
                        SELECT id, kode_barang, nama_barang, satuan, stok_tersedia
                        FROM jenis_barang
                        WHERE id IN (:id1, :id2)
                        ORDER BY id ASC
                        FOR UPDATE
                    ");
                    $stmtLock->execute([':id1' => $firstId, ':id2' => $secondId]);
                    $lockedRows = [];
                    foreach ($stmtLock->fetchAll() as $r) {
                        $lockedRows[(int) $r['id']] = $r;
                    }

                    if (!isset($lockedRows[$oldJenisBarangId], $lockedRows[$newJenisBarangId])) {
                        $pdo->rollBack();
                        set_flash('danger', 'Salah satu data barang yang dipilih tidak ditemukan.');
                        redirect($baseRoute);
                    }

                    $barangLama = $lockedRows[$oldJenisBarangId];
                    $barangBaru = $lockedRows[$newJenisBarangId];

                    $stokBaruTersedia = (int) $barangBaru['stok_tersedia'];
                    $stokBaruSetelah  = $stokBaruTersedia - $newJumlah;

                    if ($stokBaruSetelah < 0) {
                        $pdo->rollBack();
                        set_flash(
                            'danger',
                            "Penggantian barang ditolak! Jumlah keluar (" . format_number($newJumlah) . " {$barangBaru['satuan']}) melebihi stok tersedia {$barangBaru['nama_barang']} (" . format_number($stokBaruTersedia) . " {$barangBaru['satuan']})."
                        );
                        redirect($baseRoute);
                    }

                    $stokLamaSetelah = (int) $barangLama['stok_tersedia'] + $oldJumlah;

                    $stmtUpd = $pdo->prepare("UPDATE jenis_barang SET stok_tersedia = :stok WHERE id = :id");
                    $stmtUpd->execute([':stok' => $stokLamaSetelah, ':id' => $oldJenisBarangId]);
                    $stmtUpd->execute([':stok' => $stokBaruSetelah, ':id' => $newJenisBarangId]);

                    $ketLog = "Mengedit transaksi {$oldTrx['no_transaksi']}: mengganti barang {$barangLama['nama_barang']} (dikembalikan +{$oldJumlah}) menjadi {$barangBaru['nama_barang']} (keluar -{$newJumlah} {$barangBaru['satuan']}), tujuan: {$tujuan}.";
                }

                // Perbarui data transaksi barang keluar
                $stmtUpdTrx = $pdo->prepare("
                    UPDATE barang_keluar
                    SET tanggal_keluar = :tanggal_keluar,
                        jenis_barang_id = :jenis_barang_id,
                        jumlah = :jumlah,
                        tujuan = :tujuan,
                        keterangan = :keterangan
                    WHERE id = :id
                ");
                $stmtUpdTrx->execute([
                    ':tanggal_keluar'  => $tanggalKeluar,
                    ':jenis_barang_id' => $newJenisBarangId,
                    ':jumlah'          => $newJumlah,
                    ':tujuan'          => $tujuan,
                    ':keterangan'      => $keterangan !== '' ? $keterangan : null,
                    ':id'              => $trxId,
                ]);

                $pdo->commit();

                log_activity(
                    $pdo,
                    (int) $user['id'],
                    $user['nama_lengkap'],
                    $user['role'],
                    'Edit Barang Keluar',
                    $ketLog
                );

                set_flash('success', "Transaksi {$oldTrx['no_transaksi']} berhasil diperbarui dan stok telah disesuaikan secara otomatis.");
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                set_flash('danger', 'Gagal memperbarui transaksi barang keluar: ' . $e->getMessage());
            }
        }
        redirect($baseRoute);
    }

    // 3. HAPUS TRANSAKSI BARANG KELUAR (STOK OTOMATIS DIKEMBALIKAN)
    if ($action === 'delete') {
        $trxId = (int) ($_POST['id'] ?? 0);

        if ($trxId <= 0) {
            set_flash('danger', 'ID transaksi tidak valid.');
            redirect($baseRoute);
        }

        try {
            $pdo->beginTransaction();

            $stmtOld = $pdo->prepare("SELECT * FROM barang_keluar WHERE id = :id FOR UPDATE");
            $stmtOld->execute([':id' => $trxId]);
            $oldTrx = $stmtOld->fetch();

            if (!$oldTrx) {
                $pdo->rollBack();
                set_flash('danger', 'Data transaksi barang keluar tidak ditemukan.');
                redirect($baseRoute);
            }

            $stmtBarang = $pdo->prepare("
                SELECT id, kode_barang, nama_barang, satuan, stok_tersedia
                FROM jenis_barang
                WHERE id = :id
                FOR UPDATE
            ");
            $stmtBarang->execute([':id' => (int) $oldTrx['jenis_barang_id']]);
            $barang = $stmtBarang->fetch();

            if (!$barang) {
                $pdo->rollBack();
                set_flash('danger', 'Data barang terkait tidak ditemukan.');
                redirect($baseRoute);
            }

            $stokSekarang   = (int) $barang['stok_tersedia'];
            $jumlahKembali  = (int) $oldTrx['jumlah'];
            $stokSetelah    = $stokSekarang + $jumlahKembali;

            // Kembalikan stok lalu hapus transaksi
            $stmtUpdStok = $pdo->prepare("UPDATE jenis_barang SET stok_tersedia = :stok WHERE id = :id");
            $stmtUpdStok->execute([':stok' => $stokSetelah, ':id' => (int) $barang['id']]);

            $stmtDel = $pdo->prepare("DELETE FROM barang_keluar WHERE id = :id");
            $stmtDel->execute([':id' => $trxId]);

            $pdo->commit();

            log_activity(
                $pdo,
                (int) $user['id'],
                $user['nama_lengkap'],
                $user['role'],
                'Hapus Barang Keluar',
                "Menghapus transaksi {$oldTrx['no_transaksi']} ({$barang['nama_barang']} sejumlah {$jumlahKembali} {$barang['satuan']} untuk {$oldTrx['tujuan']}). Stok dikembalikan: {$stokSekarang} -> {$stokSetelah}."
            );

            set_flash('success', "Transaksi {$oldTrx['no_transaksi']} berhasil dihapus. Stok {$barang['nama_barang']} dikembalikan menjadi " . format_number($stokSetelah) . " {$barang['satuan']}.");
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Gagal menghapus transaksi barang keluar: ' . $e->getMessage());
        }
        redirect($baseRoute);
    }
}

// Ambil seluruh data barang untuk dropdown form & filter
$daftarBarang = $pdo->query("
    SELECT id, kode_barang, nama_barang, jenis_barang, merek, satuan, stok_tersedia, stok_minimum
    FROM jenis_barang
    ORDER BY nama_barang ASC
")->fetchAll();

// Parameter pencarian & filter
$search       = trim((string) ($_GET['q'] ?? ''));
$tanggalMulai = trim((string) ($_GET['tanggal_mulai'] ?? ''));
$tanggalAkhir = trim((string) ($_GET['tanggal_akhir'] ?? ''));
$filterBarang = (int) ($_GET['barang_id'] ?? 0);

$whereClauses = [];
$params       = [];

if ($search !== '') {
    $whereClauses[] = "(bk.no_transaksi LIKE :q1 OR bk.tujuan LIKE :q2 OR bk.keterangan LIKE :q3 OR jb.nama_barang LIKE :q4 OR jb.kode_barang LIKE :q5 OR u.nama_lengkap LIKE :q6)";
    $like           = '%' . $search . '%';
    $params[':q1']  = $like;
    $params[':q2']  = $like;
    $params[':q3']  = $like;
    $params[':q4']  = $like;
    $params[':q5']  = $like;
    $params[':q6']  = $like;
}

if ($tanggalMulai !== '' && is_valid_date_ymd($tanggalMulai)) {
    $whereClauses[]       = "bk.tanggal_keluar >= :tgl_mulai";
    $params[':tgl_mulai'] = $tanggalMulai;
}

if ($tanggalAkhir !== '' && is_valid_date_ymd($tanggalAkhir)) {
    $whereClauses[]       = "bk.tanggal_keluar <= :tgl_akhir";
    $params[':tgl_akhir'] = $tanggalAkhir;
}

if ($filterBarang > 0) {
    $whereClauses[]       = "bk.jenis_barang_id = :barang_id";
    $params[':barang_id'] = $filterBarang;
}

$sql = "
    SELECT bk.*,
           jb.kode_barang,
           jb.nama_barang,
           jb.jenis_barang,
           jb.merek,
           jb.satuan,
           jb.stok_tersedia,
           u.nama_lengkap AS nama_petugas
    FROM barang_keluar bk
    INNER JOIN jenis_barang jb ON jb.id = bk.jenis_barang_id
    INNER JOIN users u ON u.id = bk.user_id
";
if (!empty($whereClauses)) {
    $sql .= " WHERE " . implode(' AND ', $whereClauses);
}
$sql .= " ORDER BY bk.tanggal_keluar DESC, bk.id DESC";

$stmtList = $pdo->prepare($sql);
$stmtList->execute($params);
$transaksiList = $stmtList->fetchAll();

$totalUnitTampil = 0;
foreach ($transaksiList as $t) {
    $totalUnitTampil += (int) $t['jumlah'];
}

$today        = date('Y-m-d');
$previewNoTrx = generate_no_transaksi_keluar($pdo, $today);

$pageTitle   = 'Transaksi Barang Keluar';
$activeMenu  = 'barang_keluar';
$breadcrumbs = [
    ['label' => $isAdmin ? 'Transaksi Gudang' : 'Persediaan Gudang'],
    ['label' => 'Barang Keluar'],
];

require_once __DIR__ . '/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h5 class="fw-bold mb-1">Transaksi Barang Keluar</h5>
        <p class="text-muted small mb-0">
            Catat pengeluaran pelumas untuk operasional/unit alat berat. Sistem otomatis mengurangi stok dan menolak pengeluaran melebihi stok tersedia.
        </p>
    </div>
    <button type="button" class="btn btn-navy btn-sm px-3" data-bs-toggle="modal" data-bs-target="#modalTambahKeluar">
        <i class="bi bi-plus-circle me-1"></i> Tambah Barang Keluar
    </button>
</div>

<!-- Filter & Pencarian -->
<div class="card-erp mb-3">
    <div class="card-body py-3">
        <form method="GET" action="" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label for="q" class="form-label small fw-semibold mb-1">Cari Transaksi / Penerima</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                    <input type="text" class="form-control" id="q" name="q" value="<?= e($search); ?>" placeholder="No. transaksi, barang, tujuan...">
                </div>
            </div>
            <div class="col-md-2">
                <label for="tanggal_mulai" class="form-label small fw-semibold mb-1">Dari Tanggal</label>
                <input type="date" class="form-control form-control-sm" id="tanggal_mulai" name="tanggal_mulai" value="<?= e($tanggalMulai); ?>">
            </div>
            <div class="col-md-2">
                <label for="tanggal_akhir" class="form-label small fw-semibold mb-1">Sampai Tanggal</label>
                <input type="date" class="form-control form-control-sm" id="tanggal_akhir" name="tanggal_akhir" value="<?= e($tanggalAkhir); ?>">
            </div>
            <div class="col-md-3">
                <label for="barang_id" class="form-label small fw-semibold mb-1">Filter Nama Barang</label>
                <select class="form-select form-select-sm" id="barang_id" name="barang_id">
                    <option value="0">-- Semua Barang --</option>
                    <?php foreach ($daftarBarang as $brg): ?>
                        <option value="<?= (int) $brg['id']; ?>" <?= $filterBarang === (int) $brg['id'] ? 'selected' : ''; ?>>
                            [<?= e($brg['kode_barang']); ?>] <?= e($brg['nama_barang']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                    <i class="bi bi-funnel me-1"></i> Filter
                </button>
                <a href="<?= e(url($baseRoute)); ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Tabel Transaksi Barang Keluar -->
<div class="card-erp">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-semibold small">Daftar Transaksi Barang Keluar (<?= count($transaksiList); ?> transaksi)</span>
        <span class="badge bg-secondary bg-opacity-10 text-dark border">
            Total Keluar: <?= format_number($totalUnitTampil); ?> unit
        </span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover table-erp mb-0">
            <thead>
                <tr>
                    <th style="width: 45px;">No</th>
                    <th>No. Transaksi</th>
                    <th>Tanggal</th>
                    <th>Nama Barang</th>
                    <th class="text-end">Jumlah</th>
                    <th>Tujuan / Penerima</th>
                    <th>Petugas</th>
                    <th class="text-end" style="width: 150px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($transaksiList)): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">
                            Belum ada transaksi barang keluar yang sesuai dengan filter.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($transaksiList as $idx => $row): ?>
                        <tr>
                            <td><?= $idx + 1; ?></td>
                            <td>
                                <span class="fw-semibold text-primary text-nowrap"><?= e($row['no_transaksi']); ?></span>
                            </td>
                            <td class="text-nowrap"><?= e(format_date($row['tanggal_keluar'])); ?></td>
                            <td>
                                <div class="fw-semibold"><?= e($row['nama_barang']); ?></div>
                                <div class="text-muted small"><?= e($row['kode_barang']); ?> &bull; <?= e($row['merek']); ?></div>
                            </td>
                            <td class="text-end text-nowrap">
                                <span class="badge bg-danger bg-opacity-10 text-danger fs-6 fw-bold">
                                    -<?= format_number((int) $row['jumlah']); ?> <?= e($row['satuan']); ?>
                                </span>
                            </td>
                            <td>
                                <div class="fw-semibold small"><?= e($row['tujuan']); ?></div>
                                <?php if (!empty($row['keterangan'])): ?>
                                    <div class="text-muted text-truncate" style="max-width: 200px; font-size: 12px;">
                                        <?= e($row['keterangan']); ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="small"><?= e($row['nama_petugas']); ?></td>
                            <td class="text-end text-nowrap">
                                <!-- Tombol Detail -->
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-info btn-detail-keluar"
                                    title="Detail Transaksi"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalDetailKeluar"
                                    data-notrx="<?= e($row['no_transaksi']); ?>"
                                    data-tanggal="<?= e(format_date($row['tanggal_keluar'])); ?>"
                                    data-kode="<?= e($row['kode_barang']); ?>"
                                    data-nama="<?= e($row['nama_barang']); ?>"
                                    data-jenis="<?= e($row['jenis_barang']); ?>"
                                    data-merek="<?= e($row['merek']); ?>"
                                    data-jumlah="<?= format_number((int) $row['jumlah']); ?> <?= e($row['satuan']); ?>"
                                    data-stoknow="<?= format_number((int) $row['stok_tersedia']); ?> <?= e($row['satuan']); ?>"
                                    data-tujuan="<?= e($row['tujuan']); ?>"
                                    data-petugas="<?= e($row['nama_petugas']); ?>"
                                    data-ket="<?= e($row['keterangan'] ?: '-'); ?>"
                                    data-created="<?= e(format_datetime($row['created_at'])); ?>"
                                    data-updated="<?= e(format_datetime($row['updated_at'])); ?>"
                                >
                                    <i class="bi bi-eye"></i>
                                </button>

                                <!-- Tombol Edit -->
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-primary btn-edit-keluar"
                                    title="Edit Transaksi"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalEditKeluar"
                                    data-id="<?= (int) $row['id']; ?>"
                                    data-notrx="<?= e($row['no_transaksi']); ?>"
                                    data-tanggal="<?= e($row['tanggal_keluar']); ?>"
                                    data-barangid="<?= (int) $row['jenis_barang_id']; ?>"
                                    data-jumlah="<?= (int) $row['jumlah']; ?>"
                                    data-tujuan="<?= e($row['tujuan']); ?>"
                                    data-ket="<?= e($row['keterangan'] ?? ''); ?>"
                                >
                                    <i class="bi bi-pencil-square"></i>
                                </button>

                                <!-- Tombol Hapus -->
                                <form method="POST" action="" class="d-inline">
                                    <?= csrf_field(); ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $row['id']; ?>">
                                    <button
                                        type="submit"
                                        class="btn btn-sm btn-outline-danger"
                                        title="Hapus Transaksi"
                                        data-confirm="Hapus transaksi <?= e($row['no_transaksi']); ?>? Stok <?= e($row['nama_barang']); ?> akan otomatis dikembalikan sebesar <?= (int) $row['jumlah']; ?> <?= e($row['satuan']); ?>."
                                    >
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL TAMBAH BARANG KELUAR -->
<div class="modal fade" id="modalTambahKeluar" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="" class="modal-content" autocomplete="off">
            <?= csrf_field(); ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="bi bi-box-arrow-up me-2 text-danger"></i>Catat Transaksi Barang Keluar</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-light border small py-2 mb-3">
                    <i class="bi bi-shield-check me-1 text-primary"></i>
                    Nomor transaksi dibuat otomatis (contoh hari ini: <code><?= e($previewNoTrx); ?></code>).
                    Sistem akan menolak otomatis jika jumlah keluar melebihi stok tersedia.
                </div>

                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="add_tanggal" class="form-label small fw-semibold">Tanggal Keluar</label>
                        <input type="date" class="form-control" id="add_tanggal" name="tanggal_keluar" value="<?= e($today); ?>" required>
                    </div>
                    <div class="col-md-8">
                        <label for="add_barang" class="form-label small fw-semibold">Nama Barang (Oli / Grease)</label>
                        <select class="form-select" id="add_barang" name="jenis_barang_id" required>
                            <option value="">-- Pilih Barang --</option>
                            <?php foreach ($daftarBarang as $brg): ?>
                                <option
                                    value="<?= (int) $brg['id']; ?>"
                                    data-satuan="<?= e($brg['satuan']); ?>"
                                    data-stok="<?= (int) $brg['stok_tersedia']; ?>"
                                    data-min="<?= (int) $brg['stok_minimum']; ?>"
                                >
                                    [<?= e($brg['kode_barang']); ?>] <?= e($brg['nama_barang']); ?> - <?= e($brg['merek']); ?> (Tersedia: <?= format_number((int) $brg['stok_tersedia']); ?> <?= e($brg['satuan']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text" id="add_stok_info">Pilih barang untuk melihat stok tersedia saat ini.</div>
                    </div>
                    <div class="col-md-4">
                        <label for="add_jumlah" class="form-label small fw-semibold">Jumlah Keluar</label>
                        <div class="input-group">
                            <input type="number" class="form-control" id="add_jumlah" name="jumlah" min="1" required placeholder="0">
                            <span class="input-group-text bg-light" id="add_satuan_label">Unit</span>
                        </div>
                        <div class="form-text text-danger fw-semibold d-none" id="add_overstock_warn">
                            Melebihi stok tersedia! Transaksi akan ditolak sistem.
                        </div>
                    </div>
                    <div class="col-md-8">
                        <label for="add_tujuan" class="form-label small fw-semibold">Tujuan / Penerima Barang</label>
                        <input type="text" class="form-control" id="add_tujuan" name="tujuan" placeholder="Contoh: Workshop Alat Berat / Unit Excavator PC200 / Divisi Proyek" required maxlength="150">
                    </div>
                    <div class="col-12">
                        <label for="add_ket" class="form-label small fw-semibold">Keterangan <span class="text-muted fw-normal">(Opsional)</span></label>
                        <textarea class="form-control" id="add_ket" name="keterangan" rows="2" placeholder="Nomor Work Order, nama mekanik pengambil, atau keperluan servis..."></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-navy btn-sm">Simpan Transaksi</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL EDIT BARANG KELUAR -->
<div class="modal fade" id="modalEditKeluar" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="" class="modal-content" autocomplete="off">
            <?= csrf_field(); ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit_id">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2 text-primary"></i>Edit Transaksi Barang Keluar</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info small py-2 mb-3">
                    <i class="bi bi-arrow-repeat me-1"></i>
                    Mengubah barang atau jumlah keluar akan <strong>otomatis menyesuaikan stok barang</strong> dan tetap divalidasi agar stok tidak negatif.
                </div>

                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="edit_notrx" class="form-label small fw-semibold">No. Transaksi</label>
                        <input type="text" class="form-control bg-light fw-semibold" id="edit_notrx" readonly>
                    </div>
                    <div class="col-md-4">
                        <label for="edit_tanggal" class="form-label small fw-semibold">Tanggal Keluar</label>
                        <input type="date" class="form-control" id="edit_tanggal" name="tanggal_keluar" required>
                    </div>
                    <div class="col-md-4">
                        <label for="edit_jumlah" class="form-label small fw-semibold">Jumlah Keluar</label>
                        <div class="input-group">
                            <input type="number" class="form-control" id="edit_jumlah" name="jumlah" min="1" required>
                            <span class="input-group-text bg-light" id="edit_satuan_label">Unit</span>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label for="edit_barang" class="form-label small fw-semibold">Nama Barang</label>
                        <select class="form-select" id="edit_barang" name="jenis_barang_id" required>
                            <?php foreach ($daftarBarang as $brg): ?>
                                <option
                                    value="<?= (int) $brg['id']; ?>"
                                    data-satuan="<?= e($brg['satuan']); ?>"
                                    data-stok="<?= (int) $brg['stok_tersedia']; ?>"
                                >
                                    [<?= e($brg['kode_barang']); ?>] <?= e($brg['nama_barang']); ?> (Tersedia: <?= format_number((int) $brg['stok_tersedia']); ?> <?= e($brg['satuan']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="edit_tujuan" class="form-label small fw-semibold">Tujuan / Penerima Barang</label>
                        <input type="text" class="form-control" id="edit_tujuan" name="tujuan" required maxlength="150">
                    </div>
                    <div class="col-12">
                        <label for="edit_ket" class="form-label small fw-semibold">Keterangan</label>
                        <textarea class="form-control" id="edit_ket" name="keterangan" rows="2"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-navy btn-sm">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL DETAIL BARANG KELUAR -->
<div class="modal fade" id="modalDetailKeluar" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="bi bi-info-circle me-2 text-info"></i>Detail Transaksi Barang Keluar</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="badge bg-primary fs-6" id="det_notrx"></span>
                    <span class="badge bg-danger" id="det_jumlah_badge"></span>
                </div>
                <table class="table table-sm table-bordered small mb-0">
                    <tr><th class="bg-light" style="width: 40%;">Tanggal Keluar</th><td id="det_tanggal"></td></tr>
                    <tr><th class="bg-light">Kode & Nama Barang</th><td id="det_barang"></td></tr>
                    <tr><th class="bg-light">Jenis / Merek</th><td id="det_jenis_merek"></td></tr>
                    <tr><th class="bg-light">Stok Barang Saat Ini</th><td class="fw-bold" id="det_stoknow"></td></tr>
                    <tr><th class="bg-light">Tujuan / Penerima</th><td id="det_tujuan"></td></tr>
                    <tr><th class="bg-light">Petugas Pencatat</th><td id="det_petugas"></td></tr>
                    <tr><th class="bg-light">Keterangan</th><td id="det_ket"></td></tr>
                    <tr><th class="bg-light">Dicatat Pada</th><td id="det_created"></td></tr>
                    <tr><th class="bg-light">Terakhir Diperbarui</th><td id="det_updated"></td></tr>
                </table>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
document.addEventListener('DOMContentLoaded', function () {
    const addBarang = document.getElementById('add_barang');
    const addJumlah = document.getElementById('add_jumlah');
    const addSatuanLabel = document.getElementById('add_satuan_label');
    const addStokInfo = document.getElementById('add_stok_info');
    const addOverstockWarn = document.getElementById('add_overstock_warn');

    function checkAddStockPreview() {
        if (!addBarang) return;
        const opt = addBarang.options[addBarang.selectedIndex];
        const satuan = opt ? (opt.dataset.satuan || 'Unit') : 'Unit';
        const stokStr = opt ? opt.dataset.stok : '';
        addSatuanLabel.textContent = satuan;

        if (stokStr !== undefined && stokStr !== '') {
            const stok = parseInt(stokStr, 10);
            const qty = parseInt(addJumlah.value || '0', 10);
            addStokInfo.textContent = 'Stok tersedia saat ini: ' + stok.toLocaleString('id-ID') + ' ' + satuan + '.';

            if (qty > stok) {
                addOverstockWarn.classList.remove('d-none');
            } else {
                addOverstockWarn.classList.add('d-none');
            }
        } else {
            addStokInfo.textContent = 'Pilih barang untuk melihat stok tersedia saat ini.';
            addOverstockWarn.classList.add('d-none');
        }
    }

    if (addBarang) addBarang.addEventListener('change', checkAddStockPreview);
    if (addJumlah) addJumlah.addEventListener('input', checkAddStockPreview);

    const editBarang = document.getElementById('edit_barang');
    const editSatuanLabel = document.getElementById('edit_satuan_label');

    function syncEditSatuan() {
        if (!editBarang) return;
        const opt = editBarang.options[editBarang.selectedIndex];
        editSatuanLabel.textContent = opt ? (opt.dataset.satuan || 'Unit') : 'Unit';
    }

    if (editBarang) {
        editBarang.addEventListener('change', syncEditSatuan);
    }

    document.querySelectorAll('.btn-edit-keluar').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('edit_id').value = btn.dataset.id || '';
            document.getElementById('edit_notrx').value = btn.dataset.notrx || '';
            document.getElementById('edit_tanggal').value = btn.dataset.tanggal || '';
            document.getElementById('edit_barang').value = btn.dataset.barangid || '';
            document.getElementById('edit_jumlah').value = btn.dataset.jumlah || '';
            document.getElementById('edit_tujuan').value = btn.dataset.tujuan || '';
            document.getElementById('edit_ket').value = btn.dataset.ket || '';
            syncEditSatuan();
        });
    });

    document.querySelectorAll('.btn-detail-keluar').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('det_notrx').textContent = btn.dataset.notrx || '';
            document.getElementById('det_jumlah_badge').textContent = '-' + (btn.dataset.jumlah || '');
            document.getElementById('det_tanggal').textContent = btn.dataset.tanggal || '-';
            document.getElementById('det_barang').textContent = '[' + (btn.dataset.kode || '') + '] ' + (btn.dataset.nama || '');
            document.getElementById('det_jenis_merek').textContent = (btn.dataset.jenis || '') + ' / ' + (btn.dataset.merek || '');
            document.getElementById('det_stoknow').textContent = btn.dataset.stoknow || '-';
            document.getElementById('det_tujuan').textContent = btn.dataset.tujuan || '-';
            document.getElementById('det_petugas').textContent = btn.dataset.petugas || '-';
            document.getElementById('det_ket').textContent = btn.dataset.ket || '-';
            document.getElementById('det_created').textContent = btn.dataset.created || '-';
            document.getElementById('det_updated').textContent = btn.dataset.updated || '-';
        });
    });
});
</script>
HTML;

require_once __DIR__ . '/footer.php';