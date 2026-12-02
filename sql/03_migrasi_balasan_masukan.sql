-- Migrasi: balasan admin untuk Saran & Keluhan calon/penghuni.
-- Jalankan satu kali pada database SIMKOS yang sudah dibuat.
BEGIN;

ALTER TABLE keluhan
    ADD COLUMN IF NOT EXISTS notifikasi_dibaca BOOLEAN NOT NULL DEFAULT FALSE;

ALTER TABLE saran_kritik
    ADD COLUMN IF NOT EXISTS notifikasi_dibaca BOOLEAN NOT NULL DEFAULT FALSE;

CREATE TABLE IF NOT EXISTS balasan_masukan (
    id_balasan SERIAL PRIMARY KEY,
    id_keluhan INT REFERENCES keluhan(id_keluhan) ON DELETE CASCADE,
    id_saran INT REFERENCES saran_kritik(id_saran) ON DELETE CASCADE,
    id_admin INT NOT NULL REFERENCES akun(id_akun) ON DELETE RESTRICT,
    isi_balasan TEXT NOT NULL,
    tanggal_balasan TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    dibaca_pengirim BOOLEAN NOT NULL DEFAULT FALSE,
    CONSTRAINT balasan_masukan_sumber_check CHECK (
        (id_keluhan IS NOT NULL AND id_saran IS NULL)
        OR (id_keluhan IS NULL AND id_saran IS NOT NULL)
    )
);

CREATE INDEX IF NOT EXISTS idx_balasan_keluhan ON balasan_masukan(id_keluhan, tanggal_balasan DESC);
CREATE INDEX IF NOT EXISTS idx_balasan_saran ON balasan_masukan(id_saran, tanggal_balasan DESC);
COMMIT;
