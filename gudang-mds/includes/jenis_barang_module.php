<?php
/** @var PDO $pdo */
/** @var array $user */
/** @var string $baseRoute */

$isAdmin  = ($user['role'] === 'admin');
$settings = get_app_settings($pdo);
$defaultMinStock = max(0, (int) ($settings['default_min_stock'] ?? 10));

/**
 * Membuat kode barang otomatis yang unik (OLI-0001 untuk Oli, GRS-0001 untuk Grease).
 */
function generate_kode_barang(PDO $pdo, string $jenisBarang): string
{
    $prefix = (stripos($jenisBarang, 'grease') !== false) ? 'GRS' : 'OLI';

    $stmt = $pdo->prepare("SELECT kode_barang FROM jenis_barang WHERE kode_barang LIKE :prefix");
    $stmt->execute([':prefix' => $prefix . '-%']);
    $existingCodes = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $maxNumber = 0;
    foreach ($existingCodes as $code) {
        if (preg_match('/^' . preg_quote($prefix, '/') . '-(\d+)$/', (string) $code, $matches)) {
            $num = (int) $matches[1];
            if ($num > $maxNumber) {
                $maxNumber = $num;
            }
        }
    }

    $nextNumber = $maxNumber + 1;

    // Pastikan benar-benar belum ada di database
    $cekStmt = $pdo->prepare("SELECT COUNT(*) FROM jenis_barang WHERE kode_barang = :kode");
    do {
        $candidate = sprintf('%s-%04d', $prefix, $nextNumber);
        $cekStmt->execute([':kode' => $candidate]);
        $exists = ((int) $cekStmt->fetchColumn() > 0);
        if ($exists) {
            $nextNumber++;
        }
    } while ($exists);

    return $candidate;
}

