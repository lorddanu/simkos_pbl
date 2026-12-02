-- ============================================================
-- 01_SCHEMA_SIMKOS.SQL
-- Sistem Informasi Manajemen Kos
-- PostgreSQL
--
-- File ini digunakan untuk membuat database SIMKOS BARU.
-- Jalankan lebih dahulu sebelum 02_data_demo_simkos.sql.
-- Seluruh tabel, relasi, constraint, dan index utama digabung
-- dari schema serta file migrasi pengembangan sebelumnya.
-- ============================================================

BEGIN;

-- ENUM status verifikasi pembayaran.
DO $$
BEGIN
    CREATE TYPE status_pembayaran AS ENUM ('menunggu', 'diterima', 'ditolak');
EXCEPTION
    WHEN duplicate_object THEN NULL;
END
$$;

-- 1. Tabel kamar
CREATE TABLE IF NOT EXISTS kamar (
    id_kamar SERIAL PRIMARY KEY,
    nomor_kamar VARCHAR(10) NOT NULL UNIQUE,
    status VARCHAR(20) NOT NULL DEFAULT 'kosong'
        CHECK (status IN ('kosong', 'terisi', 'tidak tersedia')),
    harga_bulanan NUMERIC(10,2) NOT NULL CHECK (harga_bulanan >= 0),
    deskripsi TEXT,
    foto_kamar VARCHAR(255)
);

-- 2. Tabel penghuni
CREATE TABLE IF NOT EXISTS penghuni (
    id_penghuni SERIAL PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    kontak VARCHAR(20),
    status VARCHAR(10) NOT NULL DEFAULT 'aktif'
        CHECK (status IN ('aktif', 'nonaktif'))
);

-- 3. Tabel akun admin, penghuni, dan calon penghuni.
-- id_penghuni dibuat nullable agar akun admin tidak wajib terhubung
-- dengan data penghuni.
CREATE TABLE IF NOT EXISTS akun (
    id_akun SERIAL PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(20) NOT NULL DEFAULT 'calon_penghuni'
        CHECK (role IN ('admin', 'penghuni', 'calon_penghuni')),
    id_penghuni INT
        REFERENCES penghuni(id_penghuni) ON DELETE RESTRICT,
    created_at TIMESTAMP NOT NULL DEFAULT NOW()
);

-- 4. Pengajuan sewa sebelum transaksi sewa aktif dibuat.
CREATE TABLE IF NOT EXISTS pengajuan_sewa (
    id_pengajuan SERIAL PRIMARY KEY,
    id_kamar INT NOT NULL
        REFERENCES kamar(id_kamar) ON DELETE RESTRICT,
    id_penghuni INT NOT NULL
        REFERENCES penghuni(id_penghuni) ON DELETE RESTRICT,
    tanggal_pengajuan TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    waktu_kedaluwarsa TIMESTAMP,
    status VARCHAR(30) NOT NULL DEFAULT 'menunggu_persetujuan'
        CHECK (status IN (
            'menunggu_persetujuan',
            'menunggu_pembayaran',
            'menunggu_verifikasi',
            'pembayaran_ditolak',
            'sewa_aktif',
            'ditolak',
            'kedaluwarsa'
        )),
    tanggal_mulai DATE NOT NULL,
    tanggal_selesai DATE NOT NULL,
    jumlah_bulan INTEGER NOT NULL CHECK (jumlah_bulan BETWEEN 1 AND 12),
    harga_bulanan NUMERIC(10,2) NOT NULL CHECK (harga_bulanan >= 0),
    total NUMERIC(12,2) NOT NULL CHECK (total >= 0),
    catatan TEXT,
    waktu_disetujui TIMESTAMP,
    batas_pembayaran TIMESTAMP,
    batas_upload_ulang TIMESTAMP,
    notifikasi_dibaca BOOLEAN NOT NULL DEFAULT FALSE,
    dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    diperbarui_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    catatan_admin TEXT,
    ditinjau_oleh INT
        REFERENCES akun(id_akun) ON DELETE SET NULL,
    ditinjau_pada TIMESTAMP,
    CHECK (tanggal_selesai > tanggal_mulai)
);

