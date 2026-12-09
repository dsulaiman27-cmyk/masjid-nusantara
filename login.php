<?php
require_once __DIR__ . '/includes/bootstrap.php';

$existing = auth_user();
if ($existing) {
    redirect('admin/index.php');
}

if (is_post()) {
    $email = trim((string) post('email'));
    $password = (string) post('password');
    if ($email === '' || $password === '') {
        flash('danger', 'Email dan password wajib diisi.');
        keep_old(['email' => $email]);
        redirect('login.php');
    }
    [$ok, $result] = auth_attempt($email, $password);
    if ($ok) {
        unset($_SESSION['redirect_after_login']);
        flash('success', 'Selamat datang, ' . $result['name'] . '.');
        redirect('admin/index.php');
    }
    flash('danger', $result);
    keep_old(['email' => $email]);
    redirect('login.php');
}

$pageTitle = 'Masuk - ' . APP_NAME;
$emailOld = old('email');
clear_old();
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <meta name="theme-color" content="#073b2d">
  <link rel="icon" href="<?= e(masjid_logo_url()) ?>">
  <link rel="stylesheet" href="<?= asset_url('vendor/bootstrap/bootstrap.min.css') ?>">
  <link rel="stylesheet" href="<?= asset_url('vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
  <link rel="stylesheet" href="<?= asset_url('css/app.css') ?>">
</head>
<body>
<div class="auth-page">
  <section class="auth-visual<?= has_custom_masjid_image() ? ' has-photo' : '' ?>"<?= has_custom_masjid_image() ? ' style="--masjid-photo:url(\'' . e(masjid_image_url()) . '\')"' : '' ?>>
    <a class="brand-lockup" href="<?= base_url() ?>">
      <img src="<?= e(masjid_logo_url()) ?>" alt="Logo" style="width:48px;height:48px">
      <span>
        <span class="brand-name d-block text-white"><?= e(setting('masjid_name')) ?></span>
        <span class="brand-sub d-block" style="color:rgba(255,255,255,.45)">Portal Pengurus</span>
      </span>
    </a>
    <div class="auth-visual-copy">
      <div class="hero-eyebrow mb-3"><i class="bi bi-stars"></i> Ruang Kerja Pengurus</div>
      <h2>Kelola masjid dengan amanah, rapi, dan transparan.</h2>
      <p class="mt-3">Satu ruang kerja untuk keuangan, jamaah, ZISWAF, kurban, aset, kegiatan, surat, dan pelayanan jamaah.</p>
      <div class="auth-feature-grid mt-4">
        <div class="auth-feature"><i class="bi bi-wallet2"></i><span>Keuangan &amp; laporan</span></div>
        <div class="auth-feature"><i class="bi bi-people"></i><span>Data jamaah</span></div>
        <div class="auth-feature"><i class="bi bi-heart"></i><span>ZISWAF &amp; kurban</span></div>
        <div class="auth-feature"><i class="bi bi-file-earmark-text"></i><span>Surat &amp; layanan</span></div>
      </div>
      <div class="auth-trust">
        <span><i class="bi bi-shield-check"></i>Akses berjenjang</span>
        <span><i class="bi bi-lock"></i>Sesi aman</span>
        <span><i class="bi bi-eye"></i>Transparan</span>
      </div>
    </div>
    <div class="auth-credit">
      <span>&copy; 2027 Masjid Nusantara v<?= APP_VERSION ?></span>
      <span>UI/UX Design: M. Sukma Wijaya</span>
    </div>
  </section>

  <section class="auth-form-wrap">
    <div class="auth-card auth-login-card">
      <div class="auth-login-head">
        <div class="auth-login-mark"><i class="bi bi-mosque"></i></div>
        <div>
          <span class="auth-login-badge"><i class="bi bi-shield-lock"></i>Area Pengurus</span>
          <div class="text-muted" style="font-size:.72rem"><?= e(setting('masjid_name')) ?></div>
        </div>
      </div>
      <h1>Selamat datang kembali</h1>
      <p class="text-muted mb-4" style="font-size:.86rem">Masuk dengan akun pengurus untuk melanjutkan.</p>

      <?php if (get('logout')): ?>
        <div class="alert alert-info alert-auto">Anda telah keluar dari aplikasi.</div>
      <?php endif; ?>
      <?php foreach (flashes() as $flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?> alert-auto"><?= e($flash['message']) ?></div>
      <?php endforeach; ?>

      <form method="post" novalidate>
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label" for="email">Email</label>
          <div class="input-group auth-input">
            <span class="input-group-text"><i class="bi bi-envelope"></i></span>
            <input type="email" class="form-control" id="email" name="email" value="<?= e($emailOld) ?>" placeholder="nama@email.com" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus>
          </div>
        </div>
        <div class="mb-2">
          <div class="d-flex justify-content-between align-items-center">
            <label class="form-label" for="password">Password</label>
            <a href="<?= base_url('lupa-akses.php') ?>" class="small text-decoration-none text-green">Lupa password?</a>
          </div>
          <div class="input-group auth-input">
            <span class="input-group-text"><i class="bi bi-lock"></i></span>
            <input type="password" class="form-control" id="password" name="password" placeholder="Masukkan password" autocomplete="current-password" required>
            <button class="btn btn-outline-secondary" type="button" id="togglePassword" tabindex="-1" aria-label="Tampilkan password"><i class="bi bi-eye"></i></button>
          </div>
        </div>
        <button class="btn btn-primary w-100 btn-lg auth-submit mt-3" type="submit">Masuk ke Dashboard <i class="bi bi-arrow-right ms-2"></i></button>
      </form>

      <div class="auth-hint mt-3"><i class="bi bi-info-circle me-1"></i>Akses hanya untuk pengurus masjid yang terdaftar. Hubungi admin bila akun Anda belum aktif.</div>

      <div class="text-center mt-3">
        <a href="<?= base_url() ?>" class="text-muted small"><i class="bi bi-arrow-left me-1"></i>Kembali ke website masjid</a>
      </div>

      <div class="auth-credit auth-credit-mobile d-lg-none mt-4 text-center">
        <span>&copy; 2027 Masjid Nusantara v<?= APP_VERSION ?></span>
        <span>UI/UX Design: M. Sukma Wijaya</span>
      </div>
    </div>
  </section>
</div>
<script>
document.getElementById('togglePassword').addEventListener('click', function () {
  var input = document.getElementById('password');
  var icon = this.querySelector('i');
  if (input.type === 'password') { input.type = 'text'; icon.className = 'bi bi-eye-slash'; this.setAttribute('aria-label', 'Sembunyikan password'); }
  else { input.type = 'password'; icon.className = 'bi bi-eye'; this.setAttribute('aria-label', 'Tampilkan password'); }
});
</script>
</body>
</html>
