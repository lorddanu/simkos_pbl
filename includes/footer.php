<!-- NAVIGASI BAWAH -->
<nav class="bottom-nav" aria-label="Navigasi admin">

    <a href="dashboard.php"
       class="nav-link <?= ($halamanAktif ?? '') === 'dashboard' ? 'active' : '' ?>">
        <span class="nav-icon">⌂</span>
        Dashboard
    </a>

    <a href="pembayaran.php"
       class="nav-link <?= ($halamanAktif ?? '') === 'pembayaran' ? 'active' : '' ?>">
        <span class="nav-icon">▣</span>
        Pembayaran
    </a>

    <a href="kamar.php"
       class="nav-link <?= ($halamanAktif ?? '') === 'data' ? 'active' : '' ?>">
        <span class="nav-icon">▤</span>
        Data
    </a>

    <a href="laporan.php"
       class="nav-link <?= ($halamanAktif ?? '') === 'laporan' ? 'active' : '' ?>">
        <span class="nav-icon">▧</span>
        Laporan
    </a>

</nav>

<?php if (demo_reset_on_reload_enabled()): ?>
<div id="demo-reset-config" hidden data-endpoint="../reset_demo.php" data-home="dashboard.php" data-csrf="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>"></div>
<script src="../assets/js/reset_demo_on_reload.js"></script>
<?php endif; ?>
<script src="../assets/js/profile_menu.js?v=profile-menu-2"></script>
<script src="../assets/js/admin_dashboard.js?v=nav-confirm-end-rental-3"></script>
<script>
(() => {
  const backButton = document.querySelector('[data-admin-back]');
  if (!backButton || !document.referrer) return;

  try {
    const previousPage = new URL(document.referrer);
    const adminFolder = new URL('.', window.location.href).pathname;
    if (
      previousPage.origin === window.location.origin &&
      previousPage.pathname.startsWith(adminFolder) &&
      window.history.length > 1
    ) {
      backButton.addEventListener('click', (event) => {
        event.preventDefault();
        window.history.back();
      });
    }
  } catch (_) {
    // Biarkan tautan cadangan bekerja jika URL sebelumnya tidak dapat dibaca.
  }
})();
</script>

</body>
</html>
