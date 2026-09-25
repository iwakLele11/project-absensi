<?php
/**
 * functions.php — Helper umum: session, auth, flash message, formatter.
 * Selalu di-include SETELAH koneksi.php.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =====================================================================
 |  OUTPUT & UTILITAS
 * ===================================================================== */

/** Escape output (anti XSS). */
function e($str): string
{
    return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
}

/** Redirect lalu hentikan eksekusi. */
function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/** Ambil nilai dari $_GET/$_POST dengan aman. */
function input(string $key, string $default = '', ?array $source = null): string
{
    $source = $source ?? $_REQUEST;
    return isset($source[$key]) ? trim((string) $source[$key]) : $default;
}

/* =====================================================================
 |  FLASH MESSAGE (notifikasi elegan)
 * ===================================================================== */

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message]; // type: success | error | info
}

function get_flash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/* =====================================================================
 |  CSRF TOKEN
 * ===================================================================== */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . csrf_token() . '">';
}

/** Verifikasi token; jika gagal -> kembalikan ke halaman asal dengan pesan error. */
function csrf_verify(): void
{
    $token = $_POST['_token'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        set_flash('error', 'Sesi form sudah kedaluwarsa. Silakan coba lagi.');
        redirect(basename($_SERVER['PHP_SELF']));
    }
}

/* =====================================================================
 |  AUTENTIKASI & OTORISASI
 * ===================================================================== */

function is_login(): bool
{
    return !empty($_SESSION['user']['id']);
}

/** Data user yang sedang login. */
function current_user(): array
{
    return $_SESSION['user'] ?? [];
}

function user_id(): int
{
    return (int) ($_SESSION['user']['id'] ?? 0);
}

function user_role(): string
{
    return (string) ($_SESSION['user']['role'] ?? '');
}

/** Wajib login untuk mengakses halaman. */
function require_login(): void
{
    if (!is_login()) {
        set_flash('error', 'Silakan masuk terlebih dahulu untuk mengakses halaman tersebut.');
        redirect('login.php');
    }
}

/** Wajib memiliki salah satu role tertentu. */
function require_role(array $roles): void
{
    require_login();
    if (!in_array(user_role(), $roles, true)) {
        set_flash('error', 'Anda tidak memiliki hak akses ke halaman tersebut.');
        redirect(home_url());
    }
}

/** Halaman utama sesuai role. */
function home_url(): string
{
    return user_role() === 'management' ? 'dashboard.php' : 'absensi.php';
}

/* =====================================================================
 |  FORMATTER TANGGAL & WAKTU
 * ===================================================================== */

const NAMA_BULAN = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
];

const NAMA_HARI = [
    'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
    'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat',
    'Saturday' => 'Sabtu',
];

