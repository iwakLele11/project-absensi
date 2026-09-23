<?php
/**
 * dashboard.php — Dashboard Statistik (khusus role: management).
 * Grafik Bar  : tren kehadiran harian pada bulan terpilih.
 * Grafik Donut: rasio kedisiplinan (Hadir / Terlambat / Alpha).
 */
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/functions.php';
require_role(['management']);

/* --- Periode analitik ---------------------------------------------- */
$bulan = input('bulan', date('Y-m'), $_GET);
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan)) {
    $bulan = date('Y-m');
}
$tgl_awal    = $bulan . '-01';
$tgl_akhir   = date('Y-m-t', strtotime($tgl_awal));
$jml_hari    = (int) date('t', strtotime($tgl_awal));
$label_bulan = NAMA_BULAN[(int) substr($bulan, 5, 2)] . ' ' . substr($bulan, 0, 4);
$hari_ini    = date('Y-m-d');

/* --- Kartu statistik ------------------------------------------------ */
$total_staff = (int) ($conn->query("SELECT COUNT(*) AS t FROM users WHERE role = 'staff'")->fetch_assoc()['t'] ?? 0);

$stmt = $conn->prepare(
    "SELECT
        SUM(a.status = 'Hadir')     AS hadir,
        SUM(a.status = 'Terlambat') AS terlambat
     FROM absensi a
     JOIN users u ON u.id = a.user_id
     WHERE a.tanggal = ? AND u.role = 'staff' AND a.jam_masuk IS NOT NULL"
);
$stmt->bind_param('s', $hari_ini);
$stmt->execute();
$today = $stmt->get_result()->fetch_assoc();
$stmt->close();

$hadir_hari_ini     = (int) ($today['hadir'] ?? 0);
$terlambat_hari_ini = (int) ($today['terlambat'] ?? 0);
$belum_absen        = max(0, $total_staff - ($hadir_hari_ini + $terlambat_hari_ini));

$izin_pending = (int) ($conn->query("SELECT COUNT(*) AS t FROM pengajuan_izin WHERE status = 'Pending'")->fetch_assoc()['t'] ?? 0);

/* --- Data grafik bar: tren harian ---------------------------------- */
$bar_hadir     = array_fill(1, $jml_hari, 0);
$bar_terlambat = array_fill(1, $jml_hari, 0);

$stmt = $conn->prepare(
    "SELECT DAY(a.tanggal) AS hari,
            SUM(a.status = 'Hadir')     AS hadir,
            SUM(a.status = 'Terlambat') AS terlambat
     FROM absensi a
     JOIN users u ON u.id = a.user_id
     WHERE a.tanggal BETWEEN ? AND ? AND u.role = 'staff'
     GROUP BY DAY(a.tanggal)
     ORDER BY hari"
);
$stmt->bind_param('ss', $tgl_awal, $tgl_akhir);
$stmt->execute();
foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
    $bar_hadir[(int) $r['hari']]     = (int) $r['hadir'];
    $bar_terlambat[(int) $r['hari']] = (int) $r['terlambat'];
}
$stmt->close();

/* --- Data grafik donut: rasio kedisiplinan ------------------------- */
$stmt = $conn->prepare(
    "SELECT
        SUM(a.status = 'Hadir')     AS hadir,
        SUM(a.status = 'Terlambat') AS terlambat,
        SUM(a.status = 'Alpha')     AS alpha,
        SEC_TO_TIME(COALESCE(SUM(TIME_TO_SEC(a.jam_lembur)), 0)) AS total_lembur
     FROM absensi a
     JOIN users u ON u.id = a.user_id
     WHERE a.tanggal BETWEEN ? AND ? AND u.role = 'staff'"
);
$stmt->bind_param('ss', $tgl_awal, $tgl_akhir);
$stmt->execute();
$ratio = $stmt->get_result()->fetch_assoc();
$stmt->close();

$r_hadir     = (int) ($ratio['hadir'] ?? 0);
$r_terlambat = (int) ($ratio['terlambat'] ?? 0);
$r_alpha     = (int) ($ratio['alpha'] ?? 0);
$r_total     = $r_hadir + $r_terlambat + $r_alpha;
$persen_disiplin = $r_total > 0 ? round($r_hadir / $r_total * 100) : 0;

