<?php
/**
 * persetujuan.php — Moderasi pengajuan izin karyawan (khusus role: management).
 */
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/functions.php';
require_role(['management']);

/* =====================================================================
 |  PROSES APPROVE / REJECT
 * ===================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $id   = (int) input('id', '0', $_POST);
    $aksi = input('aksi', '', $_POST);

    $map = ['approve' => 'Approved', 'reject' => 'Rejected'];
    if (!isset($map[$aksi]) || $id <= 0) {
        set_flash('error', 'Aksi tidak dikenali.');
        redirect('persetujuan.php');
    }
    $status_baru = $map[$aksi];

    // Ambil nama pengaju untuk pesan notifikasi
    $stmt = $conn->prepare(
        'SELECT p.jenis, u.nama_lengkap
           FROM pengajuan_izin p JOIN users u ON u.id = p.user_id
          WHERE p.id = ? LIMIT 1'
    );
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $info = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $stmt = $conn->prepare("UPDATE pengajuan_izin SET status = ? WHERE id = ? AND status = 'Pending'");
    $stmt->bind_param('si', $status_baru, $id);
    $stmt->execute();
    $ok = $stmt->affected_rows > 0;
    $stmt->close();

    if (!$ok) {
        set_flash('error', 'Pengajuan tidak ditemukan atau sudah diproses sebelumnya.');
    } elseif ($status_baru === 'Approved') {
        set_flash('success', 'Pengajuan ' . ($info['jenis'] ?? '') . ' dari ' . ($info['nama_lengkap'] ?? 'karyawan') . ' telah DISETUJUI.');
    } else {
        set_flash('success', 'Pengajuan ' . ($info['jenis'] ?? '') . ' dari ' . ($info['nama_lengkap'] ?? 'karyawan') . ' telah DITOLAK.');
    }

    redirect(url_with([]));
}

/* =====================================================================
 |  FILTER + PAGINASI
 * ===================================================================== */
$status_filter = input('status', 'Pending', $_GET);
if (!in_array($status_filter, ['Pending', 'Approved', 'Rejected', 'Semua'], true)) {
    $status_filter = 'Pending';
}
$cari = input('cari', '', $_GET);

$where  = [];
$params = [];
$types  = '';

if ($status_filter !== 'Semua') {
    $where[]  = 'p.status = ?';
    $params[] = $status_filter;
    $types   .= 's';
}
if ($cari !== '') {
    $where[]  = '(u.nama_lengkap LIKE ? OR u.nik LIKE ?)';
    $keyword  = '%' . $cari . '%';
    $params[] = $keyword;
    $params[] = $keyword;
    $types   .= 'ss';
}
$where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$per_page = 10;
$page     = max(1, (int) input('page', '1', $_GET));

$sql_count = "SELECT COUNT(*) AS total FROM pengajuan_izin p JOIN users u ON u.id = p.user_id $where_sql";
$stmt = $conn->prepare($sql_count);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$total_data = (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);
$stmt->close();

$total_pages = max(1, (int) ceil($total_data / $per_page));
$page        = min($page, $total_pages);
$offset      = ($page - 1) * $per_page;

$sql = "SELECT p.*, u.nama_lengkap, u.nik, u.status_karyawan
          FROM pengajuan_izin p
          JOIN users u ON u.id = p.user_id
          $where_sql
      ORDER BY (p.status = 'Pending') DESC, p.created_at DESC, p.id DESC
         LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param($types . 'ii', ...[...$params, $per_page, $offset]);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* --- Ringkasan jumlah per status ------------------------------------ */
$sum = $conn->query(
    "SELECT
        SUM(status = 'Pending')  AS pending,
        SUM(status = 'Approved') AS approved,
        SUM(status = 'Rejected') AS rejected,
        COUNT(*) AS semua
     FROM pengajuan_izin"
)->fetch_assoc();

$page_title    = 'Persetujuan Izin';
$page_subtitle = 'Tinjau dan putuskan pengajuan izin karyawan';
$active        = 'persetujuan.php';
include __DIR__ . '/header.php';
?>

