<?php
require __DIR__ . '/../database/helpers.php';

$user = require_login();
if ($user['role'] !== 'admin') {
    http_response_code(403);
    exit('Akses ditolak. Halaman ini hanya untuk admin.');
}

$pdo = db();
$halamanAktif = 'data';
$idPenghuni = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$idPenghuni || $idPenghuni < 1) {
    http_response_code(400);
    exit('ID penghuni tidak valid.');
}

function kembaliKePenghuni(int $id): never
{
    header('Location: penghuni.php?id=' . $id);
    exit;
}

$pesan = $_SESSION['flash_penghuni'] ?? '';
unset($_SESSION['flash_penghuni']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        http_response_code(400);
        exit('Permintaan tidak valid.');
    }

    if (isset($_POST['aksi_ubah_penghuni'])) {
        $nama = trim($_POST['nama'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $kontak = trim($_POST['kontak'] ?? '');
        $idKamarBaru = filter_var($_POST['id_kamar'] ?? null, FILTER_VALIDATE_INT);
        $tanggalMulai = trim($_POST['tanggal_mulai'] ?? '');

        if ($nama === '' || mb_strlen($nama) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            mb_strlen($email) > 100 || mb_strlen($kontak) > 20) {
            $_SESSION['flash_penghuni'] = 'Periksa kembali nama, email, dan nomor handphone.';
            kembaliKePenghuni($idPenghuni);
        }

        try {
            $pdo->beginTransaction();

            $st = $pdo->prepare(
                'SELECT p.id_penghuni, s.id_sewa, s.id_kamar, s.tanggal_mulai
                   FROM penghuni p
                   LEFT JOIN LATERAL (
                       SELECT id_sewa, id_kamar, tanggal_mulai
                         FROM sewa
                        WHERE id_penghuni = p.id_penghuni
                          AND (tanggal_selesai IS NULL OR tanggal_selesai >= CURRENT_DATE)
                        ORDER BY tanggal_mulai DESC
                        LIMIT 1
                   ) s ON TRUE
                  WHERE p.id_penghuni = ?
                  FOR UPDATE OF p'
            );
            $st->execute([$idPenghuni]);
            $dataLama = $st->fetch();

            if (!$dataLama) {
                throw new RuntimeException('Data penghuni tidak ditemukan.');
            }
            $pdo->prepare(
                "UPDATE penghuni p
                    SET nama = ?, kontak = ?,
                        status = CASE
                            WHEN EXISTS (
                                SELECT 1 FROM sewa s
                                 WHERE s.id_penghuni = p.id_penghuni
                                   AND (s.tanggal_selesai IS NULL OR s.tanggal_selesai >= CURRENT_DATE)
                            ) THEN 'aktif'
                            ELSE 'nonaktif'
                        END
                  WHERE p.id_penghuni = ?"
            )->execute([$nama, $kontak !== '' ? $kontak : null, $idPenghuni]);

            $pdo->prepare('UPDATE akun SET nama = ?, email = ? WHERE id_penghuni = ?')
                ->execute([$nama, $email, $idPenghuni]);

            // Jika penghuni sudah tidak aktif, hanya data profil yang dapat diubah.
            if ($dataLama['id_sewa']) {
                $tanggalValid = DateTime::createFromFormat('!Y-m-d', $tanggalMulai);
                $hariIni = new DateTime('today');
                if (!$idKamarBaru || !$tanggalValid || $tanggalValid->format('Y-m-d') !== $tanggalMulai || $tanggalValid > $hariIni) {
                    throw new RuntimeException('Pilih kamar dan tanggal mulai sewa yang valid.');
                }

                $idKamarLama = (int) $dataLama['id_kamar'];
                $idSewaAktif = (int) $dataLama['id_sewa'];

                if ($idKamarBaru !== $idKamarLama) {
                if ($tanggalMulai <= $dataLama['tanggal_mulai']) {
                    throw new RuntimeException('Jika pindah kamar, tanggal mulai sewa baru harus setelah tanggal mulai sewa sebelumnya agar riwayat lama tetap tersimpan.');
                }

                $cekKamar = $pdo->prepare(
                    "SELECT k.status,
                            (SELECT COUNT(*) FROM sewa s
                              WHERE s.id_kamar = k.id_kamar
                                AND (s.tanggal_selesai IS NULL OR s.tanggal_selesai >= CURRENT_DATE)) AS sedang_ditempati,
                            (SELECT COUNT(*) FROM pengajuan_sewa ps
                              WHERE ps.id_kamar = k.id_kamar
                                AND ps.status IN ('menunggu_persetujuan', 'menunggu_pembayaran', 'menunggu_verifikasi', 'pembayaran_ditolak')) AS ada_pengajuan
                       FROM kamar k
                      WHERE k.id_kamar = ?
                      FOR UPDATE OF k"
                );
                $cekKamar->execute([$idKamarBaru]);
                $kamarTujuan = $cekKamar->fetch();

                if (!$kamarTujuan || $kamarTujuan['status'] !== 'kosong' ||
                    (int) $kamarTujuan['sedang_ditempati'] > 0 || (int) $kamarTujuan['ada_pengajuan'] > 0) {
                    throw new RuntimeException('Kamar yang dipilih tidak tersedia. Pilih kamar kosong tanpa pengajuan aktif.');
                }

                $tanggalSelesaiLama = (new DateTimeImmutable($tanggalMulai))->modify('-1 day')->format('Y-m-d');
                $pdo->prepare('UPDATE sewa SET tanggal_selesai = ? WHERE id_sewa = ?')
                    ->execute([$tanggalSelesaiLama, $idSewaAktif]);

                $pdo->prepare('INSERT INTO sewa (id_kamar, id_penghuni, tanggal_mulai) VALUES (?, ?, ?)')
                    ->execute([$idKamarBaru, $idPenghuni, $tanggalMulai]);

                $pdo->prepare(
                    "UPDATE kamar SET status = 'kosong'
                      WHERE id_kamar = ?
                        AND NOT EXISTS (
                            SELECT 1 FROM sewa
                             WHERE id_kamar = ?
                               AND (tanggal_selesai IS NULL OR tanggal_selesai >= CURRENT_DATE)
                        )"
                )->execute([$idKamarLama, $idKamarLama]);

                $pdo->prepare("UPDATE kamar SET status = 'terisi' WHERE id_kamar = ?")
                    ->execute([$idKamarBaru]);
                } else {
                    $pdo->prepare('UPDATE sewa SET tanggal_mulai = ? WHERE id_sewa = ?')
                        ->execute([$tanggalMulai, $idSewaAktif]);
                }
            }

            // Sinkronkan status dengan seluruh riwayat sewa setelah perubahan profil/kamar.
            $pdo->prepare(
                "UPDATE penghuni p
                    SET status = CASE
                        WHEN EXISTS (
                            SELECT 1 FROM sewa s
                             WHERE s.id_penghuni = p.id_penghuni
                               AND (s.tanggal_selesai IS NULL OR s.tanggal_selesai >= CURRENT_DATE)
                        ) THEN 'aktif'
                        ELSE 'nonaktif'
                    END
                  WHERE p.id_penghuni = ?"
            )->execute([$idPenghuni]);

            $pdo->commit();
            $_SESSION['flash_penghuni'] = 'Data penghuni berhasil diperbarui.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($e instanceof PDOException && $e->getCode() === '23505') {
                $_SESSION['flash_penghuni'] = 'Email tersebut sudah digunakan akun lain.';
            } elseif ($e instanceof RuntimeException) {
                $_SESSION['flash_penghuni'] = $e->getMessage();
            } else {
                error_log($e->getMessage());
                $_SESSION['flash_penghuni'] = 'Data penghuni gagal diperbarui. Silakan periksa kembali data dan koneksi database.';
            }
        }

        kembaliKePenghuni($idPenghuni);
    }

    if (isset($_POST['aksi_akhiri_riwayat'])) {
        $kembaliKeTabPenghuni = false;
        $tanggalSelesai = trim($_POST['tanggal_selesai'] ?? '');
        $tanggalValid = DateTime::createFromFormat('!Y-m-d', $tanggalSelesai);
        $hariIni = new DateTime('today');

        if (!$tanggalValid || $tanggalValid->format('Y-m-d') !== $tanggalSelesai || $tanggalValid > $hariIni) {
            $_SESSION['flash_penghuni'] = 'Tanggal selesai tidak valid dan tidak boleh melewati hari ini.';
            kembaliKePenghuni($idPenghuni);
        }

        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare(
                'SELECT id_sewa, id_kamar, id_penghuni, tanggal_mulai, tanggal_selesai
                   FROM sewa
                  WHERE id_penghuni = ?
                    AND (tanggal_selesai IS NULL OR tanggal_selesai >= CURRENT_DATE)
                  ORDER BY tanggal_mulai DESC
                  LIMIT 1
                  FOR UPDATE'
            );
            $st->execute([$idPenghuni]);
            $sewaAktif = $st->fetch();

            if (!$sewaAktif) {
                throw new RuntimeException('Tidak ada riwayat sewa aktif yang dapat diakhiri.');
            }
            if ($tanggalSelesai < $sewaAktif['tanggal_mulai']) {
                throw new RuntimeException('Tanggal selesai tidak boleh lebih awal dari tanggal mulai sewa.');
            }

            $pdo->prepare('UPDATE sewa SET tanggal_selesai = ? WHERE id_sewa = ?')
                ->execute([$tanggalSelesai, $sewaAktif['id_sewa']]);

            // Status mengikuti semua sewa yang masih berlaku, termasuk sewa yang baru diakhiri
            // apabila tanggal selesai adalah hari ini (tanggal selesai bersifat inklusif).
            $pdo->prepare(
                "UPDATE penghuni p
                    SET status = CASE
                        WHEN EXISTS (
                            SELECT 1 FROM sewa s
                             WHERE s.id_penghuni = p.id_penghuni
                               AND (s.tanggal_selesai IS NULL OR s.tanggal_selesai >= CURRENT_DATE)
                        ) THEN 'aktif'
                        ELSE 'nonaktif'
                    END
                  WHERE p.id_penghuni = ?"
            )->execute([$idPenghuni]);

            // Status kamar tidak otomatis dikosongkan; admin perlu memastikan penghuni sudah keluar.
            $pdo->commit();
            $_SESSION['flash_admin'] = 'Riwayat sewa berhasil diakhiri. Riwayat pembayaran dan data penghuni tetap tersimpan.';
            $kembaliKeTabPenghuni = true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $_SESSION['flash_penghuni'] = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Riwayat sewa gagal diakhiri.';
            if (!$e instanceof RuntimeException) error_log($e->getMessage());
        }

        if ($kembaliKeTabPenghuni) {
            header('Location: kamar.php?tab=penghuni');
            exit;
        }

        kembaliKePenghuni($idPenghuni);
    }
}

