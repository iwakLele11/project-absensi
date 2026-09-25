<?php
/**
 * cek-gps.php — Alat diagnostik lokasi/GPS.
 * Menampilkan angka mentah dari perangkat agar penyebab kegagalan absensi jelas.
 */
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/functions.php';
require_login();

$aktif = geofence_aktif();
$cfg   = json_encode([
    'aktif'       => $aktif,
    'lat'         => $aktif ? (float) KANTOR_LAT : null,
    'lon'         => $aktif ? (float) KANTOR_LON : null,
    'radius'      => RADIUS_METER,
    'akurasiMaks' => AKURASI_MAKS_METER,
], JSON_THROW_ON_ERROR);
?>
<!DOCTYPE html>
<html lang="id" class="antialiased">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Diagnostik GPS — Absensi VIVA</title>
<script src="https://cdn.tailwindcss.com"></script>
<script>
tailwind.config = { theme: { extend: {
  fontFamily: { sans: ['-apple-system','BlinkMacSystemFont','"SF Pro Display"','"Segoe UI"','Roboto','sans-serif'] },
  colors: { ink: '#1d1d1f', viva: { DEFAULT: '#B0242E', dark: '#8C1C25' } },
} } };
</script>
<style>body{letter-spacing:-.01em}</style>
</head>
<body class="min-h-screen bg-[#f7f5f5] font-sans text-ink">

