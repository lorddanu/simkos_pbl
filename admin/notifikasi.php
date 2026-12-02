<?php
require __DIR__ . '/../database/helpers.php';
$user = require_login();
if (($user['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Akses ditolak.');
}
$pdo = db();
$halamanAktif = 'notifikasi';
$pesanAdmin = $_SESSION['flash_admin'] ?? '';
unset($_SESSION['flash_admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['id_saran']) || isset($_POST['id_keluhan']))) {
    if (!csrf_ok()) {
        http_response_code(400);
        exit('Permintaan tidak valid.');
    }
    $status = $_POST['status'] ?? '';

    if (isset($_POST['id_keluhan'])) {
        $idKeluhan = filter_input(INPUT_POST, 'id_keluhan', FILTER_VALIDATE_INT) ?: 0;
        if ($idKeluhan < 1 || !in_array($status, ['diproses', 'selesai'], true)) {
            $_SESSION['flash_admin'] = 'Data perubahan status keluhan tidak valid.';
        } else {
            $st = $pdo->prepare("UPDATE keluhan SET status = ? WHERE id_keluhan = ?");
            $st->execute([$status, $idKeluhan]);
            $_SESSION['flash_admin'] = 'Status saran dan keluhan calon penghuni berhasil diperbarui.';
        }
        header('Location: notifikasi.php#saran-keluhan');
        exit;
    }

    $idSaran = filter_input(INPUT_POST, 'id_saran', FILTER_VALIDATE_INT) ?: 0;
    if ($idSaran < 1 || !in_array($status, ['diproses', 'selesai'], true)) {
        $_SESSION['flash_admin'] = 'Data perubahan status tidak valid.';
    } else {
        $st = $pdo->prepare("UPDATE saran_kritik SET status = ?, notifikasi_dibaca = TRUE WHERE id_saran = ?");
        $st->execute([$status, $idSaran]);
        $_SESSION['flash_admin'] = 'Status kritik/saran berhasil diperbarui.';
    }
    header('Location: notifikasi.php#kritik-saran');
    exit;
}

$pengajuan = $pdo->query(
    "SELECT ps.id_pengajuan, ps.tanggal_mulai, ps.tanggal_selesai,
            COALESCE(ph.nama, a.nama, 'Calon penghuni') AS nama,
            k.nomor_kamar
       FROM pengajuan_sewa ps
       LEFT JOIN penghuni ph ON ph.id_penghuni = ps.id_penghuni
       LEFT JOIN akun a ON a.id_penghuni = ps.id_penghuni
       LEFT JOIN kamar k ON k.id_kamar = ps.id_kamar
      WHERE ps.status = 'menunggu_persetujuan'
      ORDER BY ps.diperbarui_pada DESC NULLS LAST, ps.id_pengajuan DESC"
)->fetchAll();

$pembayaran = $pdo->query(
    "SELECT p.id_pembayaran, p.jumlah, p.tanggal_upload,
            COALESCE(ph.nama, a.nama, 'Penghuni') AS nama,
            k.nomor_kamar
       FROM pembayaran p
       LEFT JOIN pengajuan_sewa ps ON ps.id_pengajuan = p.id_pengajuan_sewa
       LEFT JOIN sewa s ON s.id_sewa = p.id_sewa
       LEFT JOIN penghuni ph ON ph.id_penghuni = COALESCE(ps.id_penghuni, s.id_penghuni)
       LEFT JOIN akun a ON a.id_penghuni = ph.id_penghuni
       LEFT JOIN kamar k ON k.id_kamar = COALESCE(ps.id_kamar, s.id_kamar)
      WHERE p.status_verifikasi = 'menunggu'
      ORDER BY p.tanggal_upload DESC, p.id_pembayaran DESC"
)->fetchAll();

$saranKritik = $pdo->query(
    "SELECT sk.id_saran, sk.jenis, sk.kategori, sk.judul, sk.isi,
            sk.tanggal_kirim, sk.status, ph.nama AS nama_penghuni
       FROM saran_kritik sk
       JOIN penghuni ph ON ph.id_penghuni = sk.id_penghuni
      WHERE sk.status = 'belum_dibaca'
      ORDER BY sk.tanggal_kirim DESC, sk.id_saran DESC"
)->fetchAll();

$keluhanCalon = $pdo->query(
    "SELECT kl.id_keluhan, kl.isi_keluhan, kl.kategori, kl.tanggal_kirim,
            kl.status, COALESCE(ph.nama, a.nama, 'Calon penghuni') AS nama_pengirim
       FROM keluhan kl
       JOIN penghuni ph ON ph.id_penghuni = kl.id_penghuni
       LEFT JOIN akun a ON a.id_penghuni = ph.id_penghuni
      WHERE kl.status = 'baru'
      ORDER BY kl.tanggal_kirim DESC, kl.id_keluhan DESC"
)->fetchAll();

function hNotif($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
$jumlahSemuaNotifikasi = count($pengajuan) + count($pembayaran) + count($saranKritik) + count($keluhanCalon);
include __DIR__ . '/../includes/header.php';
?>
<main class="admin-main notifikasi-page">
    <div class="notifikasi-heading">
        <div>
            <h1>Perlu ditangani <span><?= $jumlahSemuaNotifikasi ?></span></h1>
        </div>
        <a href="#daftar-notifikasi">Lihat semua ↓</a>
    </div>

    <?php if ($pesanAdmin !== ''): ?>
        <p class="notifikasi-flash" role="status"><?= hNotif($pesanAdmin) ?></p>
    <?php endif; ?>

    <section class="notifikasi-panel" id="daftar-notifikasi">
        <?php if ($jumlahSemuaNotifikasi === 0): ?>
            <div class="notifikasi-empty">Tidak ada notifikasi yang perlu ditangani.</div>
        <?php endif; ?>

        <?php foreach ($pengajuan as $item): ?>
            <article class="notifikasi-item">
                <div class="notifikasi-icon">📅</div>
                <div class="notifikasi-content">
                    <div class="notifikasi-title-row">
                        <strong>Pengajuan sewa menunggu persetujuan</strong>
                        <span class="notifikasi-tag">Pengajuan</span>
                    </div>
                    <p><?= hNotif($item['nama']) ?> mengajukan kamar <?= hNotif($item['nomor_kamar'] ?? '-') ?>.</p>
                    <small>Periode: <?= hNotif($item['tanggal_mulai']) ?> – <?= hNotif($item['tanggal_selesai']) ?></small>
                </div>
                <a class="notifikasi-action" href="kamar.php?tab=penghuni#pengajuan-masuk">Tinjau pengajuan</a>
            </article>
        <?php endforeach; ?>

        <?php foreach ($pembayaran as $item): ?>
            <article class="notifikasi-item">
                <div class="notifikasi-icon">💵</div>
                <div class="notifikasi-content">
                    <div class="notifikasi-title-row">
                        <strong>Pembayaran menunggu verifikasi</strong>
                        <span class="notifikasi-tag">Pembayaran</span>
                    </div>
                    <p><?= hNotif($item['nama']) ?> · Kamar <?= hNotif($item['nomor_kamar'] ?? '-') ?>.</p>
                    <small>Rp <?= hNotif(number_format((float) $item['jumlah'], 0, ',', '.')) ?> · Dikirim <?= hNotif(date('d M Y, H:i', strtotime($item['tanggal_upload']))) ?></small>
                </div>
                <a class="notifikasi-action" href="pembayaran.php">Periksa pembayaran</a>
            </article>
        <?php endforeach; ?>

        <?php foreach ($keluhanCalon as $item): ?>
            <article class="notifikasi-item" id="saran-keluhan">
                <div class="notifikasi-icon">💬</div>
                <div class="notifikasi-content">
                    <div class="notifikasi-title-row">
                        <strong>Saran dan keluhan dari calon penghuni</strong>
                        <span class="notifikasi-tag">Calon penghuni</span>
                    </div>
                    <p><?= hNotif($item['nama_pengirim']) ?> · <?= hNotif(date('d M Y, H:i', strtotime($item['tanggal_kirim']))) ?></p>
                    <small class="notifikasi-message"><?= hNotif($item['isi_keluhan']) ?></small>
                    <form method="post" class="notifikasi-form">
                        <input type="hidden" name="csrf" value="<?= hNotif(csrf_token()) ?>">
                        <input type="hidden" name="id_keluhan" value="<?= (int) $item['id_keluhan'] ?>">
                        <select name="status" aria-label="Status saran dan keluhan calon penghuni">
                            <option value="diproses">Diproses</option>
                            <option value="selesai">Selesai</option>
                        </select>
                        <button type="submit" class="notifikasi-action">Perbarui status</button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>

        <?php foreach ($saranKritik as $item): ?>
            <article class="notifikasi-item">
                <div class="notifikasi-icon">💬</div>
                <div class="notifikasi-content">
                    <div class="notifikasi-title-row">
                        <strong><?= hNotif($item['judul']) ?></strong>
                        <span class="notifikasi-tag">Kritik & saran</span>
                    </div>
                    <p><?= hNotif($item['nama_penghuni']) ?> · <?= hNotif(ucfirst($item['jenis'])) ?><?= $item['kategori'] ? ' · ' . hNotif($item['kategori']) : '' ?></p>
                    <small class="notifikasi-message"><?= hNotif($item['isi']) ?></small>
                    <form method="post" class="notifikasi-form">
                        <input type="hidden" name="csrf" value="<?= hNotif(csrf_token()) ?>">
                        <input type="hidden" name="id_saran" value="<?= (int) $item['id_saran'] ?>">
                        <select name="status" aria-label="Status kritik dan saran">
                            <option value="diproses">Diproses</option>
                            <option value="selesai">Selesai</option>
                        </select>
                        <button type="submit" class="notifikasi-action">Perbarui status</button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
</main>
<?php include __DIR__ . '/../includes/footer.php'; ?>
