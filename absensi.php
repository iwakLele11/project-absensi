<?php
/**
 * absensi.php — Catat Absensi (role: admin & staff).
 * Logika: masuk > 08:00:00 => Terlambat. Keluar > 17:00:00 => selisihnya jadi jam_lembur.
 */
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/functions.php';
require_role(['admin', 'staff']); // management tidak memakai fitur absensi

$uid      = user_id();
$hari_ini = date('Y-m-d');

/* =====================================================================
 |  PROSES ABSEN (POST → Redirect → GET, agar tidak dobel submit)
 * ===================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $aksi = input('aksi', '', $_POST);
    $jam  = date('H:i:s');

    /* --- Validasi lokasi (dilewati otomatis bila koordinat kantor belum di-setup) --- */
    $lokasi = validasi_lokasi(
        input('lat', '', $_POST),
        input('lon', '', $_POST),
        input('akurasi', '', $_POST)
    );

    if (!$lokasi['ok']) {
        set_flash('error', $lokasi['pesan']);
        redirect('absensi.php');
    }

    // Simpan koordinat hanya bila kolomnya sudah ada (lihat migrasi_gps.sql)
    $simpan_lokasi = kolom_ada($conn, 'absensi', 'lat_masuk');

    // Ambil data absensi hari ini
    $stmt = $conn->prepare('SELECT * FROM absensi WHERE user_id = ? AND tanggal = ? LIMIT 1');
    $stmt->bind_param('is', $uid, $hari_ini);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($aksi === 'masuk') {
        if ($row && !empty($row['jam_masuk'])) {
            set_flash('error', 'Anda sudah melakukan absen masuk hari ini pada ' . jam_pendek($row['jam_masuk']) . ' WIB.');
        } else {
            $status = ($jam > JAM_MASUK_BATAS) ? 'Terlambat' : 'Hadir';

            if ($row) { // baris sudah ada (mis. ditandai Alpha) → perbarui
                if ($simpan_lokasi) {
                    $stmt = $conn->prepare(
                        'UPDATE absensi SET jam_masuk = ?, status = ?, lat_masuk = ?, lon_masuk = ?, jarak_masuk = ?
                          WHERE id = ?'
                    );
                    $stmt->bind_param('ssddii', $jam, $status, $lokasi['lat'], $lokasi['lon'], $lokasi['jarak'], $row['id']);
                } else {
                    $stmt = $conn->prepare('UPDATE absensi SET jam_masuk = ?, status = ? WHERE id = ?');
                    $stmt->bind_param('ssi', $jam, $status, $row['id']);
                }
            } else {
                if ($simpan_lokasi) {
                    $stmt = $conn->prepare(
                        'INSERT INTO absensi (user_id, tanggal, jam_masuk, jam_lembur, status, lat_masuk, lon_masuk, jarak_masuk)
                         VALUES (?, ?, ?, "00:00:00", ?, ?, ?, ?)'
                    );
                    $stmt->bind_param('isssddi', $uid, $hari_ini, $jam, $status, $lokasi['lat'], $lokasi['lon'], $lokasi['jarak']);
                } else {
                    $stmt = $conn->prepare(
                        'INSERT INTO absensi (user_id, tanggal, jam_masuk, jam_lembur, status)
                         VALUES (?, ?, ?, "00:00:00", ?)'
                    );
                    $stmt->bind_param('isss', $uid, $hari_ini, $jam, $status);
                }
            }
            $stmt->execute();
            $stmt->close();

            $status === 'Terlambat'
                ? set_flash('error', 'Absen masuk tercatat ' . jam_pendek($jam) . ' WIB — Anda TERLAMBAT dari batas ' . jam_pendek(JAM_MASUK_BATAS) . ' WIB.')
                : set_flash('success', 'Absen masuk berhasil pada ' . jam_pendek($jam) . ' WIB. Selamat bekerja!');
        }
    } elseif ($aksi === 'keluar') {
        if (!$row || empty($row['jam_masuk'])) {
            set_flash('error', 'Anda belum melakukan absen masuk hari ini.');
        } elseif (!empty($row['jam_keluar'])) {
            set_flash('error', 'Anda sudah melakukan absen keluar hari ini pada ' . jam_pendek($row['jam_keluar']) . ' WIB.');
        } else {
            // Hitung lembur bila keluar melewati jam kerja normal
            $lembur = '00:00:00';
            if ($jam > JAM_KELUAR_NORMAL) {
                $lembur = detik_ke_time(strtotime($jam) - strtotime(JAM_KELUAR_NORMAL));
            }

            if ($simpan_lokasi) {
                $stmt = $conn->prepare(
                    'UPDATE absensi SET jam_keluar = ?, jam_lembur = ?, lat_keluar = ?, lon_keluar = ?, jarak_keluar = ?
                      WHERE id = ?'
                );
                $stmt->bind_param('ssddii', $jam, $lembur, $lokasi['lat'], $lokasi['lon'], $lokasi['jarak'], $row['id']);
            } else {
                $stmt = $conn->prepare('UPDATE absensi SET jam_keluar = ?, jam_lembur = ? WHERE id = ?');
                $stmt->bind_param('ssi', $jam, $lembur, $row['id']);
            }
            $stmt->execute();
            $stmt->close();

            $pesan = 'Absen keluar berhasil pada ' . jam_pendek($jam) . ' WIB.';
            if ($lembur !== '00:00:00') {
                $pesan .= ' Lembur Anda tercatat ' . durasi_id($lembur) . '.';
            }
            set_flash('success', $pesan);
        }
    }

    redirect('absensi.php');
}

