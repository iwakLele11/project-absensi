<?php
/**
 * riwayat.php — Riwayat absensi user yang sedang login.
 * Fitur: filter bulan + paginasi (10 data per halaman).
 */
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/functions.php';
require_role(['admin', 'staff']); // management tidak memakai fitur absensi

$uid = user_id();

/* --- Filter bulan (format YYYY-MM) ---------------------------------- */
$bulan = input('bulan', date('Y-m'), $_GET);
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan)) {
    $bulan = date('Y-m');
}
$tgl_awal  = $bulan . '-01';
$tgl_akhir = date('Y-m-t', strtotime($tgl_awal));

/* --- Paginasi ------------------------------------------------------- */
$per_page = 10;
$page     = max(1, (int) input('page', '1', $_GET));

$stmt = $conn->prepare('SELECT COUNT(*) AS total FROM absensi WHERE user_id = ? AND tanggal BETWEEN ? AND ?');
$stmt->bind_param('iss', $uid, $tgl_awal, $tgl_akhir);
$stmt->execute();
$total_data = (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);
$stmt->close();

$total_pages = max(1, (int) ceil($total_data / $per_page));
$page        = min($page, $total_pages);
$offset      = ($page - 1) * $per_page;

$stmt = $conn->prepare(
    'SELECT tanggal, jam_masuk, jam_keluar, jam_lembur, status
       FROM absensi
      WHERE user_id = ? AND tanggal BETWEEN ? AND ?
      ORDER BY tanggal DESC
      LIMIT ? OFFSET ?'
);
$stmt->bind_param('issii', $uid, $tgl_awal, $tgl_akhir, $per_page, $offset);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* --- Rekap bulan terpilih ------------------------------------------ */
$stmt = $conn->prepare(
    "SELECT
        SUM(status = 'Hadir')     AS hadir,
        SUM(status = 'Terlambat') AS terlambat,
        SUM(status = 'Alpha')     AS alpha,
        SEC_TO_TIME(COALESCE(SUM(TIME_TO_SEC(jam_lembur)), 0)) AS total_lembur
     FROM absensi WHERE user_id = ? AND tanggal BETWEEN ? AND ?"
);
$stmt->bind_param('iss', $uid, $tgl_awal, $tgl_akhir);
$stmt->execute();
$rekap = $stmt->get_result()->fetch_assoc();
$stmt->close();

$label_bulan   = NAMA_BULAN[(int) substr($bulan, 5, 2)] . ' ' . substr($bulan, 0, 4);
$page_title    = 'Riwayat Absensi';
$page_subtitle = 'Rekam jejak kehadiran Anda';
$active        = 'riwayat.php';
include __DIR__ . '/header.php';
?>

<!-- Ringkasan bulan terpilih -->
<section class="grid grid-cols-2 gap-4 lg:grid-cols-4">
    <?php
    $cards = [
        ['Hadir', (int) ($rekap['hadir'] ?? 0), 'bg-emerald-50 text-emerald-600', 'm5 13 4 4L19 7'],
        ['Terlambat', (int) ($rekap['terlambat'] ?? 0), 'bg-amber-50 text-amber-600', 'M12 8v4l2.5 1.5'],
        ['Alpha', (int) ($rekap['alpha'] ?? 0), 'bg-red-50 text-red-500', 'M6 6l12 12M18 6 6 18'],
    ];
    foreach ($cards as [$label, $value, $tint, $path]): ?>
        <div class="rounded-3xl border border-black/5 bg-white p-5 shadow-card">
            <div class="flex items-center justify-between">
                <p class="text-[12px] font-medium text-neutral-500"><?= e($label) ?></p>
                <span class="flex h-8 w-8 items-center justify-center rounded-full <?= $tint ?>">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="<?= $path ?>"/></svg>
                </span>
            </div>
            <p class="mt-3 text-[26px] font-semibold tracking-tight tabular-nums"><?= $value ?> <span class="text-[15px] font-normal text-neutral-400">hari</span></p>
        </div>
    <?php endforeach; ?>

    <div class="rounded-3xl border border-black/5 bg-white p-5 shadow-card">
        <div class="flex items-center justify-between">
            <p class="text-[12px] font-medium text-neutral-500">Total Lembur</p>
            <span class="flex h-8 w-8 items-center justify-center rounded-full bg-violet-50 text-violet-600">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7Z"/></svg>
            </span>
        </div>
        <p class="mt-3 text-[26px] font-semibold tracking-tight tabular-nums"><?= e(durasi_id($rekap['total_lembur'] ?? null)) ?></p>
    </div>
</section>

