<?php
require_once __DIR__ . '/../includes/auth.php';
/** @var PDO $pdo */

$user = require_role(['admin']);

$allowedRoles = ['admin', 'admin_gudang', 'pimpinan'];

// Fungsi bantu menghitung jumlah admin aktif saat ini
function count_active_admins(PDO $pdo): int
{
    return (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn();
}

// Proses aksi POST (Tambah, Edit, Ubah Status, Hapus)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Token keamanan tidak valid. Silakan coba lagi.');
        redirect('admin/users.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    // 1. TAMBAH PENGGUNA BARU
    if ($action === 'create') {
        $username           = trim((string) ($_POST['username'] ?? ''));
        $namaLengkap        = trim((string) ($_POST['nama_lengkap'] ?? ''));
        $password           = (string) ($_POST['password'] ?? '');
        $role               = (string) ($_POST['role'] ?? '');
        $isActive           = isset($_POST['is_active']) ? 1 : 0;
        $mustChangePassword = isset($_POST['must_change_password']) ? 1 : 0;

        if ($username === '' || $namaLengkap === '' || $password === '') {
            set_flash('danger', 'Username, nama lengkap, dan password wajib diisi.');
        } elseif (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) {
            set_flash('danger', 'Username hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung (3–50 karakter).');
        } elseif (!in_array($role, $allowedRoles, true)) {
            set_flash('danger', 'Role yang dipilih tidak valid.');
        } elseif (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            set_flash('danger', 'Password minimal 8 karakter serta mengandung kombinasi huruf dan angka.');
        } else {
            // Cek duplikasi username
            $cek = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = :username");
            $cek->execute([':username' => $username]);

            if ((int) $cek->fetchColumn() > 0) {
                set_flash('danger', 'Username "' . $username . '" sudah digunakan. Silakan pilih username lain.');
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO users (username, password, nama_lengkap, role, is_active, must_change_password)
                    VALUES (:username, :password, :nama_lengkap, :role, :is_active, :must_change_password)
                ");
                $stmt->execute([
                    ':username'             => $username,
                    ':password'             => password_hash($password, PASSWORD_DEFAULT),
                    ':nama_lengkap'         => $namaLengkap,
                    ':role'                 => $role,
                    ':is_active'            => $isActive,
                    ':must_change_password' => $mustChangePassword,
                ]);

                log_activity(
                    $pdo,
                    (int) $user['id'],
                    $user['nama_lengkap'],
                    $user['role'],
                    'Tambah Pengguna',
                    "Menambahkan akun baru @{$username} ({$namaLengkap}) dengan role " . role_label($role) . '.'
                );

                set_flash('success', "Pengguna baru {$namaLengkap} (@{$username}) berhasil ditambahkan.");
            }
        }
        redirect('admin/users.php');
    }

    // 2. EDIT PENGGUNA
    if ($action === 'update') {
        $targetId           = (int) ($_POST['id'] ?? 0);
        $username           = trim((string) ($_POST['username'] ?? ''));
        $namaLengkap        = trim((string) ($_POST['nama_lengkap'] ?? ''));
        $newPassword        = (string) ($_POST['password'] ?? '');
        $role               = (string) ($_POST['role'] ?? '');
        $isActive           = isset($_POST['is_active']) ? 1 : 0;
        $mustChangePassword = isset($_POST['must_change_password']) ? 1 : 0;

        $stmtTarget = $pdo->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
        $stmtTarget->execute([':id' => $targetId]);
        $targetUser = $stmtTarget->fetch();

        if (!$targetUser) {
            set_flash('danger', 'Data pengguna tidak ditemukan.');
            redirect('admin/users.php');
        }

        $isSelf = ((int) $targetUser['id'] === (int) $user['id']);

        if ($username === '' || $namaLengkap === '') {
            set_flash('danger', 'Username dan nama lengkap wajib diisi.');
        } elseif (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) {
            set_flash('danger', 'Username hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung (3–50 karakter).');
        } elseif (!in_array($role, $allowedRoles, true)) {
            set_flash('danger', 'Role yang dipilih tidak valid.');
        } elseif ($isSelf && ($role !== 'admin' || $isActive !== 1)) {
            set_flash('danger', 'Anda tidak dapat mengubah role atau menonaktifkan akun Anda sendiri yang sedang digunakan.');
        } elseif (
            $targetUser['role'] === 'admin'
            && (int) $targetUser['is_active'] === 1
            && ($role !== 'admin' || $isActive !== 1)
            && count_active_admins($pdo) <= 1
        ) {
            set_flash('danger', 'Tidak dapat mengubah role atau menonaktifkan akun Admin aktif terakhir.');
        } elseif ($newPassword !== '' && (strlen($newPassword) < 8 || !preg_match('/[A-Za-z]/', $newPassword) || !preg_match('/[0-9]/', $newPassword))) {
            set_flash('danger', 'Password baru minimal 8 karakter serta mengandung kombinasi huruf dan angka.');
        } else {
            // Cek duplikasi username selain milik target sendiri
            $cek = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = :username AND id <> :id");
            $cek->execute([':username' => $username, ':id' => $targetId]);

            if ((int) $cek->fetchColumn() > 0) {
                set_flash('danger', 'Username "' . $username . '" sudah digunakan oleh pengguna lain.');
            } else {
                if ($newPassword !== '') {
                    $stmt = $pdo->prepare("
                        UPDATE users
                        SET username = :username,
                            nama_lengkap = :nama_lengkap,
                            role = :role,
                            is_active = :is_active,
                            password = :password,
                            must_change_password = :must_change_password
                        WHERE id = :id
                    ");
                    $stmt->execute([
                        ':username'             => $username,
                        ':nama_lengkap'         => $namaLengkap,
                        ':role'                 => $role,
                        ':is_active'            => $isActive,
                        ':password'             => password_hash($newPassword, PASSWORD_DEFAULT),
                        ':must_change_password' => $mustChangePassword,
                        ':id'                   => $targetId,
                    ]);
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE users
                        SET username = :username,
                            nama_lengkap = :nama_lengkap,
                            role = :role,
                            is_active = :is_active
                        WHERE id = :id
                    ");
                    $stmt->execute([
                        ':username'     => $username,
                        ':nama_lengkap' => $namaLengkap,
                        ':role'         => $role,
                        ':is_active'    => $isActive,
                        ':id'           => $targetId,
                    ]);
                }

                $ketPassword = $newPassword !== '' ? ' (termasuk reset password)' : '';
                log_activity(
                    $pdo,
                    (int) $user['id'],
                    $user['nama_lengkap'],
                    $user['role'],
                    'Edit Pengguna',
                    "Memperbarui akun @{$username} ({$namaLengkap}), role: " . role_label($role) . ', status: ' . ($isActive ? 'Aktif' : 'Nonaktif') . $ketPassword . '.'
                );

                set_flash('success', "Data pengguna {$namaLengkap} berhasil diperbarui.");
            }
        }
        redirect('admin/users.php');
    }

    // 3. AKTIFKAN / NONAKTIFKAN AKUN
    if ($action === 'toggle_status') {
        $targetId = (int) ($_POST['id'] ?? 0);

        $stmtTarget = $pdo->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
        $stmtTarget->execute([':id' => $targetId]);
        $targetUser = $stmtTarget->fetch();

        if (!$targetUser) {
            set_flash('danger', 'Data pengguna tidak ditemukan.');
        } elseif ((int) $targetUser['id'] === (int) $user['id']) {
            set_flash('danger', 'Anda tidak dapat menonaktifkan akun yang sedang digunakan untuk login.');
        } elseif (
            $targetUser['role'] === 'admin'
            && (int) $targetUser['is_active'] === 1
            && count_active_admins($pdo) <= 1
        ) {
            set_flash('danger', 'Akun Admin aktif terakhir tidak boleh dinonaktifkan.');
        } else {
            $newStatus = ((int) $targetUser['is_active'] === 1) ? 0 : 1;
            $stmt = $pdo->prepare("UPDATE users SET is_active = :status WHERE id = :id");
            $stmt->execute([':status' => $newStatus, ':id' => $targetId]);

            $statusText = $newStatus === 1 ? 'diaktifkan' : 'dinonaktifkan';
            log_activity(
                $pdo,
                (int) $user['id'],
                $user['nama_lengkap'],
                $user['role'],
                'Ubah Status Pengguna',
                "Akun @{$targetUser['username']} ({$targetUser['nama_lengkap']}) {$statusText}."
            );

            set_flash('success', "Akun {$targetUser['nama_lengkap']} berhasil {$statusText}.");
        }
        redirect('admin/users.php');
    }

    // 4. HAPUS PENGGUNA
    if ($action === 'delete') {
        $targetId = (int) ($_POST['id'] ?? 0);

        $stmtTarget = $pdo->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
        $stmtTarget->execute([':id' => $targetId]);
        $targetUser = $stmtTarget->fetch();

        if (!$targetUser) {
            set_flash('danger', 'Data pengguna tidak ditemukan.');
        } elseif ((int) $targetUser['id'] === (int) $user['id']) {
            set_flash('danger', 'Anda tidak diizinkan menghapus akun yang sedang digunakan untuk login.');
        } elseif (
            $targetUser['role'] === 'admin'
            && (int) $targetUser['is_active'] === 1
            && count_active_admins($pdo) <= 1
        ) {
            set_flash('danger', 'Akun Admin aktif terakhir tidak boleh dihapus.');
        } else {
            // Cek apakah akun sudah pernah mencatat transaksi barang masuk/keluar
            $stmtMasuk = $pdo->prepare("SELECT COUNT(*) FROM barang_masuk WHERE user_id = :id");
            $stmtMasuk->execute([':id' => $targetId]);
            $stmtKeluar = $pdo->prepare("SELECT COUNT(*) FROM barang_keluar WHERE user_id = :id");
            $stmtKeluar->execute([':id' => $targetId]);

            $totalTrx = (int) $stmtMasuk->fetchColumn() + (int) $stmtKeluar->fetchColumn();

            if ($totalTrx > 0) {
                set_flash('warning', "Akun {$targetUser['nama_lengkap']} tidak dapat dihapus karena sudah tercatat pada {$totalTrx} transaksi gudang. Gunakan tombol Nonaktifkan Akun untuk memblokir akses loginnya.");
            } else {
                $stmtDel = $pdo->prepare("DELETE FROM users WHERE id = :id");
                $stmtDel->execute([':id' => $targetId]);

                log_activity(
                    $pdo,
                    (int) $user['id'],
                    $user['nama_lengkap'],
                    $user['role'],
                    'Hapus Pengguna',
                    "Menghapus akun @{$targetUser['username']} ({$targetUser['nama_lengkap']}, role: " . role_label($targetUser['role']) . ').'
                );

                set_flash('success', "Akun {$targetUser['nama_lengkap']} (@{$targetUser['username']}) berhasil dihapus.");
            }
        }
        redirect('admin/users.php');
    }
}

// Pencarian & Filter Data Pengguna
$search     = trim((string) ($_GET['q'] ?? ''));
$filterRole = trim((string) ($_GET['role'] ?? ''));

$whereClauses = [];
$params       = [];

if ($search !== '') {
    $whereClauses[] = "(username LIKE :q1 OR nama_lengkap LIKE :q2)";
    $params[':q1']  = '%' . $search . '%';
    $params[':q2']  = '%' . $search . '%';
}

if (in_array($filterRole, $allowedRoles, true)) {
    $whereClauses[]  = "role = :role";
    $params[':role'] = $filterRole;
}

$sql = "SELECT id, username, nama_lengkap, role, is_active, must_change_password, last_login, created_at FROM users";
if (!empty($whereClauses)) {
    $sql .= " WHERE " . implode(' AND ', $whereClauses);
}
$sql .= " ORDER BY FIELD(role, 'admin', 'admin_gudang', 'pimpinan'), nama_lengkap ASC";

$stmtList = $pdo->prepare($sql);
$stmtList->execute($params);
$usersList = $stmtList->fetchAll();

// Hitung ringkasan pengguna
$totalActiveAdmins = count_active_admins($pdo);

$pageTitle   = 'Kelola Pengguna';
$activeMenu  = 'users';
$breadcrumbs = [
    ['label' => 'Master Data'],
    ['label' => 'Kelola Pengguna'],
];

require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h5 class="fw-bold mb-1">Manajemen Akun Pengguna</h5>
        <p class="text-muted small mb-0">Atur akun, hak akses role, dan status aktif pengguna sistem.</p>
    </div>
    <button type="button" class="btn btn-navy btn-sm px-3" data-bs-toggle="modal" data-bs-target="#modalTambahUser">
        <i class="bi bi-person-plus me-1"></i> Tambah Pengguna
    </button>
</div>

<!-- Form Pencarian & Filter Role -->
<div class="card-erp mb-3">
    <div class="card-body py-3">
        <form method="GET" action="" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label for="q" class="form-label small fw-semibold mb-1">Cari Nama / Username</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                    <input type="text" class="form-control" id="q" name="q" value="<?= e($search); ?>" placeholder="Ketik username atau nama lengkap...">
                </div>
            </div>
            <div class="col-md-4">
                <label for="role" class="form-label small fw-semibold mb-1">Filter Role</label>
                <select class="form-select form-select-sm" id="role" name="role">
                    <option value="">-- Semua Role --</option>
                    <option value="admin" <?= $filterRole === 'admin' ? 'selected' : ''; ?>>Admin</option>
                    <option value="admin_gudang" <?= $filterRole === 'admin_gudang' ? 'selected' : ''; ?>>Admin Gudang</option>
                    <option value="pimpinan" <?= $filterRole === 'pimpinan' ? 'selected' : ''; ?>>Pimpinan Perusahaan</option>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                    <i class="bi bi-funnel me-1"></i> Filter
                </button>
                <a href="<?= e(url('admin/users.php')); ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Tabel Daftar Pengguna -->
<div class="card-erp">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold small">Daftar Pengguna (<?= count($usersList); ?> akun ditemukan)</span>
        <span class="badge bg-light text-dark border">Admin Aktif: <?= $totalActiveAdmins; ?></span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover table-erp mb-0">
            <thead>
                <tr>
                    <th style="width: 50px;">No</th>
                    <th>Nama Lengkap & Username</th>
                    <th>Role</th>
                    <th>Status Akun</th>
                    <th>Login Terakhir</th>
                    <th class="text-end" style="width: 210px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($usersList)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">Tidak ada pengguna yang sesuai dengan filter pencarian.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($usersList as $index => $row): ?>
                        <?php
                        $isSelfRow       = ((int) $row['id'] === (int) $user['id']);
                        $isLastAdminRow  = ($row['role'] === 'admin' && (int) $row['is_active'] === 1 && $totalActiveAdmins <= 1);
                        $canDeactivate   = (!$isSelfRow && !$isLastAdminRow);
                        $canDelete       = (!$isSelfRow && !$isLastAdminRow);
                        $roleBadgeClass  = match ($row['role']) {
                            'admin'        => 'bg-primary',
                            'admin_gudang' => 'bg-info text-dark',
                            'pimpinan'     => 'bg-success',
                            default        => 'bg-secondary',
                        };
                        ?>
                        <tr>
                            <td><?= $index + 1; ?></td>
                            <td>
                                <div class="fw-semibold">
                                    <?= e($row['nama_lengkap']); ?>
                                    <?php if ($isSelfRow): ?>
                                        <span class="badge bg-secondary ms-1" style="font-size: 10px;">Akun Anda</span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-muted small">
                                    @<?= e($row['username']); ?>
                                    <?php if ((int) $row['must_change_password'] === 1): ?>
                                        &bull; <span class="text-warning fw-semibold">Wajib ganti password</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= $roleBadgeClass; ?>"><?= e(role_label($row['role'])); ?></span>
                            </td>
                            <td>
                                <?php if ((int) $row['is_active'] === 1): ?>
                                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Aktif</span>
                                <?php else: ?>
                                    <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="small text-muted">
                                <?= !empty($row['last_login']) ? e(format_datetime($row['last_login'])) : 'Belum pernah login'; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <!-- Tombol Edit -->
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-primary btn-edit-user"
                                    title="Edit Pengguna"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalEditUser"
                                    data-id="<?= (int) $row['id']; ?>"
                                    data-username="<?= e($row['username']); ?>"
                                    data-nama="<?= e($row['nama_lengkap']); ?>"
                                    data-role="<?= e($row['role']); ?>"
                                    data-active="<?= (int) $row['is_active']; ?>"
                                    data-isself="<?= $isSelfRow ? '1' : '0'; ?>"
                                    data-islastadmin="<?= $isLastAdminRow ? '1' : '0'; ?>"
                                >
                                    <i class="bi bi-pencil-square"></i>
                                </button>

                                <!-- Tombol Aktifkan / Nonaktifkan -->
                                <?php if ($canDeactivate || (int) $row['is_active'] === 0): ?>
                                    <form method="POST" action="" class="d-inline">
                                        <?= csrf_field(); ?>
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="id" value="<?= (int) $row['id']; ?>">
                                        <button
                                            type="submit"
                                            class="btn btn-sm <?= (int) $row['is_active'] === 1 ? 'btn-outline-warning' : 'btn-outline-success'; ?>"
                                            title="<?= (int) $row['is_active'] === 1 ? 'Nonaktifkan Akun' : 'Aktifkan Akun'; ?>"
                                            data-confirm="Yakin ingin <?= (int) $row['is_active'] === 1 ? 'menonaktifkan' : 'mengaktifkan'; ?> akun <?= e($row['nama_lengkap']); ?>?"
                                        >
                                            <i class="bi <?= (int) $row['is_active'] === 1 ? 'bi-person-slash' : 'bi-person-check'; ?>"></i>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" disabled title="Tidak dapat dinonaktifkan">
                                        <i class="bi bi-person-slash"></i>
                                    </button>
                                <?php endif; ?>

                                <!-- Tombol Hapus -->
                                <?php if ($canDelete): ?>
                                    <form method="POST" action="" class="d-inline">
                                        <?= csrf_field(); ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $row['id']; ?>">
                                        <button
                                            type="submit"
                                            class="btn btn-sm btn-outline-danger"
                                            title="Hapus Pengguna"
                                            data-confirm="Hapus akun <?= e($row['nama_lengkap']); ?> (@<?= e($row['username']); ?>)? Tindakan ini tidak dapat dibatalkan."
                                        >
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" disabled title="Akun sendiri atau Admin terakhir tidak boleh dihapus">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL TAMBAH PENGGUNA -->
<div class="modal fade" id="modalTambahUser" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="" class="modal-content" autocomplete="off">
            <?= csrf_field(); ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="bi bi-person-plus me-2 text-primary"></i>Tambah Pengguna Baru</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label for="add_nama" class="form-label small fw-semibold">Nama Lengkap</label>
                    <input type="text" class="form-control" id="add_nama" name="nama_lengkap" required maxlength="100">
                </div>
                <div class="mb-3">
                    <label for="add_username" class="form-label small fw-semibold">Username</label>
                    <input type="text" class="form-control" id="add_username" name="username" required minlength="3" maxlength="50" pattern="[a-zA-Z0-9._-]{3,50}">
                    <div class="form-text">Huruf, angka, titik, underscore, atau tanda hubung (tanpa spasi).</div>
                </div>
                <div class="mb-3">
                    <label for="add_password" class="form-label small fw-semibold">Password Awal</label>
                    <input type="password" class="form-control" id="add_password" name="password" required minlength="8">
                    <div class="form-text">Minimal 8 karakter dengan kombinasi huruf dan angka.</div>
                </div>
                <div class="mb-3">
                    <label for="add_role" class="form-label small fw-semibold">Role Hak Akses</label>
                    <select class="form-select" id="add_role" name="role" required>
                        <option value="admin_gudang">Admin Gudang</option>
                        <option value="pimpinan">Pimpinan Perusahaan</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" id="add_active" name="is_active" checked>
                    <label class="form-check-label small" for="add_active">Akun langsung aktif</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="add_must_change" name="must_change_password" checked>
                    <label class="form-check-label small" for="add_must_change">Wajib ganti password saat login pertama</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-navy btn-sm">Simpan Pengguna</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL EDIT PENGGUNA -->
<div class="modal fade" id="modalEditUser" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="" class="modal-content" autocomplete="off">
            <?= csrf_field(); ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit_id">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2 text-primary"></i>Edit Data Pengguna</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info small py-2 d-none" id="editProtectedNotice">
                    Role dan status aktif tidak dapat diubah karena akun ini adalah akun Anda sendiri atau Admin aktif terakhir.
                </div>
                <div class="mb-3">
                    <label for="edit_nama" class="form-label small fw-semibold">Nama Lengkap</label>
                    <input type="text" class="form-control" id="edit_nama" name="nama_lengkap" required maxlength="100">
                </div>
                <div class="mb-3">
                    <label for="edit_username" class="form-label small fw-semibold">Username</label>
                    <input type="text" class="form-control" id="edit_username" name="username" required minlength="3" maxlength="50" pattern="[a-zA-Z0-9._-]{3,50}">
                </div>
                <div class="mb-3">
                    <label for="edit_role" class="form-label small fw-semibold">Role Hak Akses</label>
                    <select class="form-select" id="edit_role" name="role" required>
                        <option value="admin">Admin</option>
                        <option value="admin_gudang">Admin Gudang</option>
                        <option value="pimpinan">Pimpinan Perusahaan</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label for="edit_password" class="form-label small fw-semibold">Password Baru <span class="text-muted fw-normal">(Opsional)</span></label>
                    <input type="password" class="form-control" id="edit_password" name="password" minlength="8" placeholder="Kosongkan jika tidak ingin mengganti password">
                </div>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" id="edit_active" name="is_active">
                    <label class="form-check-label small" for="edit_active">Akun Aktif</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="edit_must_change" name="must_change_password" checked>
                    <label class="form-check-label small" for="edit_must_change">Jika password direset, wajibkan ganti password saat login</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-navy btn-sm">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
document.addEventListener('DOMContentLoaded', function () {
    const editButtons = document.querySelectorAll('.btn-edit-user');
    const idInput = document.getElementById('edit_id');
    const namaInput = document.getElementById('edit_nama');
    const usernameInput = document.getElementById('edit_username');
    const roleSelect = document.getElementById('edit_role');
    const passwordInput = document.getElementById('edit_password');
    const activeCheckbox = document.getElementById('edit_active');
    const protectedNotice = document.getElementById('editProtectedNotice');

    editButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            const isProtected = (btn.dataset.isself === '1' || btn.dataset.islastadmin === '1');

            idInput.value = btn.dataset.id || '';
            namaInput.value = btn.dataset.nama || '';
            usernameInput.value = btn.dataset.username || '';
            roleSelect.value = btn.dataset.role || 'admin_gudang';
            passwordInput.value = '';
            activeCheckbox.checked = (btn.dataset.active === '1');

            if (isProtected) {
                protectedNotice.classList.remove('d-none');
            } else {
                protectedNotice.classList.add('d-none');
            }
        });
    });
});
</script>
HTML;

require_once __DIR__ . '/../includes/footer.php';