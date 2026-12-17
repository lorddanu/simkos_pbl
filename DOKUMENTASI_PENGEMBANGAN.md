# Dokumentasi Alur dan Pengembangan SIMKOS

Dokumen ini menjelaskan struktur dan alur yang saat ini ada di proyek SIMKOS agar anggota kelompok, dosen, atau pengembang berikutnya dapat melanjutkan pekerjaan dengan konteks yang sama.

> **Penting:** alur aplikasi menggunakan PostgreSQL dan data tidak dihapus saat browser di-refresh. Reset otomatis saat refresh hanya aktif jika `SIMKOS_DEMO_RESET_ON_RELOAD=true` disetel untuk demo lokal. Untuk deploy, biarkan nilainya `false` atau tidak disetel.

## 1. Gambaran sistem

SIMKOS adalah aplikasi PHP dengan PostgreSQL. Pengguna masuk menggunakan email dan kata sandi. Sistem menentukan dashboard berdasarkan status sewa aktif:

```mermaid
flowchart TD
    A[Pengguna membuka aplikasi] --> B{Sudah login?}
    B -- Tidak --> C[Halaman masuk]
    C --> D{Kredensial benar?}
    D -- Ya --> E[Root index memeriksa role efektif]
    D -- Tidak --> C
    B -- Ya --> E
    E -->|Sewa aktif| F[Dashboard penghuni]
    E -->|Belum ada sewa aktif| G[Dashboard calon penghuni]
```

Role `admin` dikenali oleh helper autentikasi dan diarahkan ke `admin/dashboard.php`.

## 2. Struktur folder penting

| Lokasi | Tanggung jawab |
| --- | --- |
| `index.php` | Pintu masuk setelah login; mengarahkan akun ke dashboard sesuai role efektif. |
| `auth/login.php` | Form login, pemeriksaan password hash, dan pembuatan sesi login. |
| `auth/lupa_password.php` | Alur simulasi pemulihan kata sandi dengan OTP, verifikasi, dan penyimpanan password baru. |
| `auth/register.php` | Registrasi akun calon penghuni dan data nama penghuni. |
| `auth/logout.php` | Mengakhiri sesi login. |
| `database/database.php` | Konfigurasi koneksi PDO ke PostgreSQL. |
| `database/helpers.php` | Koneksi bersama, autentikasi, session, escaping HTML, dan CSRF. |
| `penghuni/index.php` | Alur dashboard penghuni yang sudah memiliki sewa aktif, termasuk pembayaran rutin dan saran. |
| `calon_penghuni/index.php` | Controller halaman calon penghuni, pemilihan kamar, pengajuan sewa, dan status simulasi. |
| `calon_penghuni/views/layout.php` | Header, ikon notifikasi/profil, navigasi, dan pemanggilan view calon penghuni. |
| `calon_penghuni/views/screens/` | Isi tiap layar calon penghuni. |
| `assets/css/style.css` | Gaya umum aplikasi. |
| `assets/css/calon_penghuni.css` | Gaya khusus tampilan calon penghuni, termasuk tampilan mobile. |
| `sql/01_schema_simkos.sql` | Tabel inti kamar, penghuni, sewa, pembayaran, dan keluhan. |
| `sql/01_schema_simkos.sql` | Tabel akun/migrasi role dan tambahan kolom aplikasi. |
| `sql/01_schema_simkos.sql` | Tabel pengajuan sewa dan relasi pembayaran untuk alur admin. |
| `sql/01_schema_simkos.sql` | Tenggat pembayaran 24 jam sejak pengajuan disetujui admin; tenggat unggah ulang setelah pembayaran ditolak dimulai 30 menit saat calon pertama kali membuka notifikasinya. |
| `scripts/expire_approved_applications.php` | Job CLI untuk membatalkan pengajuan yang melewati tenggat. |
| `scripts/repair_accepted_rentals.php` | Pemulihan CLI untuk pembayaran pengajuan yang sudah diterima tetapi data sewanya belum terbentuk. |
| `sql/02_data_demo_simkos.sql` | Data kamar dan akun demo untuk presentasi. |

## 3. Login dan penentuan role

