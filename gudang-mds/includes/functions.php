<?php
// Fungsi pembantu global untuk keamanan, format data, pengaturan, dan log aktivitas

/**
 * Mencegah serangan XSS saat menampilkan teks ke HTML.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Menghasilkan URL lengkap berdasarkan BASE_URL di config/database.php.
 */
function url(string $path = ''): string
{
    $cleanPath = ltrim($path, '/');
    return rtrim(BASE_URL, '/') . ($cleanPath !== '' ? '/' . $cleanPath : '/');
}

/**
 * Redirect aman ke path aplikasi.
 */
function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

/**
 * Menghasilkan atau mengambil CSRF token sesi saat ini.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Membuat input hidden CSRF untuk diletakkan di dalam tag <form>.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Memvalidasi CSRF token yang dikirimkan form.
 */
function verify_csrf_token(?string $token): bool
{
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Menyimpan pesan notifikasi sementara (flash message) di session.
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash_message'] = [
        'type'    => $type, // success, danger, warning, info
        'message' => $message,
    ];
}

/**
 * Mengambil dan langsung menghapus pesan flash agar hanya tampil sekali.
 */
function get_flash(): ?array
{
    if (!isset($_SESSION['flash_message'])) {
        return null;
    }
    $flash = $_SESSION['flash_message'];
    unset($_SESSION['flash_message']);
    return $flash;
}

/**
 * Mengambil seluruh pengaturan aplikasi dari tabel settings.
 */
function get_app_settings(PDO $pdo): array
{
    static $cachedSettings = null;
    if ($cachedSettings !== null) {
        return $cachedSettings;
    }

    $defaults = [
        'app_name'          => 'Sistem Informasi Manajemen Gudang',
        'company_name'      => 'PT Multimandiri Duta Selaras',
        'company_address'   => 'Jakarta, Indonesia',
        'company_phone'     => '(021) 0000-0000',
        'company_email'     => 'gudang@multimandiri.co.id',
        'default_min_stock' => '10',
        'footer_text'       => 'PT Multimandiri Duta Selaras - Sistem Informasi Manajemen Gudang',
    ];

    try {
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
        $rows = $stmt->fetchAll();
        foreach ($rows as $row) {
            $defaults[$row['setting_key']] = $row['setting_value'];
        }
    } catch (PDOException $e) {
        // Gunakan nilai default jika tabel belum tersedia
    }

    $cachedSettings = $defaults;
    return $cachedSettings;
}

/**
 * Label bahasa Indonesia yang rapi untuk setiap role.
 */
function role_label(string $role): string
{
    return match ($role) {
        'admin'        => 'Admin',
        'admin_gudang' => 'Admin Gudang',
        'pimpinan'     => 'Pimpinan Perusahaan',
        default        => ucfirst($role),
    };
}

/**
 * Menentukan halaman dashboard tujuan sesuai role pengguna.
 */
function dashboard_path_by_role(string $role): string
{
    return match ($role) {
        'admin'        => 'admin/dashboard.php',
        'admin_gudang' => 'gudang/dashboard.php',
        'pimpinan'     => 'pimpinan/dashboard.php',
        default        => 'auth/login.php',
    };
}

/**
 * Mendapatkan IP Address pengguna.
 */
function get_client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/**
 * Mencatat aktivitas pengguna ke tabel activity_logs (permanen, tidak bisa diedit/dihapus).
 */
function log_activity(
    PDO $pdo,
    ?int $userId,
    string $namaPengguna,
    string $role,
    string $aktivitas,
    string $keterangan
): void {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO activity_logs (user_id, nama_pengguna, role, aktivitas, keterangan, ip_address)
            VALUES (:user_id, :nama_pengguna, :role, :aktivitas, :keterangan, :ip_address)
        ");
        $stmt->execute([
            ':user_id'       => $userId,
            ':nama_pengguna' => $namaPengguna,
            ':role'          => $role,
            ':aktivitas'     => $aktivitas,
            ':keterangan'    => $keterangan,
            ':ip_address'    => get_client_ip(),
        ]);
    } catch (PDOException $e) {
        // Hindari menghentikan proses utama jika pencatatan log gagal
    }
}

/**
 * Menentukan status stok barang (Aman, Stok Menipis, Stok Habis).
 */
function get_stock_status(int $stokTersedia, int $stokMinimum): array
{
    if ($stokTersedia <= 0) {
        return ['label' => 'Stok Habis', 'badge' => 'danger', 'code' => 'habis'];
    }
    if ($stokTersedia <= $stokMinimum) {
        return ['label' => 'Stok Menipis', 'badge' => 'warning text-dark', 'code' => 'menipis'];
    }
    return ['label' => 'Aman', 'badge' => 'success', 'code' => 'aman'];
}

/**
 * Format angka ribuan standar Indonesia.
 */
function format_number(int|float $number): string
{
    return number_format($number, 0, ',', '.');
}

/**
 * Format tanggal menjadi dd-mm-yyyy.
 */
function format_date(?string $date): string
{
    if (empty($date)) {
        return '-';
    }
    $timestamp = strtotime($date);
    return $timestamp ? date('d-m-Y', $timestamp) : '-';
}

/**
 * Format tanggal dan waktu lengkap menjadi dd-mm-yyyy HH:ii WIB.
 */
function format_datetime(?string $datetime): string
{
    if (empty($datetime)) {
        return '-';
    }
    $timestamp = strtotime($datetime);
    return $timestamp ? date('d-m-Y H:i', $timestamp) . ' WIB' : '-';
}