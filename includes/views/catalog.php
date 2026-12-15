<?php
declare(strict_types=1);

$filterStart = valid_iso_date($_GET['start'] ?? '') ? (string) $_GET['start'] : '';
$filterDue = valid_iso_date($_GET['due'] ?? '') ? (string) $_GET['due'] : '';
if ($filterStart !== '' && $filterDue !== '' && $filterDue < $filterStart) {
    $filterDue = $filterStart;
}

$st = $pdo->prepare(
    "SELECT * FROM assets
     WHERE availability <> 'nonaktif'
       AND loan_scope IN (?, 'keduanya')
     ORDER BY category, name, asset_code"
);
$st->execute([$loanType]);
$assets = $st->fetchAll();

$categories = array_values(array_unique(array_filter(array_column($assets, 'category'))));
sort($categories);

$dateConflicts = [];
if ($filterStart !== '' && $filterDue !== '' && $assets) {
    $cst = $pdo->prepare(
        "SELECT DISTINCT li.asset_id
         FROM loan_items li
         JOIN loans l ON l.id = li.loan_id
         WHERE li.item_status IN ('menunggu','disetujui','dipinjam','terlambat')
           AND l.start_date <= ?
           AND l.due_date >= ?"
    );
    $cst->execute([$filterDue, $filterStart]);
    foreach ($cst->fetchAll(PDO::FETCH_COLUMN) as $cid) {
        $dateConflicts[(int) $cid] = true;
    }
}

$upcomingSt = $pdo->query(
    "SELECT li.asset_id, l.start_date, l.due_date, li.item_status
     FROM loan_items li
     JOIN loans l ON l.id = li.loan_id
     WHERE li.item_status IN ('menunggu','disetujui','dipinjam','terlambat')
       AND l.due_date >= CURDATE()
     ORDER BY l.start_date ASC"
);
$bookingsByAsset = [];
foreach ($upcomingSt->fetchAll() as $bk) {
    $bookingsByAsset[(int) $bk['asset_id']][] = $bk;
}
?>

<section class="section-tools">
  <div>
    <h2>Katalog &amp; Kalender Ketersediaan <?= e($loanLabel) ?></h2>
    <p>Pilih rentang tanggal untuk memastikan barang tidak bentrok dengan jadwal lain, lalu tandai beberapa barang sekaligus jika ingin meminjam dalam satu permohonan.</p>
  </div>
  <a class="btn primary" href="?page=request&amp;type=<?= e($loanType) ?>">Formulir Pengajuan</a>
</section>

<form method="get" class="panel date-check-bar" aria-label="Cek ketersediaan berdasarkan tanggal">
  <input type="hidden" name="page" value="catalog">
  <input type="hidden" name="type" value="<?= e($loanType) ?>">
  <div class="date-check-fields">
    <label for="cat-start">
      Tanggal mulai pakai
      <input id="cat-start" type="date" name="start" min="<?= date('Y-m-d') ?>" value="<?= e($filterStart) ?>">
    </label>
    <label for="cat-due">
      Tanggal kembali
      <input id="cat-due" type="date" name="due" min="<?= date('Y-m-d') ?>" value="<?= e($filterDue) ?>">
    </label>
    <div class="date-check-actions">
      <button type="submit" class="btn primary">Cek Bentrok Jadwal</button>
      <?php if ($filterStart !== '' || $filterDue !== ''): ?>
        <a class="btn secondary" href="?page=catalog&amp;type=<?= e($loanType) ?>">Reset Tanggal</a>
      <?php endif; ?>
    </div>
  </div>
  <?php if ($filterStart !== '' && $filterDue !== ''): ?>
    <p class="date-check-note">
      Menampilkan ketersediaan bebas bentrok untuk rentang <strong><?= e(format_date_id($filterStart)) ?></strong> s.d. <strong><?= e(format_date_id($filterDue)) ?></strong>.
    </p>
  <?php endif; ?>
</form>

<div class="filters-bar">
  <label class="searchbox" for="catalog-search">
    <?= ui_icon('search', 16) ?>
    <span class="sr-only">Cari barang</span>
    <input id="catalog-search" type="search" placeholder="Cari nama, kode aset, merek, atau lokasi">
  </label>

  <label class="sr-only" for="catalog-category">Filter kategori</label>
  <select id="catalog-category" class="filter-select">
    <option value="">Semua kategori</option>
    <?php foreach ($categories as $cat): ?>
      <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
    <?php endforeach; ?>
  </select>

  <div class="filter-pills" role="group" aria-label="Filter ketersediaan">
    <button class="filter active" type="button" data-availability="all">Semua</button>
    <button class="filter" type="button" data-availability="available">Siap Dipinjam</button>
  </div>