/* =====================================================================
 |  DATA TAMPILAN
 * ===================================================================== */
$stmt = $conn->prepare('SELECT * FROM absensi WHERE user_id = ? AND tanggal = ? LIMIT 1');
$stmt->bind_param('is', $uid, $hari_ini);
$stmt->execute();
$today = $stmt->get_result()->fetch_assoc();
$stmt->close();

$sudah_masuk  = $today && !empty($today['jam_masuk']);
$sudah_keluar = $today && !empty($today['jam_keluar']);

// Rekap bulan ini
$awal_bulan  = date('Y-m-01');
$akhir_bulan = date('Y-m-t');
$stmt = $conn->prepare(
    "SELECT
        SUM(status = 'Hadir')     AS hadir,
        SUM(status = 'Terlambat') AS terlambat,
        SUM(status = 'Alpha')     AS alpha,
        SEC_TO_TIME(COALESCE(SUM(TIME_TO_SEC(jam_lembur)), 0)) AS total_lembur
     FROM absensi
     WHERE user_id = ? AND tanggal BETWEEN ? AND ?"
);
$stmt->bind_param('iss', $uid, $awal_bulan, $akhir_bulan);
$stmt->execute();
$rekap = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Pengajuan izin yang masih menunggu keputusan
$stmt = $conn->prepare("SELECT COUNT(*) AS t FROM pengajuan_izin WHERE user_id = ? AND status = 'Pending'");
$stmt->bind_param('i', $uid);
$stmt->execute();
$izin_pending = (int) ($stmt->get_result()->fetch_assoc()['t'] ?? 0);
$stmt->close();

$me            = current_user();
$page_title    = 'Catat Absensi';
$page_subtitle = 'Rekam kehadiran Anda hari ini';
$active        = 'absensi.php';
include __DIR__ . '/header.php';
?>

