
<?php
require __DIR__ . '/../database/helpers.php';
$user = require_login();
if ($user['role'] !== 'admin') {
    http_response_code(403);
    exit('Akses ditolak.');
}
$nama = $user['nama'] ?? 'Admin SIMKOS';
$pdo = db();
$pesanAdmin = $_SESSION['flash_admin'] ?? '';
unset($_SESSION['flash_admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi_pembayaran'] ?? '') !== '') {
    if (!csrf_ok()) {
        http_response_code(400);
        exit('Permintaan tidak valid.');
    }
    $idPembayaran = filter_input(INPUT_POST, 'id_pembayaran', FILTER_VALIDATE_INT) ?: 0;
    $aksiPembayaran = $_POST['aksi_pembayaran'];
    try {
        $pdo->beginTransaction();
        $idSewaBaru = 0;
        $idAkunCalon = 0;
        $st = $pdo->prepare(
            "SELECT id_pembayaran, id_sewa, id_pengajuan_sewa, status_verifikasi
               FROM pembayaran WHERE id_pembayaran = ? FOR UPDATE"
        );
        $st->execute([$idPembayaran]);
        $pembayaran = $st->fetch();
        if (!$pembayaran || $pembayaran['status_verifikasi'] !== 'menunggu') {
            throw new RuntimeException('Pembayaran sudah diproses atau tidak ditemukan.');
        }

        if ($pembayaran['id_pengajuan_sewa'] !== null) {
            $st = $pdo->prepare('SELECT * FROM pengajuan_sewa WHERE id_pengajuan = ? FOR UPDATE');
            $st->execute([$pembayaran['id_pengajuan_sewa']]);
            $pengajuanBayar = $st->fetch();
            if (!$pengajuanBayar || $pengajuanBayar['status'] !== 'menunggu_verifikasi') {
                throw new RuntimeException('Status pengajuan tidak lagi menunggu verifikasi.');
            }

            if ($aksiPembayaran === 'terima') {
                $st = $pdo->prepare('SELECT status FROM kamar WHERE id_kamar = ? FOR UPDATE');
                $st->execute([$pengajuanBayar['id_kamar']]);
                if ($st->fetchColumn() !== 'kosong') {
                    throw new RuntimeException('Kamar tidak lagi tersedia; pembayaran belum dapat diterima.');
                }
                $st = $pdo->prepare(
                    'INSERT INTO sewa (id_kamar, id_penghuni, id_pengajuan, tanggal_mulai, tanggal_selesai)
                     VALUES (?, ?, ?, ?, ?) RETURNING id_sewa'
                );
                $st->execute([
                    $pengajuanBayar['id_kamar'], $pengajuanBayar['id_penghuni'], $pengajuanBayar['id_pengajuan'],
                    $pengajuanBayar['tanggal_mulai'], $pengajuanBayar['tanggal_selesai'],
                ]);
                $idSewaBaru = (int) $st->fetchColumn();
                demo_track_insert('sewa', $idSewaBaru);
                demo_track_before_change('kamar', (int) $pengajuanBayar['id_kamar']);
                $pdo->prepare("UPDATE kamar SET status = 'terisi' WHERE id_kamar = ?")
                    ->execute([$pengajuanBayar['id_kamar']]);
                $akunSt = $pdo->prepare('SELECT id_akun FROM akun WHERE id_penghuni = ?');
                $akunSt->execute([$pengajuanBayar['id_penghuni']]);
                $idAkunCalon = (int) $akunSt->fetchColumn();
                demo_track_before_change('akun', $idAkunCalon);
                $pdo->prepare("UPDATE akun SET role = 'penghuni' WHERE id_penghuni = ?")
                    ->execute([$pengajuanBayar['id_penghuni']]);
                demo_track_before_change('pengajuan_sewa', (int) $pengajuanBayar['id_pengajuan']);
                $pdo->prepare("UPDATE pengajuan_sewa SET status = 'sewa_aktif', batas_upload_ulang = NULL, ditinjau_oleh = ?, ditinjau_pada = NOW(), notifikasi_dibaca = FALSE, diperbarui_pada = NOW() WHERE id_pengajuan = ?")
                    ->execute([(int) $user['id_akun'], $pengajuanBayar['id_pengajuan']]);
                demo_track_before_change('pembayaran', $idPembayaran);
                $pdo->prepare("UPDATE pembayaran SET status_verifikasi = 'diterima', ditinjau_pada = NOW(), notifikasi_dibaca = FALSE WHERE id_pembayaran = ?")
                    ->execute([$idPembayaran]);
                $_SESSION['flash_admin'] = 'Pembayaran diterima. Kamar dan sewa penghuni kini aktif.';
            } elseif ($aksiPembayaran === 'tolak') {
                $alasan = trim($_POST['catatan_admin'] ?? '');
                demo_track_before_change('pembayaran', $idPembayaran);
                $pdo->prepare("UPDATE pembayaran SET status_verifikasi = 'ditolak', ditinjau_pada = NOW(), notifikasi_dibaca = FALSE WHERE id_pembayaran = ?")
                    ->execute([$idPembayaran]);
                demo_track_before_change('pengajuan_sewa', (int) $pengajuanBayar['id_pengajuan']);
                $pdo->prepare("UPDATE pengajuan_sewa SET status = 'pembayaran_ditolak', batas_upload_ulang = (NOW() AT TIME ZONE 'Asia/Jakarta') + INTERVAL '30 minutes', catatan_admin = ?, ditinjau_oleh = ?, ditinjau_pada = NOW(), notifikasi_dibaca = FALSE, diperbarui_pada = NOW() WHERE id_pengajuan = ?")
                    ->execute([$alasan !== '' ? $alasan : null, (int) $user['id_akun'], $pengajuanBayar['id_pengajuan']]);
                $_SESSION['flash_admin'] = 'Pembayaran ditolak. Calon penghuni dapat mengajukan pembayaran kembali.';
            } else {
                throw new RuntimeException('Aksi pembayaran tidak dikenal.');
            }
        } else {
            if (!in_array($aksiPembayaran, ['terima', 'tolak'], true)) {
                throw new RuntimeException('Aksi pembayaran tidak dikenal.');
            }
            $statusBaru = $aksiPembayaran === 'terima' ? 'diterima' : 'ditolak';
            demo_track_before_change('pembayaran', $idPembayaran);
            if ($aksiPembayaran === 'tolak') {
                $alasan = trim($_POST['catatan_admin'] ?? '');
                $pdo->prepare('UPDATE pembayaran SET status_verifikasi = ?, catatan = ?, ditinjau_pada = NOW(), notifikasi_dibaca = FALSE WHERE id_pembayaran = ?')
                    ->execute([$statusBaru, $alasan !== '' ? $alasan : null, $idPembayaran]);
            } else {
                $pdo->prepare('UPDATE pembayaran SET status_verifikasi = ?, ditinjau_pada = NOW(), notifikasi_dibaca = FALSE WHERE id_pembayaran = ?')
                    ->execute([$statusBaru, $idPembayaran]);
            }
            $_SESSION['flash_admin'] = 'Status pembayaran penghuni berhasil diperbarui.';
        }
        $pdo->commit();
        if ($aksiPembayaran === 'terima' && !empty($pengajuanBayar) && $idSewaBaru > 0) {
            demo_preserve_rental_activation(
                (int) $pengajuanBayar['id_pengajuan'], $idPembayaran, $idSewaBaru,
                (int) $pengajuanBayar['id_kamar'], $idAkunCalon
            );
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['flash_admin'] = $e instanceof RuntimeException ? $e->getMessage() : 'Verifikasi pembayaran gagal.';
        if (!$e instanceof RuntimeException) error_log($e->getMessage());
    }
    header('Location: pembayaran.php');
    exit;
}

$jumlahMenunggu = (int) $pdo->query(
    "SELECT COUNT(*) FROM pembayaran p
      WHERE p.status_verifikasi = 'menunggu'
        AND (p.id_pengajuan_sewa IS NULL OR NOT EXISTS (
            SELECT 1 FROM pembayaran p2
             WHERE p2.id_pengajuan_sewa = p.id_pengajuan_sewa
               AND p2.id_pembayaran > p.id_pembayaran
        ))"
)->fetchColumn();
$jumlahLunasBulanIni = (int) $pdo->query("SELECT COUNT(*) FROM pembayaran WHERE status_verifikasi = 'diterima' AND tanggal_upload >= date_trunc('month', CURRENT_DATE)")->fetchColumn();
$st = $pdo->query(
    "SELECT p.id_pembayaran, p.id_sewa, p.id_pengajuan_sewa, p.jumlah, p.file_bukti, p.tanggal_upload, p.periode, p.periode_sampai, p.jumlah_bulan,
            COALESCE(ps.id_penghuni, s.id_penghuni) AS id_penghuni,
            COALESCE(ps.id_kamar, s.id_kamar) AS id_kamar,
            k.nomor_kamar AS nomor_kamar,
            COALESCE(ph.nama, a.nama, 'Penghuni') AS nama, a.email,
            p.catatan, ps.status AS status_pengajuan
       FROM pembayaran p
       LEFT JOIN pengajuan_sewa ps ON ps.id_pengajuan = p.id_pengajuan_sewa
       LEFT JOIN sewa s ON s.id_sewa = p.id_sewa
       LEFT JOIN penghuni ph ON ph.id_penghuni = COALESCE(ps.id_penghuni, s.id_penghuni)
       LEFT JOIN akun a ON a.id_penghuni = ph.id_penghuni
       LEFT JOIN kamar k ON k.id_kamar = COALESCE(ps.id_kamar, s.id_kamar)
      WHERE p.status_verifikasi = 'menunggu'
        AND (p.id_pengajuan_sewa IS NULL OR NOT EXISTS (
            SELECT 1 FROM pembayaran p2
             WHERE p2.id_pengajuan_sewa = p.id_pengajuan_sewa
               AND p2.id_pembayaran > p.id_pembayaran
        ))
      ORDER BY p.tanggal_upload, p.id_pembayaran"
);
$pembayaranMenunggu = $st->fetchAll();


/* Data laporan pembayaran: hanya pembayaran yang sudah diterima. */
$tahunSekarang = (int) date('Y');
$tahunDipilih = $tahunSekarang; // Laporan hanya tersedia untuk tahun kalender berjalan.

$bulanDipilih = trim($_GET['bulan'] ?? date('Y-m'));
if (
    !preg_match('/^\\d{4}-(0[1-9]|1[0-2])$/', $bulanDipilih)
    || substr($bulanDipilih, 0, 4) !== (string) $tahunSekarang
    || $bulanDipilih > date('Y-m')
) {
    $bulanDipilih = date('Y-m');
}

$awalBulan = $bulanDipilih . '-01';
$awalBulanBerikut = (new DateTimeImmutable($awalBulan))->modify('+1 month')->format('Y-m-d');
$awalTahun = sprintf('%04d-01-01', $tahunSekarang);
$awalTahunBerikut = sprintf('%04d-01-01', $tahunSekarang + 1);

$sqlLaporan = "SELECT p.id_pembayaran, p.jumlah, p.tanggal_upload,
                      COALESCE(ph.nama, a.nama, 'Penghuni') AS nama_penghuni,
                      k.nomor_kamar, p.status_verifikasi
                 FROM pembayaran p
                 LEFT JOIN sewa s ON s.id_sewa = p.id_sewa
                 LEFT JOIN pengajuan_sewa ps ON ps.id_pengajuan = p.id_pengajuan_sewa
                 LEFT JOIN penghuni ph ON ph.id_penghuni = COALESCE(s.id_penghuni, ps.id_penghuni)
                 LEFT JOIN akun a ON a.id_penghuni = ph.id_penghuni
                 LEFT JOIN kamar k ON k.id_kamar = COALESCE(s.id_kamar, ps.id_kamar)
                WHERE p.status_verifikasi = 'diterima'
                  AND p.tanggal_upload >= ? AND p.tanggal_upload < ?
                ORDER BY p.tanggal_upload ASC, p.id_pembayaran ASC";
$stLaporanBulan = $pdo->prepare($sqlLaporan);
$stLaporanBulan->execute([$awalBulan, $awalBulanBerikut]);
$laporanBulan = $stLaporanBulan->fetchAll();
$totalBulan = array_sum(array_map(static fn($r) => (float) $r['jumlah'], $laporanBulan));

$stLaporanTahun = $pdo->prepare($sqlLaporan);
$stLaporanTahun->execute([$awalTahun, $awalTahunBerikut]);
$laporanTahun = $stLaporanTahun->fetchAll();
$totalTahun = array_sum(array_map(static fn($r) => (float) $r['jumlah'], $laporanTahun));

$ringkasanBulanan = [];
foreach ($laporanTahun as $row) {
    $kunciBulan = date('Y-m', strtotime($row['tanggal_upload']));
    if (!isset($ringkasanBulanan[$kunciBulan])) $ringkasanBulanan[$kunciBulan] = ['total' => 0, 'jumlah' => 0];
    $ringkasanBulanan[$kunciBulan]['total'] += (float) $row['jumlah'];
    $ringkasanBulanan[$kunciBulan]['jumlah']++;
}

/* Ekspor PDF laporan status dan uang masuk penghuni per bulan. */
$jenisUnduhan = $_GET['unduh'] ?? '';
if ($jenisUnduhan === 'bulan') {
    $sqlEkspor = "WITH periode_pembayaran AS (
                      SELECT p.id_pembayaran, p.id_sewa, p.id_pengajuan_sewa,
                             p.jumlah, p.tanggal_upload, p.status_verifikasi,
                             p.periode,
                             COALESCE(
                                 p.periode_sampai,
                                 TO_CHAR(
                                     TO_DATE(p.periode || '-01', 'YYYY-MM-DD')
                                     + ((GREATEST(p.jumlah_bulan, 1) - 1) * INTERVAL '1 month'),
                                     'YYYY-MM'
                                 )
                             ) AS periode_sampai
                        FROM pembayaran p
                   )
                   SELECT ph.nama AS nama_penghuni,
                          k.nomor_kamar,
                          CASE
                              WHEN EXISTS (
                                  SELECT 1 FROM periode_pembayaran pp
                                   WHERE pp.status_verifikasi = 'diterima'
                                     AND pp.periode <= ? AND pp.periode_sampai >= ?
                                     AND (pp.id_sewa = s.id_sewa OR pp.id_pengajuan_sewa = s.id_pengajuan)
                              ) THEN 'Lunas'
                              WHEN EXISTS (
                                  SELECT 1 FROM periode_pembayaran pp
                                   WHERE pp.status_verifikasi = 'menunggu'
                                     AND pp.periode <= ? AND pp.periode_sampai >= ?
                                     AND (pp.id_sewa = s.id_sewa OR pp.id_pengajuan_sewa = s.id_pengajuan)
                              ) THEN 'Menunggu verifikasi'
                              WHEN EXISTS (
                                  SELECT 1 FROM periode_pembayaran pp
                                   WHERE pp.status_verifikasi = 'ditolak'
                                     AND pp.periode <= ? AND pp.periode_sampai >= ?
                                     AND (pp.id_sewa = s.id_sewa OR pp.id_pengajuan_sewa = s.id_pengajuan)
                              ) THEN 'Ditolak'
                              ELSE 'Belum bayar'
                          END AS status_pembayaran,
                          COALESCE((
                              SELECT SUM(pp.jumlah)
                                FROM periode_pembayaran pp
                               WHERE pp.status_verifikasi = 'diterima'
                                 AND pp.tanggal_upload >= ? AND pp.tanggal_upload < ?
                                 AND (pp.id_sewa = s.id_sewa OR pp.id_pengajuan_sewa = s.id_pengajuan)
                          ), 0) AS uang_masuk
                     FROM sewa s
                     JOIN penghuni ph ON ph.id_penghuni = s.id_penghuni
                     JOIN kamar k ON k.id_kamar = s.id_kamar
                    WHERE s.tanggal_mulai < ?
                      AND (s.tanggal_selesai IS NULL OR s.tanggal_selesai >= ?)
                       OR EXISTS (
                           SELECT 1 FROM periode_pembayaran pp
                            WHERE pp.status_verifikasi = 'diterima'
                              AND pp.tanggal_upload >= ? AND pp.tanggal_upload < ?
                              AND (pp.id_sewa = s.id_sewa OR pp.id_pengajuan_sewa = s.id_pengajuan)
                       )
                    ORDER BY k.nomor_kamar, ph.nama";
    $stEkspor = $pdo->prepare($sqlEkspor);
    $stEkspor->execute([
        $bulanDipilih, $bulanDipilih,
        $bulanDipilih, $bulanDipilih,
        $bulanDipilih, $bulanDipilih,
        $awalBulan, $awalBulanBerikut,
        $awalBulanBerikut, $awalBulan,
        $awalBulan, $awalBulanBerikut,
    ]);
    $rowsEkspor = $stEkspor->fetchAll();
    $totalEkspor = array_sum(array_map(static fn($row) => (float) $row['uang_masuk'], $rowsEkspor));
    foreach ($rowsEkspor as &$rowEkspor) {
        $rowEkspor['uang_masuk_label'] = 'Rp ' . number_format((float) $rowEkspor['uang_masuk'], 0, ',', '.');
    }
    unset($rowEkspor);

    require_once __DIR__ . '/../includes/payment_report_pdf.php';
    $pdf = simkosPaymentReportPdf($rowsEkspor, $totalEkspor, $bulanDipilihLabel ?? date('F Y', strtotime($awalBulan)));
    $namaFile = 'laporan-pembayaran-' . $bulanDipilih . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $namaFile . '"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

$tabAktif = ($_GET['tab'] ?? '') === 'laporan' ? 'laporan-pembayaran' : 'verifikasi';

$halamanAktif = 'pembayaran';

include __DIR__ . '/../includes/header.php';
?>

<main class="admin-main">

    <!-- HALAMAN PEMBAYARAN -->
    <section id="pembayaran" class="page-section active">

        <!-- NAVIGASI TAB -->
        <div class="tabs">
            <button
                class="tab-button <?= $tabAktif === 'verifikasi' ? 'active' : '' ?>"
                type="button"
                data-tab="verifikasi"
            >
                Verifikasi
            </button>

            <button
                class="tab-button <?= $tabAktif === 'laporan-pembayaran' ? 'active' : '' ?>"
                type="button"
                data-tab="laporan-pembayaran"
            >
                Laporan
            </button>
        </div>

        <!-- TAB VERIFIKASI -->
        <div id="verifikasi" class="payment-tab" <?= $tabAktif !== 'verifikasi' ? 'hidden' : '' ?>>

            <!-- STATISTIK VERIFIKASI -->
            <div class="stats-grid">

                <article class="stat-card">
                    <span class="stat-number"><?= $jumlahLunasBulanIni ?></span>
                    <span class="stat-label">Lunas Bulan Ini</span>
                </article>

                <article class="stat-card">
                    <span class="stat-number"><?= $jumlahMenunggu ?></span>
                    <span class="stat-label">Menunggu Verifikasi</span>
                </article>

            </div>

            <!-- AKTIVITAS TERBARU -->
            <section class="panel payment-activity-panel">
                <h2 class="section-title">Aktivitas Terbaru</h2>
                <p class="item-description">Ringkasan pembayaran yang menunggu verifikasi.</p>
                <?php if (!$pembayaranMenunggu): ?>
                    <p class="item-description">Belum ada aktivitas pembayaran.</p>
                <?php else: ?>
                    <?php foreach (array_slice($pembayaranMenunggu, 0, 3) as $aktivitas): ?>
                        <div class="activity-item">
                            <div><strong><?= h($aktivitas['nama']) ?></strong><span class="item-description"><?= h($aktivitas['tanggal_upload'] ?? '-') ?></span></div>
                            <span class="status pending">Menunggu verifikasi</span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>

            <!-- DAFTAR PEMBAYARAN -->
            <div class="payment-list">

                <?php if ($pesanAdmin): ?><p class="admin-feedback" role="status"><?= h($pesanAdmin) ?></p><?php endif; ?>
                <?php if (!$pembayaranMenunggu): ?><p class="item-description">Belum ada pembayaran yang perlu diverifikasi.</p><?php endif; ?>
                <?php foreach ($pembayaranMenunggu as $item): ?>
                    <article class="admin-record-card">
                        <div><strong><?= h($item['nama']) ?> · Kamar <?= h($item['nomor_kamar'] ?? '-') ?></strong><small><?= h($item['email'] ?? '') ?></small></div>
                        <p>Periode: <?= h($item['periode'] ?? '-') ?><?= !empty($item['periode_sampai']) && $item['periode_sampai'] !== $item['periode'] ? ' sampai ' . h($item['periode_sampai']) : '' ?> (<?= (int) ($item['jumlah_bulan'] ?? 1) ?> bulan)</p>
                        <p>Nominal: Rp <?= h(number_format((float) $item['jumlah'], 0, ',', '.')) ?></p>
                        <p>Tanggal unggah: <?= h($item['tanggal_upload'] ?? '-') ?></p>
                        <?php if (!empty($item['file_bukti'])): ?>
                            <div class="payment-proof-preview">
                                <a href="<?= !empty($item['id_sewa']) ? '../penghuni/uploads/' : '../calon_penghuni/uploads/' ?><?= rawurlencode(basename($item['file_bukti'])) ?>" target="_blank" rel="noopener">
                                    <img
                                        src="<?= !empty($item['id_sewa']) ? '../penghuni/uploads/' : '../calon_penghuni/uploads/' ?><?= rawurlencode(basename($item['file_bukti'])) ?>"
                                        alt="Bukti pembayaran dari <?= h($item['nama']) ?>"
                                        class="payment-proof-image"
                                    >
                                </a>
                                <small>Klik gambar untuk melihat ukuran penuh.</small>
                            </div>
                        <?php else: ?>
                            <small>Tidak ada file bukti (simulasi).</small>
                        <?php endif; ?>
                        <form method="post" class="admin-application-actions">
                            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="id_pembayaran" value="<?= (int) $item['id_pembayaran'] ?>">
                            <button class="btn-primary" name="aksi_pembayaran" value="terima">Verifikasi / Terima</button>
                            <input type="text" name="catatan_admin" maxlength="500" placeholder="Alasan penolakan (opsional)">
                            <button class="btn-secondary" name="aksi_pembayaran" value="tolak">Tolak</button>
                        </form>
                    </article>
                <?php endforeach; ?>

            </div>

        </div>

        <!-- TAB LAPORAN PEMBAYARAN -->
        <div id="laporan-pembayaran" class="payment-tab" <?= $tabAktif !== 'laporan-pembayaran' ? 'hidden' : '' ?>>
            <?php
                $bulanAwalObj = new DateTimeImmutable($awalBulan);
                $bulanSebelumnya = $bulanAwalObj->modify('-1 month');
                $bulanBerikutnya = $bulanAwalObj->modify('+1 month');
                $bulanSebelumnyaTersedia = $bulanSebelumnya->format('Y') === (string) $tahunSekarang;
                $bulanBerikutnyaTersedia = $bulanBerikutnya->format('Y-m') <= date('Y-m');
                $bulanDipilihLabel = date('F Y', strtotime($awalBulan));
            ?>
            <div class="month-picker-container">
                <div class="month-navigation">
                    <?php if ($bulanSebelumnyaTersedia): ?>
                        <a class="month-arrow" href="?tab=laporan&amp;bulan=<?= h($bulanSebelumnya->format('Y-m')) ?>#laporan-pembayaran" aria-label="Bulan sebelumnya">&#8249;</a>
                    <?php else: ?>
                        <span class="month-arrow disabled" aria-disabled="true">&#8249;</span>
                    <?php endif; ?>
                    <span class="month-selector"><span aria-hidden="true">▦</span><?= h($bulanDipilihLabel) ?></span>
                    <?php if ($bulanBerikutnyaTersedia): ?>
                        <a class="month-arrow" href="?tab=laporan&amp;bulan=<?= h($bulanBerikutnya->format('Y-m')) ?>#laporan-pembayaran" aria-label="Bulan berikutnya">&#8250;</a>
                    <?php else: ?>
                        <span class="month-arrow disabled" aria-disabled="true">&#8250;</span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="stats-grid report-stats">
                <article class="stat-card">
                    <span class="stat-number">Rp <?= h(number_format($totalBulan / 1000000, 2, ',', '.')) ?>jt</span>
                    <span class="stat-label">Pendapatan diterima</span>
                </article>
                <article class="stat-card">
                    <span class="stat-number"><?= count($laporanBulan) ?></span>
                    <span class="stat-label">Lunas</span>
                </article>
            </div>

            <a id="downloadReport" class="action-button report-download" href="pembayaran.php?tab=laporan&amp;unduh=bulan&amp;bulan=<?= h($bulanDipilih) ?>">Unduh Laporan</a>

            <section class="payment-report-panel">
                <div class="payment-report-list">
                    <?php if (!$laporanBulan): ?>
                        <p class="payment-report-empty">Belum ada data pembayaran pada <?= h($bulanDipilihLabel) ?>.</p>
                    <?php else: ?>
                        <?php foreach ($laporanBulan as $row): ?>
                            <article class="payment-report-row">
                                <div class="payment-report-resident">
                                    <strong><?= h($row['nama_penghuni']) ?></strong>
                                    <small><?= h($row['nomor_kamar'] ?? 'Kamar -') ?></small>
                                </div>
                                <div class="payment-report-detail">
                                    <span class="payment-status paid">Lunas</span>
                                    <span class="payment-report-amount">Rp <?= h(number_format((float) $row['jumlah'], 0, ',', '.')) ?></span>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <section class="previous-report-section">
                <h2>Laporan Bulan Sebelumnya</h2>
                <div class="previous-report-list">
                    <?php
                    $bulanSebelumnyaTersediaList = array_reverse($ringkasanBulanan, true);
                    $jumlahBulanSebelumnya = 0;
                    foreach ($bulanSebelumnyaTersediaList as $bulan => $ringkasan):
                        // Riwayat hanya boleh berisi bulan sebelum periode yang sedang dibuka.
                        if ($bulan >= $bulanDipilih) continue;
                        $jumlahBulanSebelumnya++;
                    ?>
                        <a class="previous-report-card" href="pembayaran.php?tab=laporan&amp;bulan=<?= h($bulan) ?>#laporan-pembayaran">
                            <div>
                                <strong><?= h(date('F Y', strtotime($bulan . '-01'))) ?></strong>
                                <span><?= (int) $ringkasan['jumlah'] ?> kamar lunas</span>
                            </div>
                            <div class="previous-report-total">
                                <strong>Rp <?= h(number_format($ringkasan['total'], 0, ',', '.')) ?></strong>
                                <span aria-hidden="true">&#8250;</span>
                            </div>
                        </a>
                    <?php endforeach; ?>
                    <?php if ($jumlahBulanSebelumnya === 0): ?>
                        <p class="previous-report-empty">Belum ada riwayat pembayaran sebelum bulan ini.</p>
                    <?php endif; ?>
                </div>
            </section>
        </div>
        </div>

    </section>

</main>

<?php include __DIR__ . '/../includes/footer.php'; ?>
