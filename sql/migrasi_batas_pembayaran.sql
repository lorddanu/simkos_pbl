-- Tenggat pembayaran setelah pengajuan disetujui admin.
-- Tenggat pembayaran awal: 24 jam.
-- Tenggat unggah ulang setelah pembayaran ditolak: 30 menit.
-- Jalankan setelah migrasi_alur_pengajuan.sql. Aman dijalankan berulang.

BEGIN;

ALTER TABLE pengajuan_sewa
    ADD COLUMN IF NOT EXISTS waktu_kedaluwarsa TIMESTAMP,
    ADD COLUMN IF NOT EXISTS batas_pembayaran TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS batas_upload_ulang TIMESTAMPTZ;

-- Kolom waktu_kedaluwarsa dipertahankan untuk kompatibilitas data lama,
-- tetapi boleh NULL dan tidak memiliki default.
ALTER TABLE pengajuan_sewa
    ALTER COLUMN waktu_kedaluwarsa DROP DEFAULT,
    ALTER COLUMN waktu_kedaluwarsa DROP NOT NULL;

ALTER TABLE pengajuan_sewa DROP CONSTRAINT IF EXISTS pengajuan_sewa_status_check;
ALTER TABLE pengajuan_sewa ADD CONSTRAINT pengajuan_sewa_status_check
    CHECK (status IN (
        'menunggu_persetujuan',
        'ditolak',
        'menunggu_pembayaran',
        'menunggu_verifikasi',
        'pembayaran_ditolak',
        'sewa_aktif',
        'kedaluwarsa'
    ));

CREATE INDEX IF NOT EXISTS idx_pengajuan_batas_pembayaran
    ON pengajuan_sewa(batas_pembayaran)
    WHERE status = 'menunggu_pembayaran';

CREATE INDEX IF NOT EXISTS idx_pengajuan_batas_upload_ulang
    ON pengajuan_sewa(batas_upload_ulang)
    WHERE status = 'pembayaran_ditolak';

-- Sinkronkan tenggat lama yang belum terisi menjadi 24 jam dari waktu persetujuan.
UPDATE pengajuan_sewa
   SET batas_pembayaran = COALESCE(ditinjau_pada, NOW()) + INTERVAL '24 hours'
 WHERE status = 'menunggu_pembayaran'
   AND batas_pembayaran IS NULL;

-- Status selain pembayaran ditolak tidak boleh menyimpan tenggat unggah ulang.
UPDATE pengajuan_sewa
   SET batas_upload_ulang = NULL
 WHERE status <> 'pembayaran_ditolak';

COMMIT;
