<?php
declare(strict_types=1);

$st = $pdo->prepare(
    "SELECT * FROM assets
     WHERE availability <> 'nonaktif'
       AND condition_status = 'baik'
       AND availability <> 'perawatan'
       AND loan_scope IN (?, 'keduanya')
     ORDER BY category, name, asset_code"
);
$st->execute([$loanType]);
$assets = $st->fetchAll();

$preStart = valid_iso_date($_GET['start'] ?? '') ? (string) $_GET['start'] : '';
$preDue = valid_iso_date($_GET['due'] ?? '') ? (string) $_GET['due'] : '';

$preSelected = [];
if (!empty($_GET['asset'])) {
    $preSelected[] = (int) $_GET['asset'];
}
if (!empty($_GET['items'])) {
    foreach (explode(',', (string) $_GET['items']) as $rawId) {
        $v = (int) trim($rawId);
        if ($v > 0) {
            $preSelected[] = $v;
        }
    }
}
$preSelected = array_values(array_unique($preSelected));

$bookedSt = $pdo->query(
    "SELECT li.asset_id, l.start_date, l.due_date
     FROM loan_items li
     JOIN loans l ON l.id = li.loan_id
     WHERE li.item_status IN ('menunggu','disetujui','dipinjam','terlambat')
       AND l.due_date >= CURDATE()
     ORDER BY l.start_date ASC"
);
$bookedByAsset = [];
foreach ($bookedSt->fetchAll() as $b) {
    $bookedByAsset[(int) $b['asset_id']][] = format_date_id($b['start_date']) . ' - ' . format_date_id($b['due_date']);
}
?>

<section class="section-tools">
  <div>
    <h2>Ajukan Peminjaman <?= e($loanLabel) ?></h2>
    <p><?= $loanType === 'sementara'
        ? 'Untuk kegiatan sekolah dalam hitungan jam atau beberapa hari.'
        : 'Untuk penugasan perangkat kerja kepada guru, pegawai, atau unit.' ?></p>
  </div>
  <a class="btn secondary" href="?page=catalog&amp;type=<?= e($loanType) ?>">Kembali ke Katalog</a>
</section>

<div class="form-layout">
  <form method="post" class="panel loan-form" id="loan-request-form">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    <input type="hidden" name="action" value="request">
    <input type="hidden" name="loan_type" value="<?= e($loanType) ?>">

    <div class="form-grid">
      <label for="req-start">
        Tanggal mulai pinjam
        <input id="req-start" type="date" name="start_date" min="<?= date('Y-m-d') ?>" value="<?= e($preStart) ?>" required>
      </label>
      <label for="req-due">
        Tanggal rencana kembali
        <input id="req-due" type="date" name="due_date" min="<?= date('Y-m-d') ?>" value="<?= e($preDue) ?>" required>
      </label>

      <div class="full asset-picker-field">
        <div class="asset-picker-head">
          <span class="field-title">Pilih barang (bisa lebih dari satu)</span>
          <span class="picker-count" id="picker-selected-count">0 dipilih</span>
        </div>

        <label class="searchbox compact-search" for="picker-search">
          <?= ui_icon('search', 16) ?>
          <span class="sr-only">Filter daftar barang</span>
          <input id="picker-search" type="search" placeholder="Saring daftar barang berdasarkan nama atau kode aset">
        </label>

        <?php if (!$assets): ?>
          <div class="empty-state compact">
            <strong>Tidak ada barang siap dipinjamkan</strong>
            <p>Belum ada aset aktif berkondisi baik untuk jenis peminjaman <?= e(strtolower($loanLabel)) ?>.</p>
          </div>
        <?php else: ?>
          <div class="asset-checklist" id="asset-checklist">
            <?php foreach ($assets as $a):
                $aid = (int) $a['id'];
                $checked = in_array($aid, $preSelected, true);
                $bookedRanges = $bookedByAsset[$aid] ?? [];
            ?>
              <label class="asset-check-item" data-search-text="<?= e(strtolower($a['asset_code'] . ' ' . $a['name'] . ' ' . ($a['category'] ?? '') . ' ' . ($a['location'] ?? ''))) ?>">
                <input type="checkbox" name="asset_ids[]" value="<?= $aid ?>" <?= $checked ? 'checked' : '' ?>>
                <span class="asset-check-body">
                  <span class="asset-check-top">
                    <code class="mono"><?= e($a['asset_code']) ?></code>
                    <strong><?= e($a['name']) ?></strong>
                  </span>
                  <span class="asset-check-meta">
                    <?= e($a['category'] ?: 'Umum') ?>
                    <?= $a['location'] ? ' &middot; ' . e($a['location']) : '' ?>
                    <?php if ($bookedRanges): ?>
                      &middot; Terjadwal: <?= e(implode(', ', array_slice($bookedRanges, 0, 2))) ?>
                    <?php else: ?>
                      &middot; Jadwal kosong
                    <?php endif; ?>
                  </span>
                </span>
              </label>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <label class="full" for="req-purpose">
        Keperluan &amp; lokasi penggunaan
        <textarea id="req-purpose" name="purpose" rows="3" placeholder="Tuliskan nama kegiatan, mata pelajaran, atau ruang penggunaan" required></textarea>
      </label>

      <label class="full check" for="req-agree">
        <input id="req-agree" type="checkbox" required>
        <span>Saya bertanggung jawab menjaga barang beserta kelengkapannya dan mengembalikan sesuai jadwal yang disetujui.</span>
      </label>
    </div>

    <div class="form-actions">
      <a class="btn secondary" href="?page=catalog&amp;type=<?= e($loanType) ?>">Batal</a>
      <button type="submit" class="btn primary" <?= !$assets ? 'disabled' : '' ?>>Kirim Permohonan</button>
    </div>
  </form>

  <aside class="panel guide">
    <h3>Alur peminjaman <?= e(strtolower($loanLabel)) ?></h3>
    <ol class="workflow-steps">
      <li class="is-current">
        <b>1</b>
        <div>
          <strong>Ajukan barang &amp; jadwal</strong>
          <span>Pilih satu atau beberapa barang sekaligus. Sistem menolak otomatis jika tanggal bentrok.</span>
        </div>
      </li>
      <li>
        <b>2</b>
        <div>
          <strong>Persetujuan pejabat berwenang</strong>
          <span>Waka atau Ka. Subag. TU meninjau permohonan beserta catatan jika ada penyesuaian.</span>
        </div>
      </li>
      <li>
        <b>3</b>
        <div>
          <strong>Serah terima via QR</strong>
          <span>Petugas Sarpras memindai label aset, mencatat kondisi keluar, dan mencetak BAST.</span>
        </div>
      </li>
      <li>
        <b>4</b>
        <div>
          <strong>Pengembalian &amp; cek kondisi</strong>
          <span>Jika ada kerusakan saat kembali, sistem otomatis membuat tiket perawatan.</span>
        </div>
      </li>
    </ol>
    <div class="info-box">
      <strong>Ketentuan <?= e($loanLabel) ?></strong>
      <p><?= $loanType === 'sementara'
          ? 'Pastikan seluruh kelengkapan (kabel, tas, adaptor) kembali sesuai daftar awal.'
          : 'Penugasan jangka panjang wajib disertai penanggung jawab unit kerja dan berita acara serah terima.' ?></p>
    </div>
  </aside>
</div>
