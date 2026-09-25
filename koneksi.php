<?php
/**
 * koneksi.php — Koneksi database MySQL (ekstensi mysqli)
 * ABSENSI VIVA — Sistem Informasi Absensi Karyawan
 */

// ---------------------------------------------------------------------
// Konfigurasi database — sesuaikan dengan environment Anda.
//
//  • LOKAL (XAMPP/Laragon): biarkan default di bawah (localhost / root / '').
//  • HOSTING (InfinityFree / cPanel): isi 4 nilai di blok "HOSTING" dan
//    ubah $ENVIRONMENT menjadi 'hosting'.
// ---------------------------------------------------------------------
$ENVIRONMENT = 'hosting'; // ganti ke 'hosting' saat di-upload ke InfinityFree

if ($ENVIRONMENT === 'hosting') {
    // ====== ISI SESUAI PANEL InfinityFree (MySQL Databases) ======
    define('DB_HOST', 'sql301.infinityfree.com'); // contoh: sql309.infinityfree.com
    define('DB_USER', 'if0_42992706');            // username diawali if0_
    define('DB_PASS', 'Diaz1146');   // password akun InfinityFree
    define('DB_NAME', 'if0_42992706_absensi');    // nama database (diawali if0_)
} else {
    // ====== LOKAL (XAMPP / Laragon) ======
    define('DB_HOST', 'localhost');
    define('DB_USER', 'root');
    define('DB_PASS', '');
    define('DB_NAME', 'db_absensi');
}

// Jam kerja perusahaan (dipakai untuk logika Terlambat & Lembur)
define('JAM_MASUK_BATAS',  '08:00:00'); // lebih dari jam ini => Terlambat
define('JAM_KELUAR_NORMAL', '17:00:00'); // lebih dari jam ini => dihitung lembur

// ---------------------------------------------------------------------
// VALIDASI LOKASI ABSENSI (GEOFENCING / GPS)
// ---------------------------------------------------------------------
//  MODE DEMO  : biarkan KANTOR_LAT & KANTOR_LON bernilai null.
//               Validasi lokasi otomatis NONAKTIF — absensi bisa dilakukan
//               dari mana saja, aplikasi tetap berjalan normal.
//
//  MODE NYATA : isi koordinat kantor untuk mengaktifkan pembatasan jarak.
//               Cara mendapatkan koordinat: buka Google Maps → klik kanan
//               pada lokasi kantor → angka pertama = latitude,
//               angka kedua = longitude. Contoh:
//                   define('KANTOR_LAT', -6.2000000);
//                   define('KANTOR_LON', 106.8166660);
//
//  Catatan: fitur GPS browser hanya berjalan pada koneksi HTTPS
//           (atau http://localhost saat pengembangan).
// ---------------------------------------------------------------------
define('KANTOR_LAT', null);   // latitude kantor  — null = validasi nonaktif
define('KANTOR_LON', null);   // longitude kantor — null = validasi nonaktif

define('RADIUS_METER', 150);        // toleransi jarak absen dari titik kantor

// Batas akurasi GPS yang masih diterima (meter). Isi 0 untuk MEMATIKAN
// pemeriksaan akurasi — hanya jarak yang divalidasi.
// Gambaran akurasi nyata per perangkat:
//   • HP di luar ruangan, GPS aktif : ±5–20 m
//   • HP di dalam ruangan           : ±20–150 m
//   • HP mode "lokasi perkiraan"    : ±500–3000 m (GPS tidak terpakai)
//   • PC/laptop (tanpa chip GPS)    : ±100–1000 m (perkiraan WiFi/IP)
// Default 0 agar absensi tidak terhalang pada perangkat tanpa GPS.
// Perketat ke 100–300 bila absensi diwajibkan dari HP.
define('AKURASI_MAKS_METER', 0);

// Zona waktu server aplikasi
date_default_timezone_set('Asia/Jakarta');

// ---------------------------------------------------------------------
// Buka koneksi
// ---------------------------------------------------------------------
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $conn->set_charset('utf8mb4');
    // Samakan zona waktu MySQL dengan PHP (WIB) agar NOW()/CURDATE() konsisten
    $conn->query("SET time_zone = '+07:00'");
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>Koneksi Gagal</title><script src="https://cdn.tailwindcss.com"></script></head>'
       . '<body class="min-h-screen flex items-center justify-center bg-[#f5f5f7] font-sans antialiased">'
       . '<div class="max-w-md w-full mx-4 bg-white/80 backdrop-blur-xl rounded-3xl p-8 text-center '
       . 'shadow-[0_8px_40px_-12px_rgba(0,0,0,.18)] border border-black/5">'
       . '<div class="mx-auto mb-5 h-14 w-14 rounded-2xl bg-red-50 flex items-center justify-center">'
       . '<svg class="h-7 w-7 text-red-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">'
       . '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9 2.4 17.6A2 2 0 0 0 4.1 20.6h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg></div>'
       . '<h1 class="text-xl font-semibold tracking-tight text-[#1d1d1f]">Koneksi database gagal</h1>'
       . '<p class="mt-2 text-sm text-neutral-500 leading-relaxed">Pastikan service MySQL berjalan dan database '
       . '<span class="font-medium text-[#1d1d1f]">' . DB_NAME . '</span> sudah diimport dari <code class="px-1 rounded bg-neutral-100">database.sql</code>.</p>'
       . '<p class="mt-4 text-xs text-neutral-400 font-mono break-words">' . htmlspecialchars($e->getMessage()) . '</p>'
       . '</div></body></html>';
    exit;
}
