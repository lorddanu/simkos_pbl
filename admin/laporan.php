<?php
require __DIR__ . '/../database/helpers.php';
$user = require_login();
if ($user['role'] !== 'admin') {
    http_response_code(403);
    exit('Akses ditolak.');
}

$pdo = db();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        http_response_code(400);
        exit('Permintaan tidak valid.');
    }
    $idSaran = filter_input(INPUT_POST, 'id_saran', FILTER_VALIDATE_INT);
    $aksi = $_POST['aksi'] ?? '';

    if ($idSaran && $aksi === 'balas') {
        $isiBalasan = trim($_POST['isi_balasan'] ?? '');
        if ($isiBalasan === '') {
            $error = 'Balasan tidak boleh kosong.';
        } else {
            $pdo->beginTransaction();
            try {
                $cek = $pdo->prepare("SELECT id_saran, status FROM saran_kritik WHERE id_saran = ? FOR UPDATE");
                $cek->execute([$idSaran]);
                $saran = $cek->fetch();
                if ($saran && $saran['status'] === 'belum_dibaca') {
                    $st = $pdo->prepare(
                        'INSERT INTO balasan_masukan (id_saran, id_admin, isi_balasan) VALUES (?, ?, ?) RETURNING id_balasan'
                    );
                    $st->execute([$idSaran, (int) $user['id_akun'], $isiBalasan]);
                    demo_track_insert('balasan_masukan', (int) $st->fetchColumn());
                    $pdo->commit();
                    header('Location: laporan.php');
                    exit;
                }
                $pdo->rollBack();
                $error = $saran ? 'Laporan ini sudah ditangani.' : 'Masukan tidak ditemukan.';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        }
    } elseif ($idSaran && $aksi === 'dibaca') {
        demo_track_before_change('saran_kritik', $idSaran);
        $st = $pdo->prepare("UPDATE saran_kritik SET status = 'diproses', notifikasi_dibaca = TRUE WHERE id_saran = ? AND status = 'belum_dibaca'");
        $st->execute([$idSaran]);
        header('Location: laporan.php');
        exit;
    } elseif ($idSaran && $aksi === 'status') {
        $status = $_POST['status'] ?? '';
        if (in_array($status, ['diproses', 'selesai'], true)) {
            $st = $pdo->prepare('UPDATE saran_kritik SET status = ? WHERE id_saran = ?');
            $st->execute([$status, $idSaran]);
            header('Location: laporan.php');
            exit;
        }
        $error = 'Data perubahan status tidak valid.';
    } else {
        $error = 'Data perubahan status tidak valid.';
    }
}

$jumlahBelumDibaca = (int) $pdo->query("SELECT COUNT(*) FROM saran_kritik WHERE status = 'belum_dibaca'")->fetchColumn();
$totalBulanIni = (int) $pdo->query("SELECT COUNT(*) FROM saran_kritik WHERE tanggal_kirim >= date_trunc('month', CURRENT_DATE)")->fetchColumn();
$laporan = $pdo->query(
    "SELECT sk.id_saran, sk.jenis, sk.judul, sk.kategori, sk.isi, sk.tanggal_kirim, sk.status,
            p.nama, p.kontak, k.nomor_kamar
       FROM saran_kritik sk
       JOIN penghuni p ON p.id_penghuni = sk.id_penghuni
       LEFT JOIN LATERAL (
           SELECT kamar.nomor_kamar
             FROM sewa
             JOIN kamar ON kamar.id_kamar = sewa.id_kamar
            WHERE sewa.id_penghuni = p.id_penghuni
            ORDER BY sewa.tanggal_mulai DESC
            LIMIT 1
       ) k ON TRUE
      ORDER BY sk.tanggal_kirim DESC, sk.id_saran DESC"
)->fetchAll();

$halamanAktif = 'laporan';
include __DIR__ . '/../includes/header.php';
?>