<!-- ============================ HERO JAM ============================ -->
<section class="overflow-hidden rounded-[28px] bg-gradient-to-b from-[#1d1d1f] to-[#000000] p-8 text-white shadow-lift sm:p-10">
    <div class="flex flex-col items-center gap-9 lg:flex-row lg:items-center lg:justify-between">

        <div class="text-center lg:text-left">
            <p class="text-[13px] font-medium text-white/50">Halo, <?= e($me['nama_lengkap']) ?></p>
            <p id="jamRealtime" class="mt-1 text-[56px] font-semibold leading-none tracking-tight tabular-nums sm:text-[68px]">
                <?= date('H:i:s') ?>
            </p>
            <p class="mt-3 text-[14px] text-white/60"><?= e(tanggal_id($hari_ini, true)) ?> · WIB</p>

            <div class="mt-5 inline-flex items-center gap-2 rounded-full bg-white/10 px-3.5 py-1.5 ring-1 ring-inset ring-white/15">
                <span class="relative flex h-2 w-2">
                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full <?= $sudah_masuk ? 'bg-emerald-400' : 'bg-amber-400' ?> opacity-70"></span>
                    <span class="relative inline-flex h-2 w-2 rounded-full <?= $sudah_masuk ? 'bg-emerald-400' : 'bg-amber-400' ?>"></span>
                </span>
                <span class="text-[12.5px] font-medium text-white/80">
                    <?php if ($sudah_keluar): ?>
                        Absensi hari ini selesai
                    <?php elseif ($sudah_masuk): ?>
                        Sedang bekerja sejak <?= e(jam_pendek($today['jam_masuk'])) ?> WIB
                    <?php else: ?>
                        Belum absen masuk
                    <?php endif; ?>
                </span>
            </div>
        </div>

        <!-- Tombol aksi -->
        <div class="flex w-full max-w-sm flex-col gap-3 sm:flex-row lg:w-auto">
            <form method="post" class="flex-1">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="masuk">
                <input type="hidden" name="lat" class="in-lat" value="">
                <input type="hidden" name="lon" class="in-lon" value="">
                <input type="hidden" name="akurasi" class="in-akurasi" value="">
                <button type="submit" id="btnMasuk" <?= $sudah_masuk ? 'disabled' : '' ?>
                        class="group flex w-full items-center justify-center gap-2.5 rounded-full px-7 py-4 text-[15px] font-semibold transition-all duration-200
                        <?= $sudah_masuk
                            ? 'cursor-not-allowed bg-white/10 text-white/35'
                            : 'bg-emerald-500 text-white shadow-[0_10px_30px_-10px_rgba(16,185,129,.9)] hover:bg-emerald-400 active:scale-[.97]' ?>">
                    <svg class="h-[19px] w-[19px]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11 16l-4-4 4-4m-4 4h10m-6 8h6a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-6"/>
                    </svg>
                    Absen Masuk
                </button>
            </form>

            <form method="post" class="flex-1">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="keluar">
                <input type="hidden" name="lat" class="in-lat" value="">
                <input type="hidden" name="lon" class="in-lon" value="">
                <input type="hidden" name="akurasi" class="in-akurasi" value="">
                <button type="submit" id="btnKeluar" <?= (!$sudah_masuk || $sudah_keluar) ? 'disabled' : '' ?>
                        data-confirm="Yakin ingin absen keluar sekarang?"
                        class="flex w-full items-center justify-center gap-2.5 rounded-full px-7 py-4 text-[15px] font-semibold transition-all duration-200
                        <?= (!$sudah_masuk || $sudah_keluar)
                            ? 'cursor-not-allowed bg-white/10 text-white/35'
                            : 'bg-white text-[#1d1d1f] ring-1 ring-white/60 shadow-[0_10px_30px_-12px_rgba(0,0,0,.6)] hover:bg-white/90 active:scale-[.97]' ?>">
                    <svg class="h-[19px] w-[19px]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 16l4-4-4-4m4 4H9m1 8H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h4"/>
                    </svg>
                    Absen Keluar
                </button>
            </form>
        </div>
    </div>

    <!-- ===================== STATUS LOKASI (GPS) ===================== -->
    <?php if (geofence_aktif()): ?>
        <div id="panelLokasi" class="mt-8 flex items-start gap-3 rounded-2xl bg-white/[0.07] p-4 ring-1 ring-inset ring-white/10">
            <span id="lokasiIkon" class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-white/10">
                <svg class="h-4 w-4 animate-spin text-white/70" fill="none" viewBox="0 0 24 24">
                    <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.5" stroke-opacity=".25"/>
                    <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/>
                </svg>
            </span>
            <div class="min-w-0 flex-1">
                <p id="lokasiJudul" class="text-[13.5px] font-medium text-white/90">Mendeteksi lokasi Anda…</p>
                <p id="lokasiDetail" class="mt-0.5 text-[12px] leading-relaxed text-white/50">
                    Absensi hanya dapat dilakukan dalam radius <?= e(jarak_terbaca(RADIUS_METER)) ?> dari kantor.
                </p>
                <a href="cek-gps.php" class="mt-1.5 inline-block text-[11.5px] font-medium text-white/40 underline underline-offset-2 transition hover:text-white/70">
                    Lokasi bermasalah? Buka diagnostik GPS
                </a>
            </div>
            <button type="button" id="btnUlangLokasi"
                    class="hidden shrink-0 rounded-full bg-white/10 px-3.5 py-2 text-[12px] font-medium text-white/80 transition hover:bg-white/20">
                Coba lagi
            </button>
        </div>
    <?php endif; ?>