/* --- Aktivitas absensi hari ini ------------------------------------ */
$stmt = $conn->prepare(
    "SELECT u.nama_lengkap, u.nik, u.status_karyawan, a.jam_masuk, a.jam_keluar, a.jam_lembur, a.status
     FROM absensi a
     JOIN users u ON u.id = a.user_id
     WHERE a.tanggal = ? AND u.role = 'staff'
     ORDER BY a.jam_masuk IS NULL, a.jam_masuk ASC
     LIMIT 8"
);
$stmt->bind_param('s', $hari_ini);
$stmt->execute();
$aktivitas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* --- Top karyawan paling disiplin bulan ini ------------------------ */
$stmt = $conn->prepare(
    "SELECT u.nama_lengkap, u.status_karyawan,
            SUM(a.status = 'Hadir')     AS hadir,
            SUM(a.status = 'Terlambat') AS terlambat,
            SEC_TO_TIME(COALESCE(SUM(TIME_TO_SEC(a.jam_lembur)), 0)) AS lembur
     FROM users u
     LEFT JOIN absensi a ON a.user_id = u.id AND a.tanggal BETWEEN ? AND ?
     WHERE u.role = 'staff'
     GROUP BY u.id
     ORDER BY hadir DESC, terlambat ASC
     LIMIT 5"
);
$stmt->bind_param('ss', $tgl_awal, $tgl_akhir);
$stmt->execute();
$top_staff = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$page_title    = 'Dashboard Management';
$page_subtitle = 'Analitik kehadiran karyawan periode ' . $label_bulan;
$active        = 'dashboard.php';
$extra_head    = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>';
include __DIR__ . '/header.php';
?>

<!-- ======================== FILTER PERIODE ======================== -->
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h2 class="text-[22px] font-semibold tracking-tight">Ringkasan Kehadiran</h2>
        <p class="mt-0.5 text-[13px] text-neutral-500">Data statistik untuk seluruh karyawan berperan <span class="font-medium text-ink">Staff</span></p>
    </div>
    <form method="get" class="flex items-center gap-2">
        <input type="month" name="bulan" value="<?= e($bulan) ?>"
               class="rounded-full border border-black/[0.08] bg-white px-4 py-2.5 text-[13.5px] transition focus:border-[#0071e3] focus:ring-4 focus:ring-[#0071e3]/15">
        <button type="submit" class="rounded-full bg-[#1d1d1f] px-5 py-2.5 text-[13.5px] font-medium text-white transition hover:bg-black active:scale-[.97]">Terapkan</button>
    </form>
</div>

<!-- ========================= KARTU STATISTIK ========================= -->
<section class="grid grid-cols-2 gap-4 lg:grid-cols-4">
    <?php
    $stat_cards = [
        ['Total Staff', $total_staff, 'orang', 'bg-sky-50 text-sky-600',
         '<path stroke-linecap="round" stroke-linejoin="round" d="M16 19v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 17.5V19M10 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm7.5-2a3 3 0 1 1 2.5 4.8M20 19v-1.4c0-1-.5-2-1.4-2.5"/>',
         'Karyawan terdaftar'],
        ['Hadir Hari Ini', $hadir_hari_ini, 'orang', 'bg-emerald-50 text-emerald-600',
         '<path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/>',
         'Tepat waktu'],
        ['Terlambat Hari Ini', $terlambat_hari_ini, 'orang', 'bg-amber-50 text-amber-600',
         '<path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l2.5 1.5"/><circle cx="12" cy="12" r="9"/>',
         'Melewati ' . jam_pendek(JAM_MASUK_BATAS) . ' WIB'],
        ['Belum Absen', $belum_absen, 'orang', 'bg-red-50 text-red-500',
         '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9 2.4 17.6a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/>',
         'Belum tercatat hari ini'],
    ];
    foreach ($stat_cards as [$label, $value, $unit, $tint, $icon, $note]): ?>
        <div class="rounded-3xl border border-black/5 bg-white p-5 shadow-card transition-shadow duration-300 hover:shadow-lift">
            <div class="flex items-start justify-between">
                <p class="text-[12px] font-medium text-neutral-500"><?= e($label) ?></p>
                <span class="flex h-8 w-8 items-center justify-center rounded-full <?= $tint ?>">
                    <svg class="h-[17px] w-[17px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><?= $icon ?></svg>
                </span>
            </div>
            <p class="mt-3 text-[30px] font-semibold leading-none tracking-tight tabular-nums">
                <?= $value ?><span class="ml-1 text-[13px] font-normal text-neutral-400"><?= e($unit) ?></span>
            </p>
            <p class="mt-2 text-[11.5px] text-neutral-400"><?= e($note) ?></p>
        </div>
    <?php endforeach; ?>
</section>

