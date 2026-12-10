# SIMKOS PBL

Mulai dari [AGENTS.md](AGENTS.md) untuk panduan kerja kontributor/agen. Dokumentasi struktur, alur role, setup lokal, dan pekerjaan lanjutan ada di [DOKUMENTASI_PENGEMBANGAN.md](DOKUMENTASI_PENGEMBANGAN.md).

Login bersama berada di `auth/login.php`; sistem mengarahkan admin, penghuni, dan calon penghuni ke dashboard masing-masing. Data tersimpan di PostgreSQL dan tetap ada saat browser di-refresh. Reset otomatis saat refresh hanya aktif jika `SIMKOS_DEMO_RESET_ON_RELOAD=true` disetel untuk demo lokal; biarkan `false` saat deploy.
