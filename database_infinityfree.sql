-- =====================================================================
--  PRESENSIA — Sistem Informasi Absensi Karyawan
--  VERSI KHUSUS InfinityFree / hosting cPanel shared.
--
--  CARA IMPORT:
--    1. Buka phpMyAdmin dari panel InfinityFree.
--    2. Pilih dulu database Anda di sebelah kiri (nama diawali "if0_...").
--    3. Buka tab Import → pilih file ini → klik Import / Go.
--
--  Catatan: file ini TIDAK membuat database sendiri (tidak ada
--  CREATE DATABASE / USE), karena di hosting shared nama database
--  sudah dibuat lewat panel dan diawali "if0_". Cukup pilih database
--  tersebut lebih dulu, lalu jalankan import ini.
-- =====================================================================

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `pengajuan_izin`;
DROP TABLE IF EXISTS `absensi`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. USERS
-- ---------------------------------------------------------------------
CREATE TABLE `users` (
  `id`              INT(11) NOT NULL AUTO_INCREMENT,
  `nik`             VARCHAR(20)  NOT NULL,
  `username`        VARCHAR(50)  NOT NULL,
  `password`        VARCHAR(255) NOT NULL COMMENT 'bcrypt password_hash()',
  `nama_lengkap`    VARCHAR(100) NOT NULL,
  `status_karyawan` ENUM('Magang','Karyawan Kontrak','Satpam') NOT NULL DEFAULT 'Karyawan Kontrak',
  `role`            ENUM('admin','management','staff') NOT NULL DEFAULT 'staff',
  `created_at`      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_nik` (`nik`),
  UNIQUE KEY `uq_users_username` (`username`),
  KEY `idx_users_role` (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. ABSENSI
-- ---------------------------------------------------------------------
CREATE TABLE `absensi` (
  `id`         INT(11) NOT NULL AUTO_INCREMENT,
  `user_id`    INT(11) NOT NULL,
  `tanggal`    DATE    NOT NULL,
  `jam_masuk`  TIME    DEFAULT NULL,
  `jam_keluar` TIME    DEFAULT NULL,
  `jam_lembur` TIME    NOT NULL DEFAULT '00:00:00',
  `status`     ENUM('Hadir','Terlambat','Alpha') NOT NULL DEFAULT 'Hadir',
  -- Lokasi absen (GPS). NULL bila validasi lokasi nonaktif / tidak terkirim.
  `lat_masuk`    DECIMAL(10,7) DEFAULT NULL,
  `lon_masuk`    DECIMAL(10,7) DEFAULT NULL,
  `jarak_masuk`  INT UNSIGNED  DEFAULT NULL COMMENT 'meter dari kantor',
  `lat_keluar`   DECIMAL(10,7) DEFAULT NULL,
  `lon_keluar`   DECIMAL(10,7) DEFAULT NULL,
  `jarak_keluar` INT UNSIGNED  DEFAULT NULL COMMENT 'meter dari kantor',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_absensi_user_tanggal` (`user_id`,`tanggal`),
  KEY `idx_absensi_tanggal` (`tanggal`),
  CONSTRAINT `fk_absensi_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. PENGAJUAN IZIN
-- ---------------------------------------------------------------------
CREATE TABLE `pengajuan_izin` (
  `id`              INT(11) NOT NULL AUTO_INCREMENT,
  `user_id`         INT(11) NOT NULL,
  `jenis`           ENUM('Izin','Sakit','Cuti') NOT NULL DEFAULT 'Izin',
  `tanggal_mulai`   DATE NOT NULL,
  `tanggal_selesai` DATE NOT NULL,
  `alasan`          TEXT NOT NULL,
  `status`          ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `created_at`      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_izin_user` (`user_id`),
  KEY `idx_izin_status` (`status`),
  CONSTRAINT `fk_izin_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
--  DATA AWAL
--  Password default (bcrypt / password_hash):
--    admin    : admin123
--    manager  : manage123
--    semua staff (budi, siti, agus, rina, joko) : staff123
-- =====================================================================
INSERT INTO `users` (`nik`,`username`,`password`,`nama_lengkap`,`status_karyawan`,`role`) VALUES
('1001','admin',  '$2y$12$KccOssaQS3IhrD5snoh3LeCqJNUMvYnpI73Q1KnZYk0PKF7.Rf7KS','Administrator Sistem','Karyawan Kontrak','admin'),
('1002','manager','$2y$12$13Ew9/FG5ptan5Q4tS88V.2vt4TO2fU3tdhaSzCkn05P/JRpifLQ.','Dewi Kurniasih','Karyawan Kontrak','management'),
('2001','budi',   '$2y$12$gvR9h6JHrx2nbJ/6urJxROv.aGiKOPWpmOY8ziF9eh7xBWOVQhvVm','Budi Santoso','Karyawan Kontrak','staff'),
('2002','siti',   '$2y$12$gvR9h6JHrx2nbJ/6urJxROv.aGiKOPWpmOY8ziF9eh7xBWOVQhvVm','Siti Aminah','Magang','staff'),
('2003','agus',   '$2y$12$gvR9h6JHrx2nbJ/6urJxROv.aGiKOPWpmOY8ziF9eh7xBWOVQhvVm','Agus Prasetyo','Satpam','staff'),
('2004','rina',   '$2y$12$gvR9h6JHrx2nbJ/6urJxROv.aGiKOPWpmOY8ziF9eh7xBWOVQhvVm','Rina Melati','Karyawan Kontrak','staff'),
('2005','joko',   '$2y$12$gvR9h6JHrx2nbJ/6urJxROv.aGiKOPWpmOY8ziF9eh7xBWOVQhvVm','Joko Widodo Pratama','Magang','staff');

-- Contoh log absensi 12 hari terakhir (agar grafik & paginasi langsung ada isinya)
INSERT INTO `absensi` (`user_id`,`tanggal`,`jam_masuk`,`jam_keluar`,`jam_lembur`,`status`)
SELECT u.id,
       DATE_SUB(CURDATE(), INTERVAL d.n DAY),
       IF(MOD(u.id + d.n, 4) = 0, '08:21:14', '07:41:05'),
       IF(MOD(u.id + d.n, 5) = 0, '19:05:00', '17:02:30'),
       IF(MOD(u.id + d.n, 5) = 0, '02:05:00', '00:00:00'),
       IF(MOD(u.id + d.n, 4) = 0, 'Terlambat', 'Hadir')
FROM `users` u
CROSS JOIN (
  SELECT 1 n UNION ALL SELECT 2  UNION ALL SELECT 3  UNION ALL SELECT 4
  UNION ALL SELECT 5 UNION ALL SELECT 6  UNION ALL SELECT 7  UNION ALL SELECT 8
  UNION ALL SELECT 9 UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12
) d
WHERE u.role <> 'admin'
  AND DAYOFWEEK(DATE_SUB(CURDATE(), INTERVAL d.n DAY)) NOT IN (1,7);

-- Beberapa hari Alpha untuk melengkapi grafik rasio kedisiplinan
UPDATE `absensi`
SET `status` = 'Alpha', `jam_masuk` = NULL, `jam_keluar` = NULL, `jam_lembur` = '00:00:00'
WHERE MOD(`user_id` + DAY(`tanggal`), 9) = 0;

-- Contoh pengajuan izin
INSERT INTO `pengajuan_izin` (`user_id`,`jenis`,`tanggal_mulai`,`tanggal_selesai`,`alasan`,`status`) VALUES
(3,'Sakit', CURDATE(), CURDATE(), 'Demam tinggi, disertai surat keterangan dokter.', 'Pending'),
(4,'Cuti',  DATE_ADD(CURDATE(), INTERVAL 3 DAY), DATE_ADD(CURDATE(), INTERVAL 5 DAY), 'Menghadiri acara pernikahan keluarga di luar kota.', 'Pending'),
(5,'Izin',  DATE_SUB(CURDATE(), INTERVAL 4 DAY), DATE_SUB(CURDATE(), INTERVAL 4 DAY), 'Mengurus dokumen kependudukan di kelurahan.', 'Approved'),
(6,'Cuti',  DATE_SUB(CURDATE(), INTERVAL 9 DAY), DATE_SUB(CURDATE(), INTERVAL 7 DAY), 'Liburan keluarga yang sudah dijadwalkan.', 'Rejected');
