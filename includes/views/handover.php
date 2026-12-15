<?php
declare(strict_types=1);

$scanQuery = trim((string) ($_GET['scan'] ?? ''));
$normalizedScan = preg_replace('/^SMTI-ASET:/i', '', $scanQuery);

$st = $pdo->prepare(
    "SELECT l.*, u.name AS borrower, u.unit
     FROM loans l
     JOIN users u ON u.id = l.user_id
     WHERE l.loan_type = ?
       AND l.status IN ('disetujui','dipinjam','terlambat')
     ORDER BY FIELD(l.status,'terlambat','disetujui','dipinjam'), l.due_date ASC"
);
$st->execute([$loanType]);
$loans = $st->fetchAll();
$itemsMap = get_loan_items_map($pdo, array_column($loans, 'id'));

if ($normalizedScan !== '') {
    $needle = strtolower($normalizedScan);
    $loans = array_values(array_filter($loans, static function (array $loan) use ($needle, $itemsMap): bool {
        if (str_contains(strtolower($loan['loan_no']), $needle) || str_contains(strtolower($loan['borrower']), $needle)) {
            return true;
        }
        foreach ($itemsMap[(int) $loan['id']] ?? [] as $it) {
            if (
                str_contains(strtolower($it['asset_code']), $needle) ||
                str_contains(strtolower($it['asset_name']), $needle)
            ) {
                return true;
            }
        }
        return false;
    }));
}
?>

<section class="section-tools">
  <div>
    <h2>Serah Terima &amp; Scan QR <?= e($loanLabel) ?></h2>
    <p>Pindai label QR barang atau ketik kode aset/nomor permohonan untuk memproses penyerahan dan pengembalian.</p>
  </div>
</section>

