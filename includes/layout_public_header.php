<?php
$pageTitle = $pageTitle ?? ('Beranda - ' . setting('masjid_name'));
$metaDescription = $metaDescription ?? setting('about');
$activeNav = $activeNav ?? '';
$bodyClass = $bodyClass ?? 'public-body';
$pageStyles = $pageStyles ?? [];
$layoutPrayer = $layoutPrayer ?? prayer_today();
$GLOBALS['amin_layout_prayer'] = $layoutPrayer;
$authUser = auth_user();
$masjidName = setting('masjid_name');
$siteLogo = masjid_logo_url();
$sitePhoto = masjid_image_url();
if (has_custom_masjid_image()) {
    $bodyClass .= ' has-masjid-photo';
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <meta name="description" content="<?= e(truncate_text($metaDescription, 170)) ?>">
  <meta name="theme-color" content="#0b5d46">
  <link rel="icon" href="<?= e($siteLogo) ?>">
  <link rel="stylesheet" href="<?= asset_url('vendor/bootstrap/bootstrap.min.css') ?>">
  <link rel="stylesheet" href="<?= asset_url('vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
  <link rel="stylesheet" href="<?= asset_url('css/app.css') ?>">
  <?php foreach ($pageStyles as $style): ?><link rel="stylesheet" href="<?= e($style) ?>"><?php endforeach; ?>
  <?php if (has_custom_masjid_image()): ?><style>:root{--masjid-photo:url('<?= e($sitePhoto) ?>')}</style><?php endif; ?>
</head>
<body class="<?= e($bodyClass) ?>">
  <?php
  // Bilah atas dirender dari file HTML statis includes/parts/header-public.html
  if ($authUser && is_staff()) {
      $authActions = '<a class="btn btn-soft btn-sm" href="' . e(base_url('admin/index.php')) . '">'
          . '<i class="bi bi-grid-1x2 me-1"></i>Dashboard</a>';
  } else {
      $authActions = '<a class="btn btn-soft btn-sm" href="' . e(base_url('login.php')) . '">'
          . '<i class="bi bi-box-arrow-in-right me-1"></i>Masuk</a>';
  }
  echo render_part('header-public', [
      'TANGGAL' => e(tanggal_id(date('Y-m-d'), true)),
      'HIJRI' => e(hijri_label($layoutPrayer['date']['hijri'] ?? null)),
      'PHONE' => e(setting('phone')),
      'PHONE_HREF' => e(preg_replace('/[^0-9+]/', '', setting('phone'))),
      'EMAIL' => e(setting('email')),
      'ADMIN_URL' => e(base_url('admin/index.php')),
      'BASE_URL' => e(base_url()),
      'LOGO_URL' => e($siteLogo),
      'MASJID_NAME' => e($masjidName),
      'ACTIVE_HOME' => $activeNav === 'home' ? 'active' : '',
      'ACTIVE_IBADAH' => in_array($activeNav, ['prayer', 'qibla'], true) ? 'active' : '',
      'ACTIVE_INFO' => in_array($activeNav, ['events', 'announcements', 'finance'], true) ? 'active' : '',
      'ACTIVE_LAYANAN' => in_array($activeNav, ['donation', 'ziswaf', 'qurban', 'services'], true) ? 'active' : '',
      'ACTIVE_ABOUT' => $activeNav === 'about' ? 'active' : '',
      'JADWAL_URL' => e(base_url('jadwal-sholat.php')),
      'KIBLAT_URL' => e(base_url('arah-kiblat.php')),
      'KAJIAN_URL' => e(base_url('kajian.php')),
      'PENGUMUMAN_URL' => e(base_url('pengumuman.php')),
      'TRANSPARANSI_URL' => e(base_url('transparansi.php')),
      'DONASI_URL' => e(base_url('donasi.php')),
      'ZISWAF_URL' => e(base_url('ziswaf.php')),
      'KURBAN_URL' => e(base_url('kurban.php')),
      'LAYANAN_URL' => e(base_url('layanan.php')),
      'TENTANG_URL' => e(base_url('tentang.php')),
      'AUTH_ACTIONS' => $authActions,
  ]);
  ?>

  <?php foreach (flashes() as $flash): ?>
    <div class="container mt-3">
      <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show alert-auto mb-0" role="alert">
        <?= e($flash['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
      </div>
    </div>
  <?php endforeach; ?>
