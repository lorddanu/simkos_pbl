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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi_masukan'])) {
    if (!csrf_ok()) { http_response_code(400); exit('Permintaan tidak valid.'); }
    $aksi = $_POST['aksi_masukan'];
    $tipe = $_POST['tipe_masukan'] ?? '';
    $id = filter_input(INPUT_POST, 'id_masukan', FILTER_VALIDATE_INT) ?: 0;
    $tabel = $tipe === 'keluhan' ? 'keluhan' : ($tipe === 'saran' ? 'saran_kritik' : '');
    $kolom = $tipe === 'keluhan' ? 'id_keluhan' : 'id_saran';
    if (!$tabel || $id < 1) {
        $_SESSION['flash_admin'] = 'Data masukan tidak valid.';
    } elseif ($aksi === 'balas') {
        $isiBalasan = trim($_POST['isi_balasan'] ?? '');
        if ($isiBalasan === '') {
            $_SESSION['flash_admin'] = 'Balasan tidak boleh kosong.';
        } else {
            $cek = $pdo->prepare("SELECT {$kolom} FROM {$tabel} WHERE {$kolom} = ?");
            $cek->execute([$id]);
            if ($cek->fetchColumn()) {
                $ins = $pdo->prepare("INSERT INTO balasan_masukan ({$kolom}, id_admin, isi_balasan) VALUES (?, ?, ?)");
                $ins->execute([$id, (int) $user['id_akun'], $isiBalasan]);
                $_SESSION['flash_admin'] = 'Balasan berhasil dikirim kepada pengirim masukan.';
            } else { $_SESSION['flash_admin'] = 'Masukan tidak ditemukan.'; }
        }
    } elseif ($aksi === 'dibaca') {
        $up = $pdo->prepare("UPDATE {$tabel} SET notifikasi_dibaca = TRUE WHERE {$kolom} = ?");
        $up->execute([$id]);
        $_SESSION['flash_admin'] = 'Notifikasi ditandai sudah dibaca.';
    } elseif ($aksi === 'status') {
        $status = $_POST['status'] ?? '';
        if (!in_array($status, ['diproses', 'selesai'], true)) {
            $_SESSION['flash_admin'] = 'Status masukan tidak valid.';
        } else {
            $up = $pdo->prepare("UPDATE {$tabel} SET status = ? WHERE {$kolom} = ?");
            $up->execute([$status, $id]);
            $_SESSION['flash_admin'] = 'Status masukan berhasil diperbarui.';
        }
    }
    header('Location: notifikasi.php#daftar-notifikasi');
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
      WHERE sk.status <> 'selesai'
      ORDER BY sk.tanggal_kirim DESC, sk.id_saran DESC"
)->fetchAll();

$keluhanCalon = $pdo->query(
    "SELECT kl.id_keluhan, kl.isi_keluhan, kl.kategori, kl.tanggal_kirim,
            kl.status, COALESCE(ph.nama, a.nama, 'Calon penghuni') AS nama_pengirim
       FROM keluhan kl
       JOIN penghuni ph ON ph.id_penghuni = kl.id_penghuni
       LEFT JOIN akun a ON a.id_penghuni = ph.id_penghuni
      WHERE kl.status <> 'selesai'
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
            <article class="notifikasi-item">
                <div class="notifikasi-icon">💬</div>
                <div class="notifikasi-content">
                    <div class="notifikasi-title-row">
                        <strong>Saran dan keluhan dari calon penghuni</strong>
                        <span class="notifikasi-tag">Calon penghuni</span>
                    </div>
                    <p><?= hNotif($item['nama_pengirim']) ?> · <?= hNotif(date('d M Y, H:i', strtotime($item['tanggal_kirim']))) ?></p>
                    <small class="notifikasi-message"><?= hNotif($item['isi_keluhan']) ?></small>
                    <div class="notifikasi-form">
                        <details class="notifikasi-reply">
                            <summary class="notifikasi-action">Balas</summary>
                            <form method="post">
                                <input type="hidden" name="csrf" value="<?= hNotif(csrf_token()) ?>">
                                <input type="hidden" name="aksi_masukan" value="balas">
                                <input type="hidden" name="tipe_masukan" value="keluhan">
                                <input type="hidden" name="id_masukan" value="<?= (int) $item['id_keluhan'] ?>">
                                <textarea name="isi_balasan" rows="3" required placeholder="Tulis balasan untuk calon penghuni..."></textarea>
                                <button type="submit" class="notifikasi-action">Kirim Balasan</button>
                            </form>
                        </details>
                        <form method="post">
                            <input type="hidden" name="csrf" value="<?= hNotif(csrf_token()) ?>">
                            <input type="hidden" name="aksi_masukan" value="dibaca">
                            <input type="hidden" name="tipe_masukan" value="keluhan">
                            <input type="hidden" name="id_masukan" value="<?= (int) $item['id_keluhan'] ?>">
                            <button type="submit" class="notifikasi-action">Tandai Dibaca</button>
                        </form>
                        <form method="post">
                            <input type="hidden" name="csrf" value="<?= hNotif(csrf_token()) ?>">
                            <input type="hidden" name="aksi_masukan" value="status">
                            <input type="hidden" name="tipe_masukan" value="keluhan">
                            <input type="hidden" name="id_masukan" value="<?= (int) $item['id_keluhan'] ?>">
                            <select name="status"><option value="diproses">Diproses</option><option value="selesai">Selesai</option></select>
                            <button type="submit" class="notifikasi-action">Perbarui Status</button>
                        </form>
                    </div>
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
                    <div class="notifikasi-form">
                        <details class="notifikasi-reply">
                            <summary class="notifikasi-action">Balas</summary>
                            <form method="post">
                                <input type="hidden" name="csrf" value="<?= hNotif(csrf_token()) ?>">
                                <input type="hidden" name="aksi_masukan" value="balas">
                                <input type="hidden" name="tipe_masukan" value="saran">
                                <input type="hidden" name="id_masukan" value="<?= (int) $item['id_saran'] ?>">
                                <textarea name="isi_balasan" rows="3" required placeholder="Tulis balasan untuk penghuni..."></textarea>
                                <button type="submit" class="notifikasi-action">Kirim Balasan</button>
                            </form>
                        </details>
                        <form method="post">
                            <input type="hidden" name="csrf" value="<?= hNotif(csrf_token()) ?>">
                            <input type="hidden" name="aksi_masukan" value="dibaca">
                            <input type="hidden" name="tipe_masukan" value="saran">
                            <input type="hidden" name="id_masukan" value="<?= (int) $item['id_saran'] ?>">
                            <button type="submit" class="notifikasi-action">Tandai Dibaca</button>
                        </form>
                        <form method="post">
                            <input type="hidden" name="csrf" value="<?= hNotif(csrf_token()) ?>">
                            <input type="hidden" name="aksi_masukan" value="status">
                            <input type="hidden" name="tipe_masukan" value="saran">
                            <input type="hidden" name="id_masukan" value="<?= (int) $item['id_saran'] ?>">
                            <select name="status"><option value="diproses">Diproses</option><option value="selesai">Selesai</option></select>
                            <button type="submit" class="notifikasi-action">Perbarui Status</button>
                        </form>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
</main>
<?php include __DIR__ . '/../includes/footer.php'; ?>
