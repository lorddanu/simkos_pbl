-- ============================================================
-- 06_RESET_DATA_DEMO_SIMKOS.SQL
-- Hapus seluruh data aplikasi SIMKOS sebelum seed demo dijalankan ulang.
--
-- PERINGATAN: Menghapus semua akun, penghuni, kamar, sewa, pengajuan,
-- pembayaran, keluhan, saran/kritik, dan balasannya di database ini.
-- Gunakan hanya pada database demo/testing yang tidak menyimpan data
-- pengguna sungguhan. File ini tidak menghapus struktur tabel.
-- Setelah berhasil, jalankan kembali sql/02_data_demo_simkos.sql.
-- ============================================================

BEGIN;

TRUNCATE TABLE
    balasan_masukan,
    pembayaran,
    sewa,
    pengajuan_sewa,
    keluhan,
    saran_kritik,
    akun,
    penghuni,
    kamar
RESTART IDENTITY CASCADE;

COMMIT;