</section>

<!-- ======================= RINGKASAN HARI INI ======================= -->
<section class="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
    <?php
    $kartu_hari_ini = [
        [
            'label' => 'Status Hari Ini',
            'value' => $today['status'] ?? 'Belum Absen',
            'note'  => $sudah_masuk ? 'Batas masuk ' . jam_pendek(JAM_MASUK_BATAS) : 'Menunggu absen masuk',
            'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" d="m9 12.5 2 2 4.5-5M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Z"/>',
            'tint'  => ($today['status'] ?? '') === 'Terlambat' ? 'bg-amber-50 text-amber-600' : ($sudah_masuk ? 'bg-emerald-50 text-emerald-600' : 'bg-neutral-100 text-neutral-400'),
        ],
        [
            'label' => 'Jam Masuk',
            'value' => jam_pendek($today['jam_masuk'] ?? null),
            'note'  => $sudah_masuk ? 'Tercatat hari ini' : 'Belum tercatat',
            'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l3.5 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>',
            'tint'  => 'bg-sky-50 text-sky-600',
        ],
        [
            'label' => 'Jam Keluar',
            'value' => jam_pendek($today['jam_keluar'] ?? null),
            'note'  => $sudah_keluar ? 'Tercatat hari ini' : 'Jam normal ' . jam_pendek(JAM_KELUAR_NORMAL),
            'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" d="M15 16l4-4-4-4m4 4H9m1 8H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h4"/>',
            'tint'  => 'bg-red-50 text-red-500',
        ],
        [
            'label' => 'Lembur Hari Ini',
            'value' => durasi_id($today['jam_lembur'] ?? null),
            'note'  => 'Dihitung otomatis dari ' . jam_pendek(JAM_KELUAR_NORMAL),
            'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7Z"/>',
            'tint'  => 'bg-violet-50 text-violet-600',
        ],
    ];
    foreach ($kartu_hari_ini as $k): ?>
        <div class="rounded-3xl border border-black/5 bg-white p-5 shadow-card transition-shadow duration-300 hover:shadow-lift">
            <div class="flex items-center justify-between">
                <p class="text-[12px] font-medium text-neutral-500"><?= e($k['label']) ?></p>
                <span class="flex h-8 w-8 items-center justify-center rounded-full <?= $k['tint'] ?>">
                    <svg class="h-[17px] w-[17px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><?= $k['icon'] ?></svg>
                </span>
            </div>
            <p class="mt-3 text-[24px] font-semibold tracking-tight tabular-nums"><?= e($k['value']) ?></p>
            <p class="mt-1 text-[11.5px] text-neutral-400"><?= e($k['note']) ?></p>
        </div>
    <?php endforeach; ?>
