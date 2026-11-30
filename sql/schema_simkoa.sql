-- =====================================================
-- DATABASE SIMKOS
-- Sistem Informasi Manajemen Kos
-- PostgreSQL - skema terbaru
--
-- Untuk database BARU, jalankan file ini terlebih dahulu.
-- File migrasi lain tetap disediakan untuk upgrade database lama
-- dan aman dijalankan setelah schema ini.
-- =====================================================

-- ENUM status verifikasi pembayaran.
DO $$
BEGIN
    CREATE TYPE status_pembayaran AS ENUM ('menunggu', 'diterima', 'ditolak');
EXCEPTION
    WHEN duplicate_object THEN NULL;
END
$$;

-- 1. Kamar
CREATE TABLE IF NOT EXISTS kamar (
    id_kamar SERIAL PRIMARY KEY,
    nomor_kamar VARCHAR(10) NOT NULL UNIQUE,
    status VARCHAR(20) NOT NULL DEFAULT 'kosong'
        CHECK (status IN ('kosong', 'terisi', 'tidak tersedia')),
    harga_bulanan NUMERIC(10,2) NOT NULL CHECK (harga_bulanan >= 0),
    deskripsi TEXT,
    foto_kamar VARCHAR(255)
);

-- 2. Penghuni
CREATE TABLE IF NOT EXISTS penghuni (
    id_penghuni SERIAL PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    kontak VARCHAR(20),
    status VARCHAR(10) NOT NULL DEFAULT 'aktif'
        CHECK (status IN ('aktif', 'nonaktif'))
);

-- 3. Akun admin, penghuni, dan calon penghuni
CREATE TABLE IF NOT EXISTS akun (
    id_akun SERIAL PRIMARY KEY,
    id_penghuni INT UNIQUE
        REFERENCES penghuni(id_penghuni) ON DELETE CASCADE,
    nama VARCHAR(100),
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(20) NOT NULL DEFAULT 'calon_penghuni'
        CHECK (role IN ('admin', 'penghuni', 'calon_penghuni')),
    created_at TIMESTAMP NOT NULL DEFAULT NOW()
);

