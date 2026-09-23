<?php
/**
 * karyawan.php — Direktori & CRUD karyawan (khusus role: admin).
 * Fitur: pencarian dinamis (nama / NIK), filter role, tambah, edit, hapus, paginasi.
 */
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/functions.php';
require_role(['admin']);

$status_opsi = ['Magang', 'Karyawan Kontrak', 'Satpam'];
$role_opsi   = ['staff' => 'Staff', 'management' => 'Management', 'admin' => 'Admin'];

/* =====================================================================
 |  PROSES CRUD
 * ===================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $aksi = input('aksi', '', $_POST);

    /* ---------------------------- HAPUS ---------------------------- */
    if ($aksi === 'hapus') {
        $id = (int) input('id', '0', $_POST);

        if ($id === user_id()) {
            set_flash('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        } else {
            $stmt = $conn->prepare('SELECT nama_lengkap FROM users WHERE id = ? LIMIT 1');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $nama = $stmt->get_result()->fetch_assoc()['nama_lengkap'] ?? null;
            $stmt->close();

            if ($nama === null) {
                set_flash('error', 'Data karyawan tidak ditemukan.');
            } else {
                // Data absensi & pengajuan izin ikut terhapus (ON DELETE CASCADE)
                $stmt = $conn->prepare('DELETE FROM users WHERE id = ?');
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $stmt->close();
                set_flash('success', 'Data karyawan "' . $nama . '" beserta riwayat absensinya berhasil dihapus.');
            }
        }
        redirect(url_with([]));
    }

    /* ------------------------ TAMBAH / UBAH ------------------------ */
    $id       = (int) input('id', '0', $_POST);
    $nik      = input('nik', '', $_POST);
    $nama     = input('nama_lengkap', '', $_POST);
    $username = input('username', '', $_POST);
    $password = (string) ($_POST['password'] ?? '');
    $status   = input('status_karyawan', '', $_POST);
    $role     = input('role', '', $_POST);

    $errors = [];
    if (!preg_match('/^[0-9A-Za-z.\-]{3,20}$/', $nik)) {
        $errors[] = 'NIK wajib 3–20 karakter (angka/huruf).';
    }
    if (mb_strlen($nama) < 3) {
        $errors[] = 'Nama lengkap minimal 3 karakter.';
    }
    if (!preg_match('/^[a-zA-Z0-9_.]{3,50}$/', $username)) {
        $errors[] = 'Username 3–50 karakter, hanya huruf/angka/underscore/titik.';
    }
    if (!in_array($status, $status_opsi, true)) {
        $errors[] = 'Status karyawan tidak valid.';
    }
    if (!array_key_exists($role, $role_opsi)) {
        $errors[] = 'Role tidak valid.';
    }
    if ($aksi === 'tambah' && mb_strlen($password) < 6) {
        $errors[] = 'Password minimal 6 karakter.';
    }
    if ($aksi === 'ubah' && $password !== '' && mb_strlen($password) < 6) {
        $errors[] = 'Password baru minimal 6 karakter.';
    }

    if ($errors) {
        set_flash('error', implode(' ', $errors));
        redirect(url_with([]));
    }

    try {
        if ($aksi === 'tambah') {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $conn->prepare(
                'INSERT INTO users (nik, username, password, nama_lengkap, status_karyawan, role)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->bind_param('ssssss', $nik, $username, $hash, $nama, $status, $role);
            $stmt->execute();
            $stmt->close();
            set_flash('success', 'Karyawan baru "' . $nama . '" berhasil ditambahkan.');

        } elseif ($aksi === 'ubah' && $id > 0) {
            if ($password !== '') {
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $stmt = $conn->prepare(
                    'UPDATE users SET nik = ?, username = ?, nama_lengkap = ?, status_karyawan = ?, role = ?, password = ?
                      WHERE id = ?'
                );
                $stmt->bind_param('ssssssi', $nik, $username, $nama, $status, $role, $hash, $id);
            } else {
                $stmt = $conn->prepare(
                    'UPDATE users SET nik = ?, username = ?, nama_lengkap = ?, status_karyawan = ?, role = ?
                      WHERE id = ?'
                );
                $stmt->bind_param('sssssi', $nik, $username, $nama, $status, $role, $id);
            }
            $stmt->execute();
            $stmt->close();

            // Segarkan data session bila admin mengubah akunnya sendiri
            if ($id === user_id()) {
                $_SESSION['user']['nik']             = $nik;
                $_SESSION['user']['username']        = $username;
                $_SESSION['user']['nama_lengkap']    = $nama;
                $_SESSION['user']['status_karyawan'] = $status;
                $_SESSION['user']['role']            = $role;
            }

            set_flash('success', 'Data karyawan "' . $nama . '" berhasil diperbarui.');
        } else {
            set_flash('error', 'Aksi tidak dikenali.');
        }
    } catch (mysqli_sql_exception $ex) {
        if ((int) $ex->getCode() === 1062) {
            set_flash('error', 'NIK atau username sudah digunakan oleh karyawan lain.');
        } else {
            set_flash('error', 'Terjadi kesalahan saat menyimpan data: ' . $ex->getMessage());
        }
    }

    redirect(url_with([]));
}

/* =====================================================================
 |  PENCARIAN + FILTER + PAGINASI
 * ===================================================================== */
$cari        = input('cari', '', $_GET);
$role_filter = input('role', 'semua', $_GET);
if (!array_key_exists($role_filter, $role_opsi)) {
    $role_filter = 'semua';
}

$where  = [];
$params = [];
$types  = '';

if ($cari !== '') {
    $where[]  = '(u.nama_lengkap LIKE ? OR u.nik LIKE ? OR u.username LIKE ?)';
    $keyword  = '%' . $cari . '%';
    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
    $types   .= 'sss';
}
if ($role_filter !== 'semua') {
    $where[]  = 'u.role = ?';
    $params[] = $role_filter;
    $types   .= 's';
}
$where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$per_page = 10;
$page     = max(1, (int) input('page', '1', $_GET));

$stmt = $conn->prepare("SELECT COUNT(*) AS total FROM users u $where_sql");
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$total_data = (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);
$stmt->close();

$total_pages = max(1, (int) ceil($total_data / $per_page));
$page        = min($page, $total_pages);
$offset      = ($page - 1) * $per_page;

$awal_bulan  = date('Y-m-01');
$akhir_bulan = date('Y-m-t');

$sql = "SELECT u.id, u.nik, u.username, u.nama_lengkap, u.status_karyawan, u.role, u.created_at,
               (SELECT COUNT(*) FROM absensi a
                 WHERE a.user_id = u.id AND a.status IN ('Hadir','Terlambat')
                   AND a.tanggal BETWEEN ? AND ?) AS hadir_bulan_ini
          FROM users u
          $where_sql
      ORDER BY FIELD(u.role, 'admin', 'management', 'staff'), u.nama_lengkap ASC
         LIMIT ? OFFSET ?";

$stmt = $conn->prepare($sql);
$bind_types  = 'ss' . $types . 'ii';
$bind_values = [$awal_bulan, $akhir_bulan, ...$params, $per_page, $offset];
$stmt->bind_param($bind_types, ...$bind_values);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* --- Ringkasan komposisi karyawan ---------------------------------- */
$sum = $conn->query(
    "SELECT COUNT(*) AS semua,
            SUM(role = 'staff')                     AS staff,
            SUM(role = 'management')                AS management,
            SUM(status_karyawan = 'Magang')         AS magang,
            SUM(status_karyawan = 'Karyawan Kontrak') AS kontrak,
            SUM(status_karyawan = 'Satpam')         AS satpam
     FROM users"
)->fetch_assoc();

$page_title    = 'Kelola Karyawan';
$page_subtitle = 'Direktori data karyawan & akun pengguna';
$active        = 'karyawan.php';
include __DIR__ . '/header.php';
?>

<!-- Ringkasan -->
<section class="grid grid-cols-2 gap-4 lg:grid-cols-4">
    <?php
    $cards = [
        ['Total Karyawan', (int) ($sum['semua'] ?? 0), 'bg-sky-50 text-sky-600',
         'M16 19v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 17.5V19M10 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z'],
        ['Karyawan Kontrak', (int) ($sum['kontrak'] ?? 0), 'bg-emerald-50 text-emerald-600',
         'M9 12h6m-6 4h3M8 4h8a2 2 0 0 1 2 2v13a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z'],
        ['Magang', (int) ($sum['magang'] ?? 0), 'bg-violet-50 text-violet-600',
         'M12 14 3 9l9-5 9 5-9 5Zm0 0v6m-5-3.5V11'],
        ['Satpam', (int) ($sum['satpam'] ?? 0), 'bg-amber-50 text-amber-600',
         'M12 3 5 6v5c0 4.2 2.9 8.1 7 9.3 4.1-1.2 7-5.1 7-9.3V6l-7-3Z'],
    ];
    foreach ($cards as [$label, $value, $tint, $path]): ?>
        <div class="rounded-3xl border border-black/5 bg-white p-5 shadow-card">
            <div class="flex items-center justify-between">
                <p class="text-[12px] font-medium text-neutral-500"><?= e($label) ?></p>
                <span class="flex h-8 w-8 items-center justify-center rounded-full <?= $tint ?>">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="<?= $path ?>"/></svg>
                </span>
            </div>
            <p class="mt-3 text-[26px] font-semibold tracking-tight tabular-nums"><?= $value ?></p>
        </div>
    <?php endforeach; ?>
</section>

<!-- Direktori -->
<section class="mt-6 overflow-hidden rounded-3xl border border-black/5 bg-white shadow-card">

    <div class="flex flex-col gap-4 border-b border-black/[0.06] px-6 py-5 xl:flex-row xl:items-center xl:justify-between">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
            <!-- Pencarian dinamis: form tersubmit otomatis saat berhenti mengetik -->
            <form method="get" id="formCari" class="relative">
                <input type="hidden" name="role" value="<?= e($role_filter) ?>">
                <svg class="pointer-events-none absolute left-3.5 top-1/2 h-[17px] w-[17px] -translate-y-1/2 text-neutral-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m20 20-3.5-3.5M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z"/>
                </svg>
                <input type="search" id="inputCari" name="cari" value="<?= e($cari) ?>" autocomplete="off"
                       placeholder="Cari nama, NIK, atau username…"
                       class="w-full rounded-full border border-black/[0.08] bg-white py-2.5 pl-10 pr-10 text-[13.5px] placeholder:text-neutral-400 transition focus:border-[#B0242E] focus:ring-4 focus:ring-[#B0242E]/15 sm:w-80">
                <span id="loaderCari" class="absolute right-3.5 top-1/2 hidden -translate-y-1/2">
                    <span class="block h-4 w-4 animate-spin rounded-full border-2 border-neutral-200 border-t-[#B0242E]"></span>
                </span>
            </form>

            <!-- Filter role -->
            <div class="inline-flex gap-1 rounded-2xl bg-neutral-100 p-1">
                <?php foreach (['semua' => 'Semua'] + $role_opsi as $val => $label): ?>
                    <a href="<?= e(url_with(['role' => $val, 'page' => null])) ?>"
                       class="rounded-[13px] px-3.5 py-2 text-[12.5px] font-medium transition-all
                       <?= $role_filter === $val ? 'bg-white text-ink shadow-sm' : 'text-neutral-500 hover:text-ink' ?>">
                        <?= e($label) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <button type="button" onclick="bukaModal()"
                class="inline-flex items-center justify-center gap-2 rounded-full bg-[#B0242E] px-5 py-2.5 text-[13.5px] font-semibold text-white shadow-[0_8px_22px_-10px_rgba(176,36,46,.9)] transition hover:bg-[#8C1C25] active:scale-[.97]">
            <svg class="h-[17px] w-[17px]" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/></svg>
            Tambah Karyawan
        </button>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full min-w-[880px] text-left">
            <thead>
                <tr class="border-b border-black/[0.06] bg-neutral-50/60">
                    <th class="px-6 py-3.5 text-[11.5px] font-semibold uppercase tracking-wider text-neutral-500">Karyawan</th>
                    <th class="px-6 py-3.5 text-[11.5px] font-semibold uppercase tracking-wider text-neutral-500">NIK</th>
                    <th class="px-6 py-3.5 text-[11.5px] font-semibold uppercase tracking-wider text-neutral-500">Status</th>
                    <th class="px-6 py-3.5 text-[11.5px] font-semibold uppercase tracking-wider text-neutral-500">Role</th>
                    <th class="px-6 py-3.5 text-[11.5px] font-semibold uppercase tracking-wider text-neutral-500">Hadir Bulan Ini</th>
                    <th class="px-6 py-3.5 text-right text-[11.5px] font-semibold uppercase tracking-wider text-neutral-500">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-black/[0.05]">
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="6" class="px-6 py-16 text-center">
                            <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-neutral-100">
                                <svg class="h-7 w-7 text-neutral-400" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m20 20-3.5-3.5M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z"/>
                                </svg>
                            </div>
                            <p class="text-[14.5px] font-medium">Karyawan tidak ditemukan</p>
                            <p class="mt-1 text-[12.5px] text-neutral-500">
                                <?= $cari !== '' ? 'Tidak ada hasil untuk pencarian "' . e($cari) . '".' : 'Belum ada data karyawan pada filter ini.' ?>
                            </p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $u): ?>
                        <tr class="transition-colors hover:bg-neutral-50/70">
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-3">
                                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-b from-neutral-600 to-neutral-800 text-[11.5px] font-semibold text-white">
                                        <?= e(inisial($u['nama_lengkap'])) ?>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="truncate text-[13.5px] font-medium">
                                            <?= e($u['nama_lengkap']) ?>
                                            <?php if ((int) $u['id'] === user_id()): ?>
                                                <span class="ml-1 rounded-full bg-[#B0242E]/10 px-2 py-0.5 text-[10.5px] font-semibold text-[#B0242E]">Anda</span>
                                            <?php endif; ?>
                                        </p>
                                        <p class="truncate text-[11.5px] text-neutral-400">@<?= e($u['username']) ?></p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4 text-[13.5px] tabular-nums text-neutral-600"><?= e($u['nik']) ?></td>
                            <td class="px-6 py-4">
                                <span class="inline-flex rounded-full bg-neutral-100 px-2.5 py-1 text-[11.5px] font-medium text-neutral-600"><?= e($u['status_karyawan']) ?></span>
                            </td>
                            <td class="px-6 py-4">
                                <?php
                                $role_tint = [
                                    'admin'      => 'bg-red-50 text-red-600 ring-red-600/20',
                                    'management' => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
                                    'staff'      => 'bg-sky-50 text-sky-700 ring-sky-600/20',
                                ][$u['role']] ?? 'bg-neutral-100 text-neutral-600 ring-neutral-500/20';
                                ?>
                                <span class="inline-flex rounded-full px-2.5 py-1 text-[11.5px] font-medium ring-1 ring-inset <?= $role_tint ?>">
                                    <?= e($role_opsi[$u['role']] ?? $u['role']) ?>
                                </span>
                            </td>
                            <td class="px-6 py-4 text-[13.5px] tabular-nums text-neutral-600"><?= (int) $u['hadir_bulan_ini'] ?> hari</td>
                            <td class="px-6 py-4">
                                <div class="flex items-center justify-end gap-1">
                                    <button type="button"
                                            class="btn-edit inline-flex h-9 w-9 items-center justify-center rounded-full text-neutral-500 transition hover:bg-neutral-100 hover:text-[#B0242E]"
                                            title="Ubah data"
                                            data-id="<?= (int) $u['id'] ?>"
                                            data-nik="<?= e($u['nik']) ?>"
                                            data-username="<?= e($u['username']) ?>"
                                            data-nama="<?= e($u['nama_lengkap']) ?>"
                                            data-status="<?= e($u['status_karyawan']) ?>"
                                            data-role="<?= e($u['role']) ?>">
                                        <svg class="h-[17px] w-[17px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 4.5l3 3L8 19l-4 1 1-4L16.5 4.5Z"/>
                                        </svg>
                                    </button>

                                    <?php if ((int) $u['id'] !== user_id()): ?>
                                        <form method="post" data-confirm="Hapus karyawan &quot;<?= e($u['nama_lengkap']) ?>&quot;? Seluruh riwayat absensi dan pengajuan izinnya juga akan terhapus permanen.">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="aksi" value="hapus">
                                            <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                            <button type="submit" title="Hapus data"
                                                    class="inline-flex h-9 w-9 items-center justify-center rounded-full text-neutral-500 transition hover:bg-red-50 hover:text-red-600">
                                                <svg class="h-[17px] w-[17px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 7h14M10 11v6m4-6v6M6 7l1 12a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-12M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
                                                </svg>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-full text-neutral-200" title="Akun sendiri tidak dapat dihapus">
                                            <svg class="h-[17px] w-[17px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 7h14M10 11v6m4-6v6M6 7l1 12a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-12"/>
                                            </svg>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>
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
                dari <span class="font-medium text-ink"><?= $total_data ?></span> karyawan
            </p>
            <?= pagination($page, $total_pages) ?>
        </div>
    <?php endif; ?>
