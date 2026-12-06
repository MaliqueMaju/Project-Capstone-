<?php
/** @var PDO $pdo */
/** @var array $user */
/** @var string $baseRoute */
/** @var bool $onlyOwnLogs */

$onlyOwnLogs = (bool) ($onlyOwnLogs ?? true);

if (!function_exists('is_valid_date_ymd')) {
    function is_valid_date_ymd(string $date): bool
    {
        $dt = DateTime::createFromFormat('Y-m-d', $date);
        return $dt !== false && $dt->format('Y-m-d') === $date;
    }
}

// Parameter pencarian, filter, dan pagination
$search           = trim((string) ($_GET['q'] ?? ''));
$filterRole       = trim((string) ($_GET['role'] ?? ''));
$filterAktivitas  = trim((string) ($_GET['aktivitas'] ?? ''));
$tanggalMulai     = trim((string) ($_GET['tanggal_mulai'] ?? ''));
$tanggalAkhir     = trim((string) ($_GET['tanggal_akhir'] ?? ''));
$page             = max(1, (int) ($_GET['page'] ?? 1));
$perPage          = 25;

if ($tanggalMulai !== '' && !is_valid_date_ymd($tanggalMulai)) {
    $tanggalMulai = '';
}
if ($tanggalAkhir !== '' && !is_valid_date_ymd($tanggalAkhir)) {
    $tanggalAkhir = '';
}

$allowedRoles = ['admin', 'admin_gudang', 'pimpinan'];
if (!in_array($filterRole, $allowedRoles, true)) {
    $filterRole = '';
}

// Daftar opsi jenis aktivitas yang pernah tercatat
if ($onlyOwnLogs) {
    $stmtAkt = $pdo->prepare("SELECT DISTINCT aktivitas FROM activity_logs WHERE user_id = :uid ORDER BY aktivitas ASC");
    $stmtAkt->execute([':uid' => (int) $user['id']]);
} else {
    $stmtAkt = $pdo->query("SELECT DISTINCT aktivitas FROM activity_logs ORDER BY aktivitas ASC");
}
$aktivitasOptions = $stmtAkt->fetchAll(PDO::FETCH_COLUMN);

// Susun klausa WHERE
$whereClauses = [];
$params       = [];

if ($onlyOwnLogs) {
    $whereClauses[] = "user_id = :own_uid";
    $params[':own_uid'] = (int) $user['id'];
} elseif ($filterRole !== '') {
    $whereClauses[] = "role = :role";
    $params[':role'] = $filterRole;
}

if ($search !== '') {
    $whereClauses[] = "(nama_pengguna LIKE :q1 OR aktivitas LIKE :q2 OR keterangan LIKE :q3 OR ip_address LIKE :q4)";
    $like           = '%' . $search . '%';
    $params[':q1']  = $like;
    $params[':q2']  = $like;
    $params[':q3']  = $like;
    $params[':q4']  = $like;
}

if ($filterAktivitas !== '') {
    $whereClauses[]       = "aktivitas = :aktivitas";
    $params[':aktivitas'] = $filterAktivitas;
}

if ($tanggalMulai !== '') {
    $whereClauses[]       = "DATE(created_at) >= :tgl_mulai";
    $params[':tgl_mulai'] = $tanggalMulai;
}

if ($tanggalAkhir !== '') {
    $whereClauses[]       = "DATE(created_at) <= :tgl_akhir";
    $params[':tgl_akhir'] = $tanggalAkhir;
}

$whereSql = !empty($whereClauses) ? (' WHERE ' . implode(' AND ', $whereClauses)) : '';

// Hitung total baris untuk pagination
$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM activity_logs" . $whereSql);
$stmtCount->execute($params);
$totalRows  = (int) $stmtCount->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

// Ambil data log untuk halaman aktif
$sql = "
    SELECT id, user_id, nama_pengguna, role, aktivitas, keterangan, ip_address, created_at
    FROM activity_logs
    {$whereSql}
    ORDER BY created_at DESC, id DESC
    LIMIT :limit OFFSET :offset
