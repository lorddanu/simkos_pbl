-- Migrasi indikator notifikasi SIMKOS.
-- TRUE berarti tidak ada hasil baru yang perlu diberitahukan untuk data lama.
-- Aman dijalankan berulang.

ALTER TABLE pembayaran
    ADD COLUMN IF NOT EXISTS notifikasi_dibaca BOOLEAN NOT NULL DEFAULT TRUE;

ALTER TABLE saran_kritik
    ADD COLUMN IF NOT EXISTS notifikasi_dibaca BOOLEAN NOT NULL DEFAULT TRUE;

ALTER TABLE pengajuan_sewa
    ADD COLUMN IF NOT EXISTS notifikasi_dibaca BOOLEAN NOT NULL DEFAULT FALSE;

CREATE INDEX IF NOT EXISTS idx_pembayaran_notifikasi_penghuni
    ON pembayaran(notifikasi_dibaca, status_verifikasi);

CREATE INDEX IF NOT EXISTS idx_saran_kritik_notifikasi_penghuni
    ON saran_kritik(id_penghuni, notifikasi_dibaca);
