<?php
/**
 * izin.php — Pengajuan izin/sakit/cuti + pemantauan status pengajuan sendiri.
 */
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/functions.php';
require_role(['admin', 'staff']); // management tidak memakai fitur absensi

$uid         = user_id();
$jenis_valid = ['Izin', 'Sakit', 'Cuti'];

/* =====================================================================
 |  PROSES FORM
 * ===================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $aksi = input('aksi', 'ajukan', $_POST);

    /* --- Batalkan pengajuan yang masih Pending --- */
    if ($aksi === 'batal') {
        $id = (int) input('id', '0', $_POST);
        $stmt = $conn->prepare("DELETE FROM pengajuan_izin WHERE id = ? AND user_id = ? AND status = 'Pending'");
        $stmt->bind_param('ii', $id, $uid);
        $stmt->execute();
        $terhapus = $stmt->affected_rows;
        $stmt->close();

        $terhapus > 0
            ? set_flash('success', 'Pengajuan berhasil dibatalkan.')
            : set_flash('error', 'Pengajuan tidak dapat dibatalkan karena sudah diproses oleh management.');

        redirect('izin.php');
    }

    /* --- Ajukan izin baru --- */
    $jenis   = input('jenis', '', $_POST);
    $mulai   = input('tanggal_mulai', '', $_POST);
    $selesai = input('tanggal_selesai', '', $_POST);
    $alasan  = input('alasan', '', $_POST);

    $errors = [];
    if (!in_array($jenis, $jenis_valid, true)) {
        $errors[] = 'Jenis pengajuan tidak valid.';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $mulai) || !strtotime($mulai)) {
        $errors[] = 'Tanggal mulai belum diisi dengan benar.';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selesai) || !strtotime($selesai)) {
        $errors[] = 'Tanggal selesai belum diisi dengan benar.';
    }
    if (empty($errors) && strtotime($selesai) < strtotime($mulai)) {
        $errors[] = 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.';
    }
    if (mb_strlen($alasan) < 10) {
        $errors[] = 'Alasan wajib diisi minimal 10 karakter agar mudah ditinjau.';
    }

    if ($errors) {
        set_flash('error', implode(' ', $errors));
    } else {
        $stmt = $conn->prepare(
            "INSERT INTO pengajuan_izin (user_id, jenis, tanggal_mulai, tanggal_selesai, alasan, status)
             VALUES (?, ?, ?, ?, ?, 'Pending')"
        );
        $stmt->bind_param('issss', $uid, $jenis, $mulai, $selesai, $alasan);
        $stmt->execute();
        $stmt->close();

        set_flash('success', 'Pengajuan ' . $jenis . ' berhasil dikirim dan sedang menunggu persetujuan management.');
    }

    redirect('izin.php');
}

/* =====================================================================
 |  DATA TAMPILAN
 * ===================================================================== */
$stmt = $conn->prepare(
    'SELECT id, jenis, tanggal_mulai, tanggal_selesai, alasan, status, created_at
       FROM pengajuan_izin WHERE user_id = ?
      ORDER BY created_at DESC, id DESC LIMIT 50'
);
$stmt->bind_param('i', $uid);
$stmt->execute();
$list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$stmt = $conn->prepare(
    "SELECT
        SUM(status = 'Pending')  AS pending,
        SUM(status = 'Approved') AS approved,
        SUM(status = 'Rejected') AS rejected
     FROM pengajuan_izin WHERE user_id = ?"
);
$stmt->bind_param('i', $uid);
$stmt->execute();
$stat = $stmt->get_result()->fetch_assoc();
$stmt->close();

$page_title    = 'Pengajuan Izin';
$page_subtitle = 'Ajukan izin, sakit, atau cuti dan pantau statusnya';
$active        = 'izin.php';
include __DIR__ . '/header.php';
?>