$st = $pdo->prepare(
    'SELECT p.id_penghuni, p.nama, p.kontak, p.status AS status_penghuni,
            a.email, s.id_sewa, s.id_kamar, s.tanggal_mulai, s.tanggal_selesai,
            k.nomor_kamar
       FROM penghuni p
       LEFT JOIN akun a ON a.id_penghuni = p.id_penghuni
       LEFT JOIN LATERAL (
           SELECT id_sewa, id_kamar, tanggal_mulai, tanggal_selesai
             FROM sewa
            WHERE id_penghuni = p.id_penghuni
            ORDER BY (tanggal_selesai IS NULL OR tanggal_selesai >= CURRENT_DATE) DESC,
                     tanggal_mulai DESC
            LIMIT 1
       ) s ON TRUE
       LEFT JOIN kamar k ON k.id_kamar = s.id_kamar
      WHERE p.id_penghuni = ?'
);
$st->execute([$idPenghuni]);
$penghuni = $st->fetch();

if (!$penghuni) {
    http_response_code(404);
    exit('Data penghuni tidak ditemukan.');
}

$sewaAktif = $penghuni['id_sewa'] &&
    ($penghuni['tanggal_selesai'] === null || $penghuni['tanggal_selesai'] >= date('Y-m-d'));

$kamarList = $pdo->query(
    "SELECT id_kamar, nomor_kamar, status
       FROM kamar
      WHERE status = 'kosong'
         OR id_kamar = " . (int) ($penghuni['id_kamar'] ?? 0) . "
      ORDER BY nomor_kamar"
)->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<main class="admin-main">
  <div class="penghuni-edit-wrap">
    <?php if ($pesan): ?><p class="penghuni-feedback" role="status"><?= h($pesan) ?></p><?php endif; ?>

    <section class="penghuni-edit-card">
      <h1>Ubah Data Penghuni</h1>
      <form method="post" class="penghuni-edit-form">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="aksi_ubah_penghuni" value="1">

        <label for="nama">Nama Lengkap</label>
        <input type="text" id="nama" name="nama" maxlength="100" value="<?= h($penghuni['nama']) ?>" required>

        <label for="email">Email</label>
        <input type="email" id="email" name="email" maxlength="100" value="<?= h($penghuni['email'] ?? '') ?>" required>

        <label for="kontak">No. Handphone</label>
        <input type="tel" id="kontak" name="kontak" maxlength="20" value="<?= h($penghuni['kontak'] ?? '') ?>" placeholder="Masukkan nomor handphone">

        <label for="id_kamar">Kamar</label>
        <select id="id_kamar" name="id_kamar" <?= $sewaAktif ? '' : 'disabled' ?> required>
          <?php if (!$sewaAktif): ?>
            <option value="">Tidak ada sewa aktif</option>
          <?php else: ?>
            <?php foreach ($kamarList as $kamar): ?>
              <option value="<?= (int) $kamar['id_kamar'] ?>" <?= (int) $kamar['id_kamar'] === (int) $penghuni['id_kamar'] ? 'selected' : '' ?>>
                Kamar <?= h($kamar['nomor_kamar']) ?><?= $kamar['status'] === 'kosong' ? ' (Kosong)' : ' (Saat ini)' ?>
              </option>
            <?php endforeach; ?>
          <?php endif; ?>
        </select>

        <label for="tanggal_mulai">Tanggal Mulai Sewa</label>
        <input type="date" id="tanggal_mulai" name="tanggal_mulai" value="<?= h($penghuni['tanggal_mulai'] ?? '') ?>" max="<?= date('Y-m-d') ?>" <?= $sewaAktif ? '' : 'disabled' ?> required>

        <label>Status Penghuni</label>
        <div class="penghuni-status-options">
          <label><input type="radio" name="status_tampilan" value="aktif" <?= $sewaAktif ? 'checked' : '' ?> disabled> Aktif</label>
          <label><input type="radio" name="status_tampilan" value="nonaktif" <?= !$sewaAktif ? 'checked' : '' ?> disabled> Nonaktif</label>
        </div>
        <small class="penghuni-hint">Status berubah otomatis menjadi nonaktif setelah riwayat sewa terakhir diakhiri.</small>

        <div class="penghuni-edit-actions">
          <button type="submit" class="btn-primary">Simpan Perubahan</button>
          <a class="btn-secondary" href="kamar.php?tab=penghuni">Batal</a>
        </div>
      </form>
    </section>

    <section class="penghuni-edit-card penghuni-end-card">
      <h2>Akhiri Riwayat Sewa</h2>
      <?php if ($sewaAktif): ?>
        <p>Gunakan fitur ini ketika penghuni sudah selesai menyewa. Riwayat kamar dan pembayaran akan tetap tersimpan. Status kamar tidak otomatis berubah menjadi kosong.</p>
        <form method="post" class="penghuni-end-form" id="formAkhiriRiwayat">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="aksi_akhiri_riwayat" value="1">
          <label for="tanggal_selesai">Tanggal Selesai Sewa</label>
          <input type="date" id="tanggal_selesai" name="tanggal_selesai" value="<?= date('Y-m-d') ?>" min="<?= h($penghuni['tanggal_mulai']) ?>" max="<?= date('Y-m-d') ?>" required>
          <button type="button" id="btnBukaKonfirmasiAkhiriRiwayat">Akhiri Riwayat</button>
          <div class="popup-overlay" id="popupKonfirmasiAkhiriRiwayat" hidden>
            <div class="popup-hapus" role="dialog" aria-modal="true" aria-labelledby="judulKonfirmasiAkhiriRiwayat">
              <h3 id="judulKonfirmasiAkhiriRiwayat">Akhiri Riwayat Sewa?</h3>
              <p id="teksKonfirmasiAkhiriRiwayat">Yakin ingin mengakhiri riwayat sewa penghuni ini?</p>
              <div class="popup-hapus-actions">
                <button type="button" id="btnBatalKonfirmasiAkhiriRiwayat">Batal</button>
                <button type="submit" id="btnKonfirmasiAkhiriRiwayat">Ya, Akhiri</button>
              </div>
            </div>
          </div>
        </form>
      <?php else: ?>
        <p>Penghuni ini tidak memiliki riwayat sewa aktif. Riwayat sebelumnya tetap dapat dilihat melalui halaman Riwayat Penghuni.</p>
      <?php endif; ?>
    </section>
  </div>
</main>

<?php include __DIR__ . '/../includes/footer.php'; ?>