// Proses aksi form (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Token keamanan tidak valid. Silakan coba lagi.');
        redirect($baseRoute);
    }

    $action = (string) ($_POST['action'] ?? '');

    // 1. TAMBAH DATA JENIS BARANG (Admin & Admin Gudang)
    if ($action === 'create') {
        $namaBarang  = trim((string) ($_POST['nama_barang'] ?? ''));
        $jenisBarang = trim((string) ($_POST['jenis_barang'] ?? ''));
        $merek       = trim((string) ($_POST['merek'] ?? ''));
        $satuan      = trim((string) ($_POST['satuan'] ?? ''));
        $keterangan  = trim((string) ($_POST['keterangan'] ?? ''));

        // Hanya Admin yang boleh mengatur batas minimum; Admin Gudang otomatis pakai default sistem
        $stokMinimum = $defaultMinStock;
        $validMin    = true;
        if ($isAdmin) {
            $parsedMin = filter_var($_POST['stok_minimum'] ?? '', FILTER_VALIDATE_INT);
            if ($parsedMin === false || $parsedMin < 0) {
                $validMin = false;
            } else {
                $stokMinimum = (int) $parsedMin;
            }
        }

        if ($namaBarang === '' || $jenisBarang === '' || $merek === '' || $satuan === '') {
            set_flash('danger', 'Nama barang, jenis barang, merek, dan satuan wajib diisi.');
        } elseif (!$validMin) {
            set_flash('danger', 'Batas stok minimum harus berupa angka bulat 0 atau lebih.');
        } else {
            try {
                $kodeBarang = generate_kode_barang($pdo, $jenisBarang);

                $stmt = $pdo->prepare("
                    INSERT INTO jenis_barang
                        (kode_barang, nama_barang, jenis_barang, merek, satuan, stok_tersedia, stok_minimum, keterangan, created_by)
                    VALUES
                        (:kode_barang, :nama_barang, :jenis_barang, :merek, :satuan, 0, :stok_minimum, :keterangan, :created_by)
                ");
                $stmt->execute([
                    ':kode_barang'  => $kodeBarang,
                    ':nama_barang'  => $namaBarang,
                    ':jenis_barang' => $jenisBarang,
                    ':merek'        => $merek,
                    ':satuan'       => $satuan,
                    ':stok_minimum' => $stokMinimum,
                    ':keterangan'   => $keterangan !== '' ? $keterangan : null,
                    ':created_by'   => (int) $user['id'],
                ]);

                log_activity(
                    $pdo,
                    (int) $user['id'],
                    $user['nama_lengkap'],
                    $user['role'],
                    'Tambah Barang',
                    "Menambahkan data jenis barang [{$kodeBarang}] {$namaBarang} ({$jenisBarang} - {$merek}, satuan {$satuan}, min stok {$stokMinimum})."
                );

                set_flash('success', "Barang baru [{$kodeBarang}] {$namaBarang} berhasil ditambahkan dengan stok awal 0 {$satuan}.");
            } catch (PDOException $e) {
                set_flash('danger', 'Gagal menyimpan data barang: ' . $e->getMessage());
            }
        }
        redirect($baseRoute);
    }

    // 2. EDIT DATA JENIS BARANG (Admin & Admin Gudang)
    if ($action === 'update') {
        $id          = (int) ($_POST['id'] ?? 0);
        $namaBarang  = trim((string) ($_POST['nama_barang'] ?? ''));
        $jenisBarang = trim((string) ($_POST['jenis_barang'] ?? ''));
        $merek       = trim((string) ($_POST['merek'] ?? ''));
        $satuan      = trim((string) ($_POST['satuan'] ?? ''));
        $keterangan  = trim((string) ($_POST['keterangan'] ?? ''));

        $stmtOld = $pdo->prepare("SELECT * FROM jenis_barang WHERE id = :id LIMIT 1");
        $stmtOld->execute([':id' => $id]);
        $oldItem = $stmtOld->fetch();

        if (!$oldItem) {
            set_flash('danger', 'Data barang tidak ditemukan.');
            redirect($baseRoute);
        }

        // Hanya Admin yang bisa mengubah stok_minimum; untuk Admin Gudang tetap pakai nilai lama
        $stokMinimum = (int) $oldItem['stok_minimum'];
        $validMin    = true;
        if ($isAdmin) {
            $parsedMin = filter_var($_POST['stok_minimum'] ?? '', FILTER_VALIDATE_INT);
            if ($parsedMin === false || $parsedMin < 0) {
                $validMin = false;
            } else {
                $stokMinimum = (int) $parsedMin;
            }
        }

        if ($namaBarang === '' || $jenisBarang === '' || $merek === '' || $satuan === '') {
            set_flash('danger', 'Nama barang, jenis barang, merek, dan satuan wajib diisi.');
        } elseif (!$validMin) {
            set_flash('danger', 'Batas stok minimum harus berupa angka bulat 0 atau lebih.');
        } else {
            try {
                $stmt = $pdo->prepare("
                    UPDATE jenis_barang
                    SET nama_barang = :nama_barang,
                        jenis_barang = :jenis_barang,
                        merek = :merek,
                        satuan = :satuan,
                        stok_minimum = :stok_minimum,
                        keterangan = :keterangan
                    WHERE id = :id
                ");
                $stmt->execute([
                    ':nama_barang'  => $namaBarang,
                    ':jenis_barang' => $jenisBarang,
                    ':merek'        => $merek,
                    ':satuan'       => $satuan,
                    ':stok_minimum' => $stokMinimum,
                    ':keterangan'   => $keterangan !== '' ? $keterangan : null,
                    ':id'           => $id,
                ]);

                log_activity(
                    $pdo,
                    (int) $user['id'],
                    $user['nama_lengkap'],
                    $user['role'],
                    'Edit Barang',
                    "Memperbarui data [{$oldItem['kode_barang']}] {$namaBarang} ({$jenisBarang} - {$merek}, satuan {$satuan}, min stok {$stokMinimum})."
                );

                set_flash('success', "Data barang [{$oldItem['kode_barang']}] {$namaBarang} berhasil diperbarui.");
            } catch (PDOException $e) {
                set_flash('danger', 'Gagal memperbarui data barang: ' . $e->getMessage());
            }
        }
        redirect($baseRoute);
    }

    // 3. HAPUS DATA JENIS BARANG (Khusus Admin, dan hanya jika belum memiliki transaksi)
    if ($action === 'delete') {
        if (!$isAdmin) {
            http_response_code(403);
            set_flash('danger', 'Akses ditolak. Hanya Administrator yang diizinkan menghapus data barang.');
            redirect($baseRoute);
        }

        $id = (int) ($_POST['id'] ?? 0);
        $stmtItem = $pdo->prepare("SELECT * FROM jenis_barang WHERE id = :id LIMIT 1");
        $stmtItem->execute([':id' => $id]);
        $item = $stmtItem->fetch();

        if (!$item) {
            set_flash('danger', 'Data barang tidak ditemukan.');
        } else {
            $stmtMasuk = $pdo->prepare("SELECT COUNT(*) FROM barang_masuk WHERE jenis_barang_id = :id");
            $stmtMasuk->execute([':id' => $id]);
            $stmtKeluar = $pdo->prepare("SELECT COUNT(*) FROM barang_keluar WHERE jenis_barang_id = :id");
            $stmtKeluar->execute([':id' => $id]);

            $totalTransaksi = (int) $stmtMasuk->fetchColumn() + (int) $stmtKeluar->fetchColumn();

            if ($totalTransaksi > 0) {
                set_flash('warning', "Barang [{$item['kode_barang']}] {$item['nama_barang']} tidak dapat dihapus karena sudah tercatat dalam {$totalTransaksi} riwayat transaksi.");
            } else {
                try {
                    $stmtDel = $pdo->prepare("DELETE FROM jenis_barang WHERE id = :id");
                    $stmtDel->execute([':id' => $id]);

                    log_activity(
                        $pdo,
                        (int) $user['id'],
                        $user['nama_lengkap'],
                        $user['role'],
                        'Hapus Barang',
                        "Menghapus data jenis barang [{$item['kode_barang']}] {$item['nama_barang']} ({$item['jenis_barang']} - {$item['merek']})."
                    );

                    set_flash('success', "Data barang [{$item['kode_barang']}] {$item['nama_barang']} berhasil dihapus.");
                } catch (PDOException $e) {
                    set_flash('danger', 'Barang tidak dapat dihapus karena masih terhubung dengan data lain.');
                }
            }
        }
        redirect($baseRoute);
    }
}

// Ambil opsi filter jenis & merek dari database
$jenisOptions = $pdo->query("SELECT DISTINCT jenis_barang FROM jenis_barang ORDER BY jenis_barang ASC")->fetchAll(PDO::FETCH_COLUMN);
$merekOptions = $pdo->query("SELECT DISTINCT merek FROM jenis_barang ORDER BY merek ASC")->fetchAll(PDO::FETCH_COLUMN);

// Parameter pencarian dan filter
$search      = trim((string) ($_GET['q'] ?? ''));
$filterJenis = trim((string) ($_GET['jenis'] ?? ''));
$filterMerek = trim((string) ($_GET['merek'] ?? ''));
$filterStat  = trim((string) ($_GET['status'] ?? ''));

$whereClauses = [];
$params       = [];

if ($search !== '') {
    $whereClauses[] = "(jb.kode_barang LIKE :q1 OR jb.nama_barang LIKE :q2 OR jb.merek LIKE :q3 OR jb.keterangan LIKE :q4)";
    $params[':q1']  = '%' . $search . '%';
    $params[':q2']  = '%' . $search . '%';
    $params[':q3']  = '%' . $search . '%';
    $params[':q4']  = '%' . $search . '%';
}

if ($filterJenis !== '') {
    $whereClauses[]   = "jb.jenis_barang = :jenis";
    $params[':jenis'] = $filterJenis;
}

if ($filterMerek !== '') {
    $whereClauses[]   = "jb.merek = :merek";
    $params[':merek'] = $filterMerek;
}

if ($filterStat === 'aman') {
    $whereClauses[] = "jb.stok_tersedia > jb.stok_minimum";
} elseif ($filterStat === 'menipis') {
    $whereClauses[] = "(jb.stok_tersedia > 0 AND jb.stok_tersedia <= jb.stok_minimum)";
} elseif ($filterStat === 'habis') {
    $whereClauses[] = "jb.stok_tersedia <= 0";
}

$sql = "
    SELECT jb.*,
           u.nama_lengkap AS pembuat,
           (SELECT COUNT(*) FROM barang_masuk bm WHERE bm.jenis_barang_id = jb.id) AS jml_masuk,
           (SELECT COUNT(*) FROM barang_keluar bk WHERE bk.jenis_barang_id = jb.id) AS jml_keluar
    FROM jenis_barang jb
    LEFT JOIN users u ON u.id = jb.created_by
";
if (!empty($whereClauses)) {
    $sql .= " WHERE " . implode(' AND ', $whereClauses);
}
$sql .= " ORDER BY jb.kode_barang ASC";

$stmtList = $pdo->prepare($sql);
$stmtList->execute($params);
$items = $stmtList->fetchAll();

// Hitung ringkasan cepat dari hasil query
$countAman    = 0;
$countMenipis = 0;
$countHabis   = 0;
foreach ($items as $it) {
    $st = get_stock_status((int) $it['stok_tersedia'], (int) $it['stok_minimum']);
    if ($st['code'] === 'habis') {
        $countHabis++;
    } elseif ($st['code'] === 'menipis') {
        $countMenipis++;
    } else {
        $countAman++;
    }
}

$nextCodeOli    = generate_kode_barang($pdo, 'Oli Mesin');
$nextCodeGrease = generate_kode_barang($pdo, 'Grease');

$pageTitle   = 'Data Jenis Oli & Grease';
$activeMenu  = 'jenis_barang';
$breadcrumbs = [
    ['label' => $isAdmin ? 'Master Data' : 'Persediaan Gudang'],
    ['label' => 'Data Jenis Oli & Grease'],
];

require_once __DIR__ . '/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h5 class="fw-bold mb-1">Data Jenis Oli & Grease</h5>
        <p class="text-muted small mb-0">
            Kelola katalog pelumas alat berat PT Multimandiri Duta Selaras. Perubahan jumlah stok dilakukan melalui menu Barang Masuk dan Barang Keluar.
        </p>
    </div>
    <button type="button" class="btn btn-navy btn-sm px-3" data-bs-toggle="modal" data-bs-target="#modalTambahBarang">
        <i class="bi bi-plus-circle me-1"></i> Tambah Jenis Barang
    </button>
</div>

<!-- Notifikasi Stok Minimum di Halaman Stok -->
<?php if ($lowStockCount > 0): ?>
    <div class="alert alert-warning border-warning d-flex align-items-center gap-3 shadow-sm mb-3" role="alert">
        <i class="bi bi-exclamation-triangle-fill fs-4 text-warning"></i>
        <div class="small text-dark">
            <strong>Peringatan Stok Minimum:</strong> Saat ini ada <strong><?= $lowStockCount; ?> item</strong> dengan stok menipis atau habis.
            Gunakan filter <em>Status Stok</em> di bawah untuk langsung menampilkannya.
        </div>
    </div>
<?php endif; ?>

<!-- Filter & Pencarian -->
<div class="card-erp mb-3">
    <div class="card-body py-3">
        <form method="GET" action="" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label for="q" class="form-label small fw-semibold mb-1">Cari Kode / Nama / Merek</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                    <input type="text" class="form-control" id="q" name="q" value="<?= e($search); ?>" placeholder="Ketik kata kunci...">
                </div>
            </div>
            <div class="col-md-3">
                <label for="jenis" class="form-label small fw-semibold mb-1">Filter Jenis Barang</label>
                <select class="form-select form-select-sm" id="jenis" name="jenis">
                    <option value="">-- Semua Jenis --</option>
                    <?php foreach ($jenisOptions as $jOpt): ?>
                        <option value="<?= e($jOpt); ?>" <?= $filterJenis === $jOpt ? 'selected' : ''; ?>><?= e($jOpt); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="merek" class="form-label small fw-semibold mb-1">Filter Merek</label>
                <select class="form-select form-select-sm" id="merek" name="merek">
                    <option value="">-- Semua Merek --</option>
                    <?php foreach ($merekOptions as $mOpt): ?>
                        <option value="<?= e($mOpt); ?>" <?= $filterMerek === $mOpt ? 'selected' : ''; ?>><?= e($mOpt); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="status" class="form-label small fw-semibold mb-1">Status Stok</label>
                <select class="form-select form-select-sm" id="status" name="status">
                    <option value="">-- Semua Status --</option>
                    <option value="aman" <?= $filterStat === 'aman' ? 'selected' : ''; ?>>Aman</option>
                    <option value="menipis" <?= $filterStat === 'menipis' ? 'selected' : ''; ?>>Stok Menipis</option>
                    <option value="habis" <?= $filterStat === 'habis' ? 'selected' : ''; ?>>Stok Habis</option>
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

<!-- Tabel Daftar Barang -->
<div class="card-erp">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-semibold small">Daftar Jenis Oli & Grease (<?= count($items); ?> item)</span>
        <div class="d-flex flex-wrap gap-1">
            <span class="badge bg-success">Aman: <?= $countAman; ?></span>
            <span class="badge bg-warning text-dark">Menipis: <?= $countMenipis; ?></span>
            <span class="badge bg-danger">Habis: <?= $countHabis; ?></span>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover table-erp mb-0">
            <thead>
                <tr>
                    <th style="width: 45px;">No</th>
                    <th>Kode</th>
                    <th>Nama Barang</th>
                    <th>Jenis</th>
                    <th>Merek</th>
                    <th class="text-end">Stok Tersedia</th>
                    <th class="text-end">Stok Minimum</th>
                    <th>Status</th>
                    <th class="text-end" style="width: 155px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($items)): ?>
                    <tr>
                        <td colspan="9" class="text-center text-muted py-4">Tidak ada data barang yang sesuai dengan filter.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($items as $idx => $row): ?>
                        <?php
                        $st     = get_stock_status((int) $row['stok_tersedia'], (int) $row['stok_minimum']);
                        $hasTrx = ((int) $row['jml_masuk'] + (int) $row['jml_keluar']) > 0;
                        ?>
                        <tr>
                            <td><?= $idx + 1; ?></td>
                            <td><span class="fw-semibold text-primary"><?= e($row['kode_barang']); ?></span></td>
                            <td>
                                <div class="fw-semibold"><?= e($row['nama_barang']); ?></div>
                                <?php if (!empty($row['keterangan'])): ?>
                                    <div class="text-muted text-truncate" style="max-width: 240px; font-size: 12px;">
                                        <?= e($row['keterangan']); ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge bg-light text-dark border"><?= e($row['jenis_barang']); ?></span></td>
                            <td><?= e($row['merek']); ?></td>
                            <td class="text-end text-nowrap">
                                <strong><?= format_number((int) $row['stok_tersedia']); ?></strong> <?= e($row['satuan']); ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <?= format_number((int) $row['stok_minimum']); ?> <?= e($row['satuan']); ?>
                            </td>
                            <td>
                                <span class="badge bg-<?= e($st['badge']); ?>"><?= e($st['label']); ?></span>
                            </td>
                            <td class="text-end text-nowrap">
                                <!-- Tombol Detail -->
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-info btn-detail-barang"
                                    title="Lihat Detail"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalDetailBarang"
                                    data-kode="<?= e($row['kode_barang']); ?>"
                                    data-nama="<?= e($row['nama_barang']); ?>"
                                    data-jenis="<?= e($row['jenis_barang']); ?>"
                                    data-merek="<?= e($row['merek']); ?>"
                                    data-satuan="<?= e($row['satuan']); ?>"
                                    data-stok="<?= format_number((int) $row['stok_tersedia']); ?>"
                                    data-min="<?= format_number((int) $row['stok_minimum']); ?>"
                                    data-status="<?= e($st['label']); ?>"
                                    data-badge="<?= e($st['badge']); ?>"
                                    data-ket="<?= e($row['keterangan'] ?: '-'); ?>"
                                    data-masuk="<?= (int) $row['jml_masuk']; ?>"
                                    data-keluar="<?= (int) $row['jml_keluar']; ?>"
                                    data-pembuat="<?= e($row['pembuat'] ?: 'Sistem'); ?>"
                                    data-created="<?= e(format_datetime($row['created_at'])); ?>"
                                    data-updated="<?= e(format_datetime($row['updated_at'])); ?>"
                                >
                                    <i class="bi bi-eye"></i>
                                </button>

                                <!-- Tombol Edit -->
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-primary btn-edit-barang"
                                    title="Edit Barang"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalEditBarang"
                                    data-id="<?= (int) $row['id']; ?>"
                                    data-kode="<?= e($row['kode_barang']); ?>"
                                    data-nama="<?= e($row['nama_barang']); ?>"
                                    data-jenis="<?= e($row['jenis_barang']); ?>"
                                    data-merek="<?= e($row['merek']); ?>"
                                    data-satuan="<?= e($row['satuan']); ?>"
                                    data-min="<?= (int) $row['stok_minimum']; ?>"
                                    data-ket="<?= e($row['keterangan'] ?? ''); ?>"
                                >
                                    <i class="bi bi-pencil-square"></i>
                                </button>

                                <!-- Tombol Hapus (Khusus Admin) -->
                                <?php if ($isAdmin): ?>
                                    <?php if (!$hasTrx): ?>
                                        <form method="POST" action="" class="d-inline">
                                            <?= csrf_field(); ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int) $row['id']; ?>">
                                            <button
                                                type="submit"
                                                class="btn btn-sm btn-outline-danger"
                                                title="Hapus Barang"
                                                data-confirm="Hapus barang [<?= e($row['kode_barang']); ?>] <?= e($row['nama_barang']); ?>? Tindakan ini tidak dapat dibatalkan."
                                            >
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" disabled title="Tidak bisa dihapus karena sudah memiliki transaksi">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Datalist pilihan standar Jenis Barang & Satuan -->
<datalist id="listJenisPelumas">
    <option value="Oli Mesin">
    <option value="Oli Hidrolik">
    <option value="Oli Transmisi">
    <option value="Oli Gardan">
    <option value="Grease">