1. Pengguna mengirim email dan kata sandi dari `auth/login.php`.
2. Password diperiksa menggunakan `password_verify()` terhadap `akun.password_hash`.
3. ID akun disimpan di sesi; ID sesi diperbarui saat login berhasil.
4. `database/helpers.php::current_user()` memuat akun dan memeriksa tabel `sewa`.
5. Jika akun adalah admin, role efektifnya `admin`. Jika ada sewa yang belum berakhir, role efektifnya `penghuni`. Jika tidak, role efektifnya `calon_penghuni`.
6. `index.php` mengarahkan pengguna ke folder role yang sesuai. Halaman role juga memanggil `require_login()` dan memeriksa role.

Tautan **Lupa Kata Sandi** membuka `auth/lupa_password.php`: pengguna memasukkan email, memverifikasi OTP enam digit, lalu menetapkan kata sandi baru. Untuk simulasi lokal, OTP ditampilkan di layar dan tidak dikirim melalui email.

Registrasi publik membuat akun ber-role `calon_penghuni`. Role penghuni efektif didapat dari adanya sewa aktif, bukan semata-mata nilai role tersimpan di tabel `akun`.

## 4. Alur calon penghuni

```mermaid
flowchart TD
    A[Dashboard calon penghuni] --> B[Lihat kamar kosong]
    B --> C[Pilih kamar]
    C --> D[Detail kamar dan fasilitas]
    D --> E[Ajukan Sewa Kamar]
    E --> F[Isi tanggal dan lama sewa]
    F --> G[Kirim pengajuan]
    G --> H[Pengajuan Dikirim: Menunggu Persetujuan]
    H --> I{Keputusan admin}
    I -->|Setujui| J[Pengajuan Diterima]
    I -->|Tolak| X[Pengajuan Ditolak]
    J --> K[Ikon pesan / Notifikasi]
    K --> L[Ajukan Pembayaran]
    L --> M[Form Pembayaran]
    M --> N{Lihat metode?}
    N -- Ya --> O[Informasi BCA / QRIS]
    O --> M
    N -- Tidak --> P[Kirim pembayaran]
    P --> R{Verifikasi admin}
    R -->|Terima| S[Sewa Aktif]
    R -->|Tolak| T[Ajukan Pembayaran Lagi]
```

### Rincian layar calon penghuni

- `dashboard.php`: ringkasan calon penghuni dan tombol untuk melihat kamar kosong.
- `kamar.php`: daftar kamar dengan `status = 'kosong'`; kotak foto sengaja kosong sebagai placeholder yang siap diisi.
- `detail.php`: detail harga dan fasilitas kamar. Ikon fasilitas berupa SVG di markup; gambar kamar tetap placeholder kosong sesuai permintaan desain.
- `ajukan.php`: judul **Ajukan Sewa Kamar**, tanggal mulai/akhir, jumlah bulan (1-12), catatan opsional, serta tombol kirim. Ringkasan total, link metode pembayaran, dan unggah bukti tidak ditampilkan di formulir pengajuan awal. Label menu bawah berubah menjadi **Pengajuan** hanya di halaman ini.
- `terkirim.php`: menampilkan status pengajuan yang sedang menunggu keputusan admin.
- `notifikasi.php`: menampilkan status pengajuan. Setelah diterima, tersedia tombol **Ajukan Pembayaran** dan **Kembali ke Beranda**. Tombol pembayaran membuka form pembayaran pasca-persetujuan.
- `pembayaran.php`: form **Unggah Bukti Pembayaran**. Kartu harga/tanggal sewa dan pengatur lama sewa tidak diulang; ringkasan total, tautan metode, unggah bukti opsional, catatan, dan tombol kirim tetap tersedia.
- `pembayaran_terkirim.php`: konfirmasi seperti desain **Bukti Terkirim**, dengan nominal, tanggal unggah, status **Menunggu verifikasi**, total pembayaran, dan tombol **Kembali ke Beranda**. Header pada layar ini ringkas dan menyembunyikan ikon pesan/tombol kembali.
- `keluhan.php` dan `keluhan_terkirim.php`: formulir masukan dan layar konfirmasi. Penyimpanan keluhan menggunakan database jika akun memiliki `id_penghuni`.
- `metode.php`: layar metode pembayaran demo (BCA/QRIS), dibuka dari tautan **Metode Pembayaran yang Tersedia** pada form pembayaran dan menyediakan tombol **Kembali ke Unggah Bukti**.

