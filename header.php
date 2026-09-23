<?php
/**
 * header.php — Kerangka atas halaman (head, sidebar, topbar, toast).
 * Variabel opsional sebelum include:
 *   $page_title, $page_subtitle, $active, $extra_head
 */
require_login();

$page_title    = $page_title    ?? 'Absensi VIVA';
$page_subtitle = $page_subtitle ?? '';
$extra_head    = $extra_head    ?? '';
$active        = $active        ?? basename($_SERVER['PHP_SELF']);
$flash         = get_flash();
$me            = current_user();
?>
<!DOCTYPE html>
<html lang="id" class="antialiased">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#ffffff">
<title><?= e($page_title) ?> — Absensi VIVA</title>
<script src="https://cdn.tailwindcss.com"></script>
<script>
tailwind.config = {
  theme: {
    extend: {
      fontFamily: {
        sans: ['-apple-system','BlinkMacSystemFont','"SF Pro Display"','"Segoe UI"','Roboto','Helvetica','Arial','sans-serif'],
      },
      colors: {
        ink:  '#1d1d1f',
        mist: '#f7f5f5',
        viva: { DEFAULT: '#B0242E', light: '#C8434D', dark: '#8C1C25' },
      },
      boxShadow: {
        card: '0 1px 2px rgba(0,0,0,.04), 0 10px 30px -18px rgba(0,0,0,.25)',
        lift: '0 2px 6px rgba(0,0,0,.05), 0 18px 40px -22px rgba(0,0,0,.35)',
      },
      keyframes: {
        'fade-up':  { '0%': { opacity: 0, transform: 'translateY(8px)' },  '100%': { opacity: 1, transform: 'translateY(0)' } },
        'toast-in': { '0%': { opacity: 0, transform: 'translateY(-14px) scale(.97)' }, '100%': { opacity: 1, transform: 'translateY(0) scale(1)' } },
      },
      animation: {
        'fade-up':  'fade-up .5s cubic-bezier(.22,1,.36,1) both',
        'toast-in': 'toast-in .35s cubic-bezier(.22,1,.36,1) both',
      },
    },
  },
};
</script>
<style>
  html { -webkit-font-smoothing: antialiased; }
  body { letter-spacing: -0.01em; }
  ::-webkit-scrollbar { width: 9px; height: 9px; }
  ::-webkit-scrollbar-track { background: transparent; }
  ::-webkit-scrollbar-thumb { background: rgba(0,0,0,.16); border-radius: 9999px; border: 2px solid transparent; background-clip: content-box; }
  ::-webkit-scrollbar-thumb:hover { background: rgba(0,0,0,.3); background-clip: content-box; }
  input, select, textarea, button { font-family: inherit; }
  input:focus, select:focus, textarea:focus { outline: none; }
</style>
<?= $extra_head ?>
</head>
<body class="min-h-screen bg-mist font-sans text-ink">

<?php include __DIR__ . '/sidebar.php'; ?>

<div class="lg:pl-[264px]">
    <!-- Topbar: glass, sticky ala Apple -->
    <header class="sticky top-0 z-30 border-b border-black/[0.06] bg-mist/75 backdrop-blur-xl backdrop-saturate-150">
        <div class="mx-auto flex h-[68px] max-w-[1180px] items-center gap-4 px-5 sm:px-8">
            <button type="button" id="sidebarToggle"
                    class="-ml-1 inline-flex h-9 w-9 items-center justify-center rounded-full text-neutral-600 transition hover:bg-black/[0.05] lg:hidden"
                    aria-label="Buka menu">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16"/>
                </svg>
            </button>

            <div class="min-w-0 flex-1">
                <h1 class="truncate text-[19px] font-semibold tracking-tight"><?= e($page_title) ?></h1>
                <?php if ($page_subtitle !== ''): ?>
                    <p class="truncate text-[12.5px] text-neutral-500"><?= e($page_subtitle) ?></p>
                <?php endif; ?>
            </div>

            <div class="hidden items-center gap-2 rounded-full bg-white/70 px-3.5 py-2 ring-1 ring-black/5 sm:flex">
                <svg class="h-4 w-4 text-neutral-400" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1Z"/>
                </svg>
                <span class="text-[12.5px] font-medium text-neutral-600"><?= e(tanggal_id(date('Y-m-d'), true)) ?></span>
            </div>

            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-b from-viva-light to-viva-dark text-[12px] font-semibold text-white ring-1 ring-black/10">
                <?= e(inisial($me['nama_lengkap'] ?? 'User')) ?>
            </div>
        </div>
    </header>

    <?php if ($flash): ?>
        <?php
        $toast = [
            'success' => ['ring-emerald-600/15', 'bg-emerald-500', 'm9 12.5 2 2 4.5-5'],
            'error'   => ['ring-red-600/15', 'bg-red-500', 'M12 8v5m0 3h.01'],
            'info'    => ['ring-sky-600/15', 'bg-sky-500', 'M12 8h.01M11 12h1v4h1'],
        ][$flash['type']] ?? ['ring-neutral-600/15', 'bg-neutral-700', 'M12 8v5m0 3h.01'];
        ?>
        <div id="toast"
             class="fixed left-1/2 top-5 z-[60] w-[calc(100%-2.5rem)] max-w-md -translate-x-1/2 animate-toast-in lg:left-auto lg:right-8 lg:translate-x-0">
            <div class="flex items-start gap-3 rounded-2xl bg-white/90 p-4 shadow-lift ring-1 <?= $toast[0] ?> backdrop-blur-xl">
                <div class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full <?= $toast[1] ?>">
                    <svg class="h-4 w-4 text-white" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="<?= $toast[2] ?>"/>
                    </svg>
                </div>
                <p class="flex-1 text-[13.5px] leading-relaxed text-neutral-700"><?= e($flash['message']) ?></p>
                <button type="button" onclick="document.getElementById('toast').remove()"
                        class="-mr-1 -mt-1 rounded-full p-1 text-neutral-400 transition hover:bg-black/5 hover:text-neutral-700" aria-label="Tutup">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/>
                    </svg>
                </button>
            </div>
        </div>
    <?php endif; ?>

    <main class="mx-auto max-w-[1180px] animate-fade-up px-5 pb-16 pt-7 sm:px-8">
