<?php
require_once __DIR__ . '/../includes/auth.php';

if (is_logged_in()) {
    $user = current_user();

    log_activity(
        $pdo,
        $user['id'],
        $user['nama_lengkap'],
        $user['role'],
        'Logout',
        'Pengguna keluar dari sistem.'
    );
}

destroy_user_session();

// Mulai session baru hanya untuk menampilkan pesan flash di halaman login
session_start();
set_flash('info', 'Anda telah berhasil keluar dari sistem.');
redirect('auth/login.php');