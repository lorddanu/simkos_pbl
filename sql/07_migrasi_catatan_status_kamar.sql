-- Simpan alasan internal ketika kamar ditandai tidak tersedia.
-- Aman dijalankan pada database lama; tidak menghapus atau mengubah data kamar.
ALTER TABLE kamar
    ADD COLUMN IF NOT EXISTS catatan_status TEXT;
