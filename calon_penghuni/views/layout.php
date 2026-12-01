<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>SIMKOS - Calon Penghuni</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css?v=desktop-1">
<link rel="stylesheet" href="../assets/css/calon_penghuni.css?v=desktop-1">
</head>
<body class="calon-body">
<div class="phone">
  <header class="calon-header <?= $halaman === 'pembayaran' ? '' : ($halaman === 'metode' ? 'method-compact-header' : ($halaman === 'pembayaran_terkirim' ? 'receipt-compact-header' : '')) ?>">
    <a class="icon back-button" href="<?= h($urlKembali ?? 'index.php') ?>" aria-label="Kembali">
      <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="m13 8-4 4 4 4"/></svg>
    </a>
    <h1>SIMKOS</h1>
    <div class="header-actions">
      <?php if ($halaman !== 'pembayaran_terkirim'): ?>
      <a class="header-action" href="index.php?halaman=notifikasi" aria-label="Notifikasi" title="Notifikasi">
        <svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/></svg>
        <?php if (!empty($adaNotifikasiBaru)): ?><span class="notification-dot" aria-label="Ada notifikasi baru"></span><?php endif; ?>
      </a>
      <?php endif; ?>
<div class="profile-menu" data-profile-menu>
        <button class="icon profile-button akun-icon" type="button" data-profile-button aria-label="Menu profil" aria-expanded="false" aria-controls="profileDropdown">
          <svg width="36" height="36" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="none"><circle cx="12" cy="12" r="11" fill="#fff"/><circle cx="12" cy="8.5" r="3.2" fill="var(--p)"/><path d="M5.5 19c.7-3 3-4.7 6.5-4.7s5.8 1.7 6.5 4.7" fill="var(--p)"/></svg>
        </button>
        <div class="profile-dropdown" id="profileDropdown" data-profile-dropdown hidden>
          <div class="profile-name">Calon Penghuni SIMKOS</div>
          <form method="post" action="../auth/logout.php" class="profile-logout-form">
            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
            <button class="logout-link" type="submit">Logout</button>
          </form>
        </div>
      </div>
    </div>
  </header>
  <main class="calon-main <?= h($mainClass) ?>">
    <?php require __DIR__ . '/screens/' . $halaman . '.php'; ?>
  </main>
  <?php if (in_array($halaman, ['dashboard', 'kamar', 'ajukan', 'pembayaran', 'keluhan', 'keluhan_terkirim', 'notifikasi', 'terkirim', 'detail', 'pembayaran_terkirim'], true)): ?>
  <nav class="calon-nav" aria-label="Menu calon penghuni">
    <a href="index.php" <?= $halaman === 'dashboard' ? 'aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 11 9-8 9 8v10H3z"/></svg>Dashboard</a>
    <a href="<?= in_array($halaman, ['dashboard', 'kamar', 'notifikasi', 'terkirim', 'detail', 'pembayaran_terkirim'], true) ? 'index.php?halaman=kamar' : h($urlNavigasi) ?>" <?= in_array($halaman, ['kamar', 'detail', 'ajukan', 'pembayaran'], true) ? 'aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2"/><circle cx="12" cy="12" r="3"/></svg><?= in_array($halaman, ['dashboard', 'kamar', 'notifikasi', 'terkirim', 'detail', 'pembayaran_terkirim'], true) ? 'Kamar' : ($halaman === 'ajukan' ? 'Pengajuan' : 'Unggah') ?></a>
    <a href="index.php?halaman=keluhan" <?= in_array($halaman, ['keluhan', 'keluhan_terkirim'], true) ? 'aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16v12H8l-4 4z"/></svg>Keluhan</a>
  </nav>
  <?php endif; ?>
</div>
<div id="demo-reset-config" hidden data-endpoint="../reset_demo.php" data-home="index.php" data-csrf="<?= h(csrf_token()) ?>"></div>
<script src="../assets/js/reset_demo_on_reload.js"></script>
<script src="../assets/js/profile_menu.js"></script>
</body>
</html>