";
$stmtList = $pdo->prepare($sql);
foreach ($params as $k => $v) {
    $stmtList->bindValue($k, $v);
}
$stmtList->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmtList->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtList->execute();
$logs = $stmtList->fetchAll();

// Helper warna badge aktivitas
function activity_badge_class(string $aktivitas): string
{
    $lower = strtolower($aktivitas);
    if (str_contains($lower, 'hapus')) {
        return 'bg-danger';
    }
    if (str_contains($lower, 'masuk') || str_contains($lower, 'tambah')) {
        return 'bg-success';
    }
    if (str_contains($lower, 'keluar') || str_contains($lower, 'edit') || str_contains($lower, 'ubah') || str_contains($lower, 'atur')) {
        return 'bg-warning text-dark';
    }
    if (str_contains($lower, 'export')) {
        return 'bg-info text-dark';
    }
    if (str_contains($lower, 'login') || str_contains($lower, 'password')) {
        return 'bg-primary';
    }
    return 'bg-secondary';
}

// Helper query string untuk tombol pagination
function build_log_page_url(string $baseRoute, array $query, int $targetPage): string
{
    $merged = array_merge($query, ['page' => $targetPage]);
    $clean  = array_filter($merged, static fn($v) => $v !== '' && $v !== null);
    return url($baseRoute . '?' . http_build_query($clean));
}

$currentQuery = [
    'q'             => $search,
    'role'          => $onlyOwnLogs ? '' : $filterRole,
    'aktivitas'     => $filterAktivitas,
    'tanggal_mulai' => $tanggalMulai,
    'tanggal_akhir' => $tanggalAkhir,
];

$pageTitle   = $onlyOwnLogs ? 'Riwayat Aktivitas Saya' : 'Riwayat Aktivitas Pengguna';
$activeMenu  = 'activity_logs';
$breadcrumbs = [
    ['label' => $onlyOwnLogs ? 'Laporan & Riwayat' : 'Laporan & Audit'],
    ['label' => $pageTitle],
];

require_once __DIR__ . '/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h5 class="fw-bold mb-1"><?= e($pageTitle); ?></h5>
        <p class="text-muted small mb-0">
            <?= $onlyOwnLogs
                ? 'Catatan rekam jejak seluruh aktivitas yang Anda lakukan di dalam sistem gudang.'
                : 'Audit trail permanen seluruh aktivitas pengguna. Log tidak dapat diubah maupun dihapus melalui aplikasi.'; ?>
        </p>
    </div>
    <span class="badge bg-dark px-3 py-2">
        <i class="bi bi-lock-fill me-1"></i> Mode Audit (Read-Only)
    </span>
</div>

<!-- Form Pencarian & Filter -->
<div class="card-erp mb-3">
    <div class="card-body py-3">
        <form method="GET" action="" class="row g-2 align-items-end">
            <div class="<?= $onlyOwnLogs ? 'col-md-4' : 'col-md-3'; ?>">
                <label for="q" class="form-label small fw-semibold mb-1">Cari Keterangan / Pengguna</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                    <input type="text" class="form-control" id="q" name="q" value="<?= e($search); ?>" placeholder="Kata kunci aktivitas...">
                </div>
            </div>

            <?php if (!$onlyOwnLogs): ?>
                <div class="col-md-2">
                    <label for="role" class="form-label small fw-semibold mb-1">Filter Role</label>
                    <select class="form-select form-select-sm" id="role" name="role">
                        <option value="">-- Semua Role --</option>
                        <option value="admin" <?= $filterRole === 'admin' ? 'selected' : ''; ?>>Admin</option>
                        <option value="admin_gudang" <?= $filterRole === 'admin_gudang' ? 'selected' : ''; ?>>Admin Gudang</option>
                        <option value="pimpinan" <?= $filterRole === 'pimpinan' ? 'selected' : ''; ?>>Pimpinan</option>
                    </select>
                </div>
            <?php endif; ?>

            <div class="col-md-2">
                <label for="aktivitas" class="form-label small fw-semibold mb-1">Jenis Aktivitas</label>
                <select class="form-select form-select-sm" id="aktivitas" name="aktivitas">
                    <option value="">-- Semua --</option>
                    <?php foreach ($aktivitasOptions as $akt): ?>
                        <option value="<?= e($akt); ?>" <?= $filterAktivitas === $akt ? 'selected' : ''; ?>><?= e($akt); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-2">
                <label for="tanggal_mulai" class="form-label small fw-semibold mb-1">Dari Tanggal</label>
                <input type="date" class="form-control form-control-sm" id="tanggal_mulai" name="tanggal_mulai" value="<?= e($tanggalMulai); ?>">
            </div>

            <div class="col-md-2">
                <label for="tanggal_akhir" class="form-label small fw-semibold mb-1">Sampai Tanggal</label>
                <input type="date" class="form-control form-control-sm" id="tanggal_akhir" name="tanggal_akhir" value="<?= e($tanggalAkhir); ?>">
            </div>

            <div class="<?= $onlyOwnLogs ? 'col-md-2' : 'col-md-1'; ?> d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1" title="Terapkan Filter">
                    <i class="bi bi-funnel"></i>
                </button>
                <a href="<?= e(url($baseRoute)); ?>" class="btn btn-outline-secondary btn-sm" title="Reset Filter">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Tabel Log Aktivitas -->