<!-- Ringkasan -->
<section class="grid grid-cols-2 gap-4 lg:grid-cols-4">
    <?php
    $cards = [
        ['Menunggu', (int) ($sum['pending'] ?? 0), 'bg-amber-50 text-amber-600', 'M12 8v4l2.5 1.5'],
        ['Disetujui', (int) ($sum['approved'] ?? 0), 'bg-emerald-50 text-emerald-600', 'm5 13 4 4L19 7'],
        ['Ditolak', (int) ($sum['rejected'] ?? 0), 'bg-red-50 text-red-500', 'M6 6l12 12M18 6 6 18'],
        ['Total Pengajuan', (int) ($sum['semua'] ?? 0), 'bg-sky-50 text-sky-600', 'M9 12h6m-6 4h3M8 4h8a2 2 0 0 1 2 2v13a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z'],
    ];
    foreach ($cards as [$label, $value, $tint, $path]): ?>
        <div class="rounded-3xl border border-black/5 bg-white p-5 shadow-card">
            <div class="flex items-center justify-between">
                <p class="text-[12px] font-medium text-neutral-500"><?= e($label) ?></p>
                <span class="flex h-8 w-8 items-center justify-center rounded-full <?= $tint ?>">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="<?= $path ?>"/></svg>
                </span>
            </div>
            <p class="mt-3 text-[26px] font-semibold tracking-tight tabular-nums"><?= $value ?></p>
        </div>
    <?php endforeach; ?>
</section>