</datalist>

<datalist id="listSatuanBarang">
    <option value="Drum">
    <option value="Pail">
    <option value="Liter">
    <option value="Galon">
    <option value="Tube">
    <option value="Kg">
</datalist>

<!-- MODAL TAMBAH BARANG -->
<div class="modal fade" id="modalTambahBarang" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="" class="modal-content" autocomplete="off">
            <?= csrf_field(); ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="bi bi-plus-circle me-2 text-primary"></i>Tambah Jenis Oli / Grease Baru</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-light border small py-2 mb-3">
                    <i class="bi bi-upc-scan me-1 text-primary"></i>
                    <strong>Kode Barang Otomatis:</strong> Sistem akan membuat kode otomatis seperti
                    <code><?= e($nextCodeOli); ?></code> (untuk Oli) atau <code><?= e($nextCodeGrease); ?></code> (untuk Grease) tanpa duplikat.
                </div>

                <div class="row g-3">
                    <div class="col-md-7">
                        <label for="add_nama" class="form-label small fw-semibold">Nama Barang</label>
                        <input type="text" class="form-control" id="add_nama" name="nama_barang" placeholder="Contoh: Oli Mesin Diesel SAE 15W-40" required maxlength="150">
                    </div>
                    <div class="col-md-5">
                        <label for="add_jenis" class="form-label small fw-semibold">Jenis Barang</label>
                        <input type="text" class="form-control" id="add_jenis" name="jenis_barang" list="listJenisPelumas" placeholder="Pilih atau ketik jenis..." required maxlength="50">
                    </div>
                    <div class="col-md-5">
                        <label for="add_merek" class="form-label small fw-semibold">Merek</label>
                        <input type="text" class="form-control" id="add_merek" name="merek" placeholder="Contoh: Pertamina, Shell, Mobil" required maxlength="100">
                    </div>
                    <div class="col-md-3">
                        <label for="add_satuan" class="form-label small fw-semibold">Satuan</label>
                        <input type="text" class="form-control" id="add_satuan" name="satuan" list="listSatuanBarang" placeholder="Drum / Pail / Liter" required maxlength="30">
                    </div>
                    <div class="col-md-4">
                        <label for="add_min" class="form-label small fw-semibold">Stok Minimum</label>
                        <?php if ($isAdmin): ?>
                            <input type="number" class="form-control" id="add_min" name="stok_minimum" min="0" value="<?= $defaultMinStock; ?>" required>
                        <?php else: ?>
                            <input type="number" class="form-control bg-light" id="add_min" value="<?= $defaultMinStock; ?>" readonly>
                            <div class="form-text">Nilai default diatur oleh Admin.</div>
                        <?php endif; ?>
                    </div>
                    <div class="col-12">
                        <label for="add_ket" class="form-label small fw-semibold">Keterangan <span class="text-muted fw-normal">(Opsional)</span></label>
                        <textarea class="form-control" id="add_ket" name="keterangan" rows="2" placeholder="Spesifikasi viskositas, kapasitas kemasan, atau peruntukan alat berat..."></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-navy btn-sm">Simpan Barang</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL EDIT BARANG -->
