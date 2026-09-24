-- =====================================================================
--  MIGRASI: kolom lokasi (GPS) pada tabel absensi
--  Jalankan SEKALI pada database yang sudah ada.
--
--  Cara pakai (phpMyAdmin):
--    1. Pilih database Anda di panel kiri (mis. if0_xxxxxxx_absensi).
--    2. Buka tab SQL → tempel isi file ini → Go.
--
--  Catatan: aplikasi tetap berjalan meski migrasi ini belum dijalankan
--  (kolom lokasi otomatis dilewati), tetapi koordinat absen tidak tersimpan.
-- =====================================================================

ALTER TABLE `absensi`
  ADD COLUMN `lat_masuk`    DECIMAL(10,7)   NULL DEFAULT NULL COMMENT 'Latitude saat absen masuk'   AFTER `status`,
  ADD COLUMN `lon_masuk`    DECIMAL(10,7)   NULL DEFAULT NULL COMMENT 'Longitude saat absen masuk'  AFTER `lat_masuk`,
  ADD COLUMN `jarak_masuk`  INT UNSIGNED    NULL DEFAULT NULL COMMENT 'Jarak (meter) dari kantor saat absen masuk'  AFTER `lon_masuk`,
  ADD COLUMN `lat_keluar`   DECIMAL(10,7)   NULL DEFAULT NULL COMMENT 'Latitude saat absen keluar'  AFTER `jarak_masuk`,
  ADD COLUMN `lon_keluar`   DECIMAL(10,7)   NULL DEFAULT NULL COMMENT 'Longitude saat absen keluar' AFTER `lat_keluar`,
  ADD COLUMN `jarak_keluar` INT UNSIGNED    NULL DEFAULT NULL COMMENT 'Jarak (meter) dari kantor saat absen keluar' AFTER `lon_keluar`;