## 5. Alur admin dan reset simulasi

1. Calon penghuni mengirim pengajuan sewa. Status tersimpan sebagai `menunggu_persetujuan`.
2. Admin memilih setujui atau tolak dari halaman data penghuni. Jika disetujui, sistem memulai tenggat pembayaran 24 jam dan menampilkannya di Notifikasi serta di bawah catatan pada halaman pembayaran. Jika pembayaran ditolak, hitungan 30 menit dimulai ketika calon pertama kali membuka Notifikasi; membuka ulang halaman tidak mengulang hitungan.
3. Jika pembayaran belum diajukan sampai tenggat berakhir, status menjadi `kedaluwarsa` dan kamar tersedia kembali. Pembayaran yang diajukan tepat waktu masuk ke daftar verifikasi admin; bukti unggahan opsional untuk simulasi.
4. Jika admin menolak pembayaran, calon dapat mengirim pembayaran lagi. Jika admin menerima, sistem membuat sewa, menandai kamar terisi, dan role efektif akun menjadi penghuni.
5. Secara default, refresh tidak menjalankan reset sehingga perubahan tersimpan di PostgreSQL tetap ada. Untuk demo lokal saja, set `SIMKOS_DEMO_RESET_ON_RELOAD=true`; halaman kemudian mengirim reset ke `reset_demo.php` saat browser di-refresh dan helper mengembalikan perubahan yang dicatat oleh sesi itu. Alur pengajuan/pembayaran lintas role dan aktivasi sewa tetap dipertahankan.

Jika reset demo diaktifkan, reset hanya berlaku untuk perubahan yang dicatat oleh sesi browser tersebut. Jangan aktifkan opsi ini untuk pengguna produksi atau beberapa browser bersamaan. Data transaksi lama yang dibuat sebelum fitur rollback dipasang tidak termasuk daftar perubahan dan tidak akan ikut dihapus.

## 6. Database dan data demo

1. Buat database PostgreSQL sesuai konfigurasi lokal.
2. Jalankan `sql/01_schema_simkos.sql` satu kali untuk membuat seluruh tabel, ENUM, relasi, constraint, dan index SIMKOS, termasuk balasan masukan serta kolom waktu verifikasi pembayaran.
3. Untuk database lama yang belum memiliki struktur balasan masukan, jalankan `sql/03_migrasi_balasan_masukan.sql` satu kali.
4. Untuk database lama yang belum memiliki kolom waktu verifikasi pembayaran, jalankan `sql/04_migrasi_waktu_verifikasi_pembayaran.sql` satu kali.
5. Untuk memperbaiki status kamar lama yang masih `terisi` tanpa sewa aktif, jalankan `sql/05_perbaiki_status_kamar.sql` satu kali.
6. Jika membutuhkan akun dan data untuk pengujian/presentasi, jalankan `sql/02_data_demo_simkos.sql` setelah file schema selesai.
7. Sesuaikan koneksi pada `database/database.php` dengan server lokal. Jangan menaruh kredensial produksi di repository.

**Catatan:** file schema ditujukan untuk menyiapkan database baru. Jangan menjalankan file schema ini langsung pada database lama yang sudah berisi data tanpa meninjau perbedaan struktur terlebih dahulu; gunakan migrasi yang sesuai.

Akun demo yang dicantumkan di `sql/02_data_demo_simkos.sql`:

| Akun | Kata sandi demo | Hasil login |
| --- | --- | --- |
| `admin@simkos.test` | `SimkosDemo!2026` | Admin untuk menguji fitur admin. |
| `calon@simkos.test` | `SimkosDemo!2026` | Calon penghuni tanpa sewa aktif; dapat melihat kamar B, C, dan D. |
| `penghuni@simkos.test` | `SimkosDemo!2026` | Penghuni aktif dengan tagihan berjalan yang siap diajukan. |
| Email asli yang diatur di seed SQL | `SimkosDemo!2026` untuk akun baru | Penghuni aktif untuk menguji OTP lupa kata sandi; jika email sudah menjadi akun penghuni, kata sandi lama dipertahankan. |
| `terlambat@simkos.test` | `SimkosDemo!2026` | Penghuni aktif dengan tagihan bulan berjalan yang terlambat. |

