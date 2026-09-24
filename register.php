<?php
/**
 * register.php — Registrasi akun karyawan baru (self-service).
 * Role otomatis 'staff' (hardcode pada kueri INSERT).
 */
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/functions.php';

// Sudah login? tidak perlu registrasi lagi.
if (is_login()) {
    redirect(home_url());
}

$status_opsi = ['Magang', 'Karyawan Kontrak', 'Satpam'];

$errors  = [];
$sukses  = false;
$old     = ['nik' => '', 'nama_lengkap' => '', 'username' => '', 'status_karyawan' => 'Karyawan Kontrak'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_token'] ?? '';

    $nik      = input('nik', '', $_POST);
    $nama     = input('nama_lengkap', '', $_POST);
    $username = strtolower(input('username', '', $_POST)); // disarankan huruf kecil
    $password = (string) ($_POST['password'] ?? '');
    $konfirm  = (string) ($_POST['konfirmasi_password'] ?? '');
    $status   = input('status_karyawan', '', $_POST);

    // Simpan input agar tidak hilang bila validasi gagal (password tidak disimpan)
    $old = [
        'nik'             => $nik,
        'nama_lengkap'    => $nama,
        'username'        => $username,
        'status_karyawan' => $status,
    ];

    /* ---------------------- VALIDASI ---------------------- */
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        $errors[] = 'Sesi form sudah kedaluwarsa. Silakan kirim ulang formulir.';
    }
    if (!preg_match('/^[0-9A-Za-z.\-]{3,20}$/', $nik)) {
        $errors[] = 'NIK wajib diisi 3–20 karakter (angka/huruf, tanpa spasi).';
    }
    if (mb_strlen($nama) < 3) {
        $errors[] = 'Nama lengkap wajib diisi minimal 3 karakter.';
    }
    if (!preg_match('/^[a-z0-9_.]{3,50}$/', $username)) {
        $errors[] = 'Username 3–50 karakter, hanya huruf kecil, angka, titik, atau underscore (tanpa spasi).';
    }
    if (mb_strlen($password) < 6) {
        $errors[] = 'Password wajib diisi minimal 6 karakter.';
    }
    // Cek kecocokan password & konfirmasi
    if ($password !== $konfirm) {
        $errors[] = 'Konfirmasi password tidak sesuai!';
    }
    if (!in_array($status, $status_opsi, true)) {
        $errors[] = 'Status karyawan wajib dipilih.';
    }

    // Cek duplikasi NIK / username di database
    if (empty($errors)) {
        $stmt = $conn->prepare('SELECT id FROM users WHERE nik = ? OR username = ? LIMIT 1');
        $stmt->bind_param('ss', $nik, $username);
        $stmt->execute();
        $sudah_ada = (bool) $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($sudah_ada) {
            $errors[] = 'NIK atau Username sudah digunakan!';
        }
    }

    /* ---------------------- SIMPAN ---------------------- */
    if (empty($errors)) {
        try {
            // Password dienkripsi dengan password_hash() (bcrypt)
            $hash = password_hash($password, PASSWORD_BCRYPT);

            // Role di-hardcode 'staff' untuk semua pendaftaran lewat halaman ini
            $stmt = $conn->prepare(
                "INSERT INTO users (nik, username, password, nama_lengkap, status_karyawan, role)
                 VALUES (?, ?, ?, ?, ?, 'staff')"
            );
            $stmt->bind_param('sssss', $nik, $username, $hash, $nama, $status);
            $stmt->execute();
            $stmt->close();

            $sukses = true;
        } catch (mysqli_sql_exception $ex) {
            // 1062 = duplicate entry (jaga-jaga bila ada race condition)
            $errors[] = (int) $ex->getCode() === 1062
                ? 'NIK atau Username sudah digunakan!'
                : 'Terjadi kesalahan saat menyimpan data. Silakan coba lagi.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id" class="antialiased">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Daftar Akun — Absensi VIVA</title>
<?php if ($sukses): ?>
    <!-- Fallback redirect bila JavaScript dimatikan -->
    <meta http-equiv="refresh" content="3;url=login.php">
<?php endif; ?>
<script src="https://cdn.tailwindcss.com"></script>
<script>
tailwind.config = {
  theme: { extend: {
    fontFamily: { sans: ['-apple-system','BlinkMacSystemFont','"SF Pro Display"','"Segoe UI"','Roboto','Helvetica','Arial','sans-serif'] },
    colors: { ink: '#1d1d1f', viva: { DEFAULT: '#B0242E', light: '#C8434D', dark: '#8C1C25' } },
    keyframes: { 'rise': { '0%': { opacity: 0, transform: 'translateY(16px) scale(.985)' }, '100%': { opacity: 1, transform: 'translateY(0) scale(1)' } } },
    animation: { rise: 'rise .7s cubic-bezier(.22,1,.36,1) both' },
  } },
};
</script>
<style>
  body { letter-spacing: -0.01em; }
  input:focus, select:focus { outline: none; }
</style>
</head>
<body class="relative min-h-screen bg-white font-sans text-ink">

<!-- Latar gradien lembut nuansa merah VIVA (fixed + overflow-hidden agar halaman tetap bisa di-scroll) -->
<div class="pointer-events-none fixed inset-0 overflow-hidden">
    <div class="absolute -left-40 -top-40 h-[540px] w-[540px] rounded-full bg-[#B0242E]/[0.10] blur-3xl"></div>
    <div class="absolute -bottom-52 -right-32 h-[560px] w-[560px] rounded-full bg-[#B0242E]/[0.07] blur-3xl"></div>
    <div class="absolute left-1/2 top-1/3 h-[420px] w-[420px] -translate-x-1/2 rounded-full bg-[#C8434D]/[0.05] blur-3xl"></div>
</div>

<main class="relative flex min-h-screen items-center justify-center px-5 py-12">
    <div class="w-full max-w-[480px] animate-rise">

        <!-- Brand -->
        <div class="mb-8 text-center">
            <div class="mx-auto mb-5 flex h-20 w-20 items-center justify-center rounded-[22px] bg-white ring-1 ring-black/5 shadow-[0_12px_36px_-12px_rgba(176,36,46,.45)]">
                <img src="assets/logo-viva.png" alt="VIVA"
                     class="h-14 w-14 object-contain"
                     onerror="this.style.display='none'; this.nextElementSibling.style.display='block';">
                <svg style="display:none" class="h-12 w-12 text-[#B0242E]" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <path d="M12 2c1.2 0 2.2 1 2.4 2.3 1-.8 2.5-.8 3.4.1.9.9.9 2.4.1 3.4C19.3 8 20.3 9 20.3 10.2c0 1.2-1 2.2-2.3 2.4.8 1 .8 2.5-.1 3.4-.9.9-2.4.9-3.4.1-.2 1.3-1.2 2.3-2.5 2.3s-2.3-1-2.4-2.3c-1 .8-2.5.8-3.4-.1-.9-.9-.9-2.4-.1-3.4-1.3-.2-2.3-1.2-2.3-2.5s1-2.2 2.3-2.4c-.8-1-.8-2.5.1-3.4.9-.9 2.4-.9 3.4-.1C9.8 3 10.8 2 12 2Zm0 6.2a2 2 0 1 0 0 4 2 2 0 0 0 0-4Z"/>
                </svg>
            </div>
            <h1 class="text-[28px] font-semibold tracking-tight">Daftar Akun <span class="text-[#B0242E]">VIVA</span></h1>
            <p class="mt-1.5 text-[14px] text-neutral-500">Buat akun karyawan untuk mulai mencatat absensi</p>
        </div>

        <!-- Card -->
        <div class="rounded-[26px] border border-black/5 bg-white/80 p-7 shadow-[0_2px_8px_rgba(0,0,0,.04),0_24px_60px_-28px_rgba(0,0,0,.35)] backdrop-blur-2xl sm:p-8">

            <?php if ($sukses): ?>
                <!-- ================= STATE SUKSES ================= -->
                <div class="py-6 text-center">
                    <div class="mx-auto mb-5 flex h-16 w-16 items-center justify-center rounded-full bg-emerald-50 ring-1 ring-inset ring-emerald-600/15">
                        <svg class="h-8 w-8 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/>
                        </svg>
                    </div>
                    <h2 class="text-[19px] font-semibold tracking-tight">Registrasi berhasil!</h2>
                    <p class="mx-auto mt-2 max-w-[320px] text-[13.5px] leading-relaxed text-neutral-500">
                        Akun Anda sudah dibuat. Anda akan diarahkan ke halaman login dalam
                        <span id="hitung" class="font-semibold text-ink">3</span> detik…
                    </p>

                    <div class="mx-auto mt-6 h-1 w-48 overflow-hidden rounded-full bg-neutral-100">
                        <div id="bar" class="h-full w-full rounded-full bg-[#B0242E] transition-[width] duration-[3000ms] ease-linear"></div>
                    </div>

                    <a href="login.php"
                       class="mt-7 inline-flex items-center gap-1.5 text-[13px] font-semibold text-[#B0242E] transition hover:opacity-70">
                        Menuju halaman login sekarang
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6"/></svg>
                    </a>
                </div>

            <?php else: ?>
                <!-- ================= STATE FORM ================= -->
                <?php if (!empty($errors)): ?>
                    <div class="mb-5 flex items-start gap-3 rounded-2xl bg-red-50/90 p-3.5 ring-1 ring-inset ring-red-600/15">
                        <svg class="mt-0.5 h-[18px] w-[18px] shrink-0 text-red-500" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v5m0 3h.01M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                        </svg>
                        <div class="flex-1 space-y-1">
                            <?php foreach ($errors as $err): ?>
                                <p class="text-[13px] leading-relaxed text-red-700"><?= e($err) ?></p>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <form method="post" class="space-y-4" autocomplete="off">
                    <?= csrf_field() ?>

                    <!-- NIK -->
                    <div>
                        <label for="nik" class="mb-1.5 block text-[12.5px] font-medium text-neutral-600">NIK <span class="text-neutral-400">(Nomor Induk Karyawan)</span></label>
                        <div class="relative">
                            <svg class="pointer-events-none absolute left-3.5 top-1/2 h-[18px] w-[18px] -translate-y-1/2 text-neutral-400" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M4 12h10M4 17h7"/>
                            </svg>
                            <input id="nik" name="nik" type="text" value="<?= e($old['nik']) ?>" required maxlength="20" autofocus
                                   placeholder="cth. 2006"
                                   class="w-full rounded-2xl border border-black/[0.08] bg-white/90 py-3 pl-11 pr-4 text-[14.5px] text-ink placeholder:text-neutral-400 transition focus:border-[#B0242E] focus:ring-4 focus:ring-[#B0242E]/15">
                        </div>
                    </div>

                    <!-- Nama Lengkap -->
                    <div>
                        <label for="nama_lengkap" class="mb-1.5 block text-[12.5px] font-medium text-neutral-600">Nama Lengkap</label>
                        <div class="relative">
                            <svg class="pointer-events-none absolute left-3.5 top-1/2 h-[18px] w-[18px] -translate-y-1/2 text-neutral-400" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.5 8.5a3.5 3.5 0 1 1-7 0 3.5 3.5 0 0 1 7 0ZM5 19.5a7 7 0 0 1 14 0"/>
                            </svg>
                            <input id="nama_lengkap" name="nama_lengkap" type="text" value="<?= e($old['nama_lengkap']) ?>" required maxlength="100"
                                   placeholder="cth. Andi Wijaya"
                                   class="w-full rounded-2xl border border-black/[0.08] bg-white/90 py-3 pl-11 pr-4 text-[14.5px] text-ink placeholder:text-neutral-400 transition focus:border-[#B0242E] focus:ring-4 focus:ring-[#B0242E]/15">
                        </div>
                    </div>

                    <!-- Username -->
                    <div>
                        <label for="username" class="mb-1.5 block text-[12.5px] font-medium text-neutral-600">Username</label>
                        <div class="relative">
                            <svg class="pointer-events-none absolute left-3.5 top-1/2 h-[18px] w-[18px] -translate-y-1/2 text-neutral-400" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 8h10M7 12h6m-6 8 2.5-3H18a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h1v3Z"/>
                            </svg>
                            <input id="username" name="username" type="text" value="<?= e($old['username']) ?>" required maxlength="50"
                                   placeholder="cth. andiwijaya"
                                   class="w-full rounded-2xl border border-black/[0.08] bg-white/90 py-3 pl-11 pr-4 text-[14.5px] text-ink placeholder:text-neutral-400 transition focus:border-[#B0242E] focus:ring-4 focus:ring-[#B0242E]/15">
                        </div>
                        <p class="mt-1.5 text-[11.5px] text-neutral-400">Gunakan huruf kecil tanpa spasi. Dipakai untuk login.</p>
                    </div>

                    <!-- Status Karyawan -->
                    <div>
                        <label for="status_karyawan" class="mb-1.5 block text-[12.5px] font-medium text-neutral-600">Status Karyawan</label>
                        <div class="relative">
                            <svg class="pointer-events-none absolute left-3.5 top-1/2 h-[18px] w-[18px] -translate-y-1/2 text-neutral-400" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h3M8 4h8a2 2 0 0 1 2 2v13a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z"/>
                            </svg>
                            <select id="status_karyawan" name="status_karyawan" required
                                    class="w-full appearance-none rounded-2xl border border-black/[0.08] bg-white/90 py-3 pl-11 pr-10 text-[14.5px] text-ink transition focus:border-[#B0242E] focus:ring-4 focus:ring-[#B0242E]/15">
                                <?php foreach ($status_opsi as $s): ?>
                                    <option value="<?= e($s) ?>" <?= $old['status_karyawan'] === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <svg class="pointer-events-none absolute right-4 top-1/2 h-4 w-4 -translate-y-1/2 text-neutral-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/>
                            </svg>
                        </div>
                    </div>

                    <!-- Password -->
                    <div>
                        <label for="password" class="mb-1.5 block text-[12.5px] font-medium text-neutral-600">Password</label>
                        <div class="relative">
                            <svg class="pointer-events-none absolute left-3.5 top-1/2 h-[18px] w-[18px] -translate-y-1/2 text-neutral-400" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 11V8a4 4 0 0 1 8 0v3m-9 0h10a1 1 0 0 1 1 1v7a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1v-7a1 1 0 0 1 1-1Z"/>
                            </svg>
                            <input id="password" name="password" type="password" required minlength="6"
                                   placeholder="Minimal 6 karakter"
                                   class="w-full rounded-2xl border border-black/[0.08] bg-white/90 py-3 pl-11 pr-12 text-[14.5px] text-ink placeholder:text-neutral-400 transition focus:border-[#B0242E] focus:ring-4 focus:ring-[#B0242E]/15">
                            <button type="button" class="toggle-pass absolute right-2.5 top-1/2 -translate-y-1/2 rounded-full p-2 text-neutral-400 transition hover:bg-black/5 hover:text-neutral-600"
                                    data-target="password" aria-label="Tampilkan password">
                                <svg class="h-[18px] w-[18px]" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12S18 18.5 12 18.5 2.5 12 2.5 12Z"/>
                                    <circle cx="12" cy="12" r="2.8"/>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <!-- Konfirmasi Password -->
                    <div>
                        <label for="konfirmasi_password" class="mb-1.5 block text-[12.5px] font-medium text-neutral-600">Konfirmasi Password</label>
                        <div class="relative">
                            <svg class="pointer-events-none absolute left-3.5 top-1/2 h-[18px] w-[18px] -translate-y-1/2 text-neutral-400" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.5l2 2 4-4.5M8 11V8a4 4 0 0 1 8 0v3m-9 0h10a1 1 0 0 1 1 1v7a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1v-7a1 1 0 0 1 1-1Z"/>
                            </svg>
                            <input id="konfirmasi_password" name="konfirmasi_password" type="password" required minlength="6"
                                   placeholder="Ulangi password"
                                   class="w-full rounded-2xl border border-black/[0.08] bg-white/90 py-3 pl-11 pr-12 text-[14.5px] text-ink placeholder:text-neutral-400 transition focus:border-[#B0242E] focus:ring-4 focus:ring-[#B0242E]/15">
                            <button type="button" class="toggle-pass absolute right-2.5 top-1/2 -translate-y-1/2 rounded-full p-2 text-neutral-400 transition hover:bg-black/5 hover:text-neutral-600"
                                    data-target="konfirmasi_password" aria-label="Tampilkan password">
                                <svg class="h-[18px] w-[18px]" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12S18 18.5 12 18.5 2.5 12 2.5 12Z"/>
                                    <circle cx="12" cy="12" r="2.8"/>
                                </svg>
                            </button>
                        </div>
                        <p id="matchHint" class="mt-1.5 hidden text-[11.5px] font-medium text-red-600">Konfirmasi password tidak sesuai!</p>
                    </div>

                    <button type="submit"
                            class="mt-2 w-full rounded-full bg-[#B0242E] py-3.5 text-[15px] font-semibold text-white shadow-[0_8px_24px_-10px_rgba(176,36,46,.9)] transition-all duration-200 hover:bg-[#8C1C25] active:scale-[.985]">
                        Register
                    </button>
                </form>

                <p class="mt-5 text-center text-[13px] text-neutral-500">
                    Sudah punya akun?
                    <a href="login.php" class="font-semibold text-[#B0242E] transition hover:opacity-70">Login di sini.</a>
                </p>
            <?php endif; ?>
        </div>

        <p class="mt-7 text-center text-[11.5px] text-neutral-400">
            Absensi VIVA &copy; <?= date('Y') ?> · Sistem Informasi Absensi Karyawan
        </p>
    </div>
</main>

<script>
/* Toggle visibilitas password (kedua field) */
document.querySelectorAll('.toggle-pass').forEach(function (btn) {
  btn.addEventListener('click', function () {
    var input = document.getElementById(btn.dataset.target);
    var shown = input.type === 'text';
    input.type = shown ? 'password' : 'text';
    btn.querySelector('svg').innerHTML = shown
      ? '<path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12S18 18.5 12 18.5 2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="2.8"/>'
      : '<path stroke-linecap="round" stroke-linejoin="round" d="M3 3l18 18M10.6 10.7a2 2 0 0 0 2.8 2.8M9.4 5.9A9.6 9.6 0 0 1 12 5.5c6 0 9.5 6.5 9.5 6.5a17 17 0 0 1-2.4 3.3M6.2 7.4A17 17 0 0 0 2.5 12S6 18.5 12 18.5c1 0 1.9-.2 2.7-.5"/>';
  });
});

/* Username otomatis huruf kecil & tanpa spasi */
(function () {
  var u = document.getElementById('username');
  if (!u) return;
  u.addEventListener('input', function () {
    u.value = u.value.toLowerCase().replace(/[^a-z0-9_.]/g, '');
  });
})();

/* Peringatan langsung bila konfirmasi password berbeda */
(function () {
  var p = document.getElementById('password');
  var k = document.getElementById('konfirmasi_password');
  var hint = document.getElementById('matchHint');
  if (!p || !k || !hint) return;
  function cek() {
    var beda = k.value !== '' && p.value !== k.value;
    hint.classList.toggle('hidden', !beda);
    k.classList.toggle('border-red-400', beda);
  }
  p.addEventListener('input', cek);
  k.addEventListener('input', cek);
})();

/* Hitung mundur + redirect setelah registrasi sukses */
(function () {
  var angka = document.getElementById('hitung');
  var bar = document.getElementById('bar');
  if (!angka) return;
  if (bar) { requestAnimationFrame(function () { bar.style.width = '0%'; }); }
  var sisa = 3;
  var timer = setInterval(function () {
    sisa -= 1;
    angka.textContent = sisa > 0 ? sisa : 0;
    if (sisa <= 0) { clearInterval(timer); window.location.href = 'login.php'; }
  }, 1000);
})();
</script>
</body>
</html>
