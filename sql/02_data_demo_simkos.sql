-- ============================================================
-- 02_DATA_DEMO_SIMKOS.SQL
-- Akun dan data skenario demo SIMKOS.
-- Jalankan setelah 01_schema_simkos.sql di database demo/testing.
-- ============================================================
-- Semua akun demo menggunakan password: SimkosDemo!2026
-- Jangan gunakan akun/password ini untuk deployment publik.
--
-- Sebelum menjalankan, ganti nilai v_email_reset di bawah dengan
-- alamat email asli yang dapat menerima OTP.
-- ============================================================

BEGIN;

DO $demo$
DECLARE
    v_hash TEXT := '$2y$10$btczh0KtQSQqZSrB5tn5eOE9aGrnNskk8kjLFEkpEQcd4THMDniB2';
    v_email_reset TEXT := 'GANTI_DENGAN_EMAIL_ASLI';
    v_person INT;
    v_room INT;
    v_lease INT;
    v_prev_period TEXT := TO_CHAR(CURRENT_DATE - INTERVAL '1 month', 'YYYY-MM');
BEGIN
    IF v_email_reset = 'GANTI_DENGAN_EMAIL_ASLI' OR v_email_reset = '' THEN
        RAISE EXCEPTION 'Ganti v_email_reset dengan email yang dapat menerima OTP sebelum menjalankan seed demo.';
    END IF;
    IF LOWER(v_email_reset) IN ('admin@simkos.test', 'calon@simkos.test', 'penghuni@simkos.test', 'terlambat@simkos.test') THEN
        RAISE EXCEPTION 'Gunakan email berbeda dari email akun demo lainnya.';
    END IF;

    -- Tiga kamar kosong untuk alur calon penghuni, tiga kamar terisi demo.
    INSERT INTO kamar (nomor_kamar, status, harga_bulanan)
    VALUES
        ('A', 'terisi', 650000),
        ('B', 'kosong', 650000),
        ('C', 'kosong', 650000),
        ('D', 'kosong', 650000),
        ('E', 'terisi', 650000),
        ('F', 'terisi', 650000)
    ON CONFLICT (nomor_kamar) DO UPDATE
       SET harga_bulanan = EXCLUDED.harga_bulanan,
           status = CASE WHEN EXCLUDED.nomor_kamar IN ('A', 'E', 'F') THEN 'terisi' ELSE 'kosong' END;

    -- Admin dapat membuka seluruh halaman dan alur admin.
    INSERT INTO akun (nama, email, password_hash, role, id_penghuni)
    VALUES ('Admin Demo', 'admin@simkos.test', v_hash, 'admin', NULL)
    ON CONFLICT (email) DO UPDATE
       SET nama = EXCLUDED.nama,
           password_hash = EXCLUDED.password_hash,
           role = 'admin',
           id_penghuni = NULL;

    -- Calon penghuni untuk menguji pemilihan kamar sampai pengajuan pembayaran.
    SELECT id_penghuni INTO v_person FROM akun WHERE email = 'calon@simkos.test';
    IF v_person IS NULL THEN
        INSERT INTO penghuni (nama, kontak) VALUES ('Calon Demo', '081234567890') RETURNING id_penghuni INTO v_person;
        INSERT INTO akun (nama, email, password_hash, role, id_penghuni)
        VALUES ('Calon Demo', 'calon@simkos.test', v_hash, 'calon_penghuni', v_person);
    ELSE
        UPDATE akun SET nama = 'Calon Demo', password_hash = v_hash, role = 'calon_penghuni'
         WHERE email = 'calon@simkos.test';
    END IF;

    -- Penghuni demo dengan tagihan periode berjalan yang siap diajukan.
    SELECT id_penghuni INTO v_person FROM akun WHERE email = 'penghuni@simkos.test';
    IF v_person IS NULL THEN
        INSERT INTO penghuni (nama, kontak) VALUES ('Penghuni Jatuh Tempo', '081234567891') RETURNING id_penghuni INTO v_person;
        INSERT INTO akun (nama, email, password_hash, role, id_penghuni)
        VALUES ('Penghuni Jatuh Tempo', 'penghuni@simkos.test', v_hash, 'penghuni', v_person);
    ELSE
        UPDATE akun SET nama = 'Penghuni Jatuh Tempo', password_hash = v_hash, role = 'penghuni'
         WHERE email = 'penghuni@simkos.test';
    END IF;
    SELECT id_kamar INTO v_room FROM kamar WHERE nomor_kamar = 'A';
    SELECT id_sewa INTO v_lease FROM sewa
     WHERE id_penghuni = v_person AND (tanggal_selesai IS NULL OR tanggal_selesai >= CURRENT_DATE)
     ORDER BY tanggal_mulai DESC LIMIT 1;
    IF v_lease IS NULL THEN
        INSERT INTO sewa (id_kamar, id_penghuni, tanggal_mulai)
        VALUES (v_room, v_person, CURRENT_DATE - INTERVAL '1 month') RETURNING id_sewa INTO v_lease;
    ELSE
        UPDATE sewa SET id_kamar = v_room, tanggal_mulai = CURRENT_DATE - INTERVAL '1 month', tanggal_selesai = NULL
         WHERE id_sewa = v_lease;
    END IF;
    INSERT INTO pembayaran (id_sewa, jumlah, tanggal_bayar, tanggal_upload, status_verifikasi, periode, periode_sampai, jumlah_bulan)
    SELECT v_lease, 650000, CURRENT_DATE - INTERVAL '1 month', CURRENT_TIMESTAMP - INTERVAL '1 month',
           'diterima', v_prev_period, v_prev_period, 1
     WHERE NOT EXISTS (
        SELECT 1 FROM pembayaran WHERE id_sewa = v_lease AND periode = v_prev_period AND status_verifikasi = 'diterima'
     );

    -- Penghuni aktif dengan email asli untuk menguji kirim OTP lupa password.
    SELECT id_penghuni INTO v_person FROM akun WHERE email = v_email_reset;
    IF FOUND THEN
        IF v_person IS NULL THEN
            RAISE EXCEPTION 'Email reset sudah dipakai akun tanpa data penghuni; pilih email lain agar akun tersebut tidak tertimpa.';
        END IF;
        -- Jika email sudah menjadi akun penghuni, jangan mengganti nama/password akun itu.
    ELSE
        INSERT INTO penghuni (nama, kontak) VALUES ('Penghuni Uji OTP', '081234567892') RETURNING id_penghuni INTO v_person;
        INSERT INTO akun (nama, email, password_hash, role, id_penghuni)
        VALUES ('Penghuni Uji OTP', v_email_reset, v_hash, 'penghuni', v_person);
    END IF;
    SELECT id_kamar INTO v_room FROM kamar WHERE nomor_kamar = 'E';
    SELECT id_sewa INTO v_lease FROM sewa
     WHERE id_penghuni = v_person AND (tanggal_selesai IS NULL OR tanggal_selesai >= CURRENT_DATE)
     ORDER BY tanggal_mulai DESC LIMIT 1;
    IF v_lease IS NULL THEN
        INSERT INTO sewa (id_kamar, id_penghuni, tanggal_mulai)
        VALUES (v_room, v_person, DATE_TRUNC('month', CURRENT_DATE)::DATE - INTERVAL '1 month') RETURNING id_sewa INTO v_lease;
    ELSE
        UPDATE sewa SET id_kamar = v_room, tanggal_mulai = DATE_TRUNC('month', CURRENT_DATE)::DATE - INTERVAL '1 month', tanggal_selesai = NULL
         WHERE id_sewa = v_lease;
    END IF;

    -- Penghuni aktif yang belum membayar periode bulan ini; tanggal mulai hari ke-2
    -- membuat tagihan bulan berjalan terlambat (kecuali tanggal 1 setiap bulan).
    SELECT id_penghuni INTO v_person FROM akun WHERE email = 'terlambat@simkos.test';
    IF v_person IS NULL THEN
        INSERT INTO penghuni (nama, kontak) VALUES ('Penghuni Terlambat', '081234567893') RETURNING id_penghuni INTO v_person;
        INSERT INTO akun (nama, email, password_hash, role, id_penghuni)
        VALUES ('Penghuni Terlambat', 'terlambat@simkos.test', v_hash, 'penghuni', v_person);
    ELSE
        UPDATE akun SET nama = 'Penghuni Terlambat', password_hash = v_hash, role = 'penghuni'
         WHERE email = 'terlambat@simkos.test';
    END IF;
    SELECT id_kamar INTO v_room FROM kamar WHERE nomor_kamar = 'F';
    SELECT id_sewa INTO v_lease FROM sewa
     WHERE id_penghuni = v_person AND (tanggal_selesai IS NULL OR tanggal_selesai >= CURRENT_DATE)
     ORDER BY tanggal_mulai DESC LIMIT 1;
    IF v_lease IS NULL THEN
        INSERT INTO sewa (id_kamar, id_penghuni, tanggal_mulai)
        VALUES (v_room, v_person, DATE_TRUNC('month', CURRENT_DATE)::DATE - INTERVAL '2 months' + INTERVAL '1 day') RETURNING id_sewa INTO v_lease;
    ELSE
        UPDATE sewa SET id_kamar = v_room,
                         tanggal_mulai = DATE_TRUNC('month', CURRENT_DATE)::DATE - INTERVAL '2 months' + INTERVAL '1 day',
                         tanggal_selesai = NULL
         WHERE id_sewa = v_lease;
    END IF;
END
$demo$;

COMMIT;