<!-- Daftar pengajuan -->
<section class="mt-6 overflow-hidden rounded-3xl border border-black/5 bg-white shadow-card">

    <div class="flex flex-col gap-4 border-b border-black/[0.06] px-6 py-5 lg:flex-row lg:items-center lg:justify-between">
        <!-- Tab filter status (segmented control) -->
        <div class="inline-flex gap-1 rounded-2xl bg-neutral-100 p-1">
            <?php foreach (['Pending' => 'Menunggu', 'Approved' => 'Disetujui', 'Rejected' => 'Ditolak', 'Semua' => 'Semua'] as $val => $label): ?>
                <a href="<?= e(url_with(['status' => $val, 'page' => null])) ?>"
                   class="rounded-[13px] px-4 py-2 text-[13px] font-medium transition-all
                   <?= $status_filter === $val ? 'bg-white text-ink shadow-sm' : 'text-neutral-500 hover:text-ink' ?>">
                    <?= e($label) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <form method="get" class="flex items-center gap-2">
            <input type="hidden" name="status" value="<?= e($status_filter) ?>">
            <div class="relative flex-1">
                <svg class="pointer-events-none absolute left-3.5 top-1/2 h-[17px] w-[17px] -translate-y-1/2 text-neutral-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m20 20-3.5-3.5M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z"/>
                </svg>
                <input type="search" name="cari" value="<?= e($cari) ?>" placeholder="Cari nama atau NIK…"
                       class="w-full rounded-full border border-black/[0.08] bg-white py-2.5 pl-10 pr-4 text-[13.5px] placeholder:text-neutral-400 transition focus:border-[#0071e3] focus:ring-4 focus:ring-[#0071e3]/15 sm:w-64">
            </div>
            <button type="submit" class="rounded-full bg-[#1d1d1f] px-5 py-2.5 text-[13.5px] font-medium text-white transition hover:bg-black active:scale-[.97]">Cari</button>
        </form>
    </div>

    <?php if (empty($rows)): ?>
        <div class="px-6 py-20 text-center">
            <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-emerald-50">
                <svg class="h-7 w-7 text-emerald-500" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/>
                </svg>
            </div>
            <p class="text-[14.5px] font-medium">Tidak ada pengajuan</p>
            <p class="mt-1 text-[12.5px] text-neutral-500">
                <?= $cari !== '' ? 'Pencarian "' . e($cari) . '" tidak menemukan hasil.' : 'Semua pengajuan pada filter ini sudah bersih.' ?>
            </p>
        </div>
    <?php else: ?>
        <ul class="divide-y divide-black/[0.05]">
            <?php foreach ($rows as $r):
                $lama = (int) ((strtotime($r['tanggal_selesai']) - strtotime($r['tanggal_mulai'])) / 86400) + 1; ?>
                <li class="px-6 py-5 transition-colors hover:bg-neutral-50/70">
                    <div class="flex flex-col gap-4 lg:flex-row lg:items-center">

                        <!-- Identitas pengaju -->
                        <div class="flex min-w-0 flex-1 items-start gap-4">
                            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-b from-neutral-600 to-neutral-800 text-[12px] font-semibold text-white">
                                <?= e(inisial($r['nama_lengkap'])) ?>
                            </div>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-[14px] font-medium"><?= e($r['nama_lengkap']) ?></p>
                                    <?= badge($r['jenis']) ?>
                                    <?= badge($r['status']) ?>
                                </div>
                                <p class="mt-0.5 text-[11.5px] text-neutral-400">NIK <?= e($r['nik']) ?> · <?= e($r['status_karyawan']) ?></p>

                                <p class="mt-2.5 text-[13px] font-medium text-neutral-700">
                                    <?= e(tanggal_id($r['tanggal_mulai'])) ?>
                                    <?php if ($r['tanggal_mulai'] !== $r['tanggal_selesai']): ?>
                                        <span class="text-neutral-400">&rarr;</span> <?= e(tanggal_id($r['tanggal_selesai'])) ?>
                                    <?php endif; ?>
                                    <span class="ml-1 text-[11.5px] font-normal text-neutral-400">(<?= $lama ?> hari)</span>
                                </p>
                                <p class="mt-1 max-w-2xl text-[12.5px] leading-relaxed text-neutral-500"><?= e($r['alasan']) ?></p>
                                <p class="mt-2 text-[11px] text-neutral-400">Diajukan <?= e(tanggal_id(substr($r['created_at'], 0, 10))) ?> · <?= e(substr($r['created_at'], 11, 5)) ?> WIB</p>
                            </div>
                        </div>

                        <!-- Tombol aksi -->
                        <?php if ($r['status'] === 'Pending'): ?>
                            <div class="flex shrink-0 gap-2 lg:flex-col xl:flex-row">
                                <form method="post" data-confirm="Setujui pengajuan <?= e($r['jenis']) ?> dari <?= e($r['nama_lengkap']) ?>?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                    <input type="hidden" name="aksi" value="approve">
                                    <button type="submit"
                                            class="inline-flex w-full items-center justify-center gap-1.5 rounded-full bg-emerald-500 px-5 py-2.5 text-[13px] font-semibold text-white shadow-[0_6px_18px_-8px_rgba(16,185,129,.9)] transition hover:bg-emerald-600 active:scale-[.97]">
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                        Approve
                                    </button>
                                </form>
                                <form method="post" data-confirm="Tolak pengajuan <?= e($r['jenis']) ?> dari <?= e($r['nama_lengkap']) ?>?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                    <input type="hidden" name="aksi" value="reject">
                                    <button type="submit"
                                            class="inline-flex w-full items-center justify-center gap-1.5 rounded-full bg-red-500 px-5 py-2.5 text-[13px] font-semibold text-white shadow-[0_6px_18px_-8px_rgba(239,68,68,.9)] transition hover:bg-red-600 active:scale-[.97]">
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6 6 18"/></svg>
                                        Reject
                                    </button>
                                </form>
                            </div>
                        <?php else: ?>
                            <div class="shrink-0 text-right">
                                <p class="text-[11.5px] text-neutral-400">Sudah diproses</p>
                                <p class="mt-1 text-[13px] font-medium <?= $r['status'] === 'Approved' ? 'text-emerald-600' : 'text-red-500' ?>">
                                    <?= $r['status'] === 'Approved' ? 'Disetujui' : 'Ditolak' ?>
                                </p>
                            </div>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>

        <?php if ($total_pages > 1): ?>
            <div class="flex flex-col items-center gap-3 border-t border-black/[0.06] px-6 py-4 sm:flex-row sm:justify-between">
                <p class="text-[12.5px] text-neutral-500">
                    Menampilkan <span class="font-medium text-ink"><?= $offset + 1 ?>–<?= min($offset + $per_page, $total_data) ?></span>
                    dari <span class="font-medium text-ink"><?= $total_data ?></span> pengajuan
                </p>
                <?= pagination($page, $total_pages) ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?php include __DIR__ . '/footer.php'; ?>
