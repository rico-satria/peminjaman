<?php
declare(strict_types=1);

$st = $pdo->prepare(
    "SELECT l.*, u.name AS borrower, u.unit, ap.name AS approver_name
     FROM loans l
     JOIN users u ON u.id = l.user_id
     LEFT JOIN users ap ON ap.id = l.approved_by
     WHERE l.loan_type = ?
       AND l.status IN ('menunggu','disetujui','ditolak')
     ORDER BY FIELD(l.status,'menunggu','disetujui','ditolak'), l.start_date ASC, l.created_at DESC"
);
$st->execute([$loanType]);
$loans = $st->fetchAll();
$itemsMap = get_loan_items_map($pdo, array_column($loans, 'id'));
?>

<section class="section-tools">
  <div>
    <h2>Persetujuan Peminjaman <?= e($loanLabel) ?></h2>
    <p>Tinjau daftar barang, jadwal pemakaian, dan keperluan pemohon sebelum menyetujui atau menolak.</p>
  </div>
</section>

<div class="tabs-bar">
  <div class="tabs" role="tablist" aria-label="Filter status persetujuan">
    <button class="active" type="button" data-loan-filter="all">Semua</button>
    <button type="button" data-loan-filter="menunggu">Menunggu Keputusan</button>
    <button type="button" data-loan-filter="disetujui">Sudah Disetujui</button>
    <button type="button" data-loan-filter="ditolak">Ditolak</button>
  </div>
</div>

<section class="panel table-panel">
  <?php if (!$loans): ?>
    <div class="empty-state">
      <strong>Belum ada permohonan <?= e(strtolower($loanLabel)) ?></strong>
      <p>Permohonan baru dari guru atau pegawai akan muncul di sini untuk ditinjau.</p>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Permohonan &amp; Pemohon</th>
            <th>Barang &amp; Keperluan</th>
            <th>Jadwal</th>
            <th>Status</th>
            <th>Keputusan &amp; Catatan</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($loans as $l):
              $items = $itemsMap[(int) $l['id']] ?? [];
          ?>
            <tr data-loan-status="<?= e($l['status']) ?>">
              <td>
                <code class="mono"><?= e($l['loan_no']) ?></code>
                <strong><?= e($l['borrower']) ?></strong>
                <small><?= e($l['unit'] ?: 'Tanpa unit') ?></small>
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
                  <small class="note-line"><?= e($l['approver_note']) ?></small>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($l['status'] === 'menunggu' && $canApprove): ?>
                  <form method="post" class="approval-form">
                    <input type="hidden" name="csrf" value="<?= csrf() ?>">
                    <input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
                    <input type="hidden" name="back" value="approval">
                    <input type="hidden" name="loan_type" value="<?= e($loanType) ?>">
                    <label class="sr-only" for="note-<?= (int) $l['id'] ?>">Catatan pemeriksa</label>
                    <input id="note-<?= (int) $l['id'] ?>" name="approver_note" placeholder="Catatan persetujuan / alasan penolakan">
                    <div class="row-actions">
                      <button type="submit" name="action" value="approve" class="btn primary btn-sm">Setujui</button>
                      <button
                        type="submit"
                        name="action"
                        value="reject"
                        class="btn reject btn-sm"
                        data-require-note="note-<?= (int) $l['id'] ?>"
                      >
                        Tolak
                      </button>
                    </div>
                  </form>
                <?php elseif ($l['status'] === 'disetujui'): ?>
                  <a class="btn secondary btn-sm" href="?page=bast&amp;id=<?= (int) $l['id'] ?>" target="_blank" rel="noopener">Cetak BAST</a>
                <?php else: ?>
                  <span class="muted-text">Selesai ditinjau<?= $l['approver_name'] ? ' oleh ' . e($l['approver_name']) : '' ?></span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="empty-state" id="loan-table-empty-filter" hidden>
      <strong>Tidak ada data pada filter ini</strong>
      <p>Pilih tab status lain untuk melihat permohonan yang tersedia.</p>
    </div>
  <?php endif; ?>
</section>