</div>

<?php if (!$assets): ?>
  <section class="panel empty-state">
    <strong>Belum ada barang untuk jenis <?= e(strtolower($loanLabel)) ?></strong>
    <p>Belum ada unit aktif yang dialokasikan untuk kategori peminjaman ini.</p>
    <?php if ($canManageAssets): ?>
      <a class="btn secondary" href="?page=assets">Kelola Data Aset</a>
    <?php endif; ?>
  </section>
<?php else: ?>
  <div class="catalog-grid" id="filterable">
    <?php foreach ($assets as $a):
        $aid = (int) $a['id'];
        $hasConflict = $filterStart !== '' && $filterDue !== '' && isset($dateConflicts[$aid]);
        $isHealthy = $a['condition_status'] === 'baik' && $a['availability'] !== 'perawatan';
        $canBook = $isHealthy && ($filterStart !== '' && $filterDue !== '' ? !$hasConflict : $a['availability'] === 'tersedia');
        $assetBookings = $bookingsByAsset[$aid] ?? [];
    ?>
      <article
        class="catalog-card"
        data-available="<?= $canBook ? 'yes' : 'no' ?>"
        data-category="<?= e($a['category'] ?? '') ?>"
      >
        <div class="catalog-card-top">
          <code class="mono asset-tag"><?= e($a['asset_code']) ?></code>
          <?php if ($hasConflict): ?>
            <span class="pill dipesan">Jadwal Bentrok</span>
          <?php else: ?>
            <span class="pill <?= e($a['availability']) ?>"><?= e(status_label($a['availability'])) ?></span>
          <?php endif; ?>
        </div>

        <div class="catalog-card-body">
          <h3><a href="?page=asset_history&amp;id=<?= $aid ?>"><?= e($a['name']) ?></a></h3>
          <p class="catalog-meta">
            <?= e($a['category'] ?: 'Umum') ?>
            <?= $a['brand'] ? ' &middot; ' . e($a['brand']) : '' ?>
            <?= $a['location'] ? ' &middot; ' . e($a['location']) : '' ?>
          </p>

          <dl class="catalog-specs">
            <div>
              <dt>Kondisi</dt>
              <dd><?= e(status_label($a['condition_status'])) ?></dd>
            </div>
            <div>
              <dt>Jadwal terdekat</dt>
              <dd>
                <?php if ($assetBookings): ?>
                  <?= e(format_date_id($assetBookings[0]['start_date'])) ?> s.d. <?= e(format_date_id($assetBookings[0]['due_date'])) ?>
                <?php else: ?>
                  Kosong
                <?php endif; ?>
              </dd>
            </div>
          </dl>
        </div>

        <div class="catalog-card-actions">
          <a class="btn secondary" href="?page=asset_history&amp;id=<?= $aid ?>">Jadwal &amp; QR</a>
          <?php if ($canBook): ?>
            <button
              type="button"
              class="btn primary cart-toggle"
              data-cart-id="<?= $aid ?>"
              data-cart-name="<?= e($a['name']) ?>"
              data-cart-code="<?= e($a['asset_code']) ?>"
              aria-pressed="false"
            >
              + Pilih
            </button>
          <?php else: ?>
            <button type="button" class="btn secondary" disabled>Tidak Tersedia</button>
          <?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
  </div>

  <div class="panel empty-state" id="catalog-empty-filter" hidden>
    <strong>Tidak ada barang yang cocok</strong>
    <p>Coba ubah kata kunci pencarian, kategori, atau filter ketersediaan.</p>
    <button type="button" class="btn secondary" id="reset-catalog-filters">Reset Filter</button>
  </div>
<?php endif; ?>

<aside class="cart-bar" id="loan-cart-bar" hidden aria-live="polite" aria-label="Keranjang peminjaman">
  <div class="cart-bar-info">
    <strong id="cart-count-label">0 barang dipilih</strong>
    <span id="cart-items-preview"></span>
  </div>
  <div class="cart-bar-actions">
    <button type="button" class="btn secondary" id="cart-clear-btn">Kosongkan</button>
    <a
      class="btn primary"
      id="cart-submit-link"
      href="?page=request&amp;type=<?= e($loanType) ?><?= $filterStart ? '&amp;start=' . urlencode($filterStart) : '' ?><?= $filterDue ? '&amp;due=' . urlencode($filterDue) : '' ?>"
    >
      Ajukan Sekarang
    </a>
  </div>
</aside>
