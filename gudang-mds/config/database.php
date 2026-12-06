<?php
// Pengaturan zona waktu Indonesia Barat
date_default_timezone_set('Asia/Jakarta');

// Konfigurasi koneksi database (ubah bagian ini saat publish ke hosting)
define('DB_HOST', 'localhost');
define('DB_NAME', 'db_gudang_mds');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// URL dasar aplikasi
define('BASE_URL', '/gudang-mds');

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
} catch (PDOException $e) {
    http_response_code(500);
    die("Koneksi ke database gagal: " . htmlspecialchars($e->getMessage()));
}