<!-- Tabel riwayat -->
<section class="mt-6 overflow-hidden rounded-3xl border border-black/5 bg-white shadow-card">

    <div class="flex flex-col gap-4 border-b border-black/[0.06] px-6 py-5 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-[16px] font-semibold tracking-tight">Periode <?= e($label_bulan) ?></h2>
            <p class="mt-0.5 text-[12.5px] text-neutral-500"><?= $total_data ?> data kehadiran ditemukan</p>
        </div>

        <form method="get" class="flex items-center gap-2">
            <div class="relative">
                <svg class="pointer-events-none absolute left-3.5 top-1/2 h-[17px] w-[17px] -translate-y-1/2 text-neutral-400" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1Z"/>
                </svg>
                <input type="month" name="bulan" value="<?= e($bulan) ?>"
                       class="rounded-full border border-black/[0.08] bg-white py-2.5 pl-10 pr-4 text-[13.5px] text-ink transition focus:border-[#B0242E] focus:ring-4 focus:ring-[#B0242E]/15">
            </div>
            <button type="submit" class="rounded-full bg-[#1d1d1f] px-5 py-2.5 text-[13.5px] font-medium text-white transition hover:bg-black active:scale-[.97]">
                Tampilkan
            </button>
            <?php if ($bulan !== date('Y-m')): ?>
                <a href="riwayat.php" class="rounded-full px-3 py-2.5 text-[13px] font-medium text-neutral-500 transition hover:bg-neutral-100">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full min-w-[720px] text-left">
            <thead>
                <tr class="border-b border-black/[0.06] bg-neutral-50/60">
                    <th class="px-6 py-3.5 text-[11.5px] font-semibold uppercase tracking-wider text-neutral-500">#</th>
                    <th class="px-6 py-3.5 text-[11.5px] font-semibold uppercase tracking-wider text-neutral-500">Tanggal</th>
                    <th class="px-6 py-3.5 text-[11.5px] font-semibold uppercase tracking-wider text-neutral-500">Jam Masuk</th>
                    <th class="px-6 py-3.5 text-[11.5px] font-semibold uppercase tracking-wider text-neutral-500">Jam Keluar</th>
                    <th class="px-6 py-3.5 text-[11.5px] font-semibold uppercase tracking-wider text-neutral-500">Lembur</th>
                    <th class="px-6 py-3.5 text-[11.5px] font-semibold uppercase tracking-wider text-neutral-500">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-black/[0.05]">
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="6" class="px-6 py-16 text-center">
                            <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-neutral-100">
                                <svg class="h-7 w-7 text-neutral-400" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1Z"/>
                                </svg>
                            </div>
                            <p class="text-[14.5px] font-medium">Belum ada data absensi</p>
                            <p class="mt-1 text-[12.5px] text-neutral-500">Tidak ditemukan catatan kehadiran pada <?= e($label_bulan) ?>.</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php $no = $offset + 1; foreach ($rows as $r): ?>
                        <tr class="transition-colors hover:bg-neutral-50/70">
                            <td class="px-6 py-4 text-[13px] text-neutral-400 tabular-nums"><?= $no++ ?></td>
                            <td class="px-6 py-4">
                                <p class="text-[13.5px] font-medium"><?= e(tanggal_id($r['tanggal'])) ?></p>
                                <p class="text-[11.5px] text-neutral-400"><?= e(NAMA_HARI[date('l', strtotime($r['tanggal']))]) ?></p>
                            </td>
                            <td class="px-6 py-4 text-[13.5px] tabular-nums <?= $r['status'] === 'Terlambat' ? 'font-semibold text-amber-600' : 'text-neutral-700' ?>">
                                <?= e(jam_pendek($r['jam_masuk'])) ?>
                            </td>
                            <td class="px-6 py-4 text-[13.5px] text-neutral-700 tabular-nums"><?= e(jam_pendek($r['jam_keluar'])) ?></td>
                            <td class="px-6 py-4 text-[13.5px] <?= ($r['jam_lembur'] ?? '00:00:00') !== '00:00:00' ? 'font-medium text-violet-600' : 'text-neutral-400' ?>">
                                <?= e(durasi_id($r['jam_lembur'])) ?>
                            </td>
                            <td class="px-6 py-4"><?= badge($r['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($total_pages > 1): ?>
        <div class="flex flex-col items-center gap-3 border-t border-black/[0.06] px-6 py-4 sm:flex-row sm:justify-between">
            <p class="text-[12.5px] text-neutral-500">
                Menampilkan <span class="font-medium text-ink"><?= $offset + 1 ?>–<?= min($offset + $per_page, $total_data) ?></span>
                dari <span class="font-medium text-ink"><?= $total_data ?></span> data
            </p>
            <?= pagination($page, $total_pages) ?>
        </div>
    <?php endif; ?>
</section>

<?php include __DIR__ . '/footer.php'; ?>