<div class="grid gap-6 lg:grid-cols-[minmax(0,360px)_minmax(0,1fr)]">

    <!-- ========================= FORM PENGAJUAN ========================= -->
    <section class="h-fit rounded-3xl border border-black/5 bg-white p-6 shadow-card lg:sticky lg:top-[88px]">
        <h2 class="text-[16px] font-semibold tracking-tight">Form Pengajuan</h2>
        <p class="mt-0.5 text-[12.5px] text-neutral-500">Lengkapi data di bawah dengan jelas</p>

        <form method="post" class="mt-6 space-y-5">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="ajukan">

            <!-- Pilihan jenis (segmented control ala iOS) -->
            <div>
                <label class="mb-2 block text-[12.5px] font-medium text-neutral-600">Jenis Pengajuan</label>
                <div class="grid grid-cols-3 gap-1 rounded-2xl bg-neutral-100 p-1">
                    <?php foreach ($jenis_valid as $i => $j): ?>
                        <label class="cursor-pointer">
                            <input type="radio" name="jenis" value="<?= e($j) ?>" class="peer sr-only" <?= $i === 0 ? 'checked' : '' ?>>
                            <span class="block rounded-[13px] py-2 text-center text-[13px] font-medium text-neutral-500 transition-all peer-checked:bg-white peer-checked:text-ink peer-checked:shadow-sm">
                                <?= e($j) ?>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="tanggal_mulai" class="mb-1.5 block text-[12.5px] font-medium text-neutral-600">Tanggal Mulai</label>
                    <input id="tanggal_mulai" type="date" name="tanggal_mulai" value="<?= e(date('Y-m-d')) ?>" required
                           class="w-full rounded-2xl border border-black/[0.08] bg-white px-3.5 py-2.5 text-[13.5px] transition focus:border-[#B0242E] focus:ring-4 focus:ring-[#B0242E]/15">
                </div>
                <div>
                    <label for="tanggal_selesai" class="mb-1.5 block text-[12.5px] font-medium text-neutral-600">Tanggal Selesai</label>
                    <input id="tanggal_selesai" type="date" name="tanggal_selesai" value="<?= e(date('Y-m-d')) ?>" required
                           class="w-full rounded-2xl border border-black/[0.08] bg-white px-3.5 py-2.5 text-[13.5px] transition focus:border-[#B0242E] focus:ring-4 focus:ring-[#B0242E]/15">
                </div>
            </div>

            <div>
                <label for="alasan" class="mb-1.5 block text-[12.5px] font-medium text-neutral-600">Alasan / Keterangan</label>
                <textarea id="alasan" name="alasan" rows="4" required minlength="10"
                          placeholder="Jelaskan alasan pengajuan Anda secara singkat dan jelas…"
                          class="w-full resize-none rounded-2xl border border-black/[0.08] bg-white px-3.5 py-3 text-[13.5px] leading-relaxed placeholder:text-neutral-400 transition focus:border-[#B0242E] focus:ring-4 focus:ring-[#B0242E]/15"></textarea>
                <p class="mt-1.5 text-[11.5px] text-neutral-400">Minimal 10 karakter.</p>
            </div>

            <button type="submit"
                    class="w-full rounded-full bg-[#B0242E] py-3.5 text-[14.5px] font-semibold text-white shadow-[0_8px_24px_-10px_rgba(176,36,46,.9)] transition-all hover:bg-[#8C1C25] active:scale-[.985]">
                Kirim Pengajuan
            </button>
        </form>

        <div class="mt-6 grid grid-cols-3 gap-2 border-t border-black/[0.06] pt-5 text-center">
            <div>
                <p class="text-[20px] font-semibold tracking-tight text-amber-600 tabular-nums"><?= (int) ($stat['pending'] ?? 0) ?></p>
                <p class="text-[11px] text-neutral-500">Pending</p>
            </div>
            <div>
                <p class="text-[20px] font-semibold tracking-tight text-emerald-600 tabular-nums"><?= (int) ($stat['approved'] ?? 0) ?></p>
                <p class="text-[11px] text-neutral-500">Disetujui</p>
            </div>
            <div>
                <p class="text-[20px] font-semibold tracking-tight text-red-500 tabular-nums"><?= (int) ($stat['rejected'] ?? 0) ?></p>
                <p class="text-[11px] text-neutral-500">Ditolak</p>
            </div>
        </div>
    </section>

    <!-- ====================== DAFTAR PENGAJUAN SAYA ====================== -->
    <section class="overflow-hidden rounded-3xl border border-black/5 bg-white shadow-card">
        <div class="border-b border-black/[0.06] px-6 py-5">
            <h2 class="text-[16px] font-semibold tracking-tight">Pengajuan Saya</h2>
            <p class="mt-0.5 text-[12.5px] text-neutral-500">Total <?= count($list) ?> pengajuan terakhir</p>
        </div>

        <?php if (empty($list)): ?>
            <div class="px-6 py-20 text-center">
                <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-neutral-100">
                    <svg class="h-7 w-7 text-neutral-400" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h3M8 4h8a2 2 0 0 1 2 2v13a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z"/>
                    </svg>
                </div>
                <p class="text-[14.5px] font-medium">Belum ada pengajuan</p>
                <p class="mt-1 text-[12.5px] text-neutral-500">Pengajuan yang Anda kirim akan muncul di sini.</p>
            </div>
        <?php else: ?>
            <ul class="divide-y divide-black/[0.05]">
                <?php foreach ($list as $izin):
                    $lama = (int) ((strtotime($izin['tanggal_selesai']) - strtotime($izin['tanggal_mulai'])) / 86400) + 1;
                    ?>
                    <li class="px-6 py-5 transition-colors hover:bg-neutral-50/70">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <?= badge($izin['jenis']) ?>
                                    <?= badge($izin['status']) ?>
                                    <span class="text-[11.5px] text-neutral-400"><?= $lama ?> hari</span>
                                </div>

                                <p class="mt-2.5 text-[13.5px] font-medium">
                                    <?= e(tanggal_id($izin['tanggal_mulai'])) ?>
                                    <?php if ($izin['tanggal_mulai'] !== $izin['tanggal_selesai']): ?>
                                        <span class="text-neutral-400">&rarr;</span> <?= e(tanggal_id($izin['tanggal_selesai'])) ?>
                                    <?php endif; ?>
                                </p>
                                <p class="mt-1 text-[12.5px] leading-relaxed text-neutral-500"><?= e($izin['alasan']) ?></p>
                                <p class="mt-2 text-[11px] text-neutral-400">Diajukan <?= e(tanggal_id(substr($izin['created_at'], 0, 10))) ?> · <?= e(substr($izin['created_at'], 11, 5)) ?> WIB</p>
                            </div>

                            <?php if ($izin['status'] === 'Pending'): ?>
                                <form method="post" data-confirm="Batalkan pengajuan ini?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="aksi" value="batal">
                                    <input type="hidden" name="id" value="<?= (int) $izin['id'] ?>">
                                    <button type="submit"
                                            class="rounded-full px-3.5 py-2 text-[12.5px] font-medium text-red-600 transition hover:bg-red-50">
                                        Batalkan
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>

<?php
// Tanggal selesai mengikuti tanggal mulai bila lebih awal.
$extra_script = '<script>
(function () {
  var mulai = document.getElementById("tanggal_mulai");
  var selesai = document.getElementById("tanggal_selesai");
  if (!mulai || !selesai) return;
  mulai.addEventListener("change", function () {
    selesai.min = mulai.value;
    if (selesai.value < mulai.value) selesai.value = mulai.value;
  });
})();
</script>';
include __DIR__ . '/footer.php';
