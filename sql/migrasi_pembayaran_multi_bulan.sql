-- Jalankan manual di pgAdmin pada database SIMKOS.
ALTER TABLE pembayaran
    ADD COLUMN IF NOT EXISTS jumlah_bulan INTEGER NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS periode_sampai VARCHAR(7);
UPDATE pembayaran SET periode_sampai = periode WHERE periode_sampai IS NULL;
DO $$ BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'pembayaran_jumlah_bulan_check') THEN
        ALTER TABLE pembayaran ADD CONSTRAINT pembayaran_jumlah_bulan_check CHECK (jumlah_bulan BETWEEN 1 AND 12);
    END IF;
END $$;