</section>

<!-- ================= REKAP BULAN INI + ATURAN JAM ================= -->
<section class="mt-6 grid gap-4 lg:grid-cols-3">

    <div class="rounded-3xl border border-black/5 bg-white p-6 shadow-card lg:col-span-2">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-[16px] font-semibold tracking-tight">Rekap <?= e(NAMA_BULAN[(int) date('n')] . ' ' . date('Y')) ?></h2>
                <p class="mt-0.5 text-[12.5px] text-neutral-500">Ringkasan kehadiran Anda bulan ini</p>
            </div>
            <a href="riwayat.php" class="hidden items-center gap-1 text-[13px] font-medium text-[#B0242E] transition hover:opacity-70 sm:inline-flex">
                Lihat riwayat
                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6"/></svg>
            </a>
        </div>

        <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
            <?php
            $rekap_items = [
                ['Hadir', (int) ($rekap['hadir'] ?? 0) . 'x', 'text-emerald-600', 'bg-emerald-50'],
                ['Terlambat', (int) ($rekap['terlambat'] ?? 0) . 'x', 'text-amber-600', 'bg-amber-50'],
                ['Alpha', (int) ($rekap['alpha'] ?? 0) . 'x', 'text-red-500', 'bg-red-50'],
                ['Total Lembur', durasi_id($rekap['total_lembur'] ?? null), 'text-violet-600', 'bg-violet-50'],
            ];
            foreach ($rekap_items as [$label, $value, $text, $bg]): ?>
                <div class="rounded-2xl <?= $bg ?> px-4 py-4">
                    <p class="text-[11.5px] font-medium text-neutral-500"><?= e($label) ?></p>
                    <p class="mt-1 text-[22px] font-semibold tracking-tight <?= $text ?> tabular-nums"><?= e($value) ?></p>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($izin_pending > 0): ?>
            <div class="mt-5 flex items-center gap-3 rounded-2xl bg-amber-50/70 px-4 py-3 ring-1 ring-inset ring-amber-600/15">
                <svg class="h-[18px] w-[18px] shrink-0 text-amber-600" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l2.5 1.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                </svg>
                <p class="flex-1 text-[13px] text-amber-800">
                    Anda memiliki <span class="font-semibold"><?= $izin_pending ?> pengajuan izin</span> yang menunggu persetujuan.
                </p>
                <a href="izin.php" class="text-[12.5px] font-semibold text-amber-800 underline decoration-amber-300 underline-offset-2 hover:opacity-70">Cek</a>
            </div>
        <?php endif; ?>
    </div>

    <div class="rounded-3xl border border-black/5 bg-white p-6 shadow-card">
        <h2 class="text-[16px] font-semibold tracking-tight">Ketentuan Jam Kerja</h2>
        <p class="mt-0.5 text-[12.5px] text-neutral-500">Aturan yang dipakai sistem</p>

        <ul class="mt-5 space-y-4">
            <li class="flex gap-3">
                <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-emerald-50 text-emerald-600">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                </span>
                <div>
                    <p class="text-[13.5px] font-medium">Hadir</p>
                    <p class="text-[12px] leading-relaxed text-neutral-500">Absen masuk maksimal <?= e(jam_pendek(JAM_MASUK_BATAS)) ?> WIB.</p>
                </div>
            </li>
            <li class="flex gap-3">
                <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-amber-50 text-amber-600">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l2.5 1.5"/><circle cx="12" cy="12" r="9"/></svg>
                </span>
                <div>
                    <p class="text-[13.5px] font-medium">Terlambat</p>
                    <p class="text-[12px] leading-relaxed text-neutral-500">Absen masuk lewat dari <?= e(jam_pendek(JAM_MASUK_BATAS)) ?> WIB otomatis berstatus terlambat.</p>
                </div>
            </li>
            <li class="flex gap-3">
                <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-violet-50 text-violet-600">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7Z"/></svg>
                </span>
                <div>
                    <p class="text-[13.5px] font-medium">Lembur</p>
                    <p class="text-[12px] leading-relaxed text-neutral-500">Selisih jam keluar di atas <?= e(jam_pendek(JAM_KELUAR_NORMAL)) ?> WIB dihitung sebagai lembur.</p>
                </div>
            </li>
            <li class="flex gap-3">
                <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-sky-50 text-sky-600">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h3M8 4h8a2 2 0 0 1 2 2v13a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z"/></svg>
                </span>
                <div>
                    <p class="text-[13.5px] font-medium">Izin / Sakit / Cuti</p>
                    <p class="text-[12px] leading-relaxed text-neutral-500">Ajukan lewat menu <a href="izin.php" class="text-[#B0242E] hover:underline">Pengajuan Izin</a> sebelum tanggal berlaku.</p>
                </div>
            </li>
        </ul>
    </div>