<!-- ============================= GRAFIK ============================= -->
<section class="mt-6 grid gap-4 lg:grid-cols-3">

    <!-- Bar: tren kehadiran harian -->
    <div class="rounded-3xl border border-black/5 bg-white p-6 shadow-card lg:col-span-2">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <h3 class="text-[16px] font-semibold tracking-tight">Tren Kehadiran Harian</h3>
                <p class="mt-0.5 text-[12.5px] text-neutral-500">Jumlah staff hadir & terlambat per tanggal — <?= e($label_bulan) ?></p>
            </div>
            <div class="flex items-center gap-4 text-[12px] text-neutral-500">
                <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-emerald-500"></span>Hadir</span>
                <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-amber-400"></span>Terlambat</span>
            </div>
        </div>
        <div class="mt-5 h-[300px]">
            <canvas id="chartTren"></canvas>
        </div>
    </div>

    <!-- Doughnut: rasio kedisiplinan -->
    <div class="rounded-3xl border border-black/5 bg-white p-6 shadow-card">
        <h3 class="text-[16px] font-semibold tracking-tight">Rasio Kedisiplinan</h3>
        <p class="mt-0.5 text-[12.5px] text-neutral-500">Komposisi status <?= e($label_bulan) ?></p>

        <div class="relative mx-auto mt-5 h-[210px]">
            <canvas id="chartRasio"></canvas>
            <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
                <p class="text-[30px] font-semibold leading-none tracking-tight tabular-nums"><?= $persen_disiplin ?>%</p>
                <p class="mt-1 text-[11.5px] text-neutral-400">Tepat waktu</p>
            </div>
        </div>

        <div class="mt-5 space-y-2.5 border-t border-black/[0.06] pt-4">
            <?php
            $legend = [
                ['Hadir', $r_hadir, 'bg-emerald-500'],
                ['Terlambat', $r_terlambat, 'bg-amber-400'],
                ['Alpha', $r_alpha, 'bg-red-400'],
            ];
            foreach ($legend as [$l, $v, $dot]):
                $pct = $r_total > 0 ? round($v / $r_total * 100) : 0; ?>
                <div class="flex items-center gap-3">
                    <span class="h-2.5 w-2.5 shrink-0 rounded-full <?= $dot ?>"></span>
                    <span class="flex-1 text-[13px] text-neutral-600"><?= e($l) ?></span>
                    <span class="text-[13px] font-medium tabular-nums"><?= $v ?></span>
                    <span class="w-10 text-right text-[11.5px] text-neutral-400 tabular-nums"><?= $pct ?>%</span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- =================== AKTIVITAS + TOP STAFF + IZIN =================== -->
<section class="mt-6 grid gap-4 lg:grid-cols-3">

    <!-- Aktivitas hari ini -->
    <div class="overflow-hidden rounded-3xl border border-black/5 bg-white shadow-card lg:col-span-2">
        <div class="flex items-center justify-between border-b border-black/[0.06] px-6 py-5">
            <div>
                <h3 class="text-[16px] font-semibold tracking-tight">Aktivitas Hari Ini</h3>
                <p class="mt-0.5 text-[12.5px] text-neutral-500"><?= e(tanggal_id($hari_ini, true)) ?></p>
            </div>
            <?php if ($izin_pending > 0): ?>
                <a href="persetujuan.php" class="inline-flex items-center gap-1.5 rounded-full bg-[#0071e3]/10 px-3.5 py-2 text-[12.5px] font-semibold text-[#0071e3] transition hover:bg-[#0071e3]/15">
                    <?= $izin_pending ?> izin menunggu
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6"/></svg>
                </a>
            <?php endif; ?>
        </div>

        <?php if (empty($aktivitas)): ?>
            <div class="px-6 py-14 text-center">
                <p class="text-[14px] font-medium">Belum ada aktivitas absensi</p>
                <p class="mt-1 text-[12.5px] text-neutral-500">Catatan kehadiran staff hari ini akan tampil di sini.</p>
            </div>
        <?php else: ?>
            <ul class="divide-y divide-black/[0.05]">
                <?php foreach ($aktivitas as $a): ?>
                    <li class="flex items-center gap-4 px-6 py-3.5 transition-colors hover:bg-neutral-50/70">
                        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-b from-neutral-600 to-neutral-800 text-[11.5px] font-semibold text-white">
                            <?= e(inisial($a['nama_lengkap'])) ?>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-[13.5px] font-medium"><?= e($a['nama_lengkap']) ?></p>
                            <p class="truncate text-[11.5px] text-neutral-400"><?= e($a['nik']) ?> · <?= e($a['status_karyawan']) ?></p>
                        </div>
                        <div class="hidden text-right sm:block">
                            <p class="text-[12.5px] tabular-nums text-neutral-600"><?= e(jam_pendek($a['jam_masuk'])) ?> &ndash; <?= e(jam_pendek($a['jam_keluar'])) ?></p>
                            <p class="text-[11px] text-neutral-400">Lembur <?= e(durasi_id($a['jam_lembur'])) ?></p>
                        </div>
                        <?= badge($a['status']) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <!-- Top staff -->
    <div class="overflow-hidden rounded-3xl border border-black/5 bg-white shadow-card">
        <div class="border-b border-black/[0.06] px-6 py-5">
            <h3 class="text-[16px] font-semibold tracking-tight">Staff Terdisiplin</h3>
            <p class="mt-0.5 text-[12.5px] text-neutral-500">Peringkat <?= e($label_bulan) ?></p>
        </div>
        <ul class="divide-y divide-black/[0.05]">
            <?php foreach ($top_staff as $i => $s): ?>
                <li class="flex items-center gap-3 px-6 py-3.5">
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-[11.5px] font-semibold
                        <?= $i === 0 ? 'bg-[#1d1d1f] text-white' : 'bg-neutral-100 text-neutral-500' ?>"><?= $i + 1 ?></span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-[13.5px] font-medium"><?= e($s['nama_lengkap']) ?></p>
                        <p class="truncate text-[11.5px] text-neutral-400"><?= e($s['status_karyawan']) ?> · lembur <?= e(durasi_id($s['lembur'])) ?></p>
                    </div>
                    <div class="text-right">
                        <p class="text-[13px] font-semibold tabular-nums text-emerald-600"><?= (int) $s['hadir'] ?></p>
                        <p class="text-[10.5px] text-neutral-400">telat <?= (int) $s['terlambat'] ?></p>
                    </div>
                </li>
            <?php endforeach; ?>
            <?php if (empty($top_staff)): ?>
                <li class="px-6 py-10 text-center text-[13px] text-neutral-500">Belum ada data staff.</li>
            <?php endif; ?>
        </ul>
    </div>
