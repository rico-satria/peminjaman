<?php
declare(strict_types=1);

$totalAssets = (int) $pdo->query("SELECT COUNT(*) FROM assets WHERE availability<>'nonaktif'")->fetchColumn();
$availableAssets = (int) $pdo->query("SELECT COUNT(*) FROM assets WHERE availability='tersedia' AND condition_status='baik'")->fetchColumn();
$borrowedAssets = (int) $pdo->query("SELECT COUNT(*) FROM loan_items WHERE item_status IN('dipinjam','terlambat')")->fetchColumn();
$overdueLoans = (int) $pdo->query("SELECT COUNT(*) FROM loans WHERE status='terlambat'")->fetchColumn();
$openTickets = (int) $pdo->query("SELECT COUNT(*) FROM maintenance_tickets WHERE status<>'selesai'")->fetchColumn();
$attentionTotal = $overdueLoans + $openTickets;

$queueSql = $isStaff
    ? "SELECT l.*, u.name AS borrower, u.unit
       FROM loans l
       JOIN users u ON u.id = l.user_id
       WHERE l.status IN ('menunggu','disetujui')
       ORDER BY FIELD(l.status,'menunggu','disetujui'), l.start_date ASC, l.created_at DESC
       LIMIT 6"
    : "SELECT l.*, u.name AS borrower, u.unit
       FROM loans l
       JOIN users u ON u.id = l.user_id
       WHERE l.user_id = ?
       ORDER BY FIELD(l.status,'terlambat','dipinjam','disetujui','menunggu','dikembalikan','ditolak'), l.created_at DESC
       LIMIT 6";
$queueSt = $pdo->prepare($queueSql);
$queueSt->execute($isStaff ? [] : [user()['id']]);
$queueRows = $queueSt->fetchAll();
$queueItemsMap = get_loan_items_map($pdo, array_column($queueRows, 'id'));

$dueSql = "SELECT l.id, l.loan_no, l.due_date, l.status, l.loan_type, u.name AS borrower,
                  GROUP_CONCAT(a.name ORDER BY li.id SEPARATOR ', ') AS item_names
           FROM loans l
           JOIN users u ON u.id = l.user_id
           JOIN loan_items li ON li.loan_id = l.id
           JOIN assets a ON a.id = li.asset_id
           WHERE l.status IN ('dipinjam','terlambat')
             " . ($isStaff ? '' : 'AND l.user_id = ?') . "
           GROUP BY l.id
           ORDER BY l.due_date ASC
           LIMIT 5";
$dueSt = $pdo->prepare($dueSql);
$dueSt->execute($isStaff ? [] : [user()['id']]);
$dueRows = $dueSt->fetchAll();

$openMaintenanceRows = [];
if ($isStaff) {
    $openMaintenanceRows = $pdo->query(
        "SELECT mt.*, a.asset_code, a.name AS asset_name
         FROM maintenance_tickets mt
         JOIN assets a ON a.id = mt.asset_id
         WHERE mt.status <> 'selesai'
         ORDER BY mt.created_at DESC
         LIMIT 4"
    )->fetchAll();
}
?>

<section class="ledger-hero">
  <div>
    <p class="ledger-date"><?= e(format_date_id(date('Y-m-d'))) ?></p>
    <h2><?= $isStaff ? 'Ringkasan operasional peminjaman aset' : 'Layanan peminjaman barang sekolah' ?></h2>
    <p class="ledger-sub">
      <?= $isStaff
          ? 'Pantau antrean persetujuan, serah terima hari ini, dan tiket perawatan dalam satu halaman.'
          : 'Cek jadwal ketersediaan barang sebelum mengajukan agar tidak bentrok dengan kegiatan lain.' ?>
    </p>
  </div>
  <div class="hero-actions">
    <a class="btn primary" href="?page=catalog&amp;type=<?= e($loanType) ?>">Cek Katalog &amp; Jadwal</a>
    <a class="btn secondary" href="?page=request&amp;type=<?= e($loanType) ?>">Ajukan Peminjaman</a>
  </div>
</section>

<section class="ledger-strip" aria-label="Ringkasan status inventaris">
  <div class="ledger-metric">
    <span>Aset aktif</span>
    <strong><?= $totalAssets ?></strong>
    <small>Unit terdaftar</small>
  </div>
  <div class="ledger-metric">
    <span>Siap dipinjam</span>
    <strong><?= $availableAssets ?></strong>
    <small>Kondisi baik hari ini</small>
  </div>
  <div class="ledger-metric">
    <span>Sedang dipinjam</span>
    <strong><?= $borrowedAssets ?></strong>
    <small>Item aktif di lapangan</small>
  </div>
  <div class="ledger-metric <?= $attentionTotal > 0 ? 'metric-alert' : '' ?>">
    <span>Perlu tindak lanjut</span>
    <strong><?= $attentionTotal ?></strong>
    <small><?= $overdueLoans ?> terlambat, <?= $openTickets ?> tiket perawatan</small>
  </div>
</section>

