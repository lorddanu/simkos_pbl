-- Migrasi alur pengajuan sewa dan pembayaran yang diproses admin.
-- Jalankan setelah schema_simkoa.sql dan tambahan_penghuni.sql.
-- Dibuat idempotent agar aman dijalankan ulang.

CREATE TABLE IF NOT EXISTS pengajuan_sewa (
    id_pengajuan SERIAL PRIMARY KEY,
    id_penghuni INT NOT NULL REFERENCES penghuni(id_penghuni) ON DELETE RESTRICT,
    id_kamar INT NOT NULL REFERENCES kamar(id_kamar) ON DELETE RESTRICT,
    tanggal_mulai DATE NOT NULL,
    tanggal_selesai DATE NOT NULL,
    jumlah_bulan SMALLINT NOT NULL CHECK (jumlah_bulan BETWEEN 1 AND 12),
    harga_bulanan NUMERIC(10,2) NOT NULL CHECK (harga_bulanan >= 0),
    total NUMERIC(12,2) NOT NULL CHECK (total >= 0),
    catatan TEXT,
    status VARCHAR(30) NOT NULL DEFAULT 'menunggu_persetujuan',
    catatan_admin TEXT,
    ditinjau_oleh INT REFERENCES akun(id_akun) ON DELETE SET NULL,
    ditinjau_pada TIMESTAMP,
    waktu_kedaluwarsa TIMESTAMP,
    batas_pembayaran TIMESTAMPTZ,
    batas_upload_ulang TIMESTAMPTZ,
    notifikasi_dibaca BOOLEAN NOT NULL DEFAULT FALSE,
    dibuat_pada TIMESTAMP NOT NULL DEFAULT NOW(),
    diperbarui_pada TIMESTAMP NOT NULL DEFAULT NOW(),
    CHECK (tanggal_selesai > tanggal_mulai)
);

ALTER TABLE pengajuan_sewa
    ADD COLUMN IF NOT EXISTS waktu_kedaluwarsa TIMESTAMP,
    ADD COLUMN IF NOT EXISTS batas_pembayaran TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS batas_upload_ulang TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS notifikasi_dibaca BOOLEAN NOT NULL DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS diperbarui_pada TIMESTAMP NOT NULL DEFAULT NOW();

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

CREATE INDEX IF NOT EXISTS idx_pengajuan_penghuni
    ON pengajuan_sewa(id_penghuni, dibuat_pada DESC);
CREATE INDEX IF NOT EXISTS idx_pengajuan_status
    ON pengajuan_sewa(status, dibuat_pada);
CREATE UNIQUE INDEX IF NOT EXISTS idx_pengajuan_kamar_aktif
    ON pengajuan_sewa(id_kamar)
    WHERE status IN ('menunggu_persetujuan', 'menunggu_pembayaran', 'menunggu_verifikasi', 'pembayaran_ditolak');
CREATE UNIQUE INDEX IF NOT EXISTS idx_pengajuan_penghuni_aktif
    ON pengajuan_sewa(id_penghuni)
    WHERE status IN ('menunggu_persetujuan', 'menunggu_pembayaran', 'menunggu_verifikasi', 'pembayaran_ditolak');

-- Pembayaran awal mengacu ke pengajuan; pembayaran berikutnya mengacu ke sewa.
ALTER TABLE pembayaran ALTER COLUMN id_sewa DROP NOT NULL;
ALTER TABLE pembayaran ADD COLUMN IF NOT EXISTS id_pengajuan_sewa INT
    REFERENCES pengajuan_sewa(id_pengajuan) ON DELETE RESTRICT;
ALTER TABLE pembayaran ADD COLUMN IF NOT EXISTS catatan TEXT;
ALTER TABLE pembayaran ADD COLUMN IF NOT EXISTS periode VARCHAR(7);
ALTER TABLE pembayaran ADD COLUMN IF NOT EXISTS periode_sampai VARCHAR(7);
ALTER TABLE pembayaran ADD COLUMN IF NOT EXISTS jumlah_bulan INTEGER NOT NULL DEFAULT 1;
ALTER TABLE pembayaran ADD COLUMN IF NOT EXISTS notifikasi_dibaca BOOLEAN NOT NULL DEFAULT TRUE;

ALTER TABLE pembayaran DROP CONSTRAINT IF EXISTS pembayaran_jumlah_bulan_check;
ALTER TABLE pembayaran ADD CONSTRAINT pembayaran_jumlah_bulan_check
    CHECK (jumlah_bulan BETWEEN 1 AND 12);

ALTER TABLE pembayaran DROP CONSTRAINT IF EXISTS pembayaran_sumber_check;
ALTER TABLE pembayaran ADD CONSTRAINT pembayaran_sumber_check
    CHECK (
        (id_sewa IS NOT NULL AND id_pengajuan_sewa IS NULL)
        OR (id_sewa IS NULL AND id_pengajuan_sewa IS NOT NULL)
    );

CREATE INDEX IF NOT EXISTS idx_pembayaran_pengajuan
    ON pembayaran(id_pengajuan_sewa, id_pembayaran DESC);
CREATE INDEX IF NOT EXISTS idx_pembayaran_status
    ON pembayaran(status_verifikasi);

-- Relasi pengajuan pada transaksi sewa yang baru dibuat admin.
ALTER TABLE sewa ADD COLUMN IF NOT EXISTS id_pengajuan INT;
DO $migration$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'sewa_id_pengajuan_fkey'
    ) THEN
        ALTER TABLE sewa ADD CONSTRAINT sewa_id_pengajuan_fkey
            FOREIGN KEY (id_pengajuan) REFERENCES pengajuan_sewa(id_pengajuan)
            ON DELETE SET NULL;
    END IF;
END
$migration$;
CREATE UNIQUE INDEX IF NOT EXISTS idx_sewa_pengajuan_unique
    ON sewa(id_pengajuan) WHERE id_pengajuan IS NOT NULL;

-- Status kamar yang dapat dipilih/dikelola admin.
ALTER TABLE kamar ALTER COLUMN status TYPE VARCHAR(20);
ALTER TABLE kamar DROP CONSTRAINT IF EXISTS kamar_status_check;
ALTER TABLE kamar ADD CONSTRAINT kamar_status_check
    CHECK (status IN ('kosong', 'terisi', 'tidak tersedia'));
