-- ============================================================
-- 02_DATA_DEMO_SIMKOS.SQL
-- Data awal dan akun demo untuk pengujian/presentasi SIMKOS.
--
-- Jalankan setelah 01_schema_simkos.sql.
-- Aman dijalankan berulang untuk akun dan kamar demo yang sama.
--
-- Akun:
-- penghuni@simkos.test / penghuni123
-- calon@simkos.test    / penghuni123
--
-- Catatan: akun demo hanya untuk lingkungan lokal/presentasi.
-- ============================================================

BEGIN;

DO $demo$
DECLARE
    v_kamar INT;
    v_penghuni INT;
BEGIN
    -- Kamar demo yang tersedia untuk calon penghuni.
    INSERT INTO kamar (nomor_kamar, status, harga_bulanan)
    VALUES
        ('B', 'kosong', 650000),
        ('C', 'kosong', 650000),
        ('D', 'kosong', 650000)
    ON CONFLICT (nomor_kamar) DO NOTHING;

    -- Buat penghuni demo, kamar A, dan sewa aktif jika akun belum ada.
    IF NOT EXISTS (
        SELECT 1 FROM akun WHERE email = 'penghuni@simkos.test'
    ) THEN
        INSERT INTO kamar (nomor_kamar, status, harga_bulanan)
        VALUES ('A', 'terisi', 650000)
        ON CONFLICT (nomor_kamar) DO UPDATE
            SET status = 'terisi'
        RETURNING id_kamar INTO v_kamar;

        INSERT INTO penghuni (nama, kontak)
        VALUES ('Penghuni Demo', '081234567890')
        RETURNING id_penghuni INTO v_penghuni;

        INSERT INTO sewa (id_kamar, id_penghuni, tanggal_mulai)
        VALUES (v_kamar, v_penghuni, CURRENT_DATE - 60);

        INSERT INTO akun (nama, email, password_hash, role, id_penghuni)
        VALUES (
            'Penghuni Demo',
            'penghuni@simkos.test',
            '$2y$10$Cf0SZneLmJWfV/v.bt6vuutPTC3yZPGDCekqDp6JBE0fRvBMk0swq',
            'penghuni',
            v_penghuni
        );
    END IF;

    -- Buat akun calon penghuni jika belum ada.
    IF NOT EXISTS (
        SELECT 1 FROM akun WHERE email = 'calon@simkos.test'
    ) THEN
        INSERT INTO penghuni (nama)
        VALUES ('Calon Penghuni')
        RETURNING id_penghuni INTO v_penghuni;

        INSERT INTO akun (nama, email, password_hash, role, id_penghuni)
        VALUES (
            'Calon Penghuni',
            'calon@simkos.test',
            '$2y$10$Cf0SZneLmJWfV/v.bt6vuutPTC3yZPGDCekqDp6JBE0fRvBMk0swq',
            'calon_penghuni',
            v_penghuni
        );
    END IF;
END
$demo$;

COMMIT;