<div class="mx-auto max-w-[760px] px-5 py-10">

    <div class="mb-6 flex items-center justify-between gap-4">
        <div>
            <h1 class="text-[24px] font-semibold tracking-tight">Diagnostik GPS</h1>
            <p class="mt-1 text-[13px] text-neutral-500">Halaman bantu untuk melihat data lokasi mentah dari perangkat ini.</p>
        </div>
        <a href="absensi.php" class="shrink-0 rounded-full bg-white px-4 py-2.5 text-[13px] font-medium ring-1 ring-black/5 transition hover:bg-neutral-50">
            &larr; Kembali
        </a>
    </div>

    <!-- 1. Lingkungan -->
    <section class="mb-4 rounded-3xl border border-black/5 bg-white p-6 shadow-[0_1px_2px_rgba(0,0,0,.04)]">
        <h2 class="text-[15px] font-semibold tracking-tight">1. Lingkungan browser</h2>
        <dl class="mt-4 space-y-2.5 text-[13px]">
            <div class="flex items-start justify-between gap-4">
                <dt class="text-neutral-500">Protokol</dt>
                <dd id="dProtokol" class="text-right font-medium tabular-nums">—</dd>
            </div>
            <div class="flex items-start justify-between gap-4">
                <dt class="text-neutral-500">Secure context (syarat GPS)</dt>
                <dd id="dSecure" class="text-right font-medium">—</dd>
            </div>
            <div class="flex items-start justify-between gap-4">
                <dt class="text-neutral-500">Geolocation API tersedia</dt>
                <dd id="dApi" class="text-right font-medium">—</dd>
            </div>
            <div class="flex items-start justify-between gap-4">
                <dt class="text-neutral-500">Status izin lokasi</dt>
                <dd id="dIzin" class="text-right font-medium">—</dd>
            </div>
            <div class="flex items-start justify-between gap-4">
                <dt class="text-neutral-500">Perangkat</dt>
                <dd id="dDevice" class="max-w-[60%] text-right font-medium">—</dd>
            </div>
        </dl>
    </section>

    <!-- 2. Konfigurasi server -->
    <section class="mb-4 rounded-3xl border border-black/5 bg-white p-6 shadow-[0_1px_2px_rgba(0,0,0,.04)]">
        <h2 class="text-[15px] font-semibold tracking-tight">2. Konfigurasi di server</h2>
        <dl class="mt-4 space-y-2.5 text-[13px]">
            <div class="flex justify-between gap-4">
                <dt class="text-neutral-500">Validasi lokasi</dt>
                <dd class="font-medium <?= $aktif ? 'text-emerald-600' : 'text-neutral-400' ?>">
                    <?= $aktif ? 'AKTIF' : 'NONAKTIF (koordinat kantor belum diisi)' ?>
                </dd>
            </div>
            <div class="flex justify-between gap-4">
                <dt class="text-neutral-500">Koordinat kantor</dt>
                <dd class="font-medium tabular-nums"><?= $aktif ? e(KANTOR_LAT . ', ' . KANTOR_LON) : '—' ?></dd>
            </div>
            <div class="flex justify-between gap-4">
                <dt class="text-neutral-500">Radius diizinkan</dt>
                <dd class="font-medium tabular-nums"><?= e(jarak_terbaca(RADIUS_METER)) ?></dd>
            </div>
            <div class="flex justify-between gap-4">
                <dt class="text-neutral-500">Batas akurasi</dt>
                <dd class="font-medium tabular-nums">
                    <?= AKURASI_MAKS_METER > 0 ? '±' . e(AKURASI_MAKS_METER) . ' m' : 'tidak diperiksa' ?>
                </dd>
            </div>
        </dl>
    </section>

    <!-- 3. Pembacaan langsung -->
    <section class="mb-4 rounded-3xl border border-black/5 bg-white p-6 shadow-[0_1px_2px_rgba(0,0,0,.04)]">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-[15px] font-semibold tracking-tight">3. Pembacaan lokasi (langsung)</h2>
            <div class="flex gap-2">
                <button id="btnMulai" class="rounded-full bg-[#B0242E] px-4 py-2 text-[12.5px] font-semibold text-white transition hover:bg-[#8C1C25]">Mulai baca GPS</button>
                <button id="btnStop" class="hidden rounded-full bg-neutral-200 px-4 py-2 text-[12.5px] font-semibold text-neutral-700 transition hover:bg-neutral-300">Hentikan</button>
            </div>
        </div>

        <p id="ringkas" class="mt-4 rounded-2xl bg-neutral-50 p-4 text-[13px] leading-relaxed text-neutral-600">
            Tekan <span class="font-medium text-ink">Mulai baca GPS</span>, lalu diamkan 20–30 detik.
            Perhatikan apakah kolom akurasi makin kecil — itu tanda GPS satelit mulai bekerja.
        </p>

        <div class="mt-4 overflow-x-auto">
            <table class="w-full min-w-[520px] text-left text-[12.5px]">
                <thead>
                    <tr class="border-b border-black/[0.06] text-[11px] uppercase tracking-wider text-neutral-500">
                        <th class="py-2.5 pr-3">Waktu</th>
                        <th class="py-2.5 pr-3">Latitude</th>
                        <th class="py-2.5 pr-3">Longitude</th>
                        <th class="py-2.5 pr-3">Akurasi</th>
                        <th class="py-2.5">Jarak ke kantor</th>
                    </tr>
                </thead>
                <tbody id="tbody" class="divide-y divide-black/[0.05] tabular-nums">
                    <tr><td colspan="5" class="py-8 text-center text-neutral-400">Belum ada pembacaan.</td></tr>
                </tbody>
            </table>
        </div>
    </section>

    <!-- 4. Kesimpulan -->
    <section class="rounded-3xl border border-black/5 bg-white p-6 shadow-[0_1px_2px_rgba(0,0,0,.04)]">
        <h2 class="text-[15px] font-semibold tracking-tight">4. Cara membaca hasilnya</h2>
        <ul class="mt-4 space-y-3 text-[13px] leading-relaxed text-neutral-600">
            <li><span class="font-medium text-ink">Akurasi turun sampai ±5–30 m</span> — GPS satelit bekerja normal. Kalau absensi tetap ditolak, berarti masalahnya di jarak/koordinat kantor.</li>
            <li><span class="font-medium text-ink">Akurasi mentok di ratusan/ribuan meter dan koordinat tidak berubah</span> — perangkat memakai perkiraan WiFi/IP, GPS satelit tidak terpakai. Di HP: aktifkan <span class="font-medium text-ink">Lokasi Presisi</span> untuk browser dan ubah mode lokasi ke akurasi tinggi.</li>
            <li><span class="font-medium text-ink">Secure context bernilai TIDAK</span> — GPS diblokir browser. Situs harus diakses lewat <span class="font-medium text-ink">https://</span>.</li>
            <li><span class="font-medium text-ink">Jarak ke kantor sangat besar padahal Anda di lokasi</span> — kemungkinan koordinat kantor di <code>koneksi.php</code> keliru atau latitude &amp; longitude tertukar.</li>
        </ul>
    </section>
</div>