</section>

<!-- ===================== MODAL TAMBAH / UBAH ===================== -->
<div id="modalKaryawan" class="fixed inset-0 z-[70] hidden">
    <div class="absolute inset-0 bg-black/25 backdrop-blur-sm" onclick="tutupModal()"></div>

    <div class="absolute inset-0 flex items-center justify-center overflow-y-auto p-4">
        <div id="modalPanel"
             class="w-full max-w-lg scale-95 opacity-0 rounded-[26px] border border-black/5 bg-white/95 p-7 shadow-lift backdrop-blur-2xl transition-all duration-300">

            <div class="flex items-start justify-between">
                <div>
                    <h3 id="modalTitle" class="text-[19px] font-semibold tracking-tight">Tambah Karyawan</h3>
                    <p id="modalSubtitle" class="mt-0.5 text-[12.5px] text-neutral-500">Lengkapi data akun karyawan baru</p>
                </div>
                <button type="button" onclick="tutupModal()" class="-mr-2 -mt-2 rounded-full p-2 text-neutral-400 transition hover:bg-black/5 hover:text-neutral-700">
                    <svg class="h-[18px] w-[18px]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg>
                </button>
            </div>

            <form method="post" class="mt-6 space-y-4">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" id="fAksi" value="tambah">
                <input type="hidden" name="id" id="fId" value="0">

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="fNik" class="mb-1.5 block text-[12.5px] font-medium text-neutral-600">NIK</label>
                        <input id="fNik" name="nik" type="text" required maxlength="20" placeholder="cth. 2006"
                               class="w-full rounded-2xl border border-black/[0.08] bg-white px-3.5 py-2.5 text-[13.5px] transition focus:border-[#B0242E] focus:ring-4 focus:ring-[#B0242E]/15">
                    </div>
                    <div>
                        <label for="fUsername" class="mb-1.5 block text-[12.5px] font-medium text-neutral-600">Username</label>
                        <input id="fUsername" name="username" type="text" required maxlength="50" placeholder="cth. andi"
                               class="w-full rounded-2xl border border-black/[0.08] bg-white px-3.5 py-2.5 text-[13.5px] transition focus:border-[#B0242E] focus:ring-4 focus:ring-[#B0242E]/15">
                    </div>
                </div>

                <div>
                    <label for="fNama" class="mb-1.5 block text-[12.5px] font-medium text-neutral-600">Nama Lengkap</label>
                    <input id="fNama" name="nama_lengkap" type="text" required maxlength="100" placeholder="cth. Andi Wijaya"
                           class="w-full rounded-2xl border border-black/[0.08] bg-white px-3.5 py-2.5 text-[13.5px] transition focus:border-[#B0242E] focus:ring-4 focus:ring-[#B0242E]/15">
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="fStatus" class="mb-1.5 block text-[12.5px] font-medium text-neutral-600">Status Karyawan</label>
                        <select id="fStatus" name="status_karyawan" required
                                class="w-full appearance-none rounded-2xl border border-black/[0.08] bg-white px-3.5 py-2.5 text-[13.5px] transition focus:border-[#B0242E] focus:ring-4 focus:ring-[#B0242E]/15">
                            <?php foreach ($status_opsi as $s): ?>
                                <option value="<?= e($s) ?>"><?= e($s) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="fRole" class="mb-1.5 block text-[12.5px] font-medium text-neutral-600">Role Akses</label>
                        <select id="fRole" name="role" required
                                class="w-full appearance-none rounded-2xl border border-black/[0.08] bg-white px-3.5 py-2.5 text-[13.5px] transition focus:border-[#B0242E] focus:ring-4 focus:ring-[#B0242E]/15">
                            <?php foreach ($role_opsi as $val => $label): ?>
                                <option value="<?= e($val) ?>"><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div>
                    <label for="fPassword" class="mb-1.5 block text-[12.5px] font-medium text-neutral-600">Password</label>
                    <input id="fPassword" name="password" type="password" minlength="6" placeholder="Minimal 6 karakter"
                           class="w-full rounded-2xl border border-black/[0.08] bg-white px-3.5 py-2.5 text-[13.5px] transition focus:border-[#B0242E] focus:ring-4 focus:ring-[#B0242E]/15">
                    <p id="hintPassword" class="mt-1.5 text-[11.5px] text-neutral-400">Password disimpan terenkripsi (bcrypt).</p>
                </div>

                <div class="flex gap-3 pt-2">
                    <button type="button" onclick="tutupModal()"
                            class="flex-1 rounded-full bg-neutral-100 py-3 text-[14px] font-medium text-neutral-700 transition hover:bg-neutral-200 active:scale-[.985]">
                        Batal
                    </button>
                    <button type="submit"
                            class="flex-1 rounded-full bg-[#B0242E] py-3 text-[14px] font-semibold text-white shadow-[0_8px_22px_-10px_rgba(176,36,46,.9)] transition hover:bg-[#8C1C25] active:scale-[.985]">
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$extra_script = <<<'HTML'
<script>
/* ---------------- Modal tambah / ubah ---------------- */
const modal = document.getElementById('modalKaryawan');
const panel = document.getElementById('modalPanel');

