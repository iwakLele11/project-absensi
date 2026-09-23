<?php
/**
 * cron_alpha.php — Utilitas CLI: menandai staff yang tidak absen sebagai "Alpha".
 *
 * Dijalankan manual atau via cron, BUKAN dari browser.
 *   php cron_alpha.php              → memproses tanggal kemarin
 *   php cron_alpha.php 2026-09-21   → memproses tanggal tertentu
 *
 * Contoh crontab (setiap hari pukul 23:55):
 *   55 23 * * * /usr/bin/php /path/ke/absensi-karyawan/cron_alpha.php >> /var/log/presensia.log 2>&1
 *
 * Aturan:
 *   - hanya user dengan role 'staff';
 *   - hanya hari kerja (Senin–Jumat);
 *   - dilewati bila staff punya pengajuan izin berstatus Approved yang mencakup tanggal tersebut.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Script ini hanya boleh dijalankan dari command line.\n");
}

require_once __DIR__ . '/koneksi.php';

$tanggal = $argv[1] ?? date('Y-m-d', strtotime('-1 day'));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || !strtotime($tanggal)) {
    exit("Format tanggal tidak valid. Gunakan YYYY-MM-DD.\n");
}

$hari = (int) date('N', strtotime($tanggal)); // 1 = Senin ... 7 = Minggu
if ($hari >= 6) {
    exit("[$tanggal] Akhir pekan — tidak ada penandaan Alpha.\n");
}

$stmt = $conn->prepare(
    "INSERT INTO absensi (user_id, tanggal, jam_masuk, jam_keluar, jam_lembur, status)
     SELECT u.id, ?, NULL, NULL, '00:00:00', 'Alpha'
       FROM users u
      WHERE u.role = 'staff'
        AND NOT EXISTS (
              SELECT 1 FROM absensi a
               WHERE a.user_id = u.id AND a.tanggal = ?
            )
        AND NOT EXISTS (
              SELECT 1 FROM pengajuan_izin p
               WHERE p.user_id = u.id
                 AND p.status = 'Approved'
                 AND ? BETWEEN p.tanggal_mulai AND p.tanggal_selesai
            )"
);
$stmt->bind_param('sss', $tanggal, $tanggal, $tanggal);
$stmt->execute();
$jumlah = $stmt->affected_rows;
$stmt->close();

echo "[$tanggal] $jumlah staff ditandai Alpha.\n";
