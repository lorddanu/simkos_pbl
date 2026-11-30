<?php
require __DIR__ . '/../database/helpers.php';
$user = require_login();
if (($user['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Akses ditolak.');
}
$pdo = db();
$halamanAktif = 'saran-kritik';
$pesanAdmin = $_SESSION['flash_admin'] ?? '';
unset($_SESSION['flash_admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        http_response_code(400);
        exit('Permintaan tidak valid.');
    }
    $idSaran = filter_input(INPUT_POST, 'id_saran', FILTER_VALIDATE_INT) ?: 0;
    $status = $_POST['status'] ?? '';
    if ($idSaran < 1 || !in_array($status, ['diproses', 'selesai'], true)) {
        $_SESSION['flash_admin'] = 'Data perubahan status tidak valid.';
    } else {
        $st = $pdo->prepare("UPDATE saran_kritik SET status = ?, notifikasi_dibaca = TRUE WHERE id_saran = ?");
        $st->execute([$status, $idSaran]);
        $_SESSION['flash_admin'] = $st->rowCount() ? 'Status kritik/saran berhasil diperbarui.' : 'Tidak ada perubahan status.';
    }
    header('Location: saran_kritik.php');
    exit;
}

$st = $pdo->query(
    "SELECT sk.id_saran, sk.jenis, sk.kategori, sk.judul, sk.isi,
            sk.tanggal_kirim, sk.status, ph.nama AS nama_penghuni
       FROM saran_kritik sk
       JOIN penghuni ph ON ph.id_penghuni = sk.id_penghuni
      ORDER BY CASE WHEN sk.status = 'belum_dibaca' THEN 0 ELSE 1 END,
               sk.tanggal_kirim DESC, sk.id_saran DESC"
);
$daftarSaran = $st->fetchAll();
function hSaran($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
include __DIR__ . '/../includes/header.php';
?>
<main class="admin-main" style="max-width:1100px;margin:32px auto;padding:0 20px;">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:22px;">
        <div>
            <h1>Kritik dan Saran</h1>
            <p>Pesan dan masukan yang dikirim oleh penghuni.</p>
        </div>
        <a class="action-button" href="dashboard.php">Kembali ke Dashboard</a>
    </div>

    <?php if ($pesanAdmin !== ''): ?>
        <p role="status" style="padding:12px 16px;background:#eef7ee;border-radius:8px;"><?= hSaran($pesanAdmin) ?></p>
    <?php endif; ?>

    <?php if (!$daftarSaran): ?>
        <section class="payment-report-panel" style="padding:24px;">
            <p>Belum ada kritik atau saran yang masuk.</p>
        </section>
    <?php else: ?>
        <div style="display:grid;gap:16px;">
        <?php foreach ($daftarSaran as $item): ?>
            <article class="payment-report-panel" style="padding:20px;">
                <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;">
                    <div>
                        <strong><?= hSaran($item['judul']) ?></strong>
                        <p style="margin:6px 0;color:#666;">
                            <?= hSaran($item['nama_penghuni']) ?> ·
                            <?= hSaran(ucfirst($item['jenis'])) ?>
                            <?= $item['kategori'] ? ' · ' . hSaran($item['kategori']) : '' ?>
                        </p>
                    </div>
                    <span class="payment-status <?= $item['status'] === 'selesai' ? 'paid' : '' ?>">
                        <?= hSaran(str_replace('_', ' ', ucfirst($item['status']))) ?>
                    </span>
                </div>
                <p style="white-space:pre-wrap;line-height:1.6;"><?= hSaran($item['isi']) ?></p>
                <small style="color:#777;">Dikirim: <?= hSaran(date('d-m-Y H:i', strtotime($item['tanggal_kirim']))) ?></small>
                <form method="post" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-top:16px;">
                    <input type="hidden" name="csrf" value="<?= hSaran(csrf_token()) ?>">
                    <input type="hidden" name="id_saran" value="<?= (int) $item['id_saran'] ?>">
                    <label for="status-<?= (int) $item['id_saran'] ?>">Perbarui status:</label>
                    <select id="status-<?= (int) $item['id_saran'] ?>" name="status">
                        <option value="diproses" <?= $item['status'] === 'diproses' ? 'selected' : '' ?>>Diproses</option>
                        <option value="selesai" <?= $item['status'] === 'selesai' ? 'selected' : '' ?>>Selesai</option>
                    </select>
                    <button type="submit" class="action-button">Simpan</button>
                </form>
            </article>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/../includes/footer.php'; ?>