<div class="modal fade" id="modalEditBarang" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="" class="modal-content" autocomplete="off">
            <?= csrf_field(); ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit_id">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2 text-primary"></i>Edit Data Jenis Barang</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="edit_kode" class="form-label small fw-semibold">Kode Barang</label>
                        <input type="text" class="form-control bg-light fw-semibold" id="edit_kode" readonly>
                    </div>
                    <div class="col-md-8">
                        <label for="edit_nama" class="form-label small fw-semibold">Nama Barang</label>
                        <input type="text" class="form-control" id="edit_nama" name="nama_barang" required maxlength="150">
                    </div>
                    <div class="col-md-4">
                        <label for="edit_jenis" class="form-label small fw-semibold">Jenis Barang</label>
                        <input type="text" class="form-control" id="edit_jenis" name="jenis_barang" list="listJenisPelumas" required maxlength="50">
                    </div>
                    <div class="col-md-4">
                        <label for="edit_merek" class="form-label small fw-semibold">Merek</label>
                        <input type="text" class="form-control" id="edit_merek" name="merek" required maxlength="100">
                    </div>
                    <div class="col-md-4">
                        <label for="edit_satuan" class="form-label small fw-semibold">Satuan</label>
                        <input type="text" class="form-control" id="edit_satuan" name="satuan" list="listSatuanBarang" required maxlength="30">
                    </div>
                    <div class="col-md-4">
                        <label for="edit_min" class="form-label small fw-semibold">Stok Minimum</label>
                        <?php if ($isAdmin): ?>
                            <input type="number" class="form-control" id="edit_min" name="stok_minimum" min="0" required>
                        <?php else: ?>
                            <input type="number" class="form-control bg-light" id="edit_min" readonly>
                            <div class="form-text">Hanya Admin yang dapat mengubah batas minimum.</div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-8">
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