<div class="dashboard-grid">
  <section class="panel">
    <div class="panel-head">
      <div>
        <h3><?= $isStaff ? 'Antrean persetujuan &amp; serah terima' : 'Peminjaman terbaru saya' ?></h3>
        <p><?= $isStaff ? 'Transaksi yang menunggu keputusan atau penyerahan unit.' : 'Pantau status permohonan dan catatan petugas.' ?></p>
      </div>
      <?php if ($isStaff): ?>
        <a class="text-link" href="?page=approval&amp;type=<?= e($loanType) ?>">Kelola semua</a>
      <?php else: ?>
        <a class="text-link" href="?page=my&amp;type=<?= e($loanType) ?>">Lihat riwayat</a>
      <?php endif; ?>
    </div>

    <?php if (!$queueRows): ?>
      <div class="empty-state">
        <strong><?= $isStaff ? 'Antrean sedang bersih' : 'Belum ada riwayat peminjaman' ?></strong>
        <p><?= $isStaff
            ? 'Tidak ada permohonan menunggu persetujuan atau barang siap serah saat ini.'
            : 'Anda belum pernah mengajukan peminjaman. Buka katalog untuk memilih barang.' ?></p>
        <?php if (!$isStaff): ?>
          <a class="btn secondary" href="?page=catalog&amp;type=<?= e($loanType) ?>">Buka Katalog</a>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <ul class="ledger-list">
        <?php foreach ($queueRows as $row):
            $items = $queueItemsMap[(int) $row['id']] ?? [];
            $firstAsset = $items[0]['asset_name'] ?? 'Aset';
            $extraCount = max(0, count($items) - 1);
            $targetUrl = $isStaff
                ? ($row['status'] === 'disetujui'
                    ? '?page=handover&type=' . e($row['loan_type']) . '&scan=' . urlencode($row['loan_no'])
                    : '?page=approval&type=' . e($row['loan_type']))
                : '?page=my&type=' . e($row['loan_type']);
        ?>
          <li class="ledger-row">
            <div class="ledger-row-main">
              <div class="ledger-row-title">
                <code class="mono"><?= e($row['loan_no']) ?></code>
                <strong><?= e($firstAsset) ?><?= $extraCount ? " (+{$extraCount} lainnya)" : '' ?></strong>
              </div>
              <span class="ledger-meta">
                <?= e($row['borrower']) ?><?= $row['unit'] ? ' (' . e($row['unit']) . ')' : '' ?>
                &middot; <?= e(format_date_id($row['start_date'])) ?> s.d. <?= e(format_date_id($row['due_date'])) ?>
              </span>
            </div>
            <div class="ledger-row-end">
              <span class="pill <?= e($row['status']) ?>"><?= e(status_label($row['status'])) ?></span>
              <a class="text-link" href="<?= e($targetUrl) ?>">Buka</a>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <div class="stack-col">
    <section class="panel">
      <div class="panel-head">
        <div>
          <h3>Jadwal pengembalian terdekat</h3>
          <p>Barang yang sedang dipakai di lapangan</p>
        </div>
      </div>

      <?php if (!$dueRows): ?>
        <div class="empty-state compact">
          <strong>Tidak ada pinjaman aktif</strong>
          <p>Seluruh unit yang terjadwal saat ini sudah kembali.</p>
        </div>
      <?php else: ?>
        <ul class="ledger-list">
          <?php foreach ($dueRows as $due): ?>
            <li class="ledger-row">
              <div class="date-stamp <?= $due['status'] === 'terlambat' ? 'is-overdue' : '' ?>">
                <strong><?= date('d', strtotime($due['due_date'])) ?></strong>
                <span><?= e(substr(format_date_id($due['due_date']), 3, 3)) ?></span>
              </div>
              <div class="ledger-row-main">
                <strong><?= e($due['item_names'] ?: $due['loan_no']) ?></strong>
                <span class="ledger-meta"><?= e($due['borrower']) ?> &middot; <code class="mono"><?= e($due['loan_no']) ?></code></span>
              </div>
              <span class="pill <?= e($due['status']) ?>"><?= e(status_label($due['status'])) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>

    <?php if ($isStaff): ?>
      <section class="panel">
        <div class="panel-head">
          <div>
            <h3>Tiket perawatan terbuka</h3>
            <p>Aset yang menunggu perbaikan sarpras</p>
          </div>
          <a class="text-link" href="?page=assets#maintenance-board">Kelola</a>
        </div>

        <?php if (!$openMaintenanceRows): ?>
          <div class="empty-state compact">
            <strong>Tidak ada tiket terbuka</strong>
            <p>Semua aset yang tercatat sedang dalam kondisi baik.</p>
          </div>
        <?php else: ?>
          <ul class="ledger-list">
            <?php foreach ($openMaintenanceRows as $mt): ?>
              <li class="ledger-row">
                <div class="ledger-row-main">
                  <div class="ledger-row-title">
                    <code class="mono"><?= e($mt['asset_code']) ?></code>
                    <strong><?= e($mt['asset_name']) ?></strong>
                  </div>
                  <span class="ledger-meta"><?= e($mt['issue_note']) ?></span>
                </div>
                <a class="text-link" href="?page=asset_history&amp;id=<?= (int) $mt['asset_id'] ?>">Tangani</a>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </section>
    <?php else: ?>
      <section class="panel">
        <div class="panel-head">
          <div>
            <h3>Jalan pintas layanan</h3>
            <p>Pilih jenis peminjaman sesuai kebutuhan Anda</p>
          </div>
        </div>
        <div class="quick-links-list">
          <a class="quick-link-row" href="?page=catalog&amp;type=sementara">
            <div>
              <strong>Peminjaman Sementara</strong>
              <span>Untuk kegiatan harian, praktik kelas, atau acara sekolah.</span>
            </div>
            <span class="quick-link-cta">Buka</span>
          </a>
          <a class="quick-link-row" href="?page=catalog&amp;type=jangka_panjang">
            <div>
              <strong>Peminjaman Jangka Panjang</strong>
              <span>Untuk penugasan perangkat unit kerja atau guru.</span>
            </div>
            <span class="quick-link-cta">Buka</span>
          </a>
        </div>
      </section>
    <?php endif; ?>
  </div>
</div>
