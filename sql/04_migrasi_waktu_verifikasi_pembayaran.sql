-- Tambahkan waktu keputusan admin untuk mengurutkan notifikasi pembayaran.
ALTER TABLE pembayaran
    ADD COLUMN IF NOT EXISTS ditinjau_pada TIMESTAMP;