<!-- MODAL DETAIL BARANG -->
<div class="modal fade" id="modalDetailBarang" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="bi bi-info-circle me-2 text-info"></i>Detail Data Barang</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex justify-content-between align-items-start mb-3">
                    <div>
                        <span class="badge bg-primary mb-1" id="det_kode"></span>
                        <h6 class="fw-bold mb-0" id="det_nama"></h6>
                    </div>
                    <span class="badge" id="det_status_badge"></span>
                </div>
                <table class="table table-sm table-bordered small mb-0">
                    <tr><th class="bg-light" style="width: 40%;">Jenis Barang</th><td id="det_jenis"></td></tr>
                    <tr><th class="bg-light">Merek</th><td id="det_merek"></td></tr>
                    <tr><th class="bg-light">Stok Tersedia</th><td class="fw-bold" id="det_stok"></td></tr>
                    <tr><th class="bg-light">Stok Minimum</th><td id="det_min"></td></tr>
                    <tr><th class="bg-light">Riwayat Transaksi</th><td id="det_trx"></td></tr>
                    <tr><th class="bg-light">Keterangan</th><td id="det_ket"></td></tr>
                    <tr><th class="bg-light">Dibuat Oleh</th><td id="det_pembuat"></td></tr>
                    <tr><th class="bg-light">Tanggal Dibuat</th><td id="det_created"></td></tr>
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
    // Isi modal edit
    document.querySelectorAll('.btn-edit-barang').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('edit_id').value = btn.dataset.id || '';
            document.getElementById('edit_kode').value = btn.dataset.kode || '';
            document.getElementById('edit_nama').value = btn.dataset.nama || '';
            document.getElementById('edit_jenis').value = btn.dataset.jenis || '';
            document.getElementById('edit_merek').value = btn.dataset.merek || '';
            document.getElementById('edit_satuan').value = btn.dataset.satuan || '';
            document.getElementById('edit_min').value = btn.dataset.min || '0';
            document.getElementById('edit_ket').value = btn.dataset.ket || '';
        });
    });

    // Isi modal detail
    document.querySelectorAll('.btn-detail-barang').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const satuan = btn.dataset.satuan || '';
            document.getElementById('det_kode').textContent = btn.dataset.kode || '';
            document.getElementById('det_nama').textContent = btn.dataset.nama || '';
            document.getElementById('det_jenis').textContent = btn.dataset.jenis || '';
            document.getElementById('det_merek').textContent = btn.dataset.merek || '';
            document.getElementById('det_stok').textContent = (btn.dataset.stok || '0') + ' ' + satuan;
            document.getElementById('det_min').textContent = (btn.dataset.min || '0') + ' ' + satuan;
            document.getElementById('det_trx').textContent =
                (btn.dataset.masuk || '0') + ' transaksi masuk, ' + (btn.dataset.keluar || '0') + ' transaksi keluar';
            document.getElementById('det_ket').textContent = btn.dataset.ket || '-';
            document.getElementById('det_pembuat').textContent = btn.dataset.pembuat || 'Sistem';
            document.getElementById('det_created').textContent = btn.dataset.created || '-';
            document.getElementById('det_updated').textContent = btn.dataset.updated || '-';

            const badgeEl = document.getElementById('det_status_badge');
            badgeEl.textContent = btn.dataset.status || '';
            badgeEl.className = 'badge bg-' + (btn.dataset.badge || 'secondary');
        });
    });
});
</script>
HTML;

require_once __DIR__ . '/footer.php';