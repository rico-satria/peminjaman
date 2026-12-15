<?php
declare(strict_types=1);

$st = $pdo->prepare(
    "SELECT l.*, ap.name AS approver_name
     FROM loans l
     LEFT JOIN users ap ON ap.id = l.approved_by
     WHERE l.user_id = ? AND l.loan_type = ?
     ORDER BY l.created_at DESC"
);
$st->execute([user()['id'], $loanType]);
$loans = $st->fetchAll();
$itemsMap = get_loan_items_map($pdo, array_column($loans, 'id'));
?>

<section class="section-tools">
  <div>
    <h2>Peminjaman <?= e($loanLabel) ?> Saya</h2>
    <p>Pantau status persetujuan, catatan pemeriksa, jadwal kembali, dan cetak Berita Acara Serah Terima.</p>
  </div>
  <a class="btn primary" href="?page=request&amp;type=<?= e($loanType) ?>">Ajukan Baru</a>
</section>

<div class="tabs-bar">
  <div class="tabs" role="tablist" aria-label="Filter status peminjaman">
    <button class="active" type="button" data-loan-filter="all">Semua</button>
    <button type="button" data-loan-filter="menunggu">Menunggu</button>
    <button type="button" data-loan-filter="aktif">Aktif / Dipinjam</button>
    <button type="button" data-loan-filter="history">Riwayat Selesai</button>
  </div>
</div>

<section class="panel table-panel">
  <?php if (!$loans): ?>
    <div class="empty-state">
      <strong>Belum ada permohonan <?= e(strtolower($loanLabel)) ?></strong>
      <p>Anda belum mengajukan peminjaman pada kategori ini.</p>
      <a class="btn secondary" href="?page=catalog&amp;type=<?= e($loanType) ?>">Lihat Katalog Barang</a>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>No. Permohonan</th>
            <th>Barang</th>
            <th>Jadwal</th>
            <th>Status &amp; Catatan</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($loans as $l):
              $items = $itemsMap[(int) $l['id']] ?? [];
          ?>
            <tr data-loan-status="<?= e($l['status']) ?>">
              <td>
                <code class="mono"><?= e($l['loan_no']) ?></code>
                <small>Diajukan <?= e(format_date_id($l['created_at'])) ?></small>
              </td>
              <td>
                <ul class="inline-items-list">
                  <?php foreach ($items as $it): ?>
                    <li>
                      <code class="mono"><?= e($it['asset_code']) ?></code>
                      <span><?= e($it['asset_name']) ?></span>
                    </li>
                  <?php endforeach; ?>
                </ul>
                <small><?= e($l['purpose']) ?></small>
              </td>
              <td>
                <code class="mono"><?= e(format_date_id($l['start_date'])) ?></code>
                <small>s.d. <?= e(format_date_id($l['due_date'])) ?></small>
              </td>
              <td>
                <span class="pill <?= e($l['status']) ?>"><?= e(status_label($l['status'])) ?></span>
                <?php if ($l['approver_note']): ?>
                  <small class="note-line">Catatan: <?= e($l['approver_note']) ?></small>
                <?php endif; ?>
              </td>
              <td>
                <div class="row-actions">
                  <?php if (in_array($l['status'], ['disetujui', 'dipinjam', 'terlambat', 'dikembalikan'], true)): ?>
                    <a class="btn secondary btn-sm" href="?page=bast&amp;id=<?= (int) $l['id'] ?>" target="_blank" rel="noopener">Cetak BAST</a>
                  <?php endif; ?>
                  <?php if ($l['status'] === 'menunggu'): ?>
                    <form method="post" onsubmit="return confirm('Batalkan permohonan ini?')">
                      <input type="hidden" name="csrf" value="<?= csrf() ?>">
                      <input type="hidden" name="action" value="cancel_request">
                      <input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
                      <input type="hidden" name="loan_type" value="<?= e($loanType) ?>">
                      <button type="submit" class="btn reject btn-sm">Batalkan</button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="empty-state" id="loan-table-empty-filter" hidden>
      <strong>Tidak ada transaksi di tab ini</strong>
      <p>Pilih tab lain untuk melihat seluruh daftar peminjaman Anda.</p>
    </div>
  <?php endif; ?>
</section>