</section>

<?php
/* Jam real-time: berjalan dari waktu server (WIB), bukan dari jam lokal browser,
   sehingga selalu sinkron dengan jam yang dipakai untuk menyimpan absensi. */
$wib_offset_ms = 7 * 3600 * 1000; // WIB = UTC+7

$geo_config = json_encode([
    'aktif'       => geofence_aktif(),
    'lat'         => geofence_aktif() ? (float) KANTOR_LAT : null,
    'lon'         => geofence_aktif() ? (float) KANTOR_LON : null,
    'radius'      => RADIUS_METER,
    'akurasiMaks' => AKURASI_MAKS_METER,
    'sudahMasuk'  => (bool) $sudah_masuk,
    'sudahKeluar' => (bool) $sudah_keluar,
], JSON_THROW_ON_ERROR);

$extra_script = '<script>
(function () {
  var el = document.getElementById("jamRealtime");
  if (!el) return;
  var serverEpoch = ' . (time() * 1000) . ';   // epoch (UTC, ms) saat halaman dirender
  var start = Date.now();
  function pad(n) { return String(n).padStart(2, "0"); }
  function tick() {
    var wib = new Date(serverEpoch + (Date.now() - start) + ' . $wib_offset_ms . ');
    el.textContent = pad(wib.getUTCHours()) + ":" + pad(wib.getUTCMinutes()) + ":" + pad(wib.getUTCSeconds());
  }
  tick();
  setInterval(tick, 1000);
})();

/* ==================== VALIDASI LOKASI (GPS) ====================
   Tampilan di sisi klien hanya untuk kenyamanan pengguna.
   Keputusan diterima/ditolak tetap divalidasi ulang di server. */