-- 5. Tabel sewa aktif.
CREATE TABLE IF NOT EXISTS sewa (
    id_sewa SERIAL PRIMARY KEY,
    id_kamar INT NOT NULL
        REFERENCES kamar(id_kamar) ON DELETE RESTRICT,
    id_penghuni INT NOT NULL
        REFERENCES penghuni(id_penghuni) ON DELETE RESTRICT,
    tanggal_mulai DATE NOT NULL,
    tanggal_selesai DATE,
    id_pengajuan INT
        REFERENCES pengajuan_sewa(id_pengajuan) ON DELETE RESTRICT,
    CHECK (tanggal_selesai IS NULL OR tanggal_selesai >= tanggal_mulai)
);

-- 6. Tabel pembayaran.
-- Pembayaran awal terhubung ke pengajuan_sewa, sedangkan pembayaran
-- rutin berikutnya terhubung ke sewa.
CREATE TABLE IF NOT EXISTS pembayaran (
    id_pembayaran SERIAL PRIMARY KEY,
    id_sewa INT
        REFERENCES sewa(id_sewa) ON DELETE RESTRICT,
    jumlah NUMERIC(10,2) NOT NULL CHECK (jumlah >= 0),
    tanggal_bayar DATE NOT NULL,
    file_bukti VARCHAR(255),
    tanggal_upload TIMESTAMP,
    status_verifikasi status_pembayaran NOT NULL DEFAULT 'menunggu',
    ditinjau_pada TIMESTAMP,
    id_pengajuan_sewa INT
        REFERENCES pengajuan_sewa(id_pengajuan) ON DELETE RESTRICT,
    periode VARCHAR(7),
    catatan TEXT,
    notifikasi_dibaca BOOLEAN NOT NULL DEFAULT TRUE,
    jumlah_bulan INTEGER NOT NULL DEFAULT 1
        CHECK (jumlah_bulan BETWEEN 1 AND 12),
    periode_sampai VARCHAR(7),
    CONSTRAINT pembayaran_sumber_check CHECK (
        (id_sewa IS NOT NULL AND id_pengajuan_sewa IS NULL)
        OR
        (id_sewa IS NULL AND id_pengajuan_sewa IS NOT NULL)
    )
);

-- 7. Tabel keluhan penghuni.
CREATE TABLE IF NOT EXISTS keluhan (
    id_keluhan SERIAL PRIMARY KEY,
    id_penghuni INT NOT NULL
        REFERENCES penghuni(id_penghuni) ON DELETE CASCADE,
    isi_keluhan TEXT NOT NULL,
    status VARCHAR(15) NOT NULL DEFAULT 'baru'
        CHECK (status IN ('baru', 'diproses', 'selesai')),
    kategori VARCHAR(50),
    tanggal_kirim TIMESTAMP NOT NULL DEFAULT NOW(),
    notifikasi_dibaca BOOLEAN NOT NULL DEFAULT FALSE
);

-- 8. Tabel saran dan kritik penghuni.
CREATE TABLE IF NOT EXISTS saran_kritik (
    id_saran SERIAL PRIMARY KEY,
    id_penghuni INT NOT NULL
        REFERENCES penghuni(id_penghuni) ON DELETE CASCADE,
    jenis VARCHAR(10) NOT NULL CHECK (jenis IN ('saran', 'kritik')),
    judul VARCHAR(150) NOT NULL,
    isi TEXT NOT NULL,
    tanggal_kirim TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status VARCHAR(20) NOT NULL DEFAULT 'belum_dibaca'
        CHECK (status IN ('belum_dibaca', 'diproses', 'selesai')),
    kategori VARCHAR(40),
    notifikasi_dibaca BOOLEAN NOT NULL DEFAULT FALSE
);

-- 9. Balasan admin untuk saran dan keluhan penghuni.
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

