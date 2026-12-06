<?php
require_once __DIR__ . '/../config/database.php';

$akunAwal = [
    [
        'username'     => 'admin',
        'password'     => 'Admin123!',
        'nama_lengkap' => 'Administrator Sistem',
        'role'         => 'admin',
    ],
    [
        'username'     => 'gudang',
        'password'     => 'Gudang123!',
        'nama_lengkap' => 'Staf Admin Gudang',
        'role'         => 'admin_gudang',
    ],
    [
        'username'     => 'pimpinan',
        'password'     => 'Pimpinan123!',
        'nama_lengkap' => 'Pimpinan Perusahaan',
        'role'         => 'pimpinan',
    ],
];

$hasilAkun = [];

try {
    $stmt = $pdo->prepare("
        INSERT INTO users (username, password, nama_lengkap, role, is_active, must_change_password)
        VALUES (:username, :password, :nama_lengkap, :role, 1, 1)
        ON DUPLICATE KEY UPDATE
            password = VALUES(password),
            nama_lengkap = VALUES(nama_lengkap),
            role = VALUES(role),
            is_active = 1,
            must_change_password = 1
    ");

    foreach ($akunAwal as $akun) {
        $hash = password_hash($akun['password'], PASSWORD_DEFAULT);
        $stmt->execute([
            ':username'     => $akun['username'],
            ':password'     => $hash,
            ':nama_lengkap' => $akun['nama_lengkap'],
            ':role'         => $akun['role'],
        ]);

        $valid = password_verify($akun['password'], $hash);
        $hasilAkun[] = [
            'username' => $akun['username'],
            'role'     => $akun['role'],
            'status'   => $valid ? 'Hash Valid (Siap Login)' : 'Gagal Verifikasi',
        ];
    }

    $daftarTabel  = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    $jumlahBarang = $pdo->query("SELECT COUNT(*) FROM jenis_barang")->fetchColumn();
} catch (PDOException $e) {
    die("Gagal melakukan inisialisasi akun: " . htmlspecialchars($e->getMessage()));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi Database - PT Multimandiri Duta Selaras</title>
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #f4f6f9; color: #1e293b; padding: 32px 16px; }
        .box { max-width: 680px; margin: 0 auto; background: #fff; padding: 28px; border-radius: 12px; box-shadow: 0 4px 20px rgba(15,23,42,.08); border-top: 5px solid #0f2942; }
        .ok { background: #dcfce7; color: #166534; padding: 10px 14px; border-radius: 8px; font-weight: 600; margin-bottom: 20px; }
        h2 { margin: 0 0 12px; color: #0f2942; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; font-size: 14px; }
        th, td { border: 1px solid #e2e8f0; padding: 10px; text-align: left; }
        th { background: #f8fafc; color: #0f2942; }
        .note { margin-top: 18px; font-size: 13px; color: #475569; background: #f8fafc; padding: 12px; border-radius: 8px; }
    </style>
</head>
<body>
    <div class="box">
        <h2>Verifikasi Koneksi Database & Akun Awal</h2>
        <div class="ok">Berhasil terhubung ke database <strong><?= htmlspecialchars(DB_NAME); ?></strong> via PDO.</div>

        <p><strong>Jumlah tabel terdeteksi:</strong> <?= count($daftarTabel); ?> tabel (<?= htmlspecialchars(implode(', ', $daftarTabel)); ?>)</p>
        <p><strong>Jumlah data awal jenis oli & grease:</strong> <?= (int) $jumlahBarang; ?> item</p>

        <table>
            <thead>
                <tr>
                    <th>Username</th>
                    <th>Role</th>
                    <th>Status Enkripsi Password</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($hasilAkun as $row): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($row['username']); ?></strong></td>
                        <td><?= htmlspecialchars($row['role']); ?></td>
                        <td><?= htmlspecialchars($row['status']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="note">
            Tahap 3 selesai! Ketiga akun awal (<strong>admin</strong>, <strong>gudang</strong>, <strong>pimpinan</strong>) sudah siap digunakan untuk login di Tahap 4.
        </div>
    </div>
</body>
</html>