<div class="handover-workbench">
  <aside class="panel scan-workbench">
    <div class="panel-head">
      <div>
        <h3>Identifikasi cepat unit</h3>
        <p>Gunakan kamera perangkat atau masukkan kode secara manual.</p>
      </div>
    </div>

    <form method="get" class="scan-lookup-form" id="scan-lookup-form">
      <input type="hidden" name="page" value="handover">
      <input type="hidden" name="type" value="<?= e($loanType) ?>">
      <label for="scan-code-input">
        Kode aset / Nomor permohonan / Nama peminjam
        <input
          id="scan-code-input"
          name="scan"
          value="<?= e($scanQuery) ?>"
          placeholder="Contoh: AST-001 atau PJM/2026/0001"
        >
      </label>
      <div class="scan-btn-row">
        <button type="submit" class="btn primary">Cari Transaksi</button>
        <?php if ($scanQuery !== ''): ?>
          <a class="btn secondary" href="?page=handover&amp;type=<?= e($loanType) ?>">Reset</a>
        <?php endif; ?>
      </div>
    </form>

    <div class="qr-scanner-box">
      <button type="button" class="btn secondary full-btn" id="start-qr-scan" aria-expanded="false">
        <?= ui_icon('qr', 17) ?>
        <span>Pindai QR dengan Kamera</span>
      </button>
      <div id="qr-camera-wrap" class="qr-camera-wrap" hidden>
        <video id="qr-video" playsinline muted width="320" height="220"></video>
        <button type="button" class="btn reject btn-sm" id="stop-qr-scan">Hentikan Kamera</button>
      </div>
      <p class="scan-status-msg" id="qr-scan-status" aria-live="polite">
        Kamera siap digunakan di browser yang mendukung pemindaian QR bawaan, atau gunakan kolom pencarian di atas.
      </p>
    </div>
  </aside>

  <section class="panel table-panel">
    <div class="panel-head table-panel-head">
      <div>
        <h3>Daftar siap serah &amp; pengembalian</h3>
        <p>
          <?= $scanQuery !== ''
              ? 'Menampilkan hasil untuk "' . e($scanQuery) . '" (' . count($loans) . ' transaksi).'
              : 'Menampilkan seluruh barang ' . strtolower(e($loanLabel)) . ' yang disetujui atau sedang dipinjam.' ?>
        </p>
      </div>
    </div>

    <?php if (!$loans): ?>
      <div class="empty-state">
        <strong><?= $scanQuery !== '' ? 'Transaksi tidak ditemukan' : 'Tidak ada antrean serah terima' ?></strong>
        <p><?= $scanQuery !== ''
            ? 'Tidak ada transaksi aktif atau siap serah yang cocok dengan kode tersebut.'
            : 'Belum ada permohonan yang disetujui atau barang yang sedang dipinjam.' ?></p>
        <?php if ($scanQuery !== ''): ?>
          <a class="btn secondary" href="?page=handover&amp;type=<?= e($loanType) ?>">Tampilkan Semua</a>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <div class="handover-cards-list">
        <?php foreach ($loans as $l):
            $items = $itemsMap[(int) $l['id']] ?? [];
        ?>
          <article class="handover-loan-card">
            <header class="handover-loan-head">
              <div>
                <code class="mono"><?= e($l['loan_no']) ?></code>
                <strong><?= e($l['borrower']) ?></strong>
                <span class="ledger-meta">
                  <?= e($l['unit'] ?: 'Tanpa unit') ?>
                  &middot; <?= e(format_date_id($l['start_date'])) ?> s.d. <?= e(format_date_id($l['due_date'])) ?>
                </span>
              </div>
              <div class="handover-head-actions">
                <span class="pill <?= e($l['status']) ?>"><?= e(status_label($l['status'])) ?></span>
                <a class="btn secondary btn-sm" href="?page=bast&amp;id=<?= (int) $l['id'] ?>" target="_blank" rel="noopener">Cetak BAST</a>
              </div>
            </header>

            <div class="handover-items">
              <?php foreach ($items as $it): ?>
                <div class="handover-item-row">
                  <div class="handover-item-info">
                    <code class="mono"><?= e($it['asset_code']) ?></code>
                    <strong><?= e($it['asset_name']) ?></strong>
                    <span class="pill <?= e($it['item_status']) ?>"><?= e(status_label($it['item_status'])) ?></span>
                  </div>

                  <?php if ($it['item_status'] === 'disetujui'): ?>
                    <form method="post" class="handover-action-form">
                      <input type="hidden" name="csrf" value="<?= csrf() ?>">
                      <input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
                      <input type="hidden" name="item_id" value="<?= (int) $it['id'] ?>">
                      <input type="hidden" name="back" value="handover">
                      <input type="hidden" name="loan_type" value="<?= e($loanType) ?>">
                      <input type="hidden" name="scan_back" value="<?= e($scanQuery) ?>">
                      <label class="sr-only" for="co-cond-<?= (int) $it['id'] ?>">Kondisi dan kelengkapan saat diserahkan</label>
                      <input id="co-cond-<?= (int) $it['id'] ?>" name="condition" placeholder="Kondisi &amp; kelengkapan keluar" required>
                      <button type="submit" name="action" value="checkout" class="btn primary btn-sm">Serahkan</button>
                    </form>
                  <?php elseif (in_array($it['item_status'], ['dipinjam', 'terlambat'], true)): ?>
                    <form method="post" class="handover-action-form" onsubmit="return confirm('Konfirmasi barang telah diterima kembali?')">
                      <input type="hidden" name="csrf" value="<?= csrf() ?>">
                      <input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
                      <input type="hidden" name="item_id" value="<?= (int) $it['id'] ?>">
                      <input type="hidden" name="back" value="handover">
                      <input type="hidden" name="loan_type" value="<?= e($loanType) ?>">
                      <input type="hidden" name="scan_back" value="<?= e($scanQuery) ?>">
                      <label class="sr-only" for="ret-cond-<?= (int) $it['id'] ?>">Catatan kondisi kembali</label>
                      <input id="ret-cond-<?= (int) $it['id'] ?>" name="condition" placeholder="Catatan kondisi kembali" required>
                      <select name="asset_condition" aria-label="Status fisik aset <?= e($it['asset_name']) ?>" required>
                        <option value="">Kondisi fisik</option>
                        <option value="baik">Baik</option>
                        <option value="rusak_ringan">Rusak ringan (buka tiket)</option>
                        <option value="rusak_berat">Rusak berat (buka tiket)</option>
                        <option value="perawatan">Perlu perawatan</option>
                      </select>
                      <button type="submit" name="action" value="return" class="btn primary btn-sm">Terima</button>
                    </form>
                  <?php else: ?>
                    <span class="muted-text">Sudah <?= e(strtolower(status_label($it['item_status']))) ?></span>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</div>
