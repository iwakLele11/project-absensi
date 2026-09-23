<?php
/**
 * login.php — Halaman masuk (password_verify terhadap hash bcrypt).
 */
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/functions.php';

// Sudah login? langsung ke halaman utama sesuai role.
if (is_login()) {
    redirect(home_url());
}

$error    = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_token'] ?? '';
    $username = input('username', '', $_POST);
    $password = (string) ($_POST['password'] ?? '');

    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        $error = 'Sesi form sudah kedaluwarsa. Silakan coba lagi.';
    } elseif ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        $stmt = $conn->prepare(
            'SELECT id, nik, username, password, nama_lengkap, status_karyawan, role
               FROM users WHERE username = ? LIMIT 1'
        );
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($user && password_verify($password, $user['password'])) {
            // Regenerate session id (mencegah session fixation)
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id'              => (int) $user['id'],
                'nik'             => $user['nik'],
                'username'        => $user['username'],
                'nama_lengkap'    => $user['nama_lengkap'],
                'status_karyawan' => $user['status_karyawan'],
                'role'            => $user['role'],
            ];
            set_flash('success', 'Selamat datang kembali, ' . $user['nama_lengkap'] . '!');
            redirect(home_url());
        }

        $error = 'Username atau password yang Anda masukkan salah.';
    }
}

$flash = get_flash();
if ($error === '' && $flash && $flash['type'] === 'error') {
    $error = $flash['message'];
}
?>
<!DOCTYPE html>
<html lang="id" class="antialiased">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Masuk — Presensia</title>
<script src="https://cdn.tailwindcss.com"></script>
<script>
tailwind.config = {
  theme: { extend: {
    fontFamily: { sans: ['-apple-system','BlinkMacSystemFont','"SF Pro Display"','"Segoe UI"','Roboto','Helvetica','Arial','sans-serif'] },
    colors: { ink: '#1d1d1f', apple: { blue: '#0071e3' } },
    keyframes: { 'rise': { '0%': { opacity: 0, transform: 'translateY(16px) scale(.985)' }, '100%': { opacity: 1, transform: 'translateY(0) scale(1)' } } },
    animation: { rise: 'rise .7s cubic-bezier(.22,1,.36,1) both' },
  } },
};
</script>
<style>
  body { letter-spacing: -0.01em; }
  input:focus { outline: none; }
</style>
</head>
<body class="relative min-h-screen overflow-hidden bg-[#f5f5f7] font-sans text-ink">

<!-- Latar gradien lembut ala halaman produk Apple -->
<div class="pointer-events-none absolute inset-0">
    <div class="absolute -left-40 -top-40 h-[520px] w-[520px] rounded-full bg-[#0071e3]/10 blur-3xl"></div>
    <div class="absolute -bottom-52 -right-32 h-[560px] w-[560px] rounded-full bg-emerald-400/10 blur-3xl"></div>
    <div class="absolute left-1/2 top-1/3 h-[420px] w-[420px] -translate-x-1/2 rounded-full bg-violet-400/[0.07] blur-3xl"></div>
</div>