/** 2026-09-23 => 23 September 2026 (opsional dengan nama hari). */
function tanggal_id(?string $date, bool $with_day = false): string
{
    if (empty($date) || $date === '0000-00-00') {
        return '-';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return '-';
    }
    $text = date('j', $ts) . ' ' . NAMA_BULAN[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    if ($with_day) {
        $text = NAMA_HARI[date('l', $ts)] . ', ' . $text;
    }
    return $text;
}

/** 08:21:14 => 08:21 */
function jam_pendek(?string $time): string
{
    return (empty($time) || $time === '00:00:00') ? '--:--' : substr($time, 0, 5);
}

/** 02:05:00 => "2j 5m"; kosong => "-" */
function durasi_id(?string $time): string
{
    if (empty($time) || $time === '00:00:00') {
        return '-';
    }
    [$h, $m] = array_map('intval', explode(':', $time) + [0, 0, 0]);
    if ($h === 0) {
        return $m . 'm';
    }
    return $m === 0 ? $h . 'j' : $h . 'j ' . $m . 'm';
}

/** Detik => TIME string (HH:MM:SS) untuk kolom jam_lembur. */
function detik_ke_time(int $seconds): string
{
    $seconds = max(0, $seconds);
    return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
}

/* =====================================================================
 |  KOMPONEN UI (badge & pagination)
 * ===================================================================== */

/** Badge status absensi / pengajuan izin dengan warna Apple-ish. */
function badge(string $status): string
{
    $map = [
        'Hadir'     => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        'Approved'  => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        'Terlambat' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
        'Pending'   => 'bg-amber-50 text-amber-700 ring-amber-600/20',
        'Alpha'     => 'bg-red-50 text-red-600 ring-red-600/20',
        'Rejected'  => 'bg-red-50 text-red-600 ring-red-600/20',
        'Izin'      => 'bg-sky-50 text-sky-700 ring-sky-600/20',
        'Sakit'     => 'bg-violet-50 text-violet-700 ring-violet-600/20',
        'Cuti'      => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
    ];
    $cls = $map[$status] ?? 'bg-neutral-100 text-neutral-600 ring-neutral-500/20';
    return '<span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium ring-1 ring-inset '
        . $cls . '">' . e($status) . '</span>';
}

/** Bangun URL halaman saat ini dengan query string yang diperbarui. */
function url_with(array $params): string
{
    $query = array_merge($_GET, $params);
    $query = array_filter($query, static fn($v) => $v !== '' && $v !== null);
    return basename($_SERVER['PHP_SELF']) . (empty($query) ? '' : '?' . http_build_query($query));
}

/** Render navigasi paginasi. */
function pagination(int $page, int $total_pages): string
{
    if ($total_pages <= 1) {
        return '';
    }

    $base  = 'inline-flex h-9 min-w-9 items-center justify-center rounded-full px-3 text-sm font-medium transition';
    $idle  = $base . ' text-neutral-600 hover:bg-neutral-100';
    $now   = $base . ' bg-[#1d1d1f] text-white shadow-sm';
    $muted = $base . ' text-neutral-300 cursor-not-allowed';

    $html = '<nav class="flex items-center gap-1" aria-label="Paginasi">';

    $html .= $page > 1
        ? '<a href="' . e(url_with(['page' => $page - 1])) . '" class="' . $idle . '">&lsaquo; Sebelumnya</a>'
        : '<span class="' . $muted . '">&lsaquo; Sebelumnya</span>';

    $start = max(1, $page - 2);
    $end   = min($total_pages, $start + 4);
    $start = max(1, $end - 4);

    if ($start > 1) {
        $html .= '<a href="' . e(url_with(['page' => 1])) . '" class="' . $idle . '">1</a>';
        if ($start > 2) {
            $html .= '<span class="px-1 text-neutral-400">…</span>';
        }
    }
    for ($i = $start; $i <= $end; $i++) {
        $html .= $i === $page
            ? '<span class="' . $now . '">' . $i . '</span>'
            : '<a href="' . e(url_with(['page' => $i])) . '" class="' . $idle . '">' . $i . '</a>';
    }
    if ($end < $total_pages) {
        if ($end < $total_pages - 1) {
            $html .= '<span class="px-1 text-neutral-400">…</span>';
        }
        $html .= '<a href="' . e(url_with(['page' => $total_pages])) . '" class="' . $idle . '">' . $total_pages . '</a>';
    }

    $html .= $page < $total_pages
        ? '<a href="' . e(url_with(['page' => $page + 1])) . '" class="' . $idle . '">Selanjutnya &rsaquo;</a>'
        : '<span class="' . $muted . '">Selanjutnya &rsaquo;</span>';

    return $html . '</nav>';
}

/** Inisial nama untuk avatar. */
function inisial(string $nama): string
{
    $parts = preg_split('/\s+/', trim($nama)) ?: [];
    $first = mb_substr($parts[0] ?? 'U', 0, 1);
    $last  = count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1) : '';
    return mb_strtoupper($first . $last);
}


/* =====================================================================
 |  VALIDASI LOKASI ABSENSI (GEOFENCING / GPS)
 |  Konfigurasi ada di koneksi.php:
 |    KANTOR_LAT, KANTOR_LON, RADIUS_METER, AKURASI_MAKS_METER
 * ===================================================================== */

/**
 * Apakah pembatasan lokasi aktif?
 * Selama koordinat kantor belum diisi (null/kosong), fitur ini nonaktif
 * sehingga aplikasi tetap bisa dipakai seperti biasa (mode demo).
 */
function geofence_aktif(): bool
{
    if (!defined('KANTOR_LAT') || !defined('KANTOR_LON')) {
        return false;
    }
    return is_numeric(KANTOR_LAT) && is_numeric(KANTOR_LON);
}

/**
 * Jarak dua titik koordinat dalam meter (rumus Haversine).
 */
