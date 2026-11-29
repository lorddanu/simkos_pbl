-- Migrasi indikator notifikasi SIMKOS.
-- Jalankan satu kali melalui pgAdmin setelah migrasi alur pengajuan dan saran-kritik.
-- TRUE = belum ada hasil baru yang perlu diberitahukan (menghindari notifikasi untuk data lama).

ALTER TABLE pembayaran
    ADD COLUMN IF NOT EXISTS notifikasi_dibaca BOOLEAN NOT NULL DEFAULT TRUE;

ALTER TABLE saran_kritik
    ADD COLUMN IF NOT EXISTS notifikasi_dibaca BOOLEAN NOT NULL DEFAULT TRUE;

CREATE INDEX IF NOT EXISTS idx_pembayaran_notifikasi_penghuni
    ON pembayaran(notifikasi_dibaca, status_verifikasi);

CREATE INDEX IF NOT EXISTS idx_saran_kritik_notifikasi_penghuni
    ON saran_kritik(id_penghuni, notifikasi_dibaca);
