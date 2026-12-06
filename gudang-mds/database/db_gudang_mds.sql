-- =====================================================================
-- DATABASE: Sistem Informasi Manajemen Gudang PT Multimandiri Duta Selaras
-- Nama Database: db_gudang_mds
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `db_gudang_mds`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `db_gudang_mds`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `activity_logs`;
DROP TABLE IF EXISTS `barang_keluar`;
DROP TABLE IF EXISTS `barang_masuk`;
DROP TABLE IF EXISTS `jenis_barang`;
DROP TABLE IF EXISTS `settings`;
DROP TABLE IF EXISTS `users`;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. Tabel users (Akun Pengguna dan Role)
-- ---------------------------------------------------------------------
CREATE TABLE `users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(50) NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    `nama_lengkap` VARCHAR(100) NOT NULL,
    `role` ENUM('admin', 'admin_gudang', 'pimpinan') NOT NULL DEFAULT 'admin_gudang',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `must_change_password` TINYINT(1) NOT NULL DEFAULT 1,
    `last_login` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_users_username` (`username`),
    KEY `idx_users_role` (`role`),
    KEY `idx_users_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. Tabel jenis_barang (Data Master Oli dan Grease)
-- ---------------------------------------------------------------------
CREATE TABLE `jenis_barang` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `kode_barang` VARCHAR(30) NOT NULL,
    `nama_barang` VARCHAR(150) NOT NULL,
    `jenis_barang` VARCHAR(50) NOT NULL,
    `merek` VARCHAR(100) NOT NULL,
    `satuan` VARCHAR(30) NOT NULL,
    `stok_tersedia` INT NOT NULL DEFAULT 0,
    `stok_minimum` INT NOT NULL DEFAULT 10,
    `keterangan` TEXT NULL,
    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_jenis_barang_kode` (`kode_barang`),
    KEY `idx_jenis_barang_nama` (`nama_barang`),
    KEY `idx_jenis_barang_jenis` (`jenis_barang`),
    KEY `idx_jenis_barang_merek` (`merek`),
    KEY `idx_jenis_barang_stok` (`stok_tersedia`, `stok_minimum`),
    CONSTRAINT `chk_stok_tersedia` CHECK (`stok_tersedia` >= 0),
    CONSTRAINT `chk_stok_minimum` CHECK (`stok_minimum` >= 0),
    CONSTRAINT `fk_jenis_barang_user`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. Tabel barang_masuk (Transaksi Barang Masuk)
-- ---------------------------------------------------------------------
CREATE TABLE `barang_masuk` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `no_transaksi` VARCHAR(40) NOT NULL,
    `tanggal_masuk` DATE NOT NULL,
    `jenis_barang_id` INT UNSIGNED NOT NULL,
    `jumlah` INT NOT NULL,
    `supplier` VARCHAR(150) NOT NULL,
    `keterangan` TEXT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_bm_no_transaksi` (`no_transaksi`),
    KEY `idx_bm_tanggal` (`tanggal_masuk`),
    KEY `idx_bm_barang` (`jenis_barang_id`),
    KEY `idx_bm_user` (`user_id`),
    CONSTRAINT `chk_bm_jumlah` CHECK (`jumlah` > 0),
    CONSTRAINT `fk_bm_jenis_barang`
        FOREIGN KEY (`jenis_barang_id`) REFERENCES `jenis_barang` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    CONSTRAINT `fk_bm_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4. Tabel barang_keluar (Transaksi Barang Keluar)
-- ---------------------------------------------------------------------
CREATE TABLE `barang_keluar` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `no_transaksi` VARCHAR(40) NOT NULL,
    `tanggal_keluar` DATE NOT NULL,
    `jenis_barang_id` INT UNSIGNED NOT NULL,
    `jumlah` INT NOT NULL,
    `tujuan` VARCHAR(150) NOT NULL,
    `keterangan` TEXT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_bk_no_transaksi` (`no_transaksi`),
    KEY `idx_bk_tanggal` (`tanggal_keluar`),
    KEY `idx_bk_barang` (`jenis_barang_id`),
    KEY `idx_bk_user` (`user_id`),
    CONSTRAINT `chk_bk_jumlah` CHECK (`jumlah` > 0),
    CONSTRAINT `fk_bk_jenis_barang`
        FOREIGN KEY (`jenis_barang_id`) REFERENCES `jenis_barang` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    CONSTRAINT `fk_bk_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5. Tabel activity_logs (Riwayat Aktivitas Pengguna)
