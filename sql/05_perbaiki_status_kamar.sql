-- Perbaiki status kamar yang tertinggal "terisi" setelah masa sewa berakhir.
-- Hanya mengubah kamar terisi dengan riwayat sewa berakhir dan tanpa sewa aktif;
-- tidak menghapus data riwayat dan tidak mengubah kamar terisi manual tanpa riwayat.

BEGIN;

UPDATE kamar k
   SET status = 'kosong'
 WHERE k.status = 'terisi'
   AND NOT EXISTS (
       SELECT 1
         FROM sewa s
        WHERE s.id_kamar = k.id_kamar
          AND (s.tanggal_selesai IS NULL OR s.tanggal_selesai >= CURRENT_DATE)
   )
   AND EXISTS (
       SELECT 1
         FROM sewa riwayat
        WHERE riwayat.id_kamar = k.id_kamar
          AND riwayat.tanggal_selesai < CURRENT_DATE
   );

COMMIT;