-- 4. Pengajuan sewa sebelum transaksi sewa dibuat
CREATE TABLE IF NOT EXISTS pengajuan_sewa (
    id_pengajuan SERIAL PRIMARY KEY,
    id_penghuni INT NOT NULL
        REFERENCES penghuni(id_penghuni) ON DELETE RESTRICT,
    id_kamar INT NOT NULL
        REFERENCES kamar(id_kamar) ON DELETE RESTRICT,
    tanggal_mulai DATE NOT NULL,
    tanggal_selesai DATE NOT NULL,
    jumlah_bulan SMALLINT NOT NULL CHECK (jumlah_bulan BETWEEN 1 AND 12),
    harga_bulanan NUMERIC(10,2) NOT NULL CHECK (harga_bulanan >= 0),
    total NUMERIC(12,2) NOT NULL CHECK (total >= 0),
    catatan TEXT,
    status VARCHAR(30) NOT NULL DEFAULT 'menunggu_persetujuan'
        CHECK (status IN (
            'menunggu_persetujuan',
            'ditolak',
            'menunggu_pembayaran',
            'menunggu_verifikasi',
            'pembayaran_ditolak',
            'sewa_aktif',
            'kedaluwarsa'
        )),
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

-- Satu kamar/penghuni hanya boleh memiliki satu pengajuan aktif pada satu waktu.
CREATE UNIQUE INDEX IF NOT EXISTS idx_pengajuan_kamar_aktif
    ON pengajuan_sewa(id_kamar)
    WHERE status IN (
        'menunggu_persetujuan', 'menunggu_pembayaran',
        'menunggu_verifikasi', 'pembayaran_ditolak'
    );
CREATE UNIQUE INDEX IF NOT EXISTS idx_pengajuan_penghuni_aktif
    ON pengajuan_sewa(id_penghuni)
    WHERE status IN (
        'menunggu_persetujuan', 'menunggu_pembayaran',
        'menunggu_verifikasi', 'pembayaran_ditolak'
    );
CREATE INDEX IF NOT EXISTS idx_pengajuan_penghuni
    ON pengajuan_sewa(id_penghuni, dibuat_pada DESC);
CREATE INDEX IF NOT EXISTS idx_pengajuan_status
    ON pengajuan_sewa(status, dibuat_pada);

-- 5. Sewa aktif dibuat setelah pembayaran awal diterima admin.
CREATE TABLE IF NOT EXISTS sewa (
    id_sewa SERIAL PRIMARY KEY,
    id_kamar INT NOT NULL
        REFERENCES kamar(id_kamar) ON DELETE RESTRICT,
    id_penghuni INT NOT NULL
        REFERENCES penghuni(id_penghuni) ON DELETE RESTRICT,
    id_pengajuan INT UNIQUE
        REFERENCES pengajuan_sewa(id_pengajuan) ON DELETE SET NULL,
    tanggal_mulai DATE NOT NULL,
    tanggal_selesai DATE,
    CHECK (tanggal_selesai IS NULL OR tanggal_selesai >= tanggal_mulai)
);

-- 6. Pembayaran awal dapat terkait pengajuan; pembayaran rutin terkait sewa.
CREATE TABLE IF NOT EXISTS pembayaran (
    id_pembayaran SERIAL PRIMARY KEY,
    id_sewa INT REFERENCES sewa(id_sewa) ON DELETE RESTRICT,
    id_pengajuan_sewa INT
        REFERENCES pengajuan_sewa(id_pengajuan) ON DELETE RESTRICT,
    jumlah NUMERIC(12,2) NOT NULL CHECK (jumlah >= 0),
    tanggal_bayar DATE NOT NULL DEFAULT CURRENT_DATE,
    file_bukti VARCHAR(255),
    tanggal_upload TIMESTAMP,
    status_verifikasi status_pembayaran NOT NULL DEFAULT 'menunggu',
    periode VARCHAR(7),
    periode_sampai VARCHAR(7),
    jumlah_bulan INTEGER NOT NULL DEFAULT 1
        CHECK (jumlah_bulan BETWEEN 1 AND 12),
    catatan TEXT,
    notifikasi_dibaca BOOLEAN NOT NULL DEFAULT TRUE,
    CONSTRAINT pembayaran_sumber_check CHECK (
        (id_sewa IS NOT NULL AND id_pengajuan_sewa IS NULL)
        OR (id_sewa IS NULL AND id_pengajuan_sewa IS NOT NULL)
    )
);

-- 7. Keluhan penghuni
CREATE TABLE IF NOT EXISTS keluhan (
    id_keluhan SERIAL PRIMARY KEY,
    id_penghuni INT NOT NULL
        REFERENCES penghuni(id_penghuni) ON DELETE CASCADE,
    isi_keluhan TEXT NOT NULL,
    status VARCHAR(15) NOT NULL DEFAULT 'baru'
        CHECK (status IN ('baru', 'diproses', 'selesai')),
    kategori VARCHAR(30),
    tanggal_kirim TIMESTAMP NOT NULL DEFAULT NOW()
);

-- 8. Saran dan kritik penghuni
CREATE TABLE IF NOT EXISTS saran_kritik (
    id_saran SERIAL PRIMARY KEY,
    id_penghuni INT NOT NULL
        REFERENCES penghuni(id_penghuni) ON DELETE CASCADE,
    jenis VARCHAR(10) NOT NULL CHECK (jenis IN ('saran', 'kritik')),
    judul VARCHAR(150) NOT NULL,
    isi TEXT NOT NULL,
    kategori VARCHAR(40),
    tanggal_kirim TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status VARCHAR(20) NOT NULL DEFAULT 'belum_dibaca'
        CHECK (status IN ('belum_dibaca', 'diproses', 'selesai')),
    notifikasi_dibaca BOOLEAN NOT NULL DEFAULT TRUE
);

-- Index untuk pencarian dan daftar dashboard.
CREATE INDEX IF NOT EXISTS idx_kamar_status ON kamar(status);
CREATE INDEX IF NOT EXISTS idx_sewa_kamar ON sewa(id_kamar);
CREATE INDEX IF NOT EXISTS idx_sewa_penghuni ON sewa(id_penghuni);
CREATE INDEX IF NOT EXISTS idx_pembayaran_sewa ON pembayaran(id_sewa);
CREATE INDEX IF NOT EXISTS idx_pembayaran_pengajuan
    ON pembayaran(id_pengajuan_sewa, id_pembayaran DESC);
CREATE INDEX IF NOT EXISTS idx_pembayaran_status
    ON pembayaran(status_verifikasi);
CREATE INDEX IF NOT EXISTS idx_pembayaran_notifikasi_penghuni
    ON pembayaran(notifikasi_dibaca, status_verifikasi);
CREATE INDEX IF NOT EXISTS idx_akun_email ON akun(email);
CREATE INDEX IF NOT EXISTS idx_saran_kritik_penghuni
    ON saran_kritik(id_penghuni);
CREATE INDEX IF NOT EXISTS idx_saran_kritik_status
    ON saran_kritik(status);
CREATE INDEX IF NOT EXISTS idx_saran_kritik_tanggal
    ON saran_kritik(tanggal_kirim DESC);
CREATE INDEX IF NOT EXISTS idx_saran_kritik_notifikasi_penghuni
    ON saran_kritik(id_penghuni, notifikasi_dibaca);