-- ---------------------------------------------------------------------
CREATE TABLE `activity_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NULL DEFAULT NULL,
    `nama_pengguna` VARCHAR(100) NOT NULL,
    `role` VARCHAR(30) NOT NULL,
    `aktivitas` VARCHAR(100) NOT NULL,
    `keterangan` TEXT NOT NULL,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_logs_user` (`user_id`),
    KEY `idx_logs_aktivitas` (`aktivitas`),
    KEY `idx_logs_created` (`created_at`),
    CONSTRAINT `fk_logs_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6. Tabel settings (Pengaturan Aplikasi)
-- ---------------------------------------------------------------------
CREATE TABLE `settings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `setting_key` VARCHAR(100) NOT NULL,
    `setting_value` TEXT NULL,
    `keterangan` VARCHAR(255) NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_settings_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- DATA AWAL (SEED DATA)
-- =====================================================================

INSERT INTO `settings` (`setting_key`, `setting_value`, `keterangan`) VALUES
('app_name', 'Sistem Informasi Manajemen Gudang', 'Nama utama aplikasi'),
('company_name', 'PT Multimandiri Duta Selaras', 'Nama resmi perusahaan'),
('company_address', 'Jakarta, Indonesia', 'Alamat kantor atau gudang'),
('company_phone', '(021) 0000-0000', 'Nomor telepon perusahaan'),
('company_email', 'gudang@multimandiri.co.id', 'Email resmi operasional gudang'),
('default_min_stock', '10', 'Nilai standar batas minimum stok untuk barang baru'),
('footer_text', 'PT Multimandiri Duta Selaras - Sistem Informasi Manajemen Gudang', 'Teks footer laporan dan aplikasi');

INSERT INTO `users` (`username`, `password`, `nama_lengkap`, `role`, `is_active`, `must_change_password`) VALUES
('admin', 'MENUNGGU_HASH_PHP', 'Administrator Sistem', 'admin', 1, 1),
('gudang', 'MENUNGGU_HASH_PHP', 'Staf Admin Gudang', 'admin_gudang', 1, 1),
('pimpinan', 'MENUNGGU_HASH_PHP', 'Pimpinan Perusahaan', 'pimpinan', 1, 1);

INSERT INTO `jenis_barang` (`kode_barang`, `nama_barang`, `jenis_barang`, `merek`, `satuan`, `stok_tersedia`, `stok_minimum`, `keterangan`, `created_by`) VALUES
('OLI-0001', 'Oli Mesin Diesel SAE 15W-40', 'Oli Mesin', 'Pertamina Meditran SX', 'Drum', 25, 10, 'Pelumas mesin alat berat diesel (kapasitas 209L/drum)', 1),
('OLI-0002', 'Oli Hidrolik ISO VG 46', 'Oli Hidrolik', 'Shell Tellus S2 MX', 'Drum', 8, 10, 'Pelumas sistem hidrolik excavator dan loader', 1),
('OLI-0003', 'Oli Transmisi SAE 30', 'Oli Transmisi', 'Mobiltrans HD', 'Pail', 15, 5, 'Pelumas transmisi heavy duty (20L/pail)', 1),
('OLI-0004', 'Oli Gardan SAE 85W-140', 'Oli Gardan', 'Castrol Transmax', 'Pail', 0, 5, 'Pelumas diferensial dan final drive alat berat', 1),
('GRS-0001', 'Heavy Duty Lithium Grease NLGI 2', 'Grease', 'Shell Gadus S2 V220', 'Pail', 12, 8, 'Gemuk serbaguna untuk bearing dan pin bucket', 1);