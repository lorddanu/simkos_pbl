<?php
if (PHP_SAPI === 'cli') {
    session_save_path(sys_get_temp_dir());
}
require __DIR__ . '/../database/helpers.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$pdo = db();
$candidates = $pdo->query(
    "SELECT ps.id_pengajuan
       FROM pengajuan_sewa ps
      WHERE ps.status = 'sewa_aktif'
        AND EXISTS (
            SELECT 1 FROM pembayaran p
             WHERE p.id_pengajuan_sewa = ps.id_pengajuan
               AND p.status_verifikasi = 'diterima'
        )
        AND NOT EXISTS (
            SELECT 1 FROM sewa s WHERE s.id_pengajuan = ps.id_pengajuan
        )
      ORDER BY ps.id_pengajuan"
)->fetchAll(PDO::FETCH_COLUMN);

$repaired = 0;
$skipped = 0;
foreach ($candidates as $candidateId) {
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare(
            "SELECT ps.id_pengajuan, ps.id_kamar, ps.id_penghuni, ps.tanggal_mulai, ps.tanggal_selesai,
                    k.status AS status_kamar,
                    EXISTS (SELECT 1 FROM sewa s WHERE s.id_pengajuan = ps.id_pengajuan) AS sudah_ada_sewa,
                    EXISTS (SELECT 1 FROM sewa s WHERE s.id_kamar = ps.id_kamar
                              AND (s.tanggal_selesai IS NULL OR s.tanggal_selesai >= CURRENT_DATE)) AS kamar_dipakai
               FROM pengajuan_sewa ps
               JOIN kamar k ON k.id_kamar = ps.id_kamar
              WHERE ps.id_pengajuan = ? AND ps.status = 'sewa_aktif'
                AND EXISTS (SELECT 1 FROM pembayaran p
                             WHERE p.id_pengajuan_sewa = ps.id_pengajuan
                               AND p.status_verifikasi = 'diterima')
              FOR UPDATE OF ps, k"
        );
        $st->execute([(int) $candidateId]);
        $row = $st->fetch();
        if (!$row || $row['status_kamar'] !== 'kosong'
            || in_array($row['sudah_ada_sewa'], [true, 1, '1', 't'], true)
            || in_array($row['kamar_dipakai'], [true, 1, '1', 't'], true)) {
            $pdo->commit();
            $skipped++;
            continue;
        }

        $account = $pdo->prepare('SELECT id_akun FROM akun WHERE id_penghuni = ? LIMIT 1 FOR UPDATE');
        $account->execute([(int) $row['id_penghuni']]);
        $accountId = (int) $account->fetchColumn();
        if ($accountId < 1) {
            $pdo->commit();
            $skipped++;
            continue;
        }

        $pdo->prepare(
            'INSERT INTO sewa (id_kamar, id_penghuni, id_pengajuan, tanggal_mulai, tanggal_selesai)
             VALUES (?, ?, ?, ?, ?)'
        )->execute([
            (int) $row['id_kamar'], (int) $row['id_penghuni'], (int) $row['id_pengajuan'],
            $row['tanggal_mulai'], $row['tanggal_selesai'],
        ]);
        $pdo->prepare("UPDATE kamar SET status = 'terisi' WHERE id_kamar = ?")
            ->execute([(int) $row['id_kamar']]);
        $pdo->prepare("UPDATE akun SET role = 'penghuni' WHERE id_akun = ?")
            ->execute([$accountId]);
        $pdo->commit();
        $repaired++;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

echo "Sewa dipulihkan: {$repaired}; dilewati karena perlu pemeriksaan: {$skipped}.\n";
