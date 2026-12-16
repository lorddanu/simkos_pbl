
    document.addEventListener('DOMContentLoaded', () => {
        // Navigasi dashboard
        document.querySelectorAll('.nav-link').forEach(button => {
            button.addEventListener('click', () => {
                const pageId = button.dataset.page;
                const targetSection = pageId ? document.getElementById(pageId) : null;

                // Tautan navigasi bawah membuka halaman PHP terpisah. Jangan
                // menyembunyikan section aktif sebelum browser berpindah halaman;
                // halaman yang di-cache browser bisa kembali dalam keadaan kosong.
                if (!targetSection || !targetSection.classList.contains('page-section')) return;

                // Tampilkan halaman yang dipilih
                document.querySelectorAll('.page-section').forEach(section => {
                    section.classList.toggle(
                        'active',
                        section.id === pageId
                    );
                });

                // Aktifkan tombol navigasi
                document.querySelectorAll('.nav-link').forEach(nav => {
                    nav.classList.toggle('active', nav === button);
                });

                window.scrollTo({
                    top: 0,
                    behavior: 'smooth'
                });
            });
        });

        // Unduh laporan pembayaran dalam format CSV
        const downloadReport = document.getElementById('downloadReport');

        if (downloadReport) {
            downloadReport.addEventListener('click', () => {

                const report = document.querySelector(
                    '#laporan-pembayaran .panel'
                );

                if (!report) {
                    alert('Data laporan pembayaran tidak ditemukan.');
                    return;
                }

                const rows = [
                    [
                        'Nama Penghuni',
                        'Kamar',
                        'Periode',
                        'Nominal',
                        'Status'
                    ]
                ];

                // Ambil setiap riwayat pembayaran
                report.querySelectorAll('.activity-item').forEach(item => {

                    const nama =
                        item.querySelector('strong')?.textContent.trim() ?? '';

                    const detail = Array.from(
                        item.querySelectorAll('.item-description')
                    ).map(el => el.textContent.trim());

                    const status =
                        item.querySelector('.status')?.textContent.trim() ?? '';

                    rows.push([
                        nama,
                        detail[0]?.split(' · ')[0] ?? '',
                        detail[0]?.split(' · ')[1] ?? '',
                        detail[1] ?? '',
                        status
                    ]);
                });

                // Ubah data menjadi format CSV
                const csv = rows.map(row =>
                    row.map(value =>
                        `"${String(value).replace(/"/g, '""')}"`
                    ).join(',')
                ).join('\r\n');

                // Siapkan file CSV
                const blob = new Blob(
                    ['\uFEFF' + csv],
                    { type: 'text/csv;charset=utf-8;' }
                );

                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');

                link.href = url;
                link.download = 'laporan-pembayaran-simkos.csv';

                document.body.appendChild(link);
                link.click();
                link.remove();

                URL.revokeObjectURL(url);
            });
        }

        // Tab pembayaran
        document.querySelectorAll('.tab-button').forEach(button => {
            button.addEventListener('click', () => {
                const tabId = button.dataset.tab;

                document.querySelectorAll('.payment-tab').forEach(tab => {
                    tab.hidden = tab.id !== tabId;
                });

                document.querySelectorAll('.tab-button').forEach(tabButton => {
                    tabButton.classList.toggle('active', tabButton === button);
                });
            });
        });

    });

    // Tab Kamar dan Penghuni
    const dataTabs = document.querySelectorAll("[data-data-tab]");
    const dataContents = document.querySelectorAll(".data-tab-content");

    dataTabs.forEach((button) => {
        button.addEventListener("click", () => {
            const target = button.dataset.dataTab;

            dataTabs.forEach((tab) => {
                tab.classList.toggle("active", tab === button);
            });

            dataContents.forEach((content) => {
                content.hidden = content.id !== `tab-${target}`;
            });
        });
    });

    // tambah kamar dan ubah data kamar
    const btnTambahKamar = document.getElementById('btnTambahKamar');

    if (btnTambahKamar) {
        btnTambahKamar.addEventListener('click', () => {
            document.getElementById('formTambahKamar').reset();
            tampilkanHalamanKamar('tambah-kamar');
        });
    }

    // Fungsi menampilkan halaman kamar
    function tampilkanHalamanKamar(idHalaman) {
        document.querySelectorAll('.page-section').forEach(section => {
            section.classList.toggle('active', section.id === idHalaman);
        });

        document.querySelectorAll('.nav-link').forEach(link => {
            link.classList.toggle('active', link.dataset.page === 'data');
        });

        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    // Tombol kembali ke daftar kamar
    document.querySelectorAll('[data-kembali-kamar]').forEach(button => {
        button.addEventListener('click', () => {
            tampilkanHalamanKamar('data');

            document.querySelectorAll('[data-data-tab]').forEach(tab => {
                tab.classList.toggle('active', tab.dataset.dataTab === 'kamar');
            });

            document.querySelectorAll('.data-tab-content').forEach(content => {
                content.hidden = content.id !== 'tab-kamar';
            });
        });
    });

// ======================================
// NAVIGASI SECTION DI HALAMAN KAMAR
// ======================================

function tampilkanSectionKamar(idSection) {
    document.querySelectorAll('.page-section').forEach(section => {
        section.classList.toggle('active', section.id === idSection);
    });

    window.scrollTo({
        top: 0,
        behavior: 'smooth'
    });
}


// ======================================
// UBAH STATUS KAMAR
// ======================================

document.querySelectorAll('[data-ubah-status]').forEach(button => {
    button.addEventListener('click', () => {
        const kartu = button.closest('.kamar-card');

        const id = kartu.dataset.id;
        const nomor = kartu.querySelector('h3').textContent.trim();
        const status = kartu.querySelector('.kamar-status').textContent.trim();

        document.getElementById('statusIdKamar').value = id;
        document.getElementById('statusNomorKamar').textContent = nomor;
        document.getElementById('statusSaatIni').textContent = status;

        const radioStatus = document.querySelectorAll(
            '#formUbahStatus input[name="status"]'
        );

        radioStatus.forEach(radio => {
            radio.checked = radio.value === status;
        });

        document.getElementById('catatanStatus').value = '';

        perbaruiPilihanStatus();

        tampilkanSectionKamar('ubah-status-kamar');
    });
});


// Tampilan pilihan status yang aktif
function perbaruiPilihanStatus() {
    document.querySelectorAll('.status-option').forEach(option => {
        const radio = option.querySelector('input');

        option.classList.toggle('selected', radio.checked);
    });
}

document.querySelectorAll(
    '#formUbahStatus input[name="status"]'
).forEach(radio => {
    radio.addEventListener('change', perbaruiPilihanStatus);
});


// ======================================
// UBAH DATA PENGHUNI
// ======================================

document.querySelectorAll('[data-ubah-penghuni]').forEach(button => {
    button.addEventListener('click', () => {
        const kartu = button.closest('.penghuni-card');

        const nama = kartu.querySelector('h3').textContent.trim();

        document.getElementById('penghuniNama').value = nama;

        // Data sementara untuk tampilan
        document.getElementById('penghuniId').value = 1;
        document.getElementById('penghuniEmail').value =
            'andi.wijaya@email.com';

        document.getElementById('penghuniTelepon').value =
            '0813-xxxx-xxxx';

        document.getElementById('penghuniKamar').value = '5';

        tampilkanSectionKamar('ubah-data-penghuni');
    });
});


// ======================================
// TOMBOL BATAL / KEMBALI
// ======================================

document.querySelectorAll('[data-kembali-data]').forEach(button => {
    button.addEventListener('click', () => {
        tampilkanSectionKamar('data');

        // Kembali ke tab yang sesuai
        document.querySelectorAll('[data-data-tab]').forEach(tab => {
            tab.classList.toggle(
                'active',
                tab.dataset.dataTab === 'kamar'
            );
        });

        document.querySelectorAll('.data-tab-content').forEach(content => {
            content.hidden = content.id !== 'tab-kamar';
        });
    });
});

// Menampilkan halaman riwayat
function tampilkanRiwayat(id) {
    document.querySelectorAll('.page-section').forEach(section => {
        section.classList.toggle('active', section.id === id);
    });

    window.scrollTo({
        top: 0,
        behavior: 'smooth'
    });
}

// Tombol Riwayat Huni Kamar
document.querySelectorAll('[data-riwayat-kamar]').forEach(button => {
    button.addEventListener('click', () => {
        const kartu = button.closest('.kamar-card');
        const nomorKamar = kartu.querySelector('h3').textContent.trim();
        const idKamar = kartu.dataset.id;
        const daftar = document.getElementById('daftarRiwayatKamar');
        let jumlah = 0;
        daftar.querySelectorAll('[data-riwayat-room]').forEach(item => {
            const cocok = item.dataset.riwayatRoom === idKamar;
            item.hidden = !cocok;
            if (cocok) jumlah++;
        });
        document.getElementById('riwayatKamarKosong').hidden = jumlah > 0;

        document.querySelector('#riwayat-huni-kamar h2').textContent =
            'Riwayat Huni ' + nomorKamar;

        tampilkanRiwayat('riwayat-huni-kamar');
    });
});

// Tombol Riwayat Penghuni
document.querySelectorAll('[data-riwayat-penghuni]').forEach(button => {
    button.addEventListener('click', () => {
        const idPenghuni = button.dataset.idPenghuni;
        const daftar = document.getElementById('daftarRiwayatPenghuni');
        let ditemukan = false;

        daftar.querySelectorAll('[data-riwayat-penghuni-id]').forEach(item => {
            const cocok = item.dataset.riwayatPenghuniId === idPenghuni;
            item.hidden = !cocok;
            if (cocok) ditemukan = true;
        });

        const judul = document.querySelector('#riwayat-penghuni h2');
        const nama = button.closest('.admin-application-card')
            ?.querySelector('strong')?.textContent.trim() || 'Penghuni';
        judul.textContent = 'Riwayat Penghuni - ' + nama;

        if (!ditemukan) {
            daftar.innerHTML = '<p>Data riwayat penghuni tidak ditemukan.</p>';
        }

        tampilkanRiwayat('riwayat-penghuni');
    });
});

// Tombol kembali dari halaman riwayat
document.querySelectorAll('[data-kembali-riwayat]').forEach(button => {
    button.addEventListener('click', () => {
        tampilkanRiwayat('data');

        const tabTujuan = button.dataset.kembaliRiwayat;

        document.querySelectorAll('[data-data-tab]').forEach(tab => {
            tab.classList.toggle(
                'active',
                tab.dataset.dataTab === tabTujuan
            );
        });

        document.querySelectorAll('.data-tab-content').forEach(content => {
            content.hidden = content.id !== 'tab-' + tabTujuan;
        });
    });
});

// Membuka halaman ubah data kamar dengan data dari database
 document.querySelectorAll('[data-ubah-kamar]').forEach(button => {
    button.addEventListener('click', () => {
        const kartu = button.closest('.kamar-card');
        const id = kartu.dataset.id;
        const nomor = kartu.querySelector('h3').textContent.trim();
        const harga = kartu.querySelector('.kamar-card-header p').textContent.replace(/[^\\d]/g, '');

        document.getElementById('formUbahKamar').reset();
        document.getElementById('ubahId').value = id;
        document.getElementById('ubahNomor').value = nomor;
        document.getElementById('ubahHarga').value = harga;
        document.getElementById('ubahDeskripsi').value = kartu.dataset.deskripsi || '';
        document.getElementById('ubahFoto').value = '';
        const tombolHapus = document.getElementById('btnHapusDariEdit');
        tombolHapus.dataset.idKamar = id;
        tombolHapus.dataset.nomorKamar = nomor;
        tombolHapus.hidden = kartu.dataset.status !== 'kosong';
        tampilkanSectionKamar('ubah-kamar');
    });
});

// Konfirmasi dan penghapusan kamar
const popupHapusKamar = document.getElementById('popupHapusKamar');
document.querySelectorAll('[data-hapus-kamar]').forEach(button => {
    button.addEventListener('click', () => {
        const kartu = button.closest('.kamar-card');
        const id = kartu.dataset.id;
        const nomor = kartu.querySelector('h3').textContent.trim();

        document.getElementById('hapusIdKamar').value = id;
        document.getElementById('teksKonfirmasiHapus').textContent =
            'Yakin ingin menghapus kamar ' + nomor + '?';
        popupHapusKamar.hidden = false;
    });
});

document.getElementById('btnHapusDariEdit')?.addEventListener('click', () => {
    const tombol = document.getElementById('btnHapusDariEdit');
    if (tombol.hidden || !tombol.dataset.idKamar) return;
    document.getElementById('hapusIdKamar').value = tombol.dataset.idKamar;
    document.getElementById('teksKonfirmasiHapus').textContent =
        'Yakin ingin menghapus kamar ' + tombol.dataset.nomorKamar + '?';
    popupHapusKamar.hidden = false;
});

document.getElementById('btnBatalHapus')?.addEventListener('click', () => {
    popupHapusKamar.hidden = true;
});


    // Konfirmasi dan pengakhiran sewa oleh admin
    const popupAkhiriSewa = document.getElementById('popupAkhiriSewa');
    document.querySelectorAll('[data-akhiri-sewa]').forEach(button => {
        button.addEventListener('click', () => {
            const nama = button.dataset.namaPenghuni || 'penghuni';
            const kamar = button.dataset.nomorKamar || '-';
            const mulai = button.dataset.tanggalMulai || '-';

            document.getElementById('akhiriIdSewa').value = button.dataset.idSewa;
            document.getElementById('teksKonfirmasiAkhiriSewa').textContent =
                'Akhiri sewa ' + nama + ' untuk kamar ' + kamar +
                ' (mulai ' + mulai + ')? Data pembayaran dan riwayat tetap disimpan.';
            popupAkhiriSewa.hidden = false;
        });
    });

    document.getElementById('btnBatalAkhiriSewa')?.addEventListener('click', () => {
        popupAkhiriSewa.hidden = true;
    });

    popupAkhiriSewa?.addEventListener('click', event => {
        if (event.target === popupAkhiriSewa) popupAkhiriSewa.hidden = true;
    });

    // Konfirmasi visual sebelum mengakhiri riwayat dari halaman edit penghuni.
    const popupKonfirmasiRiwayat = document.getElementById('popupKonfirmasiAkhiriRiwayat');
    const tombolBukaKonfirmasiRiwayat = document.getElementById('btnBukaKonfirmasiAkhiriRiwayat');
    const tombolBatalKonfirmasiRiwayat = document.getElementById('btnBatalKonfirmasiAkhiriRiwayat');
    const tanggalSelesaiRiwayat = document.getElementById('tanggal_selesai');

    tombolBukaKonfirmasiRiwayat?.addEventListener('click', () => {
        if (!tanggalSelesaiRiwayat?.reportValidity()) return;

        const tanggal = new Date(tanggalSelesaiRiwayat.value + 'T00:00:00');
        const tanggalLabel = new Intl.DateTimeFormat('id-ID', { dateStyle: 'long' }).format(tanggal);
        document.getElementById('teksKonfirmasiAkhiriRiwayat').textContent =
            'Yakin ingin mengakhiri riwayat sewa ini dengan tanggal selesai ' + tanggalLabel + '? Riwayat pembayaran dan data penghuni tetap disimpan.';
        popupKonfirmasiRiwayat.hidden = false;
        tombolBatalKonfirmasiRiwayat?.focus();
    });

    tombolBatalKonfirmasiRiwayat?.addEventListener('click', () => {
        popupKonfirmasiRiwayat.hidden = true;
        tombolBukaKonfirmasiRiwayat?.focus();
    });

    popupKonfirmasiRiwayat?.addEventListener('click', event => {
        if (event.target === popupKonfirmasiRiwayat) {
            popupKonfirmasiRiwayat.hidden = true;
            tombolBukaKonfirmasiRiwayat?.focus();
        }
    });

// Balas admin
function toggleBalasan(button) {
    const laporanCard = button.closest('.laporan-card');
    const formBalasan = laporanCard.querySelector('.form-balasan');

    formBalasan.hidden = !formBalasan.hidden;
}
