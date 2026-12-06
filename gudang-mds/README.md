# Sistem Informasi Manajemen Gudang - PT Multimandiri Duta Selaras

Website Sistem Informasi Manajemen Gudang berbasis **PHP Native**, **MySQL (PDO)**, dan **Bootstrap 5** untuk mengelola persediaan pelumas alat berat (oli dan grease) pada **PT Multimandiri Duta Selaras**.

## Fitur Utama

- **Autentikasi & Keamanan:** Login/Logout dengan PHP Session, hashing password (`password_hash`/`password_verify`), wajib ganti password saat login pertama, proteksi CSRF token, PDO Prepared Statements, dan pencegahan XSS.
- **3 Hak Akses (Role-Based Access Control di Backend):**
  - **Admin:** Akses penuh (Dashboard, Kelola Pengguna, Master Jenis Oli & Grease, Barang Masuk, Barang Keluar, Laporan, Export PDF/Excel, Riwayat Aktivitas seluruh pengguna, Batas Minimum Stok, Pengaturan Aplikasi).
  - **Admin Gudang:** Mengelola data jenis barang (tambah & edit), transaksi barang masuk & keluar, laporan, export PDF/Excel, serta melihat riwayat aktivitas pribadi.
  - **Pimpinan Perusahaan:** Mode pantau (*read-only*) untuk dashboard eksekutif, notifikasi stok minimum, pencarian/filter laporan, serta unduh laporan PDF dan Excel.
- **Perhitungan Stok Otomatis & Transaksional:** Menggunakan *Database Transaction* (`FOR UPDATE`), menolak pengeluaran melebihi stok tersedia (anti-stok negatif), serta penyesuaian stok otomatis saat edit/hapus transaksi.
- **Notifikasi Stok Minimum:** Peringatan otomatis untuk status **Stok Menipis** dan **Stok Habis** di Navbar, Dashboard, dan halaman Stok.
- **Laporan & Export:** Laporan Barang Masuk dan Laporan Stok Barang dengan Export PDF, Export Excel, dan Cetak Laporan.
- **Audit Log Permanen:** Pencatatan otomatis seluruh aktivitas penting tanpa fitur edit/hapus.

## Akun Awal (Setelah Instalasi Database)

| Role | Username | Password Awal |
| :--- | :--- | :--- |
| Admin | `admin` | `Admin123!` |
| Admin Gudang | `gudang` | `Gudang123!` |
| Pimpinan Perusahaan | `pimpinan` | `Pimpinan123!` |

> Seluruh pengguna wajib mengganti password awal saat login pertama kali.

## Cara Instalasi Lokal (XAMPP)

1. Salin folder `gudang-mds` ke dalam direktori `htdocs` milik XAMPP.
2. Nyalakan modul **Apache** dan **MySQL** di XAMPP Control Panel.
3. Buka `http://localhost/phpmyadmin/` lalu impor file `database/db_gudang_mds.sql`.
4. Sesuaikan kredensial database pada `config/database.php` jika diperlukan.
5. Jalankan `http://localhost/gudang-mds/database/setup_akun.php` satu kali untuk mengenkripsi password akun awal (hapus file `setup_akun.php` setelah aplikasi dipublikasikan ke internet).
6. Akses aplikasi di `http://localhost/gudang-mds/`.