-- ============================================================
-- INDEX
-- Index berikut mempertahankan index pencarian, relasi, status,
-- tenggat, dan notifikasi yang digunakan selama pengembangan.
-- ============================================================

-- Index akun.
-- email sudah memiliki index otomatis dari constraint UNIQUE.
CREATE UNIQUE INDEX IF NOT EXISTS idx_akun_id_penghuni
    ON akun(id_penghuni)
    WHERE id_penghuni IS NOT NULL;

-- Index kamar.
CREATE INDEX IF NOT EXISTS idx_kamar_status
    ON kamar(status);

-- Index pengajuan sewa.
CREATE UNIQUE INDEX IF NOT EXISTS idx_pengajuan_kamar_aktif
    ON pengajuan_sewa(id_kamar)
    WHERE status IN (
        'menunggu_persetujuan',
        'menunggu_pembayaran',
        'menunggu_verifikasi',
        'pembayaran_ditolak'
    );

CREATE UNIQUE INDEX IF NOT EXISTS idx_pengajuan_penghuni_aktif
    ON pengajuan_sewa(id_penghuni)
    WHERE status IN (
        'menunggu_persetujuan',
        'menunggu_pembayaran',
        'menunggu_verifikasi',
        'pembayaran_ditolak'
    );

CREATE INDEX IF NOT EXISTS idx_pengajuan_penghuni
    ON pengajuan_sewa(id_penghuni, dibuat_pada DESC);
CREATE INDEX IF NOT EXISTS idx_pengajuan_status
    ON pengajuan_sewa(status, dibuat_pada);
CREATE INDEX IF NOT EXISTS idx_pengajuan_batas_pembayaran
    ON pengajuan_sewa(batas_pembayaran)
    WHERE status = 'menunggu_pembayaran';
CREATE INDEX IF NOT EXISTS idx_pengajuan_batas_upload_ulang
    ON pengajuan_sewa(batas_upload_ulang)
    WHERE status = 'pembayaran_ditolak';

-- Index sewa.
CREATE INDEX IF NOT EXISTS idx_sewa_kamar
    ON sewa(id_kamar);
CREATE INDEX IF NOT EXISTS idx_sewa_penghuni
    ON sewa(id_penghuni);
CREATE UNIQUE INDEX IF NOT EXISTS idx_sewa_pengajuan
    ON sewa(id_pengajuan)
    WHERE id_pengajuan IS NOT NULL;

-- Index pembayaran.
CREATE INDEX IF NOT EXISTS idx_pembayaran_sewa
    ON pembayaran(id_sewa);
CREATE INDEX IF NOT EXISTS idx_pembayaran_pengajuan
    ON pembayaran(id_pengajuan_sewa, id_pembayaran DESC);
CREATE INDEX IF NOT EXISTS idx_pembayaran_status
    ON pembayaran(status_verifikasi);
CREATE INDEX IF NOT EXISTS idx_pembayaran_notifikasi_penghuni
    ON pembayaran(notifikasi_dibaca, status_verifikasi);

-- Index saran dan kritik.
-- idx_saran_kritik_notifikasi_penghuni juga mencakup pencarian berdasarkan id_penghuni.
CREATE INDEX IF NOT EXISTS idx_saran_kritik_status
    ON saran_kritik(status);
CREATE INDEX IF NOT EXISTS idx_saran_kritik_tanggal
    ON saran_kritik(tanggal_kirim DESC);
CREATE INDEX IF NOT EXISTS idx_saran_kritik_kategori
    ON saran_kritik(kategori);
CREATE INDEX IF NOT EXISTS idx_saran_kritik_notifikasi_penghuni
    ON saran_kritik(id_penghuni, notifikasi_dibaca);

-- Index balasan masukan.
CREATE INDEX IF NOT EXISTS idx_balasan_keluhan
    ON balasan_masukan(id_keluhan, tanggal_balasan DESC);
CREATE INDEX IF NOT EXISTS idx_balasan_saran
    ON balasan_masukan(id_saran, tanggal_balasan DESC);

COMMIT;
