<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

// Konfigurasi keamanan session PHP
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

/**
 * Memeriksa apakah pengguna sudah login.
 */
function is_logged_in(): bool
{
    return isset($_SESSION['user_id'], $_SESSION['user_role']);
}

/**
 * Mengambil data pengguna yang sedang login dari session.
 */
function current_user(): ?array
{
    if (!is_logged_in()) {
        return null;
    }

    return [
        'id'                   => (int) $_SESSION['user_id'],
        'username'             => (string) ($_SESSION['user_username'] ?? ''),
        'nama_lengkap'         => (string) ($_SESSION['user_nama'] ?? ''),
        'role'                 => (string) ($_SESSION['user_role'] ?? ''),
        'must_change_password' => (int) ($_SESSION['must_change_password'] ?? 0),
    ];
}

/**
 * Menghapus seluruh data session dengan aman.
 */
function destroy_user_session(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}

/**
 * Wajib dipanggil pada setiap halaman yang membutuhkan login.
 * Sekaligus menyinkronkan status aktif akun & kewajiban ganti password dari database.
 */
function require_login(bool $allowChangePasswordPage = false): array
{
    global $pdo;

    if (!is_logged_in()) {
        set_flash('warning', 'Silakan login terlebih dahulu untuk mengakses sistem.');
        redirect('auth/login.php');
    }

    // Verifikasi ulang ke database agar akun yang dinonaktifkan/dihapus langsung keluar
    $stmt = $pdo->prepare("
        SELECT id, username, nama_lengkap, role, is_active, must_change_password
        FROM users
        WHERE id = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => (int) $_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user || (int) $user['is_active'] !== 1) {
        destroy_user_session();
        session_start();
        set_flash('danger', 'Sesi berakhir atau akun Anda telah dinonaktifkan oleh Administrator.');
        redirect('auth/login.php');
    }

    // Perbarui data session jika ada perubahan nama/role dari admin
    $_SESSION['user_username']        = $user['username'];
    $_SESSION['user_nama']            = $user['nama_lengkap'];
    $_SESSION['user_role']            = $user['role'];
    $_SESSION['must_change_password'] = (int) $user['must_change_password'];

    // Paksa pengguna mengganti password awal saat pertama kali login
    if ((int) $user['must_change_password'] === 1 && !$allowChangePasswordPage) {
        set_flash('warning', 'Demi keamanan, Anda wajib mengganti password awal sebelum menggunakan sistem.');
        redirect('auth/change_password.php');
    }

    return $user;
}

/**
 * Pembatasan hak akses di sisi backend berdasarkan daftar role yang diizinkan.
 */
function require_role(array $allowedRoles): array
{
    $user = require_login();

    if (!in_array($user['role'], $allowedRoles, true)) {
        http_response_code(403);
        $dashboardUrl = url(dashboard_path_by_role($user['role']));
        ?>
        <!DOCTYPE html>
        <html lang="id">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>403 - Akses Ditolak</title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
        </head>
        <body class="bg-light d-flex align-items-center justify-content-center min-vh-100">
            <div class="card shadow-sm border-0 p-4 text-center" style="max-width: 460px;">
                <h1 class="display-5 fw-bold text-danger mb-2">403</h1>
                <h5 class="fw-semibold mb-2">Akses Ditolak</h5>
                <p class="text-muted small mb-4">
                    Akun Anda dengan role <strong><?= e(role_label($user['role'])); ?></strong>
                    tidak memiliki izin untuk membuka halaman ini.
                </p>
                <a href="<?= e($dashboardUrl); ?>" class="btn btn-primary">Kembali ke Dashboard Anda</a>
            </div>
        </body>
        </html>
        <?php
        exit;
    }

    return $user;
}