function bukaModal(data) {
  const isEdit = !!data;
  document.getElementById('modalTitle').textContent    = isEdit ? 'Ubah Data Karyawan' : 'Tambah Karyawan';
  document.getElementById('modalSubtitle').textContent = isEdit ? 'Perbarui informasi akun karyawan' : 'Lengkapi data akun karyawan baru';
  document.getElementById('fAksi').value     = isEdit ? 'ubah' : 'tambah';
  document.getElementById('fId').value       = isEdit ? data.id : 0;
  document.getElementById('fNik').value      = isEdit ? data.nik : '';
  document.getElementById('fUsername').value = isEdit ? data.username : '';
  document.getElementById('fNama').value     = isEdit ? data.nama : '';
  document.getElementById('fStatus').value   = isEdit ? data.status : 'Karyawan Kontrak';
  document.getElementById('fRole').value     = isEdit ? data.role : 'staff';

  const pass = document.getElementById('fPassword');
  pass.value = '';
  pass.required = !isEdit;
  pass.placeholder = isEdit ? 'Kosongkan bila tidak diubah' : 'Minimal 6 karakter';
  document.getElementById('hintPassword').textContent = isEdit
    ? 'Biarkan kosong agar password lama tetap dipakai.'
    : 'Password disimpan terenkripsi (bcrypt).';

  modal.classList.remove('hidden');
  requestAnimationFrame(() => panel.classList.remove('scale-95', 'opacity-0'));
  setTimeout(() => document.getElementById('fNik').focus(), 120);
}

function tutupModal() {
  panel.classList.add('scale-95', 'opacity-0');
  setTimeout(() => modal.classList.add('hidden'), 220);
}

document.querySelectorAll('.btn-edit').forEach((btn) => {
  btn.addEventListener('click', () => bukaModal({
    id: btn.dataset.id,
    nik: btn.dataset.nik,
    username: btn.dataset.username,
    nama: btn.dataset.nama,
    status: btn.dataset.status,
    role: btn.dataset.role,
  }));
});

document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape' && !modal.classList.contains('hidden')) tutupModal();
});

/* ---------------- Pencarian dinamis (debounce) ---------------- */
(function () {
  const form  = document.getElementById('formCari');
  const input = document.getElementById('inputCari');
  const load  = document.getElementById('loaderCari');
  if (!form || !input) return;

  let timer = null;
  input.addEventListener('input', () => {
    clearTimeout(timer);
    load.classList.remove('hidden');
    timer = setTimeout(() => form.submit(), 450);
  });
  input.addEventListener('search', () => form.submit()); // tombol clear (x)
})();
</script>
HTML;

include __DIR__ . '/footer.php';
