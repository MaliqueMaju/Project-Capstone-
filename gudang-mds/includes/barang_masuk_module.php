<?php
/** @var PDO $pdo */
/** @var array $user */
/** @var string $baseRoute */

$isAdmin = ($user['role'] === 'admin');

/**
 * Validasi format tanggal YYYY-MM-DD yang benar-benar valid di kalender.
 */
function is_valid_date_ymd(string $date): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}

/**
 * Membuat nomor transaksi barang masuk otomatis & unik (BM-YYYYMMDD-0001).
 */
function generate_no_transaksi_masuk(PDO $pdo, string $tanggalMasuk): string
{
    $datePart = date('Ymd', strtotime($tanggalMasuk));
    $prefix   = 'BM-' . $datePart . '-';

    $stmt = $pdo->prepare("SELECT no_transaksi FROM barang_masuk WHERE no_transaksi LIKE :prefix");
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
    $cekStmt = $pdo->prepare("SELECT COUNT(*) FROM barang_masuk WHERE no_transaksi = :no");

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

    // 1. TAMBAH TRANSAKSI BARANG MASUK
    if ($action === 'create') {
        $tanggalMasuk  = trim((string) ($_POST['tanggal_masuk'] ?? ''));
        $jenisBarangId = filter_var($_POST['jenis_barang_id'] ?? '', FILTER_VALIDATE_INT);
        $jumlah        = filter_var($_POST['jumlah'] ?? '', FILTER_VALIDATE_INT);
        $supplier      = trim((string) ($_POST['supplier'] ?? ''));
        $keterangan    = trim((string) ($_POST['keterangan'] ?? ''));

        if (!is_valid_date_ymd($tanggalMasuk)) {
            set_flash('danger', 'Tanggal masuk tidak valid.');
        } elseif ($jenisBarangId === false || $jenisBarangId <= 0) {
            set_flash('danger', 'Silakan pilih jenis barang terlebih dahulu.');
        } elseif ($jumlah === false || $jumlah <= 0) {
            set_flash('danger', 'Jumlah barang masuk harus berupa angka bulat lebih dari 0.');
        } elseif ($supplier === '') {
            set_flash('danger', 'Asal barang / nama supplier wajib diisi.');
        } else {
            try {
                $pdo->beginTransaction();

                // Kunci baris barang yang dipilih agar perubahan stok konsisten
                $stmtBarang = $pdo->prepare("
                    SELECT id, kode_barang, nama_barang, satuan, stok_tersedia
                    FROM jenis_barang
                    WHERE id = :id
                    FOR UPDATE
                ");
                $stmtBarang->execute([':id' => $jenisBarangId]);
                $barang = $stmtBarang->fetch();

                if (!$barang) {
                    $pdo->rollBack();
                    set_flash('danger', 'Data barang yang dipilih tidak ditemukan.');
                    redirect($baseRoute);
                }

                $noTransaksi = generate_no_transaksi_masuk($pdo, $tanggalMasuk);
                $stokLama    = (int) $barang['stok_tersedia'];
                $stokBaru    = $stokLama + (int) $jumlah;

                // Simpan transaksi barang masuk
                $stmtIns = $pdo->prepare("
                    INSERT INTO barang_masuk
                        (no_transaksi, tanggal_masuk, jenis_barang_id, jumlah, supplier, keterangan, user_id)
                    VALUES
                        (:no_transaksi, :tanggal_masuk, :jenis_barang_id, :jumlah, :supplier, :keterangan, :user_id)
                ");
                $stmtIns->execute([
                    ':no_transaksi'    => $noTransaksi,
                    ':tanggal_masuk'   => $tanggalMasuk,
                    ':jenis_barang_id' => $jenisBarangId,
                    ':jumlah'          => (int) $jumlah,
                    ':supplier'        => $supplier,
                    ':keterangan'      => $keterangan !== '' ? $keterangan : null,
                    ':user_id'         => (int) $user['id'],
                ]);

                // Tambah stok barang secara otomatis
                $stmtUpdStok = $pdo->prepare("
                    UPDATE jenis_barang
                    SET stok_tersedia = :stok_baru
                    WHERE id = :id
                ");
                $stmtUpdStok->execute([
                    ':stok_baru' => $stokBaru,
                    ':id'        => $jenisBarangId,
                ]);

                $pdo->commit();

                log_activity(
                    $pdo,
                    (int) $user['id'],
                    $user['nama_lengkap'],
                    $user['role'],
                    'Barang Masuk',
                    "Mencatat transaksi {$noTransaksi}: [{$barang['kode_barang']}] {$barang['nama_barang']} sebanyak {$jumlah} {$barang['satuan']} dari {$supplier} (stok: {$stokLama} -> {$stokBaru})."
                );

                set_flash('success', "Transaksi {$noTransaksi} berhasil disimpan. Stok {$barang['nama_barang']} bertambah menjadi " . format_number($stokBaru) . " {$barang['satuan']}.");
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                set_flash('danger', 'Gagal mencatat transaksi barang masuk: ' . $e->getMessage());
            }
        }
        redirect($baseRoute);
    }

    // 2. EDIT TRANSAKSI BARANG MASUK (DENGAN PENYESUAIAN STOK OTOMATIS)
    if ($action === 'update') {
        $trxId            = (int) ($_POST['id'] ?? 0);
        $tanggalMasuk     = trim((string) ($_POST['tanggal_masuk'] ?? ''));
        $newJenisBarangId = filter_var($_POST['jenis_barang_id'] ?? '', FILTER_VALIDATE_INT);
        $newJumlah        = filter_var($_POST['jumlah'] ?? '', FILTER_VALIDATE_INT);
        $supplier         = trim((string) ($_POST['supplier'] ?? ''));
        $keterangan       = trim((string) ($_POST['keterangan'] ?? ''));

        if ($trxId <= 0 || !is_valid_date_ymd($tanggalMasuk)) {
            set_flash('danger', 'Data transaksi atau tanggal masuk tidak valid.');
        } elseif ($newJenisBarangId === false || $newJenisBarangId <= 0) {
            set_flash('danger', 'Silakan pilih jenis barang terlebih dahulu.');
        } elseif ($newJumlah === false || $newJumlah <= 0) {
            set_flash('danger', 'Jumlah barang masuk harus berupa angka bulat lebih dari 0.');
        } elseif ($supplier === '') {
            set_flash('danger', 'Asal barang / nama supplier wajib diisi.');
        } else {
            try {
                $pdo->beginTransaction();

                // Kunci transaksi lama
                $stmtOldTrx = $pdo->prepare("SELECT * FROM barang_masuk WHERE id = :id FOR UPDATE");
                $stmtOldTrx->execute([':id' => $trxId]);
                $oldTrx = $stmtOldTrx->fetch();

                if (!$oldTrx) {
                    $pdo->rollBack();
                    set_flash('danger', 'Data transaksi barang masuk tidak ditemukan.');
                    redirect($baseRoute);
                }

                $oldJenisBarangId = (int) $oldTrx['jenis_barang_id'];
                $oldJumlah        = (int) $oldTrx['jumlah'];
                $newJenisBarangId = (int) $newJenisBarangId;
                $newJumlah        = (int) $newJumlah;

                if ($oldJenisBarangId === $newJenisBarangId) {
                    // Barang tetap sama: sesuaikan selisih stok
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
                    $stokSetelah  = $stokSekarang - $oldJumlah + $newJumlah;

                    if ($stokSetelah < 0) {
                        $pdo->rollBack();
                        set_flash(
                            'danger',
                            "Perubahan ditolak! Mengubah jumlah dari {$oldJumlah} menjadi {$newJumlah} akan membuat stok {$barang['nama_barang']} bernilai negatif ({$stokSetelah} {$barang['satuan']}) karena sebagian stok sudah terpakai."
                        );
                        redirect($baseRoute);
                    }

                    $stmtUpdStok = $pdo->prepare("UPDATE jenis_barang SET stok_tersedia = :stok WHERE id = :id");
                    $stmtUpdStok->execute([':stok' => $stokSetelah, ':id' => $oldJenisBarangId]);

                    $ketLog = "Mengedit transaksi {$oldTrx['no_transaksi']} ({$barang['nama_barang']}): jumlah {$oldJumlah} -> {$newJumlah} {$barang['satuan']}, supplier: {$supplier} (stok: {$stokSekarang} -> {$stokSetelah}).";
                } else {
                    // Barang diganti: kunci kedua barang berurutan berdasarkan ID untuk mencegah deadlock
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

                    $stokLamaSetelah = (int) $barangLama['stok_tersedia'] - $oldJumlah;
                    if ($stokLamaSetelah < 0) {
                        $pdo->rollBack();
                        set_flash(
                            'danger',
                            "Penggantian barang ditolak! Stok {$barangLama['nama_barang']} saat ini (" . format_number((int) $barangLama['stok_tersedia']) . " {$barangLama['satuan']}) lebih kecil dari jumlah transaksi lama ({$oldJumlah}) sehingga tidak dapat ditarik kembali."
                        );
                        redirect($baseRoute);
                    }

                    $stokBaruSetelah = (int) $barangBaru['stok_tersedia'] + $newJumlah;

                    $stmtUpd = $pdo->prepare("UPDATE jenis_barang SET stok_tersedia = :stok WHERE id = :id");
                    $stmtUpd->execute([':stok' => $stokLamaSetelah, ':id' => $oldJenisBarangId]);
                    $stmtUpd->execute([':stok' => $stokBaruSetelah, ':id' => $newJenisBarangId]);

                    $ketLog = "Mengedit transaksi {$oldTrx['no_transaksi']}: mengganti barang {$barangLama['nama_barang']} (-{$oldJumlah}) menjadi {$barangBaru['nama_barang']} (+{$newJumlah} {$barangBaru['satuan']}), supplier: {$supplier}.";
                }

                // Perbarui data transaksi barang masuk
                $stmtUpdTrx = $pdo->prepare("
                    UPDATE barang_masuk
                    SET tanggal_masuk = :tanggal_masuk,
                        jenis_barang_id = :jenis_barang_id,
                        jumlah = :jumlah,
                        supplier = :supplier,
                        keterangan = :keterangan
                    WHERE id = :id
                ");
                $stmtUpdTrx->execute([
                    ':tanggal_masuk'   => $tanggalMasuk,
                    ':jenis_barang_id' => $newJenisBarangId,
                    ':jumlah'          => $newJumlah,
                    ':supplier'        => $supplier,
                    ':keterangan'      => $keterangan !== '' ? $keterangan : null,
                    ':id'              => $trxId,
                ]);

                $pdo->commit();

                log_activity(
                    $pdo,
                    (int) $user['id'],
                    $user['nama_lengkap'],
                    $user['role'],
                    'Edit Barang Masuk',
                    $ketLog
                );

                set_flash('success', "Transaksi {$oldTrx['no_transaksi']} berhasil diperbarui dan stok telah disesuaikan secara otomatis.");
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                set_flash('danger', 'Gagal memperbarui transaksi barang masuk: ' . $e->getMessage());
            }
        }
        redirect($baseRoute);
    }

    // 3. HAPUS TRANSAKSI BARANG MASUK (DENGAN PENGURANGAN STOK OTOMATIS)
    if ($action === 'delete') {
        $trxId = (int) ($_POST['id'] ?? 0);

        if ($trxId <= 0) {
            set_flash('danger', 'ID transaksi tidak valid.');
            redirect($baseRoute);
        }

        try {
            $pdo->beginTransaction();

            $stmtOld = $pdo->prepare("SELECT * FROM barang_masuk WHERE id = :id FOR UPDATE");
            $stmtOld->execute([':id' => $trxId]);
            $oldTrx = $stmtOld->fetch();

            if (!$oldTrx) {
                $pdo->rollBack();
                set_flash('danger', 'Data transaksi barang masuk tidak ditemukan.');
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

            $stokSekarang = (int) $barang['stok_tersedia'];
            $jumlahHapus  = (int) $oldTrx['jumlah'];
            $stokSetelah  = $stokSekarang - $jumlahHapus;

            if ($stokSetelah < 0) {
                $pdo->rollBack();
                set_flash(
                    'danger',
                    "Transaksi {$oldTrx['no_transaksi']} tidak dapat dihapus karena stok {$barang['nama_barang']} saat ini ({$stokSekarang} {$barang['satuan']}) lebih kecil dari jumlah masuk ({$jumlahHapus} {$barang['satuan']}). Sebagian stok sudah digunakan pada Barang Keluar."
                );
                redirect($baseRoute);
            }

            // Kurangi stok kembali lalu hapus transaksi
            $stmtUpdStok = $pdo->prepare("UPDATE jenis_barang SET stok_tersedia = :stok WHERE id = :id");
            $stmtUpdStok->execute([':stok' => $stokSetelah, ':id' => (int) $barang['id']]);

            $stmtDel = $pdo->prepare("DELETE FROM barang_masuk WHERE id = :id");
            $stmtDel->execute([':id' => $trxId]);

            $pdo->commit();

            log_activity(
                $pdo,
                (int) $user['id'],
                $user['nama_lengkap'],
                $user['role'],
                'Hapus Barang Masuk',
                "Menghapus transaksi {$oldTrx['no_transaksi']} ({$barang['nama_barang']} sejumlah {$jumlahHapus} {$barang['satuan']} dari {$oldTrx['supplier']}). Stok disesuaikan: {$stokSekarang} -> {$stokSetelah}."
            );

            set_flash('success', "Transaksi {$oldTrx['no_transaksi']} berhasil dihapus. Stok {$barang['nama_barang']} disesuaikan menjadi " . format_number($stokSetelah) . " {$barang['satuan']}.");
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Gagal menghapus transaksi barang masuk: ' . $e->getMessage());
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
$search        = trim((string) ($_GET['q'] ?? ''));
$tanggalMulai  = trim((string) ($_GET['tanggal_mulai'] ?? ''));
$tanggalAkhir  = trim((string) ($_GET['tanggal_akhir'] ?? ''));
$filterBarang  = (int) ($_GET['barang_id'] ?? 0);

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

if ($tanggalMulai !== '' && is_valid_date_ymd($tanggalMulai)) {
    $whereClauses[]       = "bm.tanggal_masuk >= :tgl_mulai";
    $params[':tgl_mulai'] = $tanggalMulai;
}

if ($tanggalAkhir !== '' && is_valid_date_ymd($tanggalAkhir)) {
    $whereClauses[]       = "bm.tanggal_masuk <= :tgl_akhir";
    $params[':tgl_akhir'] = $tanggalAkhir;
}

if ($filterBarang > 0) {
    $whereClauses[]       = "bm.jenis_barang_id = :barang_id";
    $params[':barang_id'] = $filterBarang;
}

$sql = "
    SELECT bm.*,
           jb.kode_barang,
           jb.nama_barang,
           jb.jenis_barang,
           jb.merek,
           jb.satuan,
           jb.stok_tersedia,
           u.nama_lengkap AS nama_petugas
    FROM barang_masuk bm
    INNER JOIN jenis_barang jb ON jb.id = bm.jenis_barang_id
    INNER JOIN users u ON u.id = bm.user_id
";
if (!empty($whereClauses)) {
    $sql .= " WHERE " . implode(' AND ', $whereClauses);
}
$sql .= " ORDER BY bm.tanggal_masuk DESC, bm.id DESC";

$stmtList = $pdo->prepare($sql);
$stmtList->execute($params);
$transaksiList = $stmtList->fetchAll();

$totalUnitTampil = 0;
foreach ($transaksiList as $t) {
    $totalUnitTampil += (int) $t['jumlah'];
}

$today         = date('Y-m-d');
$previewNoTrx  = generate_no_transaksi_masuk($pdo, $today);

$pageTitle   = 'Transaksi Barang Masuk';
$activeMenu  = 'barang_masuk';
$breadcrumbs = [
    ['label' => $isAdmin ? 'Transaksi Gudang' : 'Persediaan Gudang'],
    ['label' => 'Barang Masuk'],
];

require_once __DIR__ . '/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h5 class="fw-bold mb-1">Transaksi Barang Masuk</h5>
        <p class="text-muted small mb-0">
            Catat penerimaan pelumas dari supplier. Setiap transaksi otomatis menambah stok tersedia secara konsisten.
        </p>
    </div>
    <button type="button" class="btn btn-navy btn-sm px-3" data-bs-toggle="modal" data-bs-target="#modalTambahMasuk">
        <i class="bi bi-plus-circle me-1"></i> Tambah Barang Masuk
    </button>
</div>

<!-- Filter & Pencarian -->
<div class="card-erp mb-3">
    <div class="card-body py-3">
        <form method="GET" action="" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label for="q" class="form-label small fw-semibold mb-1">Cari Transaksi / Supplier</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                    <input type="text" class="form-control" id="q" name="q" value="<?= e($search); ?>" placeholder="No. transaksi, barang, supplier...">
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

<!-- Tabel Transaksi Barang Masuk -->
<div class="card-erp">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-semibold small">Daftar Transaksi Barang Masuk (<?= count($transaksiList); ?> transaksi)</span>
        <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">
            Total Masuk: <?= format_number($totalUnitTampil); ?> unit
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
                    <th>Supplier / Asal</th>
                    <th>Petugas</th>
                    <th class="text-end" style="width: 150px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($transaksiList)): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">
                            Belum ada transaksi barang masuk yang sesuai dengan filter.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($transaksiList as $idx => $row): ?>
                        <tr>
                            <td><?= $idx + 1; ?></td>
                            <td>
                                <span class="fw-semibold text-primary text-nowrap"><?= e($row['no_transaksi']); ?></span>
                            </td>
                            <td class="text-nowrap"><?= e(format_date($row['tanggal_masuk'])); ?></td>
                            <td>
                                <div class="fw-semibold"><?= e($row['nama_barang']); ?></div>
                                <div class="text-muted small"><?= e($row['kode_barang']); ?> &bull; <?= e($row['merek']); ?></div>
                            </td>
                            <td class="text-end text-nowrap">
                                <span class="badge bg-success bg-opacity-10 text-success fs-6 fw-bold">
                                    +<?= format_number((int) $row['jumlah']); ?> <?= e($row['satuan']); ?>
                                </span>
                            </td>
                            <td>
                                <div class="fw-semibold small"><?= e($row['supplier']); ?></div>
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
                                    class="btn btn-sm btn-outline-info btn-detail-masuk"
                                    title="Detail Transaksi"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalDetailMasuk"
                                    data-notrx="<?= e($row['no_transaksi']); ?>"
                                    data-tanggal="<?= e(format_date($row['tanggal_masuk'])); ?>"
                                    data-kode="<?= e($row['kode_barang']); ?>"
                                    data-nama="<?= e($row['nama_barang']); ?>"
                                    data-jenis="<?= e($row['jenis_barang']); ?>"
                                    data-merek="<?= e($row['merek']); ?>"
                                    data-jumlah="<?= format_number((int) $row['jumlah']); ?> <?= e($row['satuan']); ?>"
                                    data-stoknow="<?= format_number((int) $row['stok_tersedia']); ?> <?= e($row['satuan']); ?>"
                                    data-supplier="<?= e($row['supplier']); ?>"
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
                                    class="btn btn-sm btn-outline-primary btn-edit-masuk"
                                    title="Edit Transaksi"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalEditMasuk"
                                    data-id="<?= (int) $row['id']; ?>"
                                    data-notrx="<?= e($row['no_transaksi']); ?>"
                                    data-tanggal="<?= e($row['tanggal_masuk']); ?>"
                                    data-barangid="<?= (int) $row['jenis_barang_id']; ?>"
                                    data-jumlah="<?= (int) $row['jumlah']; ?>"
                                    data-supplier="<?= e($row['supplier']); ?>"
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
                                        data-confirm="Hapus transaksi <?= e($row['no_transaksi']); ?>? Stok <?= e($row['nama_barang']); ?> akan otomatis dikurangi sebesar <?= (int) $row['jumlah']; ?> <?= e($row['satuan']); ?>."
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

<!-- MODAL TAMBAH BARANG MASUK -->
<div class="modal fade" id="modalTambahMasuk" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="" class="modal-content" autocomplete="off">
            <?= csrf_field(); ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="bi bi-box-arrow-in-down me-2 text-success"></i>Catat Transaksi Barang Masuk</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-light border small py-2 mb-3">
                    <i class="bi bi-receipt me-1 text-primary"></i>
                    Nomor transaksi dibuat otomatis (contoh hari ini: <code><?= e($previewNoTrx); ?></code>).
                    Petugas pencatat: <strong><?= e($user['nama_lengkap']); ?></strong>.
                </div>

                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="add_tanggal" class="form-label small fw-semibold">Tanggal Masuk</label>
                        <input type="date" class="form-control" id="add_tanggal" name="tanggal_masuk" value="<?= e($today); ?>" required>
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
                                >
                                    [<?= e($brg['kode_barang']); ?>] <?= e($brg['nama_barang']); ?> - <?= e($brg['merek']); ?> (Stok: <?= format_number((int) $brg['stok_tersedia']); ?> <?= e($brg['satuan']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text" id="add_stok_info">Pilih barang untuk melihat stok tersedia saat ini.</div>
                    </div>
                    <div class="col-md-4">
                        <label for="add_jumlah" class="form-label small fw-semibold">Jumlah Masuk</label>
                        <div class="input-group">
                            <input type="number" class="form-control" id="add_jumlah" name="jumlah" min="1" required placeholder="0">
                            <span class="input-group-text bg-light" id="add_satuan_label">Unit</span>
                        </div>
                    </div>
                    <div class="col-md-8">
                        <label for="add_supplier" class="form-label small fw-semibold">Asal Barang / Supplier</label>
                        <input type="text" class="form-control" id="add_supplier" name="supplier" placeholder="Contoh: PT Pertamina Lubricants / Distributor Shell" required maxlength="150">
                    </div>
                    <div class="col-12">
                        <label for="add_ket" class="form-label small fw-semibold">Keterangan <span class="text-muted fw-normal">(Opsional)</span></label>
                        <textarea class="form-control" id="add_ket" name="keterangan" rows="2" placeholder="Nomor surat jalan, nomor PO, atau catatan penerimaan gudang..."></textarea>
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

<!-- MODAL EDIT BARANG MASUK -->
<div class="modal fade" id="modalEditMasuk" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="" class="modal-content" autocomplete="off">
            <?= csrf_field(); ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit_id">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2 text-primary"></i>Edit Transaksi Barang Masuk</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info small py-2 mb-3">
                    <i class="bi bi-arrow-repeat me-1"></i>
                    Mengubah barang atau jumlah masuk akan <strong>otomatis menyesuaikan stok barang</strong> terkait di database.
                </div>

                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="edit_notrx" class="form-label small fw-semibold">No. Transaksi</label>
                        <input type="text" class="form-control bg-light fw-semibold" id="edit_notrx" readonly>
                    </div>
                    <div class="col-md-4">
                        <label for="edit_tanggal" class="form-label small fw-semibold">Tanggal Masuk</label>
                        <input type="date" class="form-control" id="edit_tanggal" name="tanggal_masuk" required>
                    </div>
                    <div class="col-md-4">
                        <label for="edit_jumlah" class="form-label small fw-semibold">Jumlah Masuk</label>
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
                                    [<?= e($brg['kode_barang']); ?>] <?= e($brg['nama_barang']); ?> (Stok: <?= format_number((int) $brg['stok_tersedia']); ?> <?= e($brg['satuan']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="edit_supplier" class="form-label small fw-semibold">Asal Barang / Supplier</label>
                        <input type="text" class="form-control" id="edit_supplier" name="supplier" required maxlength="150">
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

<!-- MODAL DETAIL BARANG MASUK -->
<div class="modal fade" id="modalDetailMasuk" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="bi bi-info-circle me-2 text-info"></i>Detail Transaksi Barang Masuk</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="badge bg-primary fs-6" id="det_notrx"></span>
                    <span class="badge bg-success" id="det_jumlah_badge"></span>
                </div>
                <table class="table table-sm table-bordered small mb-0">
                    <tr><th class="bg-light" style="width: 40%;">Tanggal Masuk</th><td id="det_tanggal"></td></tr>
                    <tr><th class="bg-light">Kode & Nama Barang</th><td id="det_barang"></td></tr>
                    <tr><th class="bg-light">Jenis / Merek</th><td id="det_jenis_merek"></td></tr>
                    <tr><th class="bg-light">Stok Barang Saat Ini</th><td class="fw-bold" id="det_stoknow"></td></tr>
                    <tr><th class="bg-light">Supplier / Asal</th><td id="det_supplier"></td></tr>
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
    // Tampilkan satuan & stok otomatis saat memilih barang di modal Tambah
    const addBarang = document.getElementById('add_barang');
    const addSatuanLabel = document.getElementById('add_satuan_label');
    const addStokInfo = document.getElementById('add_stok_info');

    if (addBarang) {
        addBarang.addEventListener('change', function () {
            const opt = addBarang.options[addBarang.selectedIndex];
            const satuan = opt ? (opt.dataset.satuan || 'Unit') : 'Unit';
            const stok = opt ? opt.dataset.stok : '';
            addSatuanLabel.textContent = satuan;
            if (stok !== undefined && stok !== '') {
                addStokInfo.textContent = 'Stok tersedia saat ini: ' + Number(stok).toLocaleString('id-ID') + ' ' + satuan + '.';
            } else {
                addStokInfo.textContent = 'Pilih barang untuk melihat stok tersedia saat ini.';
            }
        });
    }

    // Update label satuan saat mengganti barang di modal Edit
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

    // Isi data ke modal Edit
    document.querySelectorAll('.btn-edit-masuk').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('edit_id').value = btn.dataset.id || '';
            document.getElementById('edit_notrx').value = btn.dataset.notrx || '';
            document.getElementById('edit_tanggal').value = btn.dataset.tanggal || '';
            document.getElementById('edit_barang').value = btn.dataset.barangid || '';
            document.getElementById('edit_jumlah').value = btn.dataset.jumlah || '';
            document.getElementById('edit_supplier').value = btn.dataset.supplier || '';
            document.getElementById('edit_ket').value = btn.dataset.ket || '';
            syncEditSatuan();
        });
    });

    // Isi data ke modal Detail
    document.querySelectorAll('.btn-detail-masuk').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('det_notrx').textContent = btn.dataset.notrx || '';
            document.getElementById('det_jumlah_badge').textContent = '+' + (btn.dataset.jumlah || '');
            document.getElementById('det_tanggal').textContent = btn.dataset.tanggal || '-';
            document.getElementById('det_barang').textContent = '[' + (btn.dataset.kode || '') + '] ' + (btn.dataset.nama || '');
            document.getElementById('det_jenis_merek').textContent = (btn.dataset.jenis || '') + ' / ' + (btn.dataset.merek || '');
            document.getElementById('det_stoknow').textContent = btn.dataset.stoknow || '-';
            document.getElementById('det_supplier').textContent = btn.dataset.supplier || '-';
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