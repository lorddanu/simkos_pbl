-- Tambahkan deskripsi dan foto kamar tanpa menghapus data lama.
-- Aman dijalankan berulang pada database SIMKOS.

ALTER TABLE kamar
    ADD COLUMN IF NOT EXISTS deskripsi TEXT,
    ADD COLUMN IF NOT EXISTS foto_kamar VARCHAR(255);

-- Folder uploads/kamar dibuat otomatis oleh PHP saat foto pertama diunggah.