<main class="relative flex min-h-screen items-center justify-center px-5 py-12">
    <div class="w-full max-w-[420px] animate-rise">

        <!-- Brand -->
        <div class="mb-8 text-center">
            <div class="mx-auto mb-5 flex h-14 w-14 items-center justify-center rounded-[18px] bg-gradient-to-b from-[#3d8bfd] to-[#0071e3] shadow-[0_10px_30px_-10px_rgba(0,113,227,.75)]">
                <svg class="h-7 w-7 text-white" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m8 12.5 2.5 2.5L16 9.5"/>
                </svg>
            </div>
            <h1 class="text-[28px] font-semibold tracking-tight">Masuk ke Presensia</h1>
            <p class="mt-1.5 text-[14px] text-neutral-500">Sistem Informasi Absensi Karyawan</p>
        </div>

        <!-- Card -->
        <div class="rounded-[26px] border border-black/5 bg-white/80 p-7 shadow-[0_2px_8px_rgba(0,0,0,.04),0_24px_60px_-28px_rgba(0,0,0,.35)] backdrop-blur-2xl sm:p-8">

            <?php if ($error !== ''): ?>
                <div class="mb-5 flex items-start gap-3 rounded-2xl bg-red-50/90 p-3.5 ring-1 ring-inset ring-red-600/15">
                    <svg class="mt-0.5 h-[18px] w-[18px] shrink-0 text-red-500" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v5m0 3h.01M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                    </svg>
                    <p class="text-[13px] leading-relaxed text-red-700"><?= e($error) ?></p>
                </div>
            <?php elseif ($flash && $flash['type'] === 'success'): ?>
                <div class="mb-5 flex items-start gap-3 rounded-2xl bg-emerald-50/90 p-3.5 ring-1 ring-inset ring-emerald-600/15">
                    <svg class="mt-0.5 h-[18px] w-[18px] shrink-0 text-emerald-600" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m9 12.5 2 2 4.5-5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                    </svg>
                    <p class="text-[13px] leading-relaxed text-emerald-700"><?= e($flash['message']) ?></p>
                </div>
            <?php endif; ?>

            <form method="post" class="space-y-4" autocomplete="off">
                <?= csrf_field() ?>

                <div>
                    <label for="username" class="mb-1.5 block text-[12.5px] font-medium text-neutral-600">Username</label>
                    <div class="relative">
                        <svg class="pointer-events-none absolute left-3.5 top-1/2 h-[18px] w-[18px] -translate-y-1/2 text-neutral-400" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.5 8.5a3.5 3.5 0 1 1-7 0 3.5 3.5 0 0 1 7 0ZM5 19.5a7 7 0 0 1 14 0"/>
                        </svg>
                        <input id="username" name="username" type="text" value="<?= e($username) ?>" required autofocus
                               placeholder="Masukkan username"
                               class="w-full rounded-2xl border border-black/[0.08] bg-white/90 py-3 pl-11 pr-4 text-[14.5px] text-ink placeholder:text-neutral-400 transition focus:border-[#0071e3] focus:ring-4 focus:ring-[#0071e3]/15">
                    </div>
                </div>

                <div>
                    <label for="password" class="mb-1.5 block text-[12.5px] font-medium text-neutral-600">Password</label>
                    <div class="relative">
                        <svg class="pointer-events-none absolute left-3.5 top-1/2 h-[18px] w-[18px] -translate-y-1/2 text-neutral-400" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 11V8a4 4 0 0 1 8 0v3m-9 0h10a1 1 0 0 1 1 1v7a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1v-7a1 1 0 0 1 1-1Z"/>
                        </svg>
                        <input id="password" name="password" type="password" required
                               placeholder="••••••••"
                               class="w-full rounded-2xl border border-black/[0.08] bg-white/90 py-3 pl-11 pr-12 text-[14.5px] text-ink placeholder:text-neutral-400 transition focus:border-[#0071e3] focus:ring-4 focus:ring-[#0071e3]/15">
                        <button type="button" id="togglePassword"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 rounded-full p-2 text-neutral-400 transition hover:bg-black/5 hover:text-neutral-600"
                                aria-label="Tampilkan password">
                            <svg id="eyeIcon" class="h-[18px] w-[18px]" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12S18 18.5 12 18.5 2.5 12 2.5 12Z"/>
                                <circle cx="12" cy="12" r="2.8"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <button type="submit"
                        class="mt-2 w-full rounded-full bg-[#0071e3] py-3.5 text-[15px] font-semibold text-white shadow-[0_8px_24px_-10px_rgba(0,113,227,.9)] transition-all duration-200 hover:bg-[#0062c4] active:scale-[.985]">
                    Masuk
                </button>
            </form>

            <!-- Akun demo -->
            <div class="mt-7 border-t border-black/[0.06] pt-5">
                <p class="mb-3 text-center text-[11px] font-semibold uppercase tracking-[0.08em] text-neutral-400">Akun Demo</p>
                <div class="grid grid-cols-3 gap-2">
                    <?php
                    $demo = [
                        ['admin', 'admin123', 'Admin'],
                        ['manager', 'manage123', 'Management'],
                        ['budi', 'staff123', 'Staff'],
                    ];
                    foreach ($demo as [$u, $p, $label]):
                        ?>
                        <button type="button" class="demo-fill rounded-2xl bg-neutral-100/80 px-2 py-2.5 text-center transition hover:bg-neutral-200/70"
                                data-user="<?= e($u) ?>" data-pass="<?= e($p) ?>">
                            <span class="block text-[12px] font-semibold text-ink"><?= e($label) ?></span>
                            <span class="block text-[10.5px] text-neutral-400"><?= e($u) ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <p class="mt-7 text-center text-[11.5px] text-neutral-400">
            Presensia &copy; <?= date('Y') ?> · PHP Native · MySQL · Tailwind CSS
        </p>
    </div>
</main>

<script>
/* Toggle visibilitas password */
document.getElementById('togglePassword').addEventListener('click', function () {
  const input = document.getElementById('password');
  const shown = input.type === 'text';
  input.type = shown ? 'password' : 'text';
  document.getElementById('eyeIcon').innerHTML = shown
    ? '<path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12S18 18.5 12 18.5 2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="2.8"/>'
    : '<path stroke-linecap="round" stroke-linejoin="round" d="M3 3l18 18M10.6 10.7a2 2 0 0 0 2.8 2.8M9.4 5.9A9.6 9.6 0 0 1 12 5.5c6 0 9.5 6.5 9.5 6.5a17 17 0 0 1-2.4 3.3M6.2 7.4A17 17 0 0 0 2.5 12S6 18.5 12 18.5c1 0 1.9-.2 2.7-.5"/>';
});

/* Isi cepat akun demo */
document.querySelectorAll('.demo-fill').forEach((btn) => {
  btn.addEventListener('click', () => {
    document.getElementById('username').value = btn.dataset.user;
    document.getElementById('password').value = btn.dataset.pass;
  });
});
</script>
</body>
</html>
