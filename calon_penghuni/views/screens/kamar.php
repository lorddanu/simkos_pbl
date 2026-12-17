<?php if ($error): ?><p class="err" role="alert"><?= h($error) ?></p><?php endif; ?>

<?php if (!$kamarKosong): ?>
    <p class="empty-state">Belum ada kamar kosong saat ini.</p>
<?php else: foreach ($kamarKosong as $kamar): ?>

    <?php if ($kamar['status'] === 'kosong'): ?>
    <a href="index.php?halaman=detail&amp;id=<?= (int) $kamar['id_kamar'] ?>" class="card kamar-card">
    <?php else: ?>
    <article class="card kamar-card kamar-card-unavailable" aria-disabled="true">
    <?php endif; ?>

        <?php if (!empty($kamar['foto_kamar'])): ?>
            <img
                src="../<?= h($kamar['foto_kamar']) ?>"
                alt="Foto Kamar <?= h($kamar['nomor_kamar']) ?>"
                class="room-photo"
            >
        <?php else: ?>
            <div class="room-photo-placeholder">
                Foto belum tersedia
            </div>
        <?php endif; ?>

        <div class="kamar-info">
            <h2>Kamar <?= h($kamar['nomor_kamar']) ?></h2>
            <p>Rp <?= h(number_format((float) $kamar['harga_bulanan'], 0, ',', '.')) ?>/bulan</p>
            <?php if ($kamar['status'] === 'kosong'): ?>
                <p>Siap Huni</p>
            <?php else: ?>
                <p class="room-unavailable-label">Tidak tersedia</p>
                <?php if (!empty($kamar['catatan_status'])): ?><p class="room-unavailable-note">Alasan: <?= h($kamar['catatan_status']) ?></p><?php endif; ?>
            <?php endif; ?>
        </div>

    <?php if ($kamar['status'] === 'kosong'): ?></a><?php else: ?></article><?php endif; ?>

<?php endforeach; endif; ?>