Gunakan akun demo hanya untuk lingkungan lokal/presentasi. Seed akan membuat kamar A, E, dan F terisi serta B, C, dan D kosong. Ganti email OTP di seed dengan alamat yang dapat menerima email sebelum menjalankannya.

### Langkah singkat untuk demo calon penghuni

1. Masuk dengan akun calon penghuni.
2. Buka **Lihat Kamar Kosong**, pilih kamar B, C, atau D, lalu pilih **Ajukan Sewa Kamar**.
3. Isi tanggal mulai dan akhir, pilih lama sewa, lalu kirim. Bukti pembayaran tidak diperlukan pada tahap pengajuan ini.
4. Login sebagai admin di browser yang sama, buka daftar pengajuan, lalu setujui atau tolak pengajuan.
5. Jika disetujui, login kembali sebagai calon dan ajukan pembayaran. Bukti boleh dikosongkan untuk simulasi.
6. Login sebagai admin dan terima atau tolak pembayaran. Jika diterima, sewa aktif dan role akun berubah menjadi penghuni.
7. Refresh browser untuk mengembalikan progres transaksi simulasi ke keadaan semula. Akun dan data kamar dasar tidak dihapus.

## 7. Menjalankan di XAMPP

- Letakkan/salin proyek di `C:\xampp\htdocs\simkos_pbl` jika menggunakan jalur yang dipakai pada sesi pengembangan ini.
- Jalankan Apache dari XAMPP dan pastikan ekstensi PDO PostgreSQL tersedia serta PostgreSQL aktif.
- Buka `http://localhost/simkos_pbl/`; pengguna yang belum login akan diarahkan ke halaman login.
- Jika source dikerjakan di folder lain, sinkronkan file yang berubah ke salinan `htdocs` sebelum memeriksa browser.
- Untuk deploy, pastikan `SIMKOS_DEMO_RESET_ON_RELOAD` tidak disetel ke `true`; nilai default-nya `false`.
- Lakukan hard refresh (`Ctrl+F5`) ketika perubahan CSS belum tampak.
- Untuk pembatalan tepat waktu saat tidak ada halaman SIMKOS yang terbuka, buat tugas Windows Task Scheduler yang menjalankan `C:\xampp\php\php.exe C:\xampp\htdocs\simkos_pbl\scripts\expire_approved_applications.php` setiap 1 menit. Timer pada halaman tetap berjalan langsung; tanpa tugas ini, status database diperbarui saat halaman calon penghuni berikutnya dibuka atau timer aktif mencapai nol.
- Jika ada pembayaran pengajuan berstatus diterima tetapi sewa/kamar belum aktif akibat reset versi lama, jalankan pemulihan satu kali: `C:\xampp\php\php.exe C:\xampp\htdocs\simkos_pbl\scripts\repair_accepted_rentals.php`. Script hanya memulihkan sewa yang kamarnya masih kosong dan tidak memiliki sewa aktif lain.

## 8. Catatan untuk pekerjaan berikutnya

1. **Notifikasi permanen:** notifikasi saat ini berasal dari status pengajuan dan kolom `notifikasi_dibaca`, tanpa pengiriman email/pesan eksternal.
2. **Reset multi-browser:** rollback simulasi saat ini disimpan dalam sesi browser; jika perlu demo lintas browser, pindahkan perubahan sementara ke penyimpanan simulasi terisolasi per demo.
3. **Penyempurnaan admin:** beberapa area statistik/laporan dan formulir manajemen kamar masih berupa tampilan statis.
7. **Validasi dan keamanan:** pertahankan prepared statements, CSRF untuk POST, `htmlspecialchars` saat output, validasi server-side, dan jangan menyimpan kata sandi asli.

## 9. Pedoman melanjutkan pekerjaan

- Gunakan `calon_penghuni/index.php` sebagai controller alur calon penghuni; tambahkan screen baru di `calon_penghuni/views/screens/` dan daftarkan nama screen di `$halamanValid`.
- Pertahankan layout bersama di `calon_penghuni/views/layout.php`; style khusus calon penghuni ditulis di `assets/css/calon_penghuni.css`.
- Periksa semua URL relatif setelah menambah folder/halaman, karena halaman calon penghuni berada satu tingkat di bawah root.
- Jika alur berubah dari simulasi menjadi nyata, dokumentasikan perubahan status, sumber data, dan izin role di file ini.