<main class="admin-main laporan-page">
    <section id="laporan" class="page-section active">
        <h1 class="page-title">Saran dan Kritik Admin</h1>
        <?php if ($error): ?><p class="admin-feedback"><?= h($error) ?></p><?php endif; ?>

        <div class="laporan-content">
            <div class="laporan-statistik">
                <article class="laporan-stat-card">
                    <strong><?= $jumlahBelumDibaca ?></strong>
                    <span>Belum dibaca</span>
                </article>
                <article class="laporan-stat-card">
                    <strong><?= $totalBulanIni ?></strong>
                    <span>Total bulan ini</span>
                </article>
            </div>

            <div class="laporan-daftar">
                <?php if (!$laporan): ?>
                    <p class="item-description">Belum ada saran atau kritik dari penghuni.</p>
                <?php else: ?>
                    <?php foreach ($laporan as $item): ?>
                        <?php
                            $statusLabel = match ($item['status']) {
                                'belum_dibaca' => 'Baru',
                                'diproses' => 'Dibaca',
                                'selesai' => 'Selesai',
                                default => ucfirst(str_replace('_', ' ', $item['status']))
                            };
                            $kategoriClass = match ($item['kategori']) {
                                'Pelayanan Admin' => 'kategori-pelayanan',
                                'Kebersihan' => 'kategori-kebersihan',
                                'Lainnya' => 'kategori-lainnya',
                                default => 'kategori-fasilitas'
                            };
                        ?>
                        <article class="laporan-card">
                            <div class="laporan-card-header">
                                <div class="laporan-identitas">
                                    <strong><?= h($item['nama']) ?><?= $item['nomor_kamar'] ? ' • ' . h($item['nomor_kamar']) : '' ?></strong>
                                    <small><?= h(date('j M Y', strtotime($item['tanggal_kirim']))) ?></small>
                                </div>
                                <span class="laporan-status <?= $item['status'] === 'belum_dibaca' ? 'status-baru' : ($item['status'] === 'selesai' ? 'status-selesai' : 'status-dibaca') ?>"><?= h($statusLabel) ?></span>
                            </div>

                            <div class="laporan-pesan">
                                <span class="laporan-kategori <?= $kategoriClass ?>"><?= h($item['kategori'] ?: 'Lainnya') ?></span>
                                <p><?= $item['isi'] !== '' ? nl2br(h($item['isi'])) : 'Tidak ada catatan tambahan.' ?></p>
                            </div>

                            <?php if (!empty($item['kontak'])): ?>
                                <small class="laporan-kontak">Kontak: <?= h($item['kontak']) ?></small>
                            <?php endif; ?>

                            <div class="laporan-actions">
                                <?php if ($item['status'] === 'belum_dibaca'): ?>
                                    <details class="laporan-reply">
                                      <summary class="laporan-btn btn-balas">Balas</summary>
                                      <form method="post" class="laporan-reply-form">
                                        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                                        <input type="hidden" name="id_saran" value="<?= (int) $item['id_saran'] ?>">
                                        <input type="hidden" name="aksi" value="balas">
                                        <textarea name="isi_balasan" rows="3" required placeholder="Tulis balasan untuk penghuni..."></textarea>
                                        <button class="laporan-btn btn-balas" type="submit">Kirim Balasan</button>
                                      </form>
                                    </details>
                                    <form method="post">
                                        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                                        <input type="hidden" name="id_saran" value="<?= (int) $item['id_saran'] ?>">
                                        <input type="hidden" name="aksi" value="dibaca">
                                        <button class="laporan-btn btn-dibaca" type="submit">Tandai Dibaca</button>
                                    </form>
                                <?php endif; ?>
                            </div>

                            <?php
                                $stBalasan = $pdo->prepare(
                                    'SELECT bm.isi_balasan, bm.tanggal_balasan, a.nama AS nama_admin
                                       FROM balasan_masukan bm
                                       JOIN akun a ON a.id_akun = bm.id_admin
                                      WHERE bm.id_saran = ?
                                      ORDER BY bm.tanggal_balasan ASC'
                                );
                                $stBalasan->execute([$item['id_saran']]);
                                $balasanItem = $stBalasan->fetchAll();
                            ?>
                            <?php foreach ($balasanItem as $balasan): ?>
                                <div class="laporan-admin-reply">
                                    <b>Balasan Admin</b>
                                    <p><?= nl2br(h($balasan['isi_balasan'])) ?></p>
                                    <small><?= h(date('j M Y H:i', strtotime($balasan['tanggal_balasan']))) ?></small>
                                </div>
                            <?php endforeach; ?>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </section>
</main>

<?php include __DIR__ . '/../includes/footer.php'; ?>
