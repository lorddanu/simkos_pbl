<?php
// SIMKOS - Dashboard penghuni (PostgreSQL)
require __DIR__ . '/../database/helpers.php';
$user = require_login();
if ($user['role'] !== 'penghuni') { header('Location: ../index.php'); exit; }

const BULAN = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli',
               'Agustus', 'September', 'Oktober', 'November', 'Desember'];

$uploadDir = __DIR__ . '/uploads/';
if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

function rupiah(int $n): string { return 'Rp ' . number_format($n, 0, ',', '.') . ',00'; }
function go(string $page): never { header('Location: index.php?page=' . $page); exit; }

$pdo = db();
$idPenghuni = $user['id_penghuni'] ? (int) $user['id_penghuni'] : null;

// ---------- Data: sewa aktif -> kamar ----------
$sewa = null;
if ($idPenghuni) {
    $st = $pdo->prepare(
        'SELECT s.id_sewa, s.tanggal_mulai, k.nomor_kamar, k.harga_bulanan
           FROM sewa s JOIN kamar k ON k.id_kamar = s.id_kamar
          WHERE s.id_penghuni = ?
            AND (s.tanggal_selesai IS NULL OR s.tanggal_selesai >= CURRENT_DATE)
          ORDER BY s.tanggal_mulai DESC LIMIT 1'
    );
    $st->execute([$idPenghuni]);
    $sewa = $st->fetch() ?: null;
}

// ---------- Tentukan periode tagihan berikutnya ----------
$periodeSekarang = date('Y-m');
$periode = $periodeSekarang;
$bayarTerakhirDiterima = null;
if ($sewa) {
    // Cari pembayaran terakhir yang sudah disetujui, termasuk pembayaran booking awal.
    $st = $pdo->prepare(
        "SELECT p.periode,
                COALESCE(
                    p.periode_sampai,
                    TO_CHAR(
                        TO_DATE(p.periode || '-01', 'YYYY-MM-DD')
                            + ((GREATEST(COALESCE(ps.jumlah_bulan, p.jumlah_bulan, 1), 1) - 1) * INTERVAL '1 month'),
                        'YYYY-MM'
                    )
                ) AS periode_sampai
           FROM pembayaran p
           LEFT JOIN pengajuan_sewa ps ON ps.id_pengajuan = p.id_pengajuan_sewa
          WHERE (p.id_sewa = ?
             OR p.id_pengajuan_sewa = (
                 SELECT id_pengajuan FROM sewa WHERE id_sewa = ?
             ))
            AND p.status_verifikasi = 'diterima'
          ORDER BY COALESCE(
                       p.periode_sampai,
                       TO_CHAR(
                           TO_DATE(p.periode || '-01', 'YYYY-MM-DD')
                               + ((GREATEST(COALESCE(ps.jumlah_bulan, p.jumlah_bulan, 1), 1) - 1) * INTERVAL '1 month'),
                           'YYYY-MM'
                       )
                   ) DESC,
                   p.id_pembayaran DESC
          LIMIT 1"
    );
    $st->execute([$sewa['id_sewa'], $sewa['id_sewa']]);
    $bayarTerakhirDiterima = $st->fetch() ?: null;

    // Jika sudah lunas sampai periode mendatang, tagihan berikutnya dimulai
    // satu bulan setelah periode_sampai. Jika belum, gunakan bulan berjalan.
    if ($bayarTerakhirDiterima && $bayarTerakhirDiterima['periode_sampai'] >= $periodeSekarang) {
        $periode = (new DateTimeImmutable($bayarTerakhirDiterima['periode_sampai'] . '-01'))
            ->modify('+1 month')->format('Y-m');
    }
}
$tanggalPeriode = new DateTimeImmutable($periode . '-01');
$bulanIni = BULAN[(int) $tanggalPeriode->format('n')] . ' ' . $tanggalPeriode->format('Y');
$jatuhTempo = '';
$hariIni = new DateTimeImmutable('today');
if ($sewa) {
    // Tanggal jatuh tempo mengikuti tanggal mulai sewa pada bulan tagihan berikutnya.
    // Untuk bulan yang lebih pendek, gunakan tanggal terakhir bulan tersebut.
    $tanggalMulai = new DateTimeImmutable($sewa['tanggal_mulai']);
    $hariMulai = (int) $tanggalMulai->format('j');
    $tanggalTempo = $tanggalPeriode->setDate(
        (int) $tanggalPeriode->format('Y'),
        (int) $tanggalPeriode->format('n'),
        min($hariMulai, (int) $tanggalPeriode->format('t'))
    );
    $jatuhTempo = $tanggalTempo->format('j') . ' ' .
        substr(BULAN[(int) $tanggalTempo->format('n')], 0, 3) . ' ' .
        $tanggalTempo->format('Y');
    $mulaiPengingat = $tanggalTempo->modify('-7 days');
}
$bayar = null;
if ($sewa) {
    // Pembayaran yang mencakup periode tagihan berikutnya, termasuk pembayaran booking awal.
    $st = $pdo->prepare(
        "SELECT p.id_pembayaran, p.id_pengajuan_sewa, p.file_bukti, p.status_verifikasi,
                p.notifikasi_dibaca, p.periode, p.periode_sampai, p.jumlah_bulan
           FROM pembayaran p
           LEFT JOIN pengajuan_sewa ps ON ps.id_pengajuan = p.id_pengajuan_sewa
          WHERE (p.id_sewa = ?
             OR p.id_pengajuan_sewa = (
                 SELECT id_pengajuan FROM sewa WHERE id_sewa = ?
             ))
            AND p.periode <= ?
            AND COALESCE(
                    p.periode_sampai,
                    TO_CHAR(
                        TO_DATE(p.periode || '-01', 'YYYY-MM-DD')
                            + ((GREATEST(COALESCE(ps.jumlah_bulan, p.jumlah_bulan, 1), 1) - 1) * INTERVAL '1 month'),
                        'YYYY-MM'
                    )
                ) >= ?
          ORDER BY p.id_pembayaran DESC LIMIT 1"
    );
    $st->execute([$sewa['id_sewa'], $sewa['id_sewa'], $periode, $periode]);
    $bayar = $st->fetch() ?: null;
}
$sudahUnggah = $bayar && $bayar['status_verifikasi'] !== 'ditolak';
$bolehUnggah = $sewa && isset($mulaiPengingat) && $hariIni >= $mulaiPengingat;
$tampilkanPengingat = $bolehUnggah
    && (!$bayar || $bayar['status_verifikasi'] !== 'diterima');