(function () {
  var GEO = ' . $geo_config . ';
  if (!GEO.aktif) return;   // mode demo: tidak meminta izin lokasi sama sekali

  var panel  = document.getElementById("panelLokasi");
  var ikon   = document.getElementById("lokasiIkon");
  var judul  = document.getElementById("lokasiJudul");
  var detail = document.getElementById("lokasiDetail");
  var ulang  = document.getElementById("btnUlangLokasi");
  var btnMasuk  = document.getElementById("btnMasuk");
  var btnKeluar = document.getElementById("btnKeluar");
  if (!panel) return;

  var SVG_OK    = \'<svg class="h-4 w-4 text-emerald-300" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>\';
  var SVG_GAGAL = \'<svg class="h-4 w-4 text-red-300" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v5m0 3h.01"/></svg>\';

  function jarakTerbaca(m) {
    return m < 1000 ? Math.round(m) + " m" : (m / 1000).toFixed(1).replace(".", ",") + " km";
  }

  /* Haversine — sama dengan perhitungan di server */
  function hitungJarak(lat1, lon1, lat2, lon2) {
    var R = 6371000, rad = Math.PI / 180;
    var dLat = (lat2 - lat1) * rad, dLon = (lon2 - lon1) * rad;
    var a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
            Math.cos(lat1 * rad) * Math.cos(lat2 * rad) * Math.sin(dLon / 2) * Math.sin(dLon / 2);
    return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
  }

  function setTombol(boleh) {
    [btnMasuk, btnKeluar].forEach(function (b) {
      if (!b) return;
      // Hormati kondisi awal dari server (sudah absen masuk/keluar)
      var terkunciServer = (b.id === "btnMasuk" && GEO.sudahMasuk) ||
                           (b.id === "btnKeluar" && (!GEO.sudahMasuk || GEO.sudahKeluar));
      if (terkunciServer) return;
      b.disabled = !boleh;
      b.classList.toggle("opacity-40", !boleh);
      b.classList.toggle("cursor-not-allowed", !boleh);
    });
  }

  function tulis(kelasIkon, isiIkon, teksJudul, teksDetail, tampilUlang) {
    ikon.className = "mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full " + kelasIkon;
    ikon.innerHTML = isiIkon;
    judul.textContent = teksJudul;
    detail.textContent = teksDetail;
    ulang.classList.toggle("hidden", !tampilUlang);
  }

  function simpanKoordinat(lat, lon, akurasi) {
    document.querySelectorAll(".in-lat").forEach(function (i) { i.value = lat; });
    document.querySelectorAll(".in-lon").forEach(function (i) { i.value = lon; });
    document.querySelectorAll(".in-akurasi").forEach(function (i) { i.value = akurasi; });
  }

  /* Pembacaan GPS bertahap.
     Alasan: bacaan PERTAMA dari perangkat biasanya masih kasar (hasil perkiraan
     WiFi/jaringan seluler) karena penguncian satelit butuh belasan detik.
     Karena itu kita pakai watchPosition, kumpulkan bacaan selama beberapa detik,
     lalu ambil yang paling akurat — bukan sekadar bacaan pertama. */
  var SPINNER = \'<svg class="h-4 w-4 animate-spin text-white/70" fill="none" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.5" stroke-opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/></svg>\';
  var DURASI_CARI = 20000;   // lama penyempurnaan sinyal (ms)
  var watchId = null, timerId = null, terbaik = null, selesaiDipanggil = false;

  function bersihkan() {
    if (watchId !== null) { navigator.geolocation.clearWatch(watchId); watchId = null; }
    if (timerId !== null) { clearTimeout(timerId); timerId = null; }
  }

  /* Ambil keputusan berdasarkan bacaan terbaik yang berhasil didapat */
  function evaluasi() {
    if (selesaiDipanggil) return;
    selesaiDipanggil = true;
    bersihkan();

    if (!terbaik) {
      setTombol(false);
      tulis("bg-red-500/20", SVG_GAGAL, "Lokasi tidak terdeteksi",
            "Pastikan GPS/Location perangkat aktif dan izin lokasi diberikan, lalu tekan Coba lagi.", true);
      return;
    }

    simpanKoordinat(terbaik.lat, terbaik.lon, terbaik.acc);
    var jarak = hitungJarak(terbaik.lat, terbaik.lon, GEO.lat, GEO.lon);

    if (GEO.akurasiMaks > 0 && terbaik.acc > GEO.akurasiMaks) {
      setTombol(false);
      tulis("bg-amber-500/20", SVG_GAGAL, "Akurasi GPS terlalu rendah (±" + Math.round(terbaik.acc) + " m)",
            "Perangkat ini belum bisa memastikan posisi Anda. Aktifkan GPS / Lokasi Presisi, "
          + "matikan mode hemat baterai, lalu coba di dekat jendela atau area terbuka.", true);
      return;
    }

    if (jarak > GEO.radius) {
      setTombol(false);
      tulis("bg-red-500/20", SVG_GAGAL, "Di luar area kantor — " + jarakTerbaca(jarak),
            "Absensi hanya dapat dilakukan dalam radius " + jarakTerbaca(GEO.radius) + " dari kantor.", true);
      return;
    }

    setTombol(true);
    tulis("bg-emerald-500/20", SVG_OK, "Lokasi terverifikasi — " + jarakTerbaca(jarak) + " dari kantor",
          "Akurasi ±" + Math.round(terbaik.acc) + " m. Anda berada di dalam area absensi.", true);
  }

  function mintaLokasi() {
    if (!navigator.geolocation) {
      setTombol(false);
      tulis("bg-red-500/20", SVG_GAGAL, "Perangkat tidak mendukung GPS",
            "Browser Anda tidak menyediakan fitur lokasi. Gunakan browser lain atau perangkat dengan GPS.", false);
      return;
    }
    if (!window.isSecureContext) {
      setTombol(false);
      tulis("bg-red-500/20", SVG_GAGAL, "Butuh koneksi HTTPS",
            "Fitur lokasi hanya aktif pada koneksi aman (https). Hubungi admin untuk mengaktifkan SSL.", false);
      return;
    }

    bersihkan();
    terbaik = null;
    selesaiDipanggil = false;
    setTombol(false);
    tulis("bg-white/10", SPINNER, "Mencari sinyal GPS…",
          "Mohon tunggu hingga 20 detik. Akurasi akan membaik seiring sinyal satelit terkunci.", false);

    watchId = navigator.geolocation.watchPosition(function (pos) {
      var acc = pos.coords.accuracy || 99999;

      // Simpan hanya bila lebih akurat dari bacaan sebelumnya
      if (!terbaik || acc < terbaik.acc) {
        terbaik = { lat: pos.coords.latitude, lon: pos.coords.longitude, acc: acc };
      }

      // Target akurasi: bila pemeriksaan akurasi dimatikan (0), cukup tunggu bacaan yang layak
      var target = GEO.akurasiMaks > 0 ? GEO.akurasiMaks : 50;

      // Sudah cukup akurat → langsung putuskan, tidak perlu menunggu
      if (terbaik.acc <= target) {
        evaluasi();
        return;
      }

      // Tampilkan progres agar pengguna tahu sistem masih bekerja
      tulis("bg-white/10", SPINNER, "Menyempurnakan sinyal GPS… (±" + Math.round(terbaik.acc) + " m)",
            "Sedang menunggu sinyal terbaik. Mendekat ke jendela atau area terbuka mempercepat proses.", false);

    }, function (err) {
      // Bila sempat mendapat bacaan, tetap evaluasi; bila belum, tampilkan penyebabnya
      if (terbaik) { evaluasi(); return; }

      selesaiDipanggil = true;
      bersihkan();
      setTombol(false);

      var pesan = "Terjadi kesalahan saat membaca lokasi. Tekan Coba lagi.";
      if (err.code === 1) pesan = "Izin lokasi ditolak. Aktifkan izin lokasi untuk situs ini pada pengaturan browser, lalu muat ulang halaman.";
      else if (err.code === 2) pesan = "Sinyal lokasi tidak tersedia. Aktifkan GPS/Location perangkat lalu tekan Coba lagi.";
      else if (err.code === 3) pesan = "Waktu pencarian lokasi habis. Tekan Coba lagi di tempat dengan sinyal lebih baik.";
      tulis("bg-red-500/20", SVG_GAGAL, "Lokasi tidak terdeteksi", pesan, true);

    }, { enableHighAccuracy: true, timeout: DURASI_CARI + 5000, maximumAge: 0 });

    // Batas waktu penyempurnaan: pakai bacaan terbaik yang ada
    timerId = setTimeout(evaluasi, DURASI_CARI);
  }

  if (ulang) ulang.addEventListener("click", mintaLokasi);
  mintaLokasi();
})();
</script>';

include __DIR__ . '/footer.php';
