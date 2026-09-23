<?php
/**
 * footer.php — Penutup halaman + script global (sidebar mobile, toast, konfirmasi).
 */
$extra_script = $extra_script ?? '';
?>
    </main>

    <footer class="mx-auto max-w-[1180px] px-5 pb-10 sm:px-8">
        <div class="border-t border-black/[0.06] pt-6 text-center text-[12px] text-neutral-400">
            Presensia · Sistem Informasi Absensi Karyawan &copy; <?= date('Y') ?>
        </div>
    </footer>
</div>

<script>
/* --- Sidebar off-canvas (mobile) ---------------------------------- */
(function () {
  const sidebar = document.getElementById('sidebar');
  const overlay = document.getElementById('sidebarOverlay');
  const toggle  = document.getElementById('sidebarToggle');
  if (!sidebar || !overlay || !toggle) return;

  const open  = () => { sidebar.classList.remove('-translate-x-full'); overlay.classList.remove('hidden'); };
  const close = () => { sidebar.classList.add('-translate-x-full');    overlay.classList.add('hidden');    };

  toggle.addEventListener('click', () => sidebar.classList.contains('-translate-x-full') ? open() : close());
  overlay.addEventListener('click', close);
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); });
})();

/* --- Toast auto dismiss ------------------------------------------- */
(function () {
  const toast = document.getElementById('toast');
  if (!toast) return;
  setTimeout(() => {
    toast.style.transition = 'opacity .45s ease, transform .45s ease';
    toast.style.opacity = '0';
    toast.style.transform = toast.style.transform + ' translateY(-12px)';
    setTimeout(() => toast.remove(), 500);
  }, 4200);
})();

/* --- Konfirmasi aksi destruktif: data-confirm="pesan" ------------- */
(function () {
  document.querySelectorAll('[data-confirm]').forEach((el) => {
    el.addEventListener('click', (e) => {
      if (!window.confirm(el.getAttribute('data-confirm'))) e.preventDefault();
    });
  });
  document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (e) => {
      if (!window.confirm(form.getAttribute('data-confirm'))) e.preventDefault();
    });
  });
})();
</script>
<?= $extra_script ?>
</body>
</html>
