<?php
/**
 * sidebar.php — Navigasi utama (role based).
 * Butuh variabel $active (nama file halaman aktif) dan koneksi $conn.
 */

$active = $active ?? basename($_SERVER['PHP_SELF']);
$me     = current_user();
$role   = user_role();

/* --- Ikon (inline SVG, stroke ramping ala Apple) --------------------- */
$icons = [
    'clock'  => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l3.5 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>',
    'list'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M8 6h13M8 12h13M8 18h13M3.5 6h.01M3.5 12h.01M3.5 18h.01"/>',
    'note'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h3m3-11H8a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-1m-4 0V4h4v1m-4 0h4"/>',
    'chart'  => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 19V5m0 14h16M8 16V10m4 6V7m4 9v-4"/>',
    'check'  => '<path stroke-linecap="round" stroke-linejoin="round" d="m9 12.5 2 2 4.5-5M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Z"/>',
    'users'  => '<path stroke-linecap="round" stroke-linejoin="round" d="M16 19v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 17.5V19m13.5-10a3 3 0 1 1 2.5 4.8M20 19v-1.4c0-1-.5-2-1.4-2.5M10 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/>',
    'logout' => '<path stroke-linecap="round" stroke-linejoin="round" d="M15 16l4-4-4-4m4 4H9m1 8H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h4"/>',
];

/* --- Menu per role --------------------------------------------------- */
$menu_utama = [];
if ($role === 'management') {
    $menu_utama[] = ['dashboard.php', 'Dashboard', 'chart'];
}
$menu_utama[] = ['absensi.php', 'Catat Absensi', 'clock'];
$menu_utama[] = ['riwayat.php', 'Riwayat Absensi', 'list'];
$menu_utama[] = ['izin.php', 'Pengajuan Izin', 'note'];

$menu_kelola = [];
if ($role === 'management') {
    $menu_kelola[] = ['persetujuan.php', 'Persetujuan Izin', 'check'];
}
if ($role === 'admin') {
    $menu_kelola[] = ['karyawan.php', 'Kelola Karyawan', 'users'];
}

/* --- Badge jumlah izin pending (khusus management) ------------------- */
$pending_badge = 0;
if ($role === 'management') {
    $res = $conn->query("SELECT COUNT(*) AS t FROM pengajuan_izin WHERE status = 'Pending'");
    $pending_badge = (int) ($res->fetch_assoc()['t'] ?? 0);
}

$role_label = ['admin' => 'Administrator', 'management' => 'Management', 'staff' => 'Karyawan'][$role] ?? $role;

/** Render satu item menu. */
$render_item = function (array $item) use ($active, $icons, $pending_badge) {
    [$url, $label, $icon] = $item;
    $is_active = ($active === $url);
    $cls = $is_active
        ? 'bg-white text-[#1d1d1f] shadow-[0_1px_2px_rgba(0,0,0,.05),0_6px_16px_-10px_rgba(0,0,0,.25)] ring-1 ring-black/5'
        : 'text-neutral-500 hover:text-[#1d1d1f] hover:bg-black/[0.04]';
    $icon_cls = $is_active ? 'text-[#0071e3]' : 'text-neutral-400 group-hover:text-neutral-600';

    $html = '<a href="' . e($url) . '" class="group flex items-center gap-3 rounded-2xl px-3.5 py-2.5 text-[13.5px] font-medium transition-all duration-200 ' . $cls . '">'
          . '<svg class="h-[18px] w-[18px] shrink-0 transition-colors ' . $icon_cls . '" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24">' . $icons[$icon] . '</svg>'
          . '<span class="truncate">' . e($label) . '</span>';

    if ($url === 'persetujuan.php' && $pending_badge > 0) {
        $html .= '<span class="ml-auto inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-[#0071e3] px-1.5 text-[11px] font-semibold text-white">' . $pending_badge . '</span>';
    }

    return $html . '</a>';
};
?>
<!-- Overlay untuk mobile -->
<div id="sidebarOverlay" class="fixed inset-0 z-40 hidden bg-black/20 backdrop-blur-sm lg:hidden"></div>

<aside id="sidebar"
       class="fixed inset-y-0 left-0 z-50 flex w-[264px] -translate-x-full flex-col border-r border-black/[0.06]
              bg-[#fbfbfd]/85 backdrop-blur-2xl transition-transform duration-300 ease-out lg:translate-x-0">

    <!-- Brand -->
    <div class="flex h-[68px] shrink-0 items-center gap-3 px-6">
        <div class="flex h-9 w-9 items-center justify-center rounded-[11px] bg-gradient-to-b from-[#3d8bfd] to-[#0071e3] shadow-[0_4px_12px_-4px_rgba(0,113,227,.7)]">
            <svg class="h-5 w-5 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="m8 12.5 2.5 2.5L16 9.5"/>
            </svg>
        </div>
        <div class="leading-tight">
            <p class="text-[15px] font-semibold tracking-tight text-[#1d1d1f]">Presensia</p>
            <p class="text-[11px] text-neutral-400">Employee Attendance</p>
        </div>
    </div>

    <!-- Navigasi -->
    <nav class="flex-1 space-y-1 overflow-y-auto px-4 pb-4">
        <p class="px-3.5 pb-1.5 pt-3 text-[10.5px] font-semibold uppercase tracking-[0.08em] text-neutral-400">Menu Utama</p>
        <?php foreach ($menu_utama as $item) {
            echo $render_item($item);
        } ?>

        <?php if (!empty($menu_kelola)): ?>
            <p class="px-3.5 pb-1.5 pt-5 text-[10.5px] font-semibold uppercase tracking-[0.08em] text-neutral-400">Manajemen</p>
            <?php foreach ($menu_kelola as $item) {
                echo $render_item($item);
            } ?>
        <?php endif; ?>
    </nav>

    <!-- Kartu profil + logout -->
    <div class="shrink-0 border-t border-black/[0.06] p-4">
        <div class="flex items-center gap-3 rounded-2xl bg-white/70 p-3 ring-1 ring-black/5">
            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-b from-neutral-700 to-neutral-900 text-[12px] font-semibold text-white">
                <?= e(inisial($me['nama_lengkap'] ?? 'User')) ?>
            </div>
            <div class="min-w-0 flex-1 leading-tight">
                <p class="truncate text-[13px] font-medium text-[#1d1d1f]"><?= e($me['nama_lengkap'] ?? '-') ?></p>
                <p class="truncate text-[11px] text-neutral-400"><?= e($role_label) ?> · <?= e($me['nik'] ?? '-') ?></p>
            </div>
        </div>
        <a href="logout.php"
           class="mt-2 flex items-center justify-center gap-2 rounded-2xl px-3 py-2.5 text-[13px] font-medium text-red-600 transition hover:bg-red-50">
            <svg class="h-[17px] w-[17px]" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><?= $icons['logout'] ?></svg>
            Keluar
        </a>
    </div>
</aside>
