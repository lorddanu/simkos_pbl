-- Mendukung pembayaran satu atau beberapa bulan sekaligus.
-- Jalankan setelah migrasi_alur_pengajuan.sql. Aman dijalankan berulang.

ALTER TABLE pembayaran
    ADD COLUMN IF NOT EXISTS periode VARCHAR(7),
    ADD COLUMN IF NOT EXISTS periode_sampai VARCHAR(7),
    ADD COLUMN IF NOT EXISTS jumlah_bulan INTEGER NOT NULL DEFAULT 1;

-- Pertahankan periode lama sebagai batas akhir jika periode_sampai belum tersedia.
UPDATE pembayaran
   SET periode_sampai = periode
 WHERE periode_sampai IS NULL
   AND periode IS NOT NULL;

ALTER TABLE pembayaran DROP CONSTRAINT IF EXISTS pembayaran_jumlah_bulan_check;
ALTER TABLE pembayaran ADD CONSTRAINT pembayaran_jumlah_bulan_check
    CHECK (jumlah_bulan BETWEEN 1 AND 12);
