<?php
declare(strict_types=1);
$scopedPage = in_array($page, ['catalog', 'request', 'my', 'approval', 'handover'], true) ? $page : 'catalog';
?><!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title[1]) ?> - <?= e($config['app_name']) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
  <link rel="stylesheet" href="assets/style.css?v=20261215-ledger1">
</head>
<body>
<a class="skip-link" href="#main-content">Langsung ke isi utama</a>
<div class="app-shell">
  <aside class="sidebar" id="sidebar" aria-label="Navigasi aplikasi">
    <div class="brand">
      <img class="brand-logo" src="assets/logo-smti-padang.png" alt="Logo SMK SMTI Padang" width="40" height="40">
      <div>
        <strong>Peminjaman Barang</strong>
        <span>SMK SMTI Padang</span>
      </div>
    </div>

    <div class="scope-switch-wrap" role="group" aria-label="Jenis peminjaman aktif">
      <span class="nav-group-label">Jenis peminjaman</span>
      <div class="scope-switch">
        <a class="<?= $loanType === 'sementara' ? 'active' : '' ?>" href="?page=<?= e($scopedPage) ?>&amp;type=sementara">Sementara</a>
        <a class="<?= $loanType === 'jangka_panjang' ? 'active' : '' ?>" href="?page=<?= e($scopedPage) ?>&amp;type=jangka_panjang">Jangka Panjang</a>
      </div>
    </div>

    <nav class="sidebar-nav">
      <a class="nav-item <?= $page === 'dashboard' ? 'active' : '' ?>" href="?page=dashboard">
        <?= ui_icon('dashboard') ?>
        <span>Dashboard</span>
      </a>

      <span class="nav-group-label">Layanan <?= e($loanLabel) ?></span>
      <a class="nav-item <?= $page === 'catalog' ? 'active' : '' ?>" href="?page=catalog&amp;type=<?= e($loanType) ?>">
        <?= ui_icon('catalog') ?>
        <span>Katalog &amp; Jadwal</span>
      </a>
      <a class="nav-item <?= $page === 'request' ? 'active' : '' ?>" href="?page=request&amp;type=<?= e($loanType) ?>">
        <?= ui_icon('plus') ?>
        <span>Ajukan Peminjaman</span>
      </a>
      <a class="nav-item <?= $page === 'my' ? 'active' : '' ?>" href="?page=my&amp;type=<?= e($loanType) ?>">
        <?= ui_icon('loans') ?>
        <span>Peminjaman Saya</span>
        <?php if ($mineCounts[$loanType]): ?>
          <b class="nav-count"><?= (int) $mineCounts[$loanType] ?></b>
        <?php endif; ?>
      </a>
      <a class="nav-item <?= $page === 'notifications' ? 'active' : '' ?>" href="?page=notifications">
        <?= ui_icon('bell') ?>
        <span>Pengingat</span>
        <?php if ($notifTotal): ?>
          <b class="nav-count"><?= (int) $notifTotal ?></b>
        <?php endif; ?>
      </a>

      <?php if ($isStaff): ?>
        <span class="nav-group-label">Operasional Sarpras</span>
        <?php if ($canApprove): ?>
          <a class="nav-item <?= $page === 'approval' ? 'active' : '' ?>" href="?page=approval&amp;type=<?= e($loanType) ?>">
            <?= ui_icon('approval') ?>
            <span>Persetujuan</span>
            <?php if ($pendingCounts[$loanType]): ?>
              <b class="nav-count"><?= (int) $pendingCounts[$loanType] ?></b>
            <?php endif; ?>
          </a>
        <?php endif; ?>
        <?php if ($canHandover): ?>
          <a class="nav-item <?= $page === 'handover' ? 'active' : '' ?>" href="?page=handover&amp;type=<?= e($loanType) ?>">
            <?= ui_icon('qr') ?>
            <span>Serah Terima &amp; Scan</span>
          </a>
        <?php endif; ?>
        <a class="nav-item <?= in_array($page, ['assets', 'asset_history'], true) ? 'active' : '' ?>" href="?page=assets">
          <?= ui_icon('assets') ?>
          <span>Data Aset &amp; Perawatan</span>
          <?php if ($openMaintenanceCount): ?>
            <b class="nav-count"><?= (int) $openMaintenanceCount ?></b>
          <?php endif; ?>
        </a>
        <a class="nav-item <?= $page === 'reports' ? 'active' : '' ?>" href="?page=reports">
          <?= ui_icon('reports') ?>
          <span>Laporan</span>
        </a>
      <?php endif; ?>

      <?php if (can(['admin'])): ?>
        <span class="nav-group-label">Administrasi</span>
        <a class="nav-item <?= $page === 'users' ? 'active' : '' ?>" href="?page=users">
          <?= ui_icon('users') ?>
          <span>Pengguna</span>
        </a>
      <?php endif; ?>
    </nav>

    <div class="sidebar-note">
      <strong><?= e(role_label(user()['role'])) ?></strong>
      <p><?= e(user()['unit'] ?: 'SMK SMTI Padang') ?></p>
    </div>
  </aside>

  <div class="app-main-wrap">
    <header class="topbar">
      <button type="button" class="menu-toggle" id="menu-toggle" aria-controls="sidebar" aria-expanded="false">
        <?= ui_icon('menu') ?>
        <span>Menu</span>
      </button>

      <div class="page-heading">
        <span class="page-section-kicker"><?= e($title[0]) ?></span>
        <h1><?= e($title[1]) ?></h1>
      </div>

      <div class="top-actions">
        <div class="notif-wrap">
          <button type="button" class="icon-btn" id="notif-toggle" aria-expanded="false" aria-controls="notif-popover" aria-label="Buka ringkasan pengingat">
            <?= ui_icon('bell', 19) ?>
            <?php if ($notifTotal): ?>
              <span class="badge-dot-count" aria-hidden="true"><?= (int) $notifTotal ?></span>
            <?php endif; ?>
          </button>
          <div class="popover-panel" id="notif-popover" hidden role="region" aria-label="Pengingat terbaru">
            <div class="popover-head">
              <strong>Pengingat aktif</strong>
              <a href="?page=notifications">Lihat semua</a>
            </div>
            <?php if (!$headerReminders): ?>
              <p class="popover-empty">Tidak ada jatuh tempo atau persetujuan tertunda saat ini.</p>
            <?php else: ?>
              <ul class="popover-list">
                <?php foreach (array_slice($headerReminders, 0, 5) as $rem): ?>
                  <li>
                    <a href="<?= $isStaff && $rem['status'] === 'menunggu' ? '?page=approval&amp;type=' . e($rem['loan_type']) : '?page=notifications' ?>">
                      <strong><?= e($rem['asset_name']) ?></strong>
                      <span>
                        <code class="mono"><?= e($rem['loan_no']) ?></code>
                        &middot; <?= e(status_label($rem['status'])) ?>
                        <?php if (in_array($rem['status'], ['dipinjam', 'terlambat'], true)): ?>
                          (jatuh tempo <?= e(format_date_id($rem['due_date'])) ?>)
                        <?php endif; ?>
                      </span>
                    </a>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
          </div>
        </div>

        <details class="profile-dropdown" id="profile-dropdown">
          <summary class="profile-trigger">
            <span class="avatar" aria-hidden="true"><?= e($initials) ?></span>
            <span class="profile-meta">
              <strong><?= e(user()['name']) ?></strong>
              <span><?= e(role_label(user()['role'])) ?></span>
            </span>
          </summary>
          <div class="profile-menu" role="menu">
            <div class="profile-menu-info">
              <strong><?= e(user()['name']) ?></strong>
              <small><?= e(user()['unit'] ?: 'Unit belum diisi') ?></small>
            </div>
            <a role="menuitem" href="?page=profile">Ganti Password</a>
            <a role="menuitem" class="danger-link" href="logout.php">Keluar dari Akun</a>
          </div>
        </details>
      </div>
    </header>

    <main id="main-content" class="content" tabindex="-1">
      <?php if ($flash): ?>
        <div class="alert <?= $flash[1] === 'danger' ? 'danger' : 'success' ?>" role="status" aria-live="polite">
          <?= e($flash[0]) ?>
        </div>
      <?php endif; ?>