<div class="card-erp">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-semibold small">
            Total Catatan: <?= format_number($totalRows); ?> log
            (Halaman <?= $page; ?> dari <?= $totalPages; ?>)
        </span>
        <span class="text-muted small">Diurutkan dari aktivitas paling baru</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover table-erp mb-0">
            <thead>
                <tr>
                    <th style="width: 55px;">No</th>
                    <th style="width: 165px;">Tanggal & Waktu</th>
                    <th>Nama Pengguna</th>
                    <th>Role</th>
                    <th>Aktivitas</th>
                    <th>Keterangan</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">Belum ada riwayat aktivitas yang sesuai dengan filter.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $idx => $row): ?>
                        <?php
                        $roleBadge = match ($row['role']) {
                            'admin'        => 'bg-primary',
                            'admin_gudang' => 'bg-info text-dark',
                            'pimpinan'     => 'bg-success',
                            default        => 'bg-secondary',
                        };
                        ?>
                        <tr>
                            <td><?= $offset + $idx + 1; ?></td>
                            <td class="text-nowrap small text-muted"><?= e(format_datetime($row['created_at'])); ?></td>
                            <td class="fw-semibold text-nowrap"><?= e($row['nama_pengguna']); ?></td>
                            <td class="text-nowrap">
                                <span class="badge <?= $roleBadge; ?>"><?= e(role_label($row['role'])); ?></span>
                            </td>
                            <td class="text-nowrap">
                                <span class="badge <?= activity_badge_class($row['aktivitas']); ?>"><?= e($row['aktivitas']); ?></span>
                            </td>
                            <td class="small">
                                <?= e($row['keterangan']); ?>
                                <?php if (!$onlyOwnLogs && !empty($row['ip_address'])): ?>
                                    <div class="text-muted" style="font-size: 11px;">IP: <?= e($row['ip_address']); ?></div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
        <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2 py-2">
            <div class="small text-muted">
                Menampilkan <?= $offset + 1; ?>–<?= min($offset + $perPage, $totalRows); ?> dari <?= format_number($totalRows); ?> log
            </div>
            <nav aria-label="Navigasi Halaman Log">
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : ''; ?>">
                        <a class="page-link" href="<?= e(build_log_page_url($baseRoute, $currentQuery, max(1, $page - 1))); ?>">Sebelumnya</a>
                    </li>
                    <?php
                    $startPage = max(1, $page - 2);
                    $endPage   = min($totalPages, $page + 2);
                    for ($p = $startPage; $p <= $endPage; $p++):
                    ?>
                        <li class="page-item <?= $p === $page ? 'active' : ''; ?>">
                            <a class="page-link" href="<?= e(build_log_page_url($baseRoute, $currentQuery, $p)); ?>"><?= $p; ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : ''; ?>">
                        <a class="page-link" href="<?= e(build_log_page_url($baseRoute, $currentQuery, min($totalPages, $page + 1))); ?>">Berikutnya</a>
                    </li>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>

<?php
require_once __DIR__ . '/footer.php';