</section>

<?php
$labels_json    = json_encode(array_map(static fn($d) => (string) $d, range(1, $jml_hari)));
$hadir_json     = json_encode(array_values($bar_hadir));
$terlambat_json = json_encode(array_values($bar_terlambat));

$extra_script = <<<HTML
<script>
(function () {
  if (typeof Chart === 'undefined') return;

  Chart.defaults.font.family = '-apple-system, BlinkMacSystemFont, "SF Pro Text", "Segoe UI", Roboto, sans-serif';
  Chart.defaults.font.size = 12;
  Chart.defaults.color = '#86868b';

  /* ---------- Grafik Bar: tren kehadiran harian ---------- */
  new Chart(document.getElementById('chartTren'), {
    type: 'bar',
    data: {
      labels: {$labels_json},
      datasets: [
        {
          label: 'Hadir',
          data: {$hadir_json},
          backgroundColor: '#10b981',
          borderRadius: 6,
          borderSkipped: false,
          maxBarThickness: 18,
        },
        {
          label: 'Terlambat',
          data: {$terlambat_json},
          backgroundColor: '#fbbf24',
          borderRadius: 6,
          borderSkipped: false,
          maxBarThickness: 18,
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { display: false },
        tooltip: {
          backgroundColor: 'rgba(29,29,31,.92)',
          padding: 12,
          cornerRadius: 12,
          titleFont: { weight: '600' },
          displayColors: true,
          boxPadding: 4,
          callbacks: { title: (items) => 'Tanggal ' + items[0].label }
        }
      },
      scales: {
        x: {
          stacked: true,
          grid: { display: false, drawBorder: false },
          ticks: { maxRotation: 0, autoSkipPadding: 8 }
        },
        y: {
          stacked: true,
          beginAtZero: true,
          border: { display: false },
          grid: { color: 'rgba(0,0,0,.05)' },
          ticks: { precision: 0, padding: 8 }
        }
      }
    }
  });

  /* ---------- Grafik Doughnut: rasio kedisiplinan ---------- */
  new Chart(document.getElementById('chartRasio'), {
    type: 'doughnut',
    data: {
      labels: ['Hadir', 'Terlambat', 'Alpha'],
      datasets: [{
        data: [{$r_hadir}, {$r_terlambat}, {$r_alpha}],
        backgroundColor: ['#10b981', '#fbbf24', '#f87171'],
        borderWidth: 0,
        hoverOffset: 8,
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '72%',
      plugins: {
        legend: { display: false },
        tooltip: {
          backgroundColor: 'rgba(29,29,31,.92)',
          padding: 12,
          cornerRadius: 12,
          callbacks: {
            label: function (ctx) {
              const total = ctx.dataset.data.reduce((a, b) => a + b, 0) || 1;
              const pct = Math.round(ctx.parsed / total * 100);
              return ' ' + ctx.label + ': ' + ctx.parsed + ' (' + pct + '%)';
            }
          }
        }
      }
    }
  });
})();
</script>
HTML;

include __DIR__ . '/footer.php';
