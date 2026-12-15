<?php
declare(strict_types=1);

$assetId = (int) ($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM assets WHERE id=?');
$st->execute([$assetId]);
$asset = $st->fetch();

if (!$asset) {
?>
  <section class="panel empty-state">
    <strong>Aset tidak ditemukan</strong>
    <p>Barang yang Anda cari tidak tersedia atau telah dihapus dari inventaris.</p>
    <a class="btn secondary" href="?page=<?= $isStaff ? 'assets' : 'catalog' ?>">Kembali</a>
  </section>
<?php
    return;
}

$bookingsSt = $pdo->prepare(
    "SELECT l.id, l.loan_no, l.start_date, l.due_date, l.status, l.purpose, u.name AS borrower, u.unit
     FROM loan_items li
     JOIN loans l ON l.id = li.loan_id
     JOIN users u ON u.id = l.user_id
     WHERE li.asset_id = ?
       AND li.item_status IN ('menunggu','disetujui','dipinjam','terlambat')
       AND l.due_date >= CURDATE()
     ORDER BY l.start_date ASC"
);
$bookingsSt->execute([$assetId]);
$upcomingBookings = $bookingsSt->fetchAll();

$loanHistSt = $pdo->prepare(
    "SELECT l.loan_no, l.start_date, l.due_date, li.item_status, li.checkout_condition, li.return_condition, u.name AS borrower
     FROM loan_items li
     JOIN loans l ON l.id = li.loan_id
     JOIN users u ON u.id = l.user_id
     WHERE li.asset_id = ?
     ORDER BY l.created_at DESC
     LIMIT 25"
);
$loanHistSt->execute([$assetId]);
$assetLoans = $loanHistSt->fetchAll();

$ticketsSt = $pdo->prepare(
    "SELECT mt.*, rep.name AS reporter_name, res.name AS resolver_name
     FROM maintenance_tickets mt
     LEFT JOIN users rep ON rep.id = mt.reported_by
     LEFT JOIN users res ON res.id = mt.resolved_by
     WHERE mt.asset_id = ?
     ORDER BY FIELD(mt.status,'terbuka','dalam_perbaikan','selesai'), mt.created_at DESC"
);
$ticketsSt->execute([$assetId]);
$tickets = $ticketsSt->fetchAll();

$qrPayload = 'SMTI-ASET:' . $asset['asset_code'];
?>

<section class="section-tools">
  <div>
    <div class="title-with-code">
      <code class="mono asset-tag"><?= e($asset['asset_code']) ?></code>
      <h2><?= e($asset['name']) ?></h2>
    </div>
    <p>
      <?= e($asset['category'] ?: 'Umum') ?>
      &middot; <?= e(status_label($asset['condition_status'])) ?>
      &middot; <?= e(status_label($asset['availability'])) ?>
    </p>
  </div>
  <div class="tool-btn-group">
    <a class="btn secondary" href="?page=<?= $isStaff ? 'assets' : 'catalog' ?>">Kembali</a>
    <?php if ($asset['availability'] !== 'nonaktif' && $asset['condition_status'] === 'baik' && $asset['loan_scope'] !== 'tidak_dipinjamkan'):
        $reqType = $asset['loan_scope'] === 'jangka_panjang' ? 'jangka_panjang' : 'sementara';
    ?>
      <a class="btn primary" href="?page=request&amp;type=<?= e($reqType) ?>&amp;asset=<?= (int) $asset['id'] ?>">Pinjam Barang Ini</a>
    <?php endif; ?>
  </div>
</section>

<div class="asset-detail-grid">
  <section class="panel">
    <div class="panel-head">
      <div>
        <h3>Spesifikasi &amp; identitas inventaris</h3>
        <p>Data teknis aset untuk verifikasi serah terima.</p>
      </div>
      <?php if ($canManageAssets): ?>
        <button type="button" class="btn secondary" data-open-user-dialog="edit-asset-dialog">Edit Data Aset</button>
      <?php endif; ?>
    </div>

    <dl class="detail-kv-grid">
      <div>
        <dt>Kode Aset</dt>
        <dd><code class="mono"><?= e($asset['asset_code']) ?></code></dd>
      </div>
      <div>
        <dt>Nomor BMN</dt>
        <dd><code class="mono"><?= e($asset['bmn_number'] ?: '-') ?></code></dd>
      </div>
      <div>
        <dt>Merek / Tipe</dt>
        <dd><?= e($asset['brand'] ?: '-') ?></dd>
      </div>
      <div>
        <dt>Nomor Seri</dt>
        <dd><code class="mono"><?= e($asset['serial_number'] ?: '-') ?></code></dd>
      </div>
      <div>
        <dt>Lokasi Penyimpanan</dt>
        <dd><?= e($asset['location'] ?: '-') ?></dd>
      </div>
      <div>
        <dt>Jenis Peminjaman</dt>
        <dd><?= e(status_label($asset['loan_scope'])) ?></dd>
      </div>
      <div class="full">
        <dt>Kelengkapan Standar</dt>
        <dd><?= e($asset['completeness'] ?: 'Belum ada catatan kelengkapan.') ?></dd>
      </div>
    </dl>
  </section>

  <aside class="panel qr-side-panel">
    <h3>Label QR Inventaris</h3>
    <p class="muted-note">Tempelkan label ini pada fisik barang untuk mempercepat pemindaian saat serah terima.</p>
    <div class="qr-box">
      <?= render_qr_svg($qrPayload, 148, 'Kode QR ' . $asset['asset_code']) ?>
      <code class="mono"><?= e($asset['asset_code']) ?></code>
    </div>
    <a class="btn secondary full-btn" href="?page=qr_labels&amp;id=<?= (int) $asset['id'] ?>" target="_blank" rel="noopener">
      <?= ui_icon('print', 16) ?>
      <span>Cetak Label QR</span>
    </a>
  </aside>
</div>

<section class="panel">
  <div class="panel-head">
    <div>
      <h3>Kalender jadwal pemakaian aktif</h3>
      <p>Daftar tanggal yang sudah dipesan atau sedang dipakai agar pengajuan baru tidak bentrok.</p>
    </div>
  </div>
  <?php if (!$upcomingBookings): ?>
    <div class="empty-state compact">
      <strong>Tidak ada jadwal bentrok mendatang</strong>
      <p>Barang ini bebas dipesan mulai hari ini selama kondisinya baik.</p>
    </div>
  <?php else: ?>
    <ul class="ledger-list">
      <?php foreach ($upcomingBookings as $bk): ?>
        <li class="ledger-row">
          <div class="ledger-row-main">
            <div class="ledger-row-title">
              <code class="mono"><?= e(format_date_id($bk['start_date'])) ?> - <?= e(format_date_id($bk['due_date'])) ?></code>
              <strong><?= e($bk['borrower']) ?><?= $bk['unit'] ? ' (' . e($bk['unit']) . ')' : '' ?></strong>
            </div>
            <span class="ledger-meta"><code class="mono"><?= e($bk['loan_no']) ?></code> &middot; <?= e($bk['purpose']) ?></span>
          </div>
          <span class="pill <?= e($bk['status']) ?>"><?= e(status_label($bk['status'])) ?></span>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>

<?php if ($isStaff): ?>
  <div class="asset-detail-grid">
    <?php if ($canManageAssets): ?>
      <form method="post" class="panel loan-form">
        <div class="panel-head">
          <div>
            <h3>Catat kondisi atau buka tiket perawatan</h3>
            <p>Mengubah kondisi ke selain baik akan otomatis membuka tiket perawatan dan menandai aset dalam perawatan.</p>
          </div>
        </div>
        <input type="hidden" name="csrf" value="<?= csrf() ?>">
        <input type="hidden" name="action" value="maintain_asset">
        <input type="hidden" name="asset_id" value="<?= $assetId ?>">
        <div class="form-grid">
          <label for="maint-cond">
            Kondisi fisik
            <select id="maint-cond" name="asset_condition" required>
              <option value="">Pilih kondisi</option>
              <option value="baik">Baik / siap digunakan</option>
              <option value="rusak_ringan">Rusak ringan</option>
              <option value="rusak_berat">Rusak berat</option>
              <option value="perawatan">Perlu perawatan berkala</option>
            </select>
          </label>
          <label for="maint-note">
            Catatan pemeriksaan
            <input id="maint-note" name="note" maxlength="1000" placeholder="Jelaskan temuan kerusakan atau tindakan" required>
          </label>
        </div>
        <div class="form-actions">
          <button type="submit" class="btn primary">Simpan Kondisi</button>
        </div>
      </form>
    <?php endif; ?>

    <section class="panel">
      <div class="panel-head">
        <div>
          <h3>Tiket perawatan (Work Order)</h3>
          <p>Pelacakan perbaikan dari laporan kerusakan hingga selesai.</p>
        </div>
      </div>
      <?php if (!$tickets): ?>
        <div class="empty-state compact">
          <strong>Belum ada tiket perawatan</strong>
          <p>Belum pernah ada laporan kerusakan atau perbaikan tercatat untuk aset ini.</p>
        </div>
      <?php else: ?>
        <ul class="ledger-list">
          <?php foreach ($tickets as $tk): ?>
            <li class="ticket-item">
              <div class="ticket-head">
                <span class="pill <?= e($tk['severity']) ?>"><?= e(status_label($tk['severity'])) ?></span>
                <span class="pill <?= $tk['status'] === 'selesai' ? 'dikembalikan' : 'menunggu' ?>"><?= e(status_label($tk['status'])) ?></span>
                <small><?= e(format_date_id($tk['created_at'])) ?> oleh <?= e($tk['reporter_name'] ?? 'Sistem') ?></small>
              </div>
              <p class="ticket-issue"><?= e($tk['issue_note']) ?></p>
              <?php if ($tk['resolution_note']): ?>
                <p class="ticket-res">Penanganan: <?= e($tk['resolution_note']) ?> (<?= e($tk['resolver_name'] ?? '-') ?>)</p>
              <?php endif; ?>
              <?php if ($canManageAssets && $tk['status'] !== 'selesai'): ?>
                <form method="post" class="ticket-resolve-form">
                  <input type="hidden" name="csrf" value="<?= csrf() ?>">
                  <input type="hidden" name="action" value="resolve_maintenance">
                  <input type="hidden" name="ticket_id" value="<?= (int) $tk['id'] ?>">
                  <input type="hidden" name="asset_id" value="<?= $assetId ?>">
                  <label class="sr-only" for="res-note-<?= (int) $tk['id'] ?>">Catatan penyelesaian</label>
                  <input id="res-note-<?= (int) $tk['id'] ?>" name="resolution_note" placeholder="Catatan perbaikan atau komponen diganti" required>
                  <select name="ticket_status" aria-label="Status tiket perbaikan">
                    <option value="dalam_perbaikan">Dalam Perbaikan</option>
                    <option value="selesai" selected>Tandai Selesai (Siap Dipinjam)</option>
                  </select>
                  <button type="submit" class="btn primary">Perbarui</button>
                </form>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </div>

  <section class="panel table-panel">
    <div class="panel-head table-panel-head">
      <div>
        <h3>Riwayat peminjaman aset</h3>
        <p>25 transaksi terakhir yang melibatkan unit ini.</p>
      </div>
    </div>
    <?php if (!$assetLoans): ?>
      <div class="empty-state">
        <strong>Belum ada riwayat peminjaman</strong>
        <p>Unit ini belum pernah dipinjamkan melalui sistem.</p>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Nomor</th>
              <th>Peminjam</th>
              <th>Jadwal</th>
              <th>Status</th>
              <th>Kondisi Serah / Kembali</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($assetLoans as $loan): ?>
              <tr>
                <td><code class="mono"><?= e($loan['loan_no']) ?></code></td>
                <td><?= e($loan['borrower']) ?></td>
                <td><code class="mono"><?= e(format_date_id($loan['start_date'])) ?> - <?= e(format_date_id($loan['due_date'])) ?></code></td>
                <td><span class="pill <?= e($loan['item_status']) ?>"><?= e(status_label($loan['item_status'])) ?></span></td>
                <td><?= e($loan['checkout_condition'] ?: '-') ?> / <?= e($loan['return_condition'] ?: '-') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if ($canManageAssets): ?>
  <dialog class="app-dialog" id="edit-asset-dialog" aria-labelledby="edit-asset-title">
    <div class="dialog-head">
      <div>
        <h2 id="edit-asset-title">Edit Data Aset</h2>
        <p>Perbarui identitas inventaris, lokasi, atau status aktif unit.</p>
      </div>
      <button type="button" class="dialog-close" data-close-user-dialog aria-label="Tutup dialog">&times;</button>
    </div>
    <form method="post" class="dialog-form">
      <input type="hidden" name="csrf" value="<?= csrf() ?>">
      <input type="hidden" name="action" value="edit_asset">
      <input type="hidden" name="asset_id" value="<?= $assetId ?>">
      <div class="form-grid">
        <label for="ea-code">Kode aset<input id="ea-code" name="asset_code" maxlength="40" value="<?= e($asset['asset_code']) ?>" required></label>
        <label for="ea-bmn">Nomor BMN<input id="ea-bmn" name="bmn_number" maxlength="80" value="<?= e($asset['bmn_number'] ?? '') ?>"></label>
        <label for="ea-name">Nama barang<input id="ea-name" name="name" maxlength="120" value="<?= e($asset['name']) ?>" required></label>
        <label for="ea-cat">Kategori<input id="ea-cat" name="category" maxlength="50" value="<?= e($asset['category'] ?? '') ?>" required></label>
        <label for="ea-brand">Merek / tipe<input id="ea-brand" name="brand" maxlength="80" value="<?= e($asset['brand'] ?? '') ?>"></label>
        <label for="ea-serial">Nomor seri<input id="ea-serial" name="serial_number" maxlength="80" value="<?= e($asset['serial_number'] ?? '') ?>"></label>
        <label for="ea-loc">Lokasi<input id="ea-loc" name="location" maxlength="100" value="<?= e($asset['location'] ?? '') ?>" required></label>
        <label for="ea-scope">
          Jenis peminjaman
          <select id="ea-scope" name="loan_scope">
            <?php foreach (['sementara' => 'Sementara', 'jangka_panjang' => 'Jangka Panjang', 'keduanya' => 'Keduanya', 'tidak_dipinjamkan' => 'Tidak Dipinjamkan'] as $sv => $sl): ?>
              <option value="<?= $sv ?>" <?= $asset['loan_scope'] === $sv ? 'selected' : '' ?>><?= $sl ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label for="ea-active">
          Status unit
          <select id="ea-active" name="is_active">
            <option value="1" <?= $asset['availability'] !== 'nonaktif' ? 'selected' : '' ?>>Aktif</option>
            <option value="0" <?= $asset['availability'] === 'nonaktif' ? 'selected' : '' ?>>Nonaktif (arsip)</option>
          </select>
        </label>
        <label class="full" for="ea-comp">Kelengkapan standar<textarea id="ea-comp" name="completeness" rows="2"><?= e($asset['completeness'] ?? '') ?></textarea></label>
      </div>
      <div class="dialog-actions">
        <button type="button" class="btn secondary" data-close-user-dialog>Batal</button>
        <button type="submit" class="btn primary">Simpan Perubahan</button>
      </div>
    </form>
  </dialog>
<?php endif; ?>