$statusLabel = ['menunggu' => ['Menunggu verifikasi', 'wait'], 'diterima' => ['Lunas', 'ok'], 'ditolak' => ['Ditolak, unggah ulang', 'no']];
[$labelStatus, $kelasStatus] = $bayar ? $statusLabel[$bayar['status_verifikasi']] : ['Belum dibayar', ''];

// Halaman notifikasi ditentukan sebelum proses penandaan sudah dibaca.
$page = $_GET['page'] ?? 'dash';
if (!in_array($page, ['dash', 'upload', 'proof', 'feedback', 'sent', 'notifications'], true)) $page = 'dash';
if (!$sewa && in_array($page, ['upload', 'proof'], true)) $page = 'dash';
if (!$idPenghuni && in_array($page, ['feedback', 'sent', 'notifications'], true)) $page = 'dash';
if (!$sewa && in_array($page, ['feedback', 'sent'], true)) $page = 'dash';
if ($page === 'upload' && $sudahUnggah) $page = 'proof';
if ($page === 'proof' && !$sudahUnggah) $page = 'upload';

// Tandai notifikasi telah dibaca hanya setelah penghuni membuka halaman notifikasi.
if ($idPenghuni && $page === 'notifications') {
    $pdo->prepare("UPDATE pembayaran SET notifikasi_dibaca = TRUE
                    WHERE status_verifikasi IN ('diterima', 'ditolak')
                      AND (id_sewa IN (SELECT id_sewa FROM sewa WHERE id_penghuni = ?)
                           OR id_pengajuan_sewa IN (SELECT id_pengajuan FROM pengajuan_sewa WHERE id_penghuni = ?))")
        ->execute([$idPenghuni, $idPenghuni]);
    $pdo->prepare("UPDATE pengajuan_sewa SET notifikasi_dibaca = TRUE
                    WHERE id_penghuni = ? AND notifikasi_dibaca = FALSE")
        ->execute([$idPenghuni]);
    $pdo->prepare("UPDATE saran_kritik SET notifikasi_dibaca = TRUE
                    WHERE id_penghuni = ? AND notifikasi_dibaca = FALSE")
        ->execute([$idPenghuni]);
    $pdo->prepare("UPDATE balasan_masukan bm SET dibaca_pengirim = TRUE
                    WHERE bm.dibaca_pengirim = FALSE
                      AND (bm.id_keluhan IN (SELECT id_keluhan FROM keluhan WHERE id_penghuni = ?)
                           OR bm.id_saran IN (SELECT id_saran FROM saran_kritik WHERE id_penghuni = ?))")
        ->execute([$idPenghuni, $idPenghuni]);
}
$jumlahNotifikasiPenghuni = 0;
if ($idPenghuni) {
    $stNotif = $pdo->prepare(
        "SELECT
            (SELECT COUNT(*) FROM pengajuan_sewa WHERE id_penghuni = ? AND notifikasi_dibaca = FALSE) +
            (SELECT COUNT(*) FROM pembayaran p
              WHERE p.status_verifikasi IN ('diterima', 'ditolak') AND p.notifikasi_dibaca = FALSE
                AND (p.id_sewa IN (SELECT id_sewa FROM sewa WHERE id_penghuni = ?)
                     OR p.id_pengajuan_sewa IN (SELECT id_pengajuan FROM pengajuan_sewa WHERE id_penghuni = ?))) +
            (SELECT COUNT(*) FROM saran_kritik WHERE id_penghuni = ? AND notifikasi_dibaca = FALSE) +
            (SELECT COUNT(*) FROM balasan_masukan bm
              WHERE bm.dibaca_pengirim = FALSE
                AND (bm.id_keluhan IN (SELECT id_keluhan FROM keluhan WHERE id_penghuni = ?)
                     OR bm.id_saran IN (SELECT id_saran FROM saran_kritik WHERE id_penghuni = ?)))"
    );
    $stNotif->execute([$idPenghuni, $idPenghuni, $idPenghuni, $idPenghuni, $idPenghuni, $idPenghuni]);
    $jumlahNotifikasiPenghuni = (int) $stNotif->fetchColumn();
}
if ($tampilkanPengingat) $jumlahNotifikasiPenghuni++;
$adaNotifikasiPenghuni = $jumlahNotifikasiPenghuni > 0;

$error = $_SESSION['error'] ?? '';
unset($_SESSION['error']);

// ---------- Proses form (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) { http_response_code(400); exit('Permintaan tidak valid.'); }
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'unggah' && $sewa && !$sudahUnggah && $bolehUnggah) {
        $jumlahBulan = filter_input(INPUT_POST, 'jumlah_bulan', FILTER_VALIDATE_INT);
        if (!$jumlahBulan || $jumlahBulan < 1 || $jumlahBulan > 12) {
            $_SESSION['error'] = 'Pilih jumlah pembayaran antara 1 sampai 12 bulan.'; go('upload');
        }
        $periodeMulai = $periode;
        $periodeSampai = (new DateTimeImmutable($periodeMulai . '-01'))->modify('+' . ($jumlahBulan - 1) . ' months')->format('Y-m');
        $cekRentang = $pdo->prepare("SELECT COUNT(*) FROM pembayaran WHERE id_sewa = ? AND status_verifikasi IN ('menunggu', 'diterima') AND periode <= ? AND COALESCE(periode_sampai, periode) >= ?");
        $cekRentang->execute([$sewa['id_sewa'], $periodeSampai, $periodeMulai]);
        if ((int) $cekRentang->fetchColumn() > 0) {
            $_SESSION['error'] = 'Ada periode dalam rentang tersebut yang sudah menunggu verifikasi atau sudah lunas.'; go('upload');
        }
        $totalBayar = (int) $sewa['harga_bulanan'] * $jumlahBulan;
        $f = $_FILES['bukti'] ?? null;
        if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) {
            $_SESSION['error'] = 'Pilih foto bukti pembayaran dulu.'; go('upload');
        }
        if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 2 * 1024 * 1024) {
            $_SESSION['error'] = 'Gagal mengunggah. Ukuran foto maksimal 2 MB.'; go('upload');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
        if (!$ext) {
            $_SESSION['error'] = 'Format harus JPG, PNG, atau WebP.'; go('upload');
        }
        $nama = bin2hex(random_bytes(8)) . '.' . $ext;
        if (!move_uploaded_file($f['tmp_name'], $uploadDir . $nama)) {
            $_SESSION['error'] = 'Foto tidak bisa disimpan. Coba lagi.'; go('upload');
        }
        $ins = $pdo->prepare(
            'INSERT INTO pembayaran (id_sewa, jumlah, tanggal_bayar, file_bukti, tanggal_upload, periode, periode_sampai, jumlah_bulan)
             VALUES (?, ?, CURRENT_DATE, ?, NOW(), ?, ?, ?) RETURNING id_pembayaran'   // status_verifikasi otomatis "menunggu"
        );
        $ins->execute([$sewa['id_sewa'], $totalBayar, $nama, $periodeMulai, $periodeSampai, $jumlahBulan]);
        demo_track_insert('pembayaran', (int) $ins->fetchColumn(), $uploadDir . $nama);
        go('proof');
    }

    if ($aksi === 'saran') {
        if (!$idPenghuni || !$sewa) {
            $_SESSION['error'] = 'Fitur kritik dan saran hanya tersedia untuk penghuni yang memiliki sewa aktif.';
            go('dash');
        }

        $kategori = trim($_POST['kategori'] ?? '');
        $catatan = trim($_POST['isi'] ?? '');
        $kategoriValid = ['Fasilitas Kos', 'Pelayanan Admin', 'Kebersihan', 'Lainnya'];
        if (!in_array($kategori, $kategoriValid, true)) {
            $_SESSION['error'] = 'Silakan pilih kategori yang tersedia.';
            go('feedback');
        }
        $ins = $pdo->prepare(
            "INSERT INTO saran_kritik (id_penghuni, jenis, judul, kategori, isi)
             VALUES (?, 'saran', ?, ?, ?) RETURNING id_saran"
        );
        $ins->execute([$idPenghuni, $kategori, $kategori, $catatan]);
        demo_track_insert('saran_kritik', (int) $ins->fetchColumn());
        go('feedback');
    }

    // Khusus demo: hapus bukti yang masih "menunggu" agar alur bisa diulang. Hapus blok ini di versi akhir.
    if ($aksi === 'reset' && $bayar && $bayar['status_verifikasi'] === 'menunggu') {
        demo_track_before_change('pembayaran', (int) $bayar['id_pembayaran']);
        $pdo->prepare('DELETE FROM pembayaran WHERE id_pembayaran = ?')->execute([$bayar['id_pembayaran']]);
        go('dash');
    }
    go('dash');
}

// ---------- Halaman telah ditentukan sebelum proses penandaan notifikasi ----------
$navAktif = match ($page) { 'upload', 'proof' => 'pay', 'sent', 'feedback' => 'feedback', 'notifications' => 'notifications', default => 'dash' };
$daftarNotifikasi = [];
if ($idPenghuni && $page === 'notifications') {
    $st = $pdo->prepare("SELECT id_pengajuan, status, notifikasi_dibaca,
                                EXTRACT(EPOCH FROM COALESCE(diperbarui_pada, dibuat_pada)) AS waktu_urut
                           FROM pengajuan_sewa
                          WHERE id_penghuni = ?
                            AND status <> 'menunggu_persetujuan'
                          ORDER BY id_pengajuan DESC");
    $st->execute([$idPenghuni]);
    foreach ($st->fetchAll() as $item) {
        $status = str_replace('_', ' ', $item['status']);
        $daftarNotifikasi[] = [
            'ikon' => '📄', 'judul' => 'Status pengajuan sewa',
            'isi' => 'Pengajuan sewa kamu sekarang: ' . ucfirst($status) . '.',
            'waktu' => '', 'kelas' => 'application', 'waktu_urut' => (float) $item['waktu_urut']
        ];
    }

    $st = $pdo->prepare("SELECT id_pembayaran, periode, status_verifikasi, catatan,
                                EXTRACT(EPOCH FROM COALESCE(ditinjau_pada, tanggal_upload, tanggal_bayar::timestamp)) AS waktu_urut
                           FROM pembayaran
                          WHERE status_verifikasi IN ('diterima', 'ditolak')
                            AND (id_sewa IN (SELECT id_sewa FROM sewa WHERE id_penghuni = ?)
                                 OR id_pengajuan_sewa IN (SELECT id_pengajuan FROM pengajuan_sewa WHERE id_penghuni = ?))
                          ORDER BY id_pembayaran DESC");
    $st->execute([$idPenghuni, $idPenghuni]);
    foreach ($st->fetchAll() as $item) {
        $diterima = $item['status_verifikasi'] === 'diterima';
        $isiNotifikasi = 'Verifikasi pembayaran periode ' . h($item['periode'])
            . ($diterima ? ' telah disetujui.' : ' ditolak. Silakan periksa dan unggah ulang bukti.');
        if (!$diterima && trim((string) ($item['catatan'] ?? '')) !== '') {
            $isiNotifikasi .= '<br><strong>Alasan admin:</strong> ' . nl2br(h(trim($item['catatan'])));
        }
        $daftarNotifikasi[] = [
            'ikon' => $diterima ? '💳' : '⚠️',
            'judul' => $diterima ? 'Pembayaran diterima' : 'Pembayaran ditolak',
            'isi' => $isiNotifikasi,
            'waktu' => '', 'kelas' => $diterima ? 'success' : 'warning', 'waktu_urut' => (float) $item['waktu_urut']
        ];
    }

    $st = $pdo->prepare("SELECT judul, kategori, status, tanggal_kirim,
                                EXTRACT(EPOCH FROM tanggal_kirim) AS waktu_urut
                           FROM saran_kritik
                          WHERE id_penghuni = ?
                            AND status IN ('diproses', 'selesai')
                          ORDER BY tanggal_kirim DESC, id_saran DESC");
    $st->execute([$idPenghuni]);
    foreach ($st->fetchAll() as $item) {
        $daftarNotifikasi[] = [
            'ikon' => '💬', 'judul' => 'Pembaruan saran dan kritik',
            'isi' => h($item['kategori'] ?: $item['judul']) . ' — status: ' . ($item['status'] === 'diproses' ? 'Dibaca' : 'Selesai') . '.',
            'waktu' => date('d-m-Y H:i', strtotime($item['tanggal_kirim'])), 'kelas' => 'feedback', 'waktu_urut' => (float) $item['waktu_urut']
        ];
    }
    $st = $pdo->prepare(
        "SELECT bm.isi_balasan, bm.tanggal_balasan,
                EXTRACT(EPOCH FROM bm.tanggal_balasan) AS waktu_urut,
                COALESCE(kl.isi_keluhan, sk.isi) AS isi_masukan
           FROM balasan_masukan bm
           LEFT JOIN keluhan kl ON kl.id_keluhan = bm.id_keluhan
           LEFT JOIN saran_kritik sk ON sk.id_saran = bm.id_saran
          WHERE COALESCE(kl.id_penghuni, sk.id_penghuni) = ?
          ORDER BY bm.tanggal_balasan DESC"
    );
    $st->execute([$idPenghuni]);
    foreach ($st->fetchAll() as $item) {
        $daftarNotifikasi[] = [
            'ikon' => '💬', 'judul' => 'Balasan dari admin',
            'isi' => 'Balasan: ' . h($item['isi_balasan']),
            'waktu' => date('d-m-Y H:i', strtotime($item['tanggal_balasan'])),
            'kelas' => 'feedback', 'waktu_urut' => (float) $item['waktu_urut']
        ];
    }
    if ($tampilkanPengingat) {
        $daftarNotifikasi[] = [
            'ikon' => '⏰', 'judul' => 'Pengingat pembayaran',
            'isi' => 'Pembayaran ' . $bulanIni . ' jatuh tempo ' . $jatuhTempo . '.',
            'waktu' => '', 'kelas' => 'warning', 'waktu_urut' => 0
        ];
    }
    usort($daftarNotifikasi, static fn($a, $b) => ($b['waktu_urut'] ?? 0) <=> ($a['waktu_urut'] ?? 0));
}
$riwayatSaran = [];
if ($idPenghuni && $page === 'feedback') {
    $st = $pdo->prepare(
        'SELECT jenis, judul, kategori, isi, tanggal_kirim, status
           FROM saran_kritik WHERE id_penghuni = ?
          ORDER BY tanggal_kirim DESC, id_saran DESC'
    );
    $st->execute([$idPenghuni]);
    $riwayatSaran = $st->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>SIMKOS - Penghuni</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css?v=tenant-css-external-1">
</head>
<body>
<div class="phone">
  <header class="tenant-header">
    <a class="tenant-back-button" data-tenant-back href="<?= $page === 'dash' ? '../index.php' : 'index.php?page=dash' ?>" aria-label="Kembali">
      <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><path d="m13 8-4 4 4 4"></path></svg>
    </a>
    <h1 class="tenant-brand">SIMKOS</h1>
    <div class="tenant-header-actions">
      <a class="tenant-notification-button" href="index.php?page=notifications" aria-label="Notifikasi" title="Notifikasi">
        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"></rect><path d="m4 7 8 6 8-6"></path></svg>
        <?php if ($adaNotifikasiPenghuni): ?><span class="notification-alert" aria-label="Ada notifikasi baru">!</span><?php endif; ?>
      </a>
      <div class="tenant-profile-menu" data-profile-menu>
        <button type="button" class="tenant-profile-button" data-profile-button aria-label="Menu profil" aria-expanded="false" aria-controls="profileDropdown">
          <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="11" fill="#fff"/><circle cx="12" cy="8.5" r="3.2" fill="var(--p)"/><path d="M5.5 19c.7-3 3-4.7 6.5-4.7s5.8 1.7 6.5 4.7" fill="var(--p)"/></svg>
        </button>
        <div class="tenant-profile-dropdown" id="profileDropdown" data-profile-dropdown hidden>
          <div class="tenant-profile-name"><?= h($user['nama'] ?? $user['email'] ?? 'Penghuni') ?></div>
          <form method="post" action="../auth/logout.php" class="profile-logout-form">
            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
            <button class="tenant-logout-link" type="submit">Logout</button>
          </form>
        </div>
      </div>
    </div>
  </header>

  <main>
  <?php if ($page === 'dash' && !$sewa): ?>
    <div class="card">
      <h2 class="big">Halo, <?= h($user['nama'] ?? $user['email']) ?></h2>
      <small><?= $idPenghuni
          ? 'Kamu belum terdaftar di kamar mana pun. Hubungi admin/pemilik kos untuk mendapatkan kamar.'
          : 'Akun ini bukan akun penghuni.' ?></small>
    </div>
    <?php if ($idPenghuni): ?>
      <a class="btn" href="index.php?page=feedback">Kirim Saran dan Kritik</a>
    <?php endif; ?>
<?php elseif ($page === 'dash'): ?>
    <div class="card">
      <h2 class="big">Kamar Saya</h2>
      <div class="kamar"><span>Kamar <?= h($sewa['nomor_kamar']) ?></span><span class="aktif">Aktif</span></div>
    </div>

    <?php if ($tampilkanPengingat): ?>
    <div class="card warn">
      <h2>Pengingat</h2>
      <small>Pembayaran <?= h($bulanIni) ?> jatuh tempo <?= h($jatuhTempo) ?></small>
    </div>
    <?php endif; ?>

    <div id="notifikasi" class="card">
      <h2>Status pembayaran periode berikutnya</h2>
      <div class="row">
        <span><b><?= h($bulanIni) ?></b><br><?= rupiah((int) $sewa['harga_bulanan']) ?> / bulan</span>
        <span class="badge <?= h($kelasStatus) ?>"><?= h($labelStatus) ?></span>
      </div>
    </div>

    <?php if ($sudahUnggah): ?>
      <a class="btn alt" href="index.php?page=proof">Lihat bukti pembayaran</a>
    <?php elseif ($bolehUnggah): ?>
      <a class="btn" href="index.php?page=upload"><?= $bayar ? 'Unggah ulang bukti pembayaran' : 'Unggah bukti pembayaran' ?></a>
    <?php else: ?>
      <div class="card"><small>Periode <?= h($bulanIni) ?> sudah terjadwal. Form pembayaran akan tersedia mulai <?= h($mulaiPengingat->format('d-m-Y')) ?> (7 hari sebelum jatuh tempo).</small></div>
    <?php endif; ?>

    <div class="card">
      <h2>Saran dan Kritik</h2>
      <small>Sampaikan masukan untuk admin/pemilik kos</small>
      <a class="btn inv" href="index.php?page=feedback">Ketik Saran dan Kritik</a>
    </div>

<?php elseif ($page === 'notifications'): ?>
    <h2 class="t">Notifikasi</h2>
    <p class="s">Informasi terbaru mengenai pengajuan, pembayaran, dan masukan kamu.</p>
    <section class="tenant-notification-list">
      <div class="tenant-notification-heading">
        <strong>Informasi untuk kamu</strong>
        <span><?= count($daftarNotifikasi) ?> pemberitahuan</span>
      </div>
      <?php if (!$daftarNotifikasi): ?>
        <div class="tenant-notification-empty">Belum ada notifikasi saat ini.</div>
      <?php else: ?>
        <?php foreach ($daftarNotifikasi as $notif): ?>
          <article class="tenant-notification-item">
            <span class="tenant-notification-icon" aria-hidden="true"><?= $notif['ikon'] ?></span>
            <div class="tenant-notification-content">
              <strong><?= h($notif['judul']) ?></strong>
              <p><?= $notif['isi'] ?></p>
              <?php if ($notif['waktu']): ?><small><?= h($notif['waktu']) ?></small><?php endif; ?>
              <?php if ($notif['kelas'] === 'warning' && $tampilkanPengingat): ?>
                <a href="index.php?page=<?= $sudahUnggah ? 'proof' : 'upload' ?>">Lihat pembayaran</a>
              <?php elseif ($notif['kelas'] === 'feedback'): ?>
                <a href="index.php?page=feedback">Lihat saran dan kritik</a>
              <?php elseif (in_array($notif['kelas'], ['success', 'application'], true)): ?>
                <a href="index.php?page=dash">Lihat dashboard</a>
              <?php elseif ($notif['kelas'] === 'warning'): ?>
                <a href="index.php?page=upload">Unggah bukti pembayaran</a>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      <?php endif; ?>
    </section>
    <a class="btn alt" href="index.php?page=dash">Kembali ke Dashboard</a>

  <?php elseif ($page === 'upload' && !$bolehUnggah): ?>
    <h2 class="t">Pembayaran belum tersedia</h2>
    <p class="s">Pembayaran periode <?= h($bulanIni) ?> dapat diunggah mulai <?= h($mulaiPengingat->format('d-m-Y')) ?>, yaitu tujuh hari sebelum jatuh tempo <?= h($jatuhTempo) ?>.</p>
    <a class="btn alt" href="index.php?page=dash">Kembali ke Dashboard</a>

  <?php elseif ($page === 'upload'): ?>
    <form method="post" enctype="multipart/form-data" class="tenant-payment-upload">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="aksi" value="unggah">
      <div class="upload-heading">
        <h2>Unggah Bukti Pembayaran</h2>
        <p>Kamar <?= h($sewa['nomor_kamar']) ?> · Periode <?= h($bulanIni) ?></p>
      </div>
      <section class="payment-card">
        <strong class="monthly-price"><?= rupiah((int) $sewa['harga_bulanan']) ?><small>/bulan</small></strong>
        <div class="date-row">
          <label>Jatuh Tempo
            <input type="date" value="<?= h($tanggalTempo->format('Y-m-d')) ?>" readonly>
          </label>
          <label>Masa Pembayaran Sampai
            <input type="date" id="tanggal-akhir-bayar" value="<?= h($tanggalTempo->modify('+1 month')->format('Y-m-d')) ?>" readonly>
          </label>
        </div>
      </section>
      <section class="duration-card">
        <label for="jumlah_bulan">Jumlah Bulan yang Ingin Dibayar</label>
        <div class="stepper">
          <button type="button" id="kurangi-bulan" aria-label="Kurangi bulan">−</button>
          <output id="jumlah-bulan-label">1</output>
          <button type="button" id="tambah-bulan" aria-label="Tambah bulan">+</button>
        </div>
        <input type="hidden" id="jumlah_bulan" name="jumlah_bulan" value="1">
      </section>
      <section class="cost-card">
        <div class="cost-row"><span>Sewa Kamar</span><span id="rincian-sewa"><?= rupiah((int) $sewa['harga_bulanan']) ?> × 1 bulan</span></div>
        <hr>
        <div class="cost-row total-row"><strong>Total Tagihan</strong><strong id="total-tagihan"><?= rupiah((int) $sewa['harga_bulanan']) ?></strong></div>
        <small>Total tagihan dan masa pembayaran akan disesuaikan berdasarkan jumlah bulan yang dipilih.</small>
      </section>
      <label class="field-label" for="bukti">Bukti Transfer (wajib)</label>
      <label class="proof-picker" for="bukti">
        <strong id="proof-label">Ketuk untuk unggah foto</strong>
        <small>Wajib · JPG, PNG, WebP maksimal 2 MB</small>
      </label>
      <input class="proof-input" type="file" id="bukti" name="bukti" required accept="image/jpeg,image/png,image/webp">
      <?php if ($error): ?><p class="err" role="alert"><?= h($error) ?></p><?php endif; ?>
      <div class="bottom-action"><button class="btn" type="submit">Kirim untuk Diverifikasi</button></div>
    </form>
    <script>
      (() => {
        const monthsInput = document.getElementById('jumlah_bulan');
        const monthsLabel = document.getElementById('jumlah-bulan-label');
        const price = <?= (int) $sewa['harga_bulanan'] ?>;
        const totalLabel = document.getElementById('total-tagihan');
        const detailLabel = document.getElementById('rincian-sewa');
        const endDate = document.getElementById('tanggal-akhir-bayar');
        const startDate = <?= json_encode($tanggalTempo->format('Y-m-d')) ?>;
        const rupiah = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
        const addMonths = (iso, count) => {
          const [year, month, day] = iso.split('-').map(Number);
          const index = year * 12 + month - 1 + count;
          const nextYear = Math.floor(index / 12);
          const nextMonth = index % 12;
          const lastDay = new Date(Date.UTC(nextYear, nextMonth + 1, 0)).getUTCDate();
          return nextYear + '-' + String(nextMonth + 1).padStart(2, '0') + '-' + String(Math.min(day, lastDay)).padStart(2, '0');
        };
        const update = (delta) => {
          const next = Math.max(1, Math.min(12, Number(monthsInput.value) + delta));
          monthsInput.value = next;
          monthsLabel.value = next;
          totalLabel.textContent = 'Rp ' + rupiah.format(price * next) + ',00';
          detailLabel.textContent = 'Rp ' + rupiah.format(price) + ',00 × ' + next + ' bulan';
          endDate.value = addMonths(startDate, next);
        };
        document.getElementById('kurangi-bulan').addEventListener('click', () => update(-1));
        document.getElementById('tambah-bulan').addEventListener('click', () => update(1));
        document.getElementById('bukti').addEventListener('change', function () {
          document.getElementById('proof-label').textContent = this.files[0]?.name || 'Ketuk untuk unggah foto';
        });
        update(0);
      })();
    </script>

  <?php elseif ($page === 'proof'): ?>
    <h2 class="t">Bukti pembayaran</h2>
    <p class="s">Periode <?= h($bayar['periode']) ?><?= $bayar['periode_sampai'] && $bayar['periode_sampai'] !== $bayar['periode'] ? ' sampai ' . h($bayar['periode_sampai']) : '' ?> - <?= h($labelStatus) ?></p>
    <?php
      // Bukti pembayaran booking tersimpan di calon_penghuni/uploads,
      // sedangkan pembayaran bulanan penghuni tersimpan di penghuni/uploads.
      $folderBukti = !empty($bayar['id_pengajuan_sewa'])
          ? '../calon_penghuni/uploads/'
          : 'uploads/';
    ?>
    <div class="proof">
      <img src="<?= h($folderBukti . rawurlencode(basename($bayar['file_bukti']))) ?>"
           alt="Bukti pembayaran yang diunggah">
    </div>
    <div class="spacer"></div>
    <a class="btn" href="index.php?page=dash">Kembali ke Dashboard</a>
    <?php if ($bayar['status_verifikasi'] === 'menunggu'): ?>
    <form method="post"><!-- khusus demo -->
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <button class="btn alt" name="aksi" value="reset" type="submit">Ulangi demo (hapus bukti)</button>
    </form>
    <?php endif; ?>

  <?php elseif ($page === 'feedback'): ?>
    <h2 class="t">Saran dan Kritik</h2>
    <p class="s">Masukan Anda akan dikirim langsung ke admin/pemilik kos</p>
    <form method="post" class="form feedback-form">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="aksi" value="saran">
      <label for="kategori">Kategori</label>
      <select id="kategori" name="kategori" required>
        <option value="">Pilih kategori</option>
        <option value="Fasilitas Kos">Fasilitas Kos</option>
        <option value="Pelayanan Admin">Pelayanan Admin</option>
        <option value="Kebersihan">Kebersihan</option>
        <option value="Lainnya">Lainnya</option>
      </select>
      <label for="isi">Catatan (opsional)</label>
      <textarea id="isi" name="isi" placeholder="Tuliskan masukan Anda di sini..."></textarea>
      <?php if ($error): ?><p class="err" role="alert"><?= h($error) ?></p><?php endif; ?>
      <button class="btn" type="submit">Kirim Masukan</button>
    </form>

    <section class="feedback-history">
      <h2 class="t">Riwayat Keluhan</h2>
      <?php if (!$riwayatSaran): ?>
        <div class="feedback-empty"><p class="s">Belum ada masukan yang dikirim.</p></div>
      <?php else: ?>
        <?php foreach ($riwayatSaran as $laporan): ?>
          <article class="feedback-history-item">
            <div class="feedback-history-category"><?= h($laporan['kategori'] ?: $laporan['judul']) ?></div>
            <p><?= $laporan['isi'] !== '' ? nl2br(h($laporan['isi'])) : 'Tidak ada catatan tambahan.' ?></p>
            <div class="feedback-history-meta">
              <small><?= h(date('d-m-Y H:i', strtotime($laporan['tanggal_kirim']))) ?></small>
              <span class="badge"><?= h($laporan['status'] === 'diproses' ? 'Dibaca' : ($laporan['status'] === 'belum_dibaca' ? 'Belum dibaca' : 'Selesai')) ?></span>
            </div>
          </article>
        <?php endforeach; ?>
      <?php endif; ?>
    </section>

  <?php elseif ($page === 'sent'): ?>
    <div class="done">
      <svg viewBox="0 0 64 64" width="64" height="64"><circle cx="32" cy="32" r="30" fill="#2ea043"/><path d="M18 33l9 9 19-20" fill="none" stroke="#fff" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/></svg>
      <h2 class="t">Masukan Terkirim</h2>
      <p class="s">Pesan Anda telah berhasil terkirim. Kami sangat menghargai waktu dan masukan yang Anda berikan.</p>
      <div class="note">Tim kami akan meninjau masukan Anda dalam 1x24 jam. Jika diperlukan, kami akan menghubungi Anda melalui email.</div>
    </div>
    <div class="spacer"></div>
    <a class="btn" href="index.php?page=dash">Kembali ke Beranda</a>
    <a class="btn alt" href="index.php?page=feedback">Kirim Masukan Lain</a>
  <?php endif; ?>
  </main>

  <nav class="tenant-bottom-nav" aria-label="Navigasi penghuni">
    <a class="tenant-nav-link <?= $navAktif === 'dash' ? 'active' : '' ?>" href="index.php?page=dash" <?= $navAktif === 'dash' ? 'aria-current="page"' : '' ?>>
      <svg class="tenant-nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 11l9-8 9 8v10H3z"/></svg>
      <span>Dashboard</span>
    </a>
    <a class="tenant-nav-link <?= $navAktif === 'pay' ? 'active' : '' ?>" href="index.php?page=<?= $sudahUnggah ? 'proof' : 'upload' ?>" <?= $navAktif === 'pay' ? 'aria-current="page"' : '' ?>>
      <svg class="tenant-nav-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="6" width="20" height="13" rx="2"/><circle cx="12" cy="12.5" r="3"/></svg>
      <span>Unggah</span>
    </a>
    <a class="tenant-nav-link <?= $navAktif === 'feedback' ? 'active' : '' ?>" href="index.php?page=feedback" <?= $navAktif === 'feedback' ? 'aria-current="page"' : '' ?>>
      <svg class="tenant-nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16v12H8l-4 4z"/></svg>
      <span>Saran &amp; Kritik</span>
    </a>
  </nav>
</div>
<?php if (demo_reset_on_reload_enabled()): ?>
<div id="demo-reset-config" hidden data-endpoint="../reset_demo.php" data-home="index.php" data-csrf="<?= h(csrf_token()) ?>"></div>
<script src="../assets/js/reset_demo_on_reload.js"></script>
<?php endif; ?>
<script src="../assets/js/profile_menu.js"></script>
<script src="../assets/js/category_picker.js"></script>
<script>
(() => {
  const backButton = document.querySelector('[data-tenant-back]');
  if (!backButton || !document.referrer) return;

  try {
    const previousPage = new URL(document.referrer);
    const tenantFolder = new URL('.', window.location.href).pathname;
    if (
      previousPage.origin === window.location.origin &&
      previousPage.pathname.startsWith(tenantFolder) &&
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
