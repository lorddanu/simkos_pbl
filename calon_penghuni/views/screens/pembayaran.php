<div class="upload-heading">
  <h2>Unggah Bukti Pembayaran</h2>
  <p>Kamar <?= h($pengajuan['nomor_kamar']) ?></p>
</div>
<?php if (($pengajuan['status'] ?? '') === 'pembayaran_ditolak' && trim((string) ($pengajuan['catatan_admin'] ?? '')) !== ''): ?>
  <p class="payment-rejection-reason"><strong>Alasan penolakan sebelumnya:</strong><br><?= nl2br(h($pengajuan['catatan_admin'])) ?></p>
<?php endif; ?>
<?php if ($error): ?><p class="err" role="alert"><?= h($error) ?></p><?php endif; ?>
<form method="post" enctype="multipart/form-data" action="index.php?halaman=pembayaran" class="upload-form payment-upload-form" id="form-pembayaran">
  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
  <input type="hidden" name="aksi" value="kirim_pembayaran">
  <input type="hidden" name="id_pengajuan" value="<?= (int) $pengajuan['id_pengajuan'] ?>">
  <section class="payment-card">
    <strong class="monthly-price">Rp <?= h(number_format((float) $pengajuan['harga_bulanan'], 0, ',', '.')) ?><small>/bulan</small></strong>
    <div class="date-row payment-date-row">
      <label>Tanggal Mulai Sewa
        <input type="date" value="<?= h($pengajuan['tanggal_mulai']) ?>" readonly>
      </label>
      <label>Tanggal Akhir Sewa
        <input type="date" id="tanggal-akhir-bayar" value="<?= h($pengajuan['tanggal_selesai']) ?>" readonly>
      </label>
    </div>
  </section>
  <section class="duration-card">
    <label for="jumlah-bulan-bayar">Jumlah Bulan yang Ingin Dibayar</label>
    <div class="stepper">
      <button type="button" id="kurangi-bulan-bayar" aria-label="Kurangi bulan">-</button>
      <output id="jumlah-bulan-label"><?= (int) ($pengajuan['jumlah_bulan'] ?: 1) ?></output>
      <button type="button" id="tambah-bulan-bayar" aria-label="Tambah bulan">+</button>
    </div>
    <input type="hidden" id="jumlah-bulan-bayar" name="jumlah_bulan" value="<?= (int) ($pengajuan['jumlah_bulan'] ?: 1) ?>">
  </section>
  <section class="cost-card">
    <div class="cost-row"><span>Sewa Kamar</span><span id="rincian-sewa">Rp <?= h(number_format((float) $pengajuan['harga_bulanan'], 0, ',', '.')) ?> × <?= (int) ($pengajuan['jumlah_bulan'] ?: 1) ?> bulan</span></div>
    <hr>
    <div class="cost-row total-row"><strong>Total Tagihan</strong><strong id="total-tagihan" data-harga-bulanan="<?= h((string) $pengajuan['harga_bulanan']) ?>">Rp <?= h(number_format((float) $pengajuan['total'], 0, ',', '.')) ?></strong></div>
    <small>Total dan tanggal akhir sewa akan disesuaikan berdasarkan jumlah bulan yang dipilih.</small>
  </section>
  <a class="btn payment-link" href="index.php?halaman=metode">Metode Pembayaran yang Tersedia <span aria-hidden="true">&rsaquo;</span></a>
  <label class="field-label" for="bukti">Bukti Transfer (wajib)</label>
  <label class="proof-picker" for="bukti"><strong id="proof-label">Ketuk untuk unggah foto</strong><small>Wajib · JPG, PNG, WebP maksimal 5 MB</small></label>
  <input class="proof-input" type="file" id="bukti" name="bukti" required accept="image/jpeg,image/png,image/webp">
  <label class="field-label" for="catatan-bayar">Catatan (opsional)</label>
  <textarea class="note-input" id="catatan-bayar" name="catatan" placeholder="Transfer dari rekening an. orang tua, dll."></textarea>
<?php if (in_array(($pengajuan['status'] ?? ''), ['menunggu_pembayaran', 'pembayaran_ditolak'], true) && $batasAktifMs > 0): ?>
<section class="payment-deadline" data-payment-deadline data-deadline-ms="<?= $batasAktifMs ?>" data-server-now-ms="<?= $waktuServerMs ?>" data-application-id="<?= (int) $pengajuan['id_pengajuan'] ?>" data-csrf="<?= h(csrf_token()) ?>" data-expire-url="index.php?halaman=pembayaran" data-notification-url="index.php?halaman=notifikasi">
  <span class="payment-deadline-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="13" r="8"></circle><path d="M12 9v4l2.5 1.5M9 2h6M12 2v3"></path></svg></span>
  <div><strong>Batas waktu pengiriman bukti</strong><p>Sisa waktu: <b data-countdown>--:--:--</b></p><small>Ajukan sebelum <?= h($batasAktifLabel) ?>. Jika waktu habis, pengajuan dibatalkan.</small><small class="payment-deadline-message" data-deadline-message hidden>Waktu habis. Pengajuan sewa telah dibatalkan.</small></div>
</section>
<?php endif; ?>
  <div class="bottom-action"><button class="btn" type="submit" data-payment-action>Kirim untuk Diverifikasi</button></div>
</form>
<script>
(() => {
  const form = document.getElementById('form-pembayaran');
  const monthsInput = document.getElementById('jumlah-bulan-bayar');
  const monthsLabel = document.getElementById('jumlah-bulan-label');
  const price = Number(document.getElementById('total-tagihan').dataset.hargaBulanan);
  const totalLabel = document.getElementById('total-tagihan');
  const detailLabel = document.getElementById('rincian-sewa');
  const endDate = document.getElementById('tanggal-akhir-bayar');
  const startDate = <?= json_encode($pengajuan['tanggal_mulai']) ?>;
  const rupiah = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
  const addMonths = (iso, count) => {
    const [year, month, day] = iso.split('-').map(Number);
    const index = year * 12 + month - 1 + count;
    const nextYear = Math.floor(index / 12);
    const nextMonth = index % 12;
    const lastDay = new Date(Date.UTC(nextYear, nextMonth + 1, 0)).getUTCDate();
    return nextYear + '-' + String(nextMonth + 1).padStart(2, '0') + '-' + String(Math.min(day, lastDay)).padStart(2, '0');
  };
  const update = (delta) => {
    const next = Math.max(1, Math.min(12, Number(monthsInput.value) + delta));
    monthsInput.value = next;
    monthsLabel.value = next;
    totalLabel.textContent = 'Rp ' + rupiah.format(price * next);
    detailLabel.textContent = 'Rp ' + rupiah.format(price) + ' × ' + next + ' bulan';
    endDate.value = addMonths(startDate, next);
  };
  document.getElementById('kurangi-bulan-bayar').addEventListener('click', () => update(-1));
  document.getElementById('tambah-bulan-bayar').addEventListener('click', () => update(1));
  document.getElementById('bukti').addEventListener('change', function () {
    document.getElementById('proof-label').textContent = this.files[0]?.name || 'Ketuk untuk unggah foto';
  });
  form.addEventListener('submit', () => {
    document.querySelector('[data-payment-action]').disabled = true;
  });
})();
</script>
<script src="../assets/js/payment_deadline.js?v=2"></script>