function jarak_meter(float $lat1, float $lon1, float $lat2, float $lon2): float
{
    $R    = 6371000.0; // radius bumi (meter)
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);

    $a = sin($dLat / 2) ** 2
       + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

    return $R * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

/**
 * Validasi koordinat yang dikirim browser saat absen.
 *
 * @return array{ok:bool,pesan:string,lat:?float,lon:?float,jarak:?int}
 *   ok    : boleh melanjutkan absen atau tidak
 *   pesan : alasan penolakan (kosong bila lolos)
 *   lat/lon/jarak : nilai untuk disimpan (null bila validasi nonaktif)
 */
function validasi_lokasi(string $lat_raw, string $lon_raw, string $akurasi_raw): array
{
    $hasil = ['ok' => true, 'pesan' => '', 'lat' => null, 'lon' => null, 'jarak' => null];

    // Mode demo: koordinat kantor belum di-setup → lewati validasi.
    if (!geofence_aktif()) {
        return $hasil;
    }

    // Koordinat wajib ada
    if ($lat_raw === '' || $lon_raw === '' || !is_numeric($lat_raw) || !is_numeric($lon_raw)) {
        return [
            'ok'    => false,
            'pesan' => 'Lokasi tidak terdeteksi. Izinkan akses lokasi pada browser, aktifkan GPS, lalu coba lagi.',
            'lat'   => null, 'lon' => null, 'jarak' => null,
        ];
    }

    $lat = (float) $lat_raw;
    $lon = (float) $lon_raw;

    // Koordinat harus masuk rentang yang wajar
    if ($lat < -90 || $lat > 90 || $lon < -180 || $lon > 180) {
        return [
            'ok'    => false,
            'pesan' => 'Koordinat lokasi tidak valid. Muat ulang halaman lalu coba lagi.',
            'lat'   => null, 'lon' => null, 'jarak' => null,
        ];
    }

    // Akurasi terlalu buruk = lokasi kemungkinan hasil perkiraan IP/WiFi, bukan GPS.
    // AKURASI_MAKS_METER = 0 berarti pemeriksaan akurasi dimatikan.
    if (AKURASI_MAKS_METER > 0 && is_numeric($akurasi_raw) && (float) $akurasi_raw > AKURASI_MAKS_METER) {
        return [
            'ok'    => false,
            'pesan' => 'Akurasi GPS terlalu rendah (±' . round((float) $akurasi_raw) . ' m). '
                     . 'Aktifkan GPS/High Accuracy, atau coba di area terbuka.',
            'lat'   => null, 'lon' => null, 'jarak' => null,
        ];
    }

    $jarak = (int) round(jarak_meter($lat, $lon, (float) KANTOR_LAT, (float) KANTOR_LON));

    if ($jarak > RADIUS_METER) {
        return [
            'ok'    => false,
            'pesan' => 'Absensi ditolak: Anda berada ' . jarak_terbaca($jarak) . ' dari kantor, '
                     . 'melebihi batas ' . jarak_terbaca(RADIUS_METER) . '.',
            'lat'   => $lat, 'lon' => $lon, 'jarak' => $jarak,
        ];
    }

    return ['ok' => true, 'pesan' => '', 'lat' => $lat, 'lon' => $lon, 'jarak' => $jarak];
}

/** 850 => "850 m"; 1500 => "1,5 km" */
function jarak_terbaca(?int $meter): string
{
    if ($meter === null) {
        return '-';
    }
    return $meter < 1000
        ? $meter . ' m'
        : number_format($meter / 1000, 1, ',', '.') . ' km';
}

/**
 * Cek keberadaan kolom pada tabel (hasil di-cache per request).
 * Dipakai agar aplikasi tetap berjalan meski kolom lokasi belum ditambahkan
 * (migrasi migrasi_gps.sql belum dijalankan).
 */
function kolom_ada(mysqli $conn, string $tabel, string $kolom): bool
{
    static $cache = [];
    $key = $tabel . '.' . $kolom;

    if (!array_key_exists($key, $cache)) {
        $stmt = $conn->prepare('SELECT COUNT(*) AS ada FROM information_schema.COLUMNS
                                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $stmt->bind_param('ss', $tabel, $kolom);
        $stmt->execute();
        $cache[$key] = (int) ($stmt->get_result()->fetch_assoc()['ada'] ?? 0) > 0;
        $stmt->close();
    }

    return $cache[$key];
}
