<?php
require_staff();
$adminUser = auth_user();
$pageTitle = $pageTitle ?? 'Dashboard';
$pageSubtitle = $pageSubtitle ?? '';
$activeNav = $activeNav ?? 'dashboard';
$authUser = $adminUser;

$pendingDonations = 0;
$newServices = 0;
$newAccessRequests = 0;
try {
    $pendingDonations = (int) db()->query("SELECT COUNT(*) FROM donations WHERE status = 'pending'")->fetchColumn();
    $newServices = (int) db()->query("SELECT COUNT(*) FROM service_requests WHERE status = 'baru'")->fetchColumn();
    if (table_exists('access_requests')) {
        $newAccessRequests = (int) db()->query("SELECT COUNT(*) FROM access_requests WHERE status = 'baru'")->fetchColumn();
    }
} catch (Throwable $e) {
}

function admin_nav_active(string $key, string $active): string
{
    return $key === $active ? 'active' : '';
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?> - Admin <?= e(setting('masjid_name')) ?></title>
  <meta name="theme-color" content="#073b2d">
  <link rel="icon" href="<?= e(masjid_logo_url()) ?>">
  <link rel="stylesheet" href="<?= asset_url('vendor/bootstrap/bootstrap.min.css') ?>">
  <link rel="stylesheet" href="<?= asset_url('vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
  <link rel="stylesheet" href="<?= asset_url('css/app.css') ?>">
</head>
<body class="admin-body">
  <div class="admin-shell">
    <aside class="admin-sidebar" id="adminSidebar">
      <a class="sidebar-brand" href="<?= base_url('admin/index.php') ?>">
        <img src="<?= e(masjid_logo_url()) ?>" alt="Logo">
        <span>
          <span class="name d-block">Aplikasi Amin</span>
          <span class="sub d-block">Masjid Nusantara</span>
        </span>
      </a>
      <div class="sidebar-scroll">
        <div class="sidebar-section">Ringkasan</div>
        <ul class="sidebar-nav">
          <li><a class="<?= admin_nav_active('dashboard', $activeNav) ?>" href="<?= base_url('admin/index.php') ?>"><i class="bi bi-grid-1x2"></i>Dashboard</a></li>
        </ul>
        <div class="sidebar-section">Manajemen</div>
        <ul class="sidebar-nav">
          <li><a class="<?= admin_nav_active('finance', $activeNav) ?>" href="<?= base_url('admin/keuangan.php') ?>"><i class="bi bi-wallet2"></i>Keuangan</a></li>
          <li><a class="<?= admin_nav_active('donations', $activeNav) ?>" href="<?= base_url('admin/donasi.php') ?>"><i class="bi bi-heart-pulse"></i>Verifikasi Donasi<?php if ($pendingDonations > 0): ?><span class="nav-badge"><?= $pendingDonations ?></span><?php endif; ?></a></li>
          <li><a class="<?= admin_nav_active('reports', $activeNav) ?>" href="<?= base_url('admin/laporan.php') ?>"><i class="bi bi-bar-chart-line"></i>Laporan & Export</a></li>
          <li><a class="<?= admin_nav_active('ziswaf', $activeNav) ?>" href="<?= base_url('admin/ziswaf.php') ?>"><i class="bi bi-cash-stack"></i>ZISWAF</a></li>
          <li><a class="<?= admin_nav_active('qurban', $activeNav) ?>" href="<?= base_url('admin/kurban.php') ?>"><i class="bi bi-piggy-bank"></i>Kurban</a></li>
          <li><a class="<?= admin_nav_active('jamaah', $activeNav) ?>" href="<?= base_url('admin/jamaah.php') ?>"><i class="bi bi-people"></i>Data Jamaah</a></li>
          <li><a class="<?= admin_nav_active('assets', $activeNav) ?>" href="<?= base_url('admin/aset.php') ?>"><i class="bi bi-box-seam"></i>Aset & Inventaris</a></li>
        </ul>
        <div class="sidebar-section">Publikasi</div>
        <ul class="sidebar-nav">
          <li><a class="<?= admin_nav_active('events', $activeNav) ?>" href="<?= base_url('admin/kegiatan.php') ?>"><i class="bi bi-calendar-event"></i>Kegiatan & Kajian</a></li>
          <li><a class="<?= admin_nav_active('announcements', $activeNav) ?>" href="<?= base_url('admin/pengumuman.php') ?>"><i class="bi bi-megaphone"></i>Pengumuman</a></li>
          <li><a class="<?= admin_nav_active('letters', $activeNav) ?>" href="<?= base_url('admin/surat.php') ?>"><i class="bi bi-file-earmark-text"></i>Surat & Dokumen</a></li>
        </ul>
        <div class="sidebar-section">Pelayanan</div>
        <ul class="sidebar-nav">
          <li><a class="<?= admin_nav_active('services', $activeNav) ?>" href="<?= base_url('admin/layanan.php') ?>"><i class="bi bi-headset"></i>Layanan Jamaah<?php if ($newServices > 0): ?><span class="nav-badge"><?= $newServices ?></span><?php endif; ?></a></li>
        </ul>
        <div class="sidebar-section">Sistem</div>
        <ul class="sidebar-nav">
          <li><a class="<?= admin_nav_active('accounts', $activeNav) ?>" href="<?= base_url('admin/akun-keuangan.php') ?>"><i class="bi bi-diagram-3"></i>Akun COA</a></li>
          <li><a class="<?= admin_nav_active('users', $activeNav) ?>" href="<?= base_url('admin/pengguna.php') ?>"><i class="bi bi-person-gear"></i>Pengguna</a></li>
          <li><a class="<?= admin_nav_active('access', $activeNav) ?>" href="<?= base_url('admin/permintaan-akses.php') ?>"><i class="bi bi-key"></i>Permintaan Akses<?php if ($newAccessRequests > 0): ?><span class="nav-badge"><?= $newAccessRequests ?></span><?php endif; ?></a></li>
          <li><a class="<?= admin_nav_active('settings', $activeNav) ?>" href="<?= base_url('admin/pengaturan.php') ?>"><i class="bi bi-gear"></i>Pengaturan</a></li>
          <li><a href="<?= base_url('admin/pengaturan.php#reset-data') ?>"><i class="bi bi-trash3"></i>Hapus Data</a></li>
          <li><a class="<?= admin_nav_active('log', $activeNav) ?>" href="<?= base_url('admin/log.php') ?>"><i class="bi bi-clock-history"></i>Log Aktivitas</a></li>
          <li><a href="<?= base_url() ?>" target="_blank"><i class="bi bi-box-arrow-up-right"></i>Lihat Website</a></li>
        </ul>
      </div>
      <div class="sidebar-user">
        <div class="avatar"><?= e(initials($adminUser['name'])) ?></div>
        <div>
          <div class="name"><?= e($adminUser['name']) ?></div>
          <div class="role"><?= e(user_role_label($adminUser['role'])) ?></div>
        </div>
        <form method="post" action="<?= base_url('logout.php') ?>" class="ms-auto"><?= csrf_field() ?>
          <button type="submit" class="logout border-0 bg-transparent p-1" title="Keluar"><i class="bi bi-box-arrow-right"></i></button>
        </form>
      </div>
    </aside>
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <div class="admin-main">
      <header class="admin-topbar">
        <button class="sidebar-toggle" id="sidebarToggle" type="button" aria-label="Buka menu"><i class="bi bi-list"></i></button>
        <div>
          <div class="topbar-title"><?= e($pageTitle) ?></div>
          <div class="topbar-sub"><?= e($pageSubtitle ?: 'Aplikasi Masjid Nusantara') ?></div>
        </div>
        <div class="topbar-actions">
          <a class="topbar-icon" href="<?= base_url('admin/donasi.php') ?>" title="Verifikasi donasi"><i class="bi bi-heart"></i><?php if ($pendingDonations > 0): ?><span class="dot"></span><?php endif; ?></a>
          <a class="topbar-icon d-none d-sm-inline-flex" href="<?= base_url() ?>" target="_blank" title="Lihat website"><i class="bi bi-globe2"></i></a>
          <div class="dropdown">
            <button class="topbar-user border-0" data-bs-toggle="dropdown" aria-expanded="false">
              <span class="avatar"><?= e(initials($adminUser['name'])) ?></span>
              <span class="text-start">
                <span class="name d-block"><?= e($adminUser['name']) ?></span>
                <span class="role d-block"><?= e(user_role_label($adminUser['role'])) ?></span>
              </span>
              <i class="bi bi-chevron-down small text-muted"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow border-0 mt-2">
              <li><a class="dropdown-item" href="<?= base_url('admin/pengaturan.php') ?>"><i class="bi bi-gear me-2"></i>Pengaturan</a></li>
              <li><a class="dropdown-item" href="<?= base_url() ?>" target="_blank"><i class="bi bi-globe2 me-2"></i>Lihat Website</a></li>
              <li><hr class="dropdown-divider"></li>
              <li>
                <form method="post" action="<?= base_url('logout.php') ?>"><?= csrf_field() ?>
                  <button class="dropdown-item text-danger" type="submit"><i class="bi bi-box-arrow-right me-2"></i>Keluar</button>
                </form>
              </li>
            </ul>
          </div>
        </div>
      </header>

      <main class="admin-content">
        <div class="container-fluid">
          <?php foreach (flashes() as $flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show alert-auto" role="alert">
              <?= e($flash['message']) ?>
              <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
          <?php endforeach; ?>