<script>
(function () {
  var CFG = <?= $cfg ?>;
  var tbody = document.getElementById('tbody');
  var ringkas = document.getElementById('ringkas');
  var btnMulai = document.getElementById('btnMulai');
  var btnStop = document.getElementById('btnStop');
  var watchId = null, n = 0, terbaik = null;

  /* --- Info lingkungan --- */
  document.getElementById('dProtokol').textContent = location.protocol;
  document.getElementById('dSecure').innerHTML = window.isSecureContext
    ? '<span class="text-emerald-600">YA</span>'
    : '<span class="text-red-600">TIDAK — GPS akan diblokir browser</span>';
  document.getElementById('dApi').innerHTML = ('geolocation' in navigator)
    ? '<span class="text-emerald-600">YA</span>'
    : '<span class="text-red-600">TIDAK</span>';
  document.getElementById('dDevice').textContent =
    (/Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent) ? 'Mobile' : 'Desktop/PC')
    + ' · ' + (navigator.platform || '-');

  if (navigator.permissions && navigator.permissions.query) {
    navigator.permissions.query({ name: 'geolocation' }).then(function (p) {
      var warna = p.state === 'granted' ? 'text-emerald-600' : (p.state === 'denied' ? 'text-red-600' : 'text-amber-600');
      document.getElementById('dIzin').innerHTML = '<span class="' + warna + '">' + p.state + '</span>';
    }).catch(function () { document.getElementById('dIzin').textContent = 'tidak diketahui'; });
  } else {
    document.getElementById('dIzin').textContent = 'tidak didukung browser';
  }

  function hitungJarak(lat1, lon1, lat2, lon2) {
    var R = 6371000, rad = Math.PI / 180;
    var dLat = (lat2 - lat1) * rad, dLon = (lon2 - lon1) * rad;
    var a = Math.sin(dLat/2)*Math.sin(dLat/2) + Math.cos(lat1*rad)*Math.cos(lat2*rad)*Math.sin(dLon/2)*Math.sin(dLon/2);
    return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
  }
  function fmtJarak(m) { return m < 1000 ? Math.round(m) + ' m' : (m/1000).toFixed(2) + ' km'; }

  function tambahBaris(pos) {
    if (n === 0) tbody.innerHTML = '';
    n++;
    var acc = pos.coords.accuracy || 0;
    var lat = pos.coords.latitude, lon = pos.coords.longitude;
    var jarak = CFG.aktif ? hitungJarak(lat, lon, CFG.lat, CFG.lon) : null;

    if (!terbaik || acc < terbaik.acc) terbaik = { acc: acc, lat: lat, lon: lon, jarak: jarak };

    var warnaAcc = acc <= 30 ? 'text-emerald-600' : (acc <= 150 ? 'text-amber-600' : 'text-red-600');
    var tr = document.createElement('tr');
    tr.innerHTML =
      '<td class="py-2.5 pr-3 text-neutral-500">' + new Date().toLocaleTimeString('id-ID') + '</td>' +
      '<td class="py-2.5 pr-3">' + lat.toFixed(6) + '</td>' +
      '<td class="py-2.5 pr-3">' + lon.toFixed(6) + '</td>' +
      '<td class="py-2.5 pr-3 font-semibold ' + warnaAcc + '">±' + Math.round(acc) + ' m</td>' +
      '<td class="py-2.5">' + (jarak === null ? '—' : fmtJarak(jarak)) + '</td>';
    tbody.prepend(tr);

    var pesan = 'Pembacaan ke-' + n + '. Akurasi terbaik sejauh ini: <span class="font-semibold text-ink">±'
              + Math.round(terbaik.acc) + ' m</span>';
    if (terbaik.jarak !== null) pesan += ', jarak <span class="font-semibold text-ink">' + fmtJarak(terbaik.jarak) + '</span> dari kantor';
    pesan += '. ';
    if (terbaik.acc <= 30) pesan += 'GPS satelit bekerja baik.';
    else if (terbaik.acc <= 150) pesan += 'Akurasi menengah — biasanya hasil WiFi, tunggu beberapa detik lagi.';
    else pesan += 'Akurasi masih buruk — kemungkinan GPS satelit belum/tidak terpakai.';
    ringkas.innerHTML = pesan;
  }

  function mulai() {
    if (!('geolocation' in navigator)) { ringkas.textContent = 'Browser tidak mendukung Geolocation.'; return; }
    n = 0; terbaik = null;
    tbody.innerHTML = '<tr><td colspan="5" class="py-8 text-center text-neutral-400">Menunggu pembacaan pertama…</td></tr>';
    ringkas.textContent = 'Membaca lokasi… diamkan halaman ini 20–30 detik.';
    btnMulai.classList.add('hidden'); btnStop.classList.remove('hidden');

    watchId = navigator.geolocation.watchPosition(tambahBaris, function (err) {
      var p = { 1: 'Izin lokasi DITOLAK. Berikan izin lokasi untuk situs ini.', 2: 'Posisi tidak tersedia — aktifkan GPS/Location perangkat.', 3: 'Timeout — sinyal tidak ditemukan.' };
      ringkas.innerHTML = '<span class="font-semibold text-red-600">Gagal: ' + (p[err.code] || err.message) + '</span>';
      berhenti();
    }, { enableHighAccuracy: true, timeout: 30000, maximumAge: 0 });
  }

  function berhenti() {
    if (watchId !== null) { navigator.geolocation.clearWatch(watchId); watchId = null; }
    btnStop.classList.add('hidden'); btnMulai.classList.remove('hidden');
  }

  btnMulai.addEventListener('click', mulai);
  btnStop.addEventListener('click', berhenti);
})();
</script>
</body>
</html>
