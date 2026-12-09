<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (auth_user()) {
    redirect('admin/index.php');
}

$errors = [];
$created = null;
$checked = null;
$waNumber = preg_replace('/\D/', '', (string) setting('admin_whatsapp'));
if ($waNumber !== '' && strpos($waNumber, '0') === 0) {
    $waNumber = '62' . substr($waNumber, 1);
}
$waMessage = 'Assalamualaikum, saya menghubungi via Aplikasi Amin untuk keperluan pemulihan akses akun.';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) post('action');

    if ($action === 'request') {
        $requestType = (string) post('request_type') === 'account' ? 'account' : 'password';
        $name = trim((string) post('name'));
        $email = strtolower(trim((string) post('email')));
        $phone = trim((string) post('phone'));
        $message = trim((string) post('message'));

        if (mb_strlen($name) < 3) $errors[] = 'Nama lengkap minimal 3 karakter.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Alamat email tidak valid.';
        if (mb_strlen($message) > 1000) $errors[] = 'Keterangan maksimal 1000 karakter.';
        if ($phone !== '' && !preg_match('/^[0-9+\-\s]{6,20}$/', $phone)) $errors[] = 'Nomor telepon tidak valid.';

        if (!$errors) {
            try {
                $ticket = next_access_ticket();
                $stmt = db()->prepare('INSERT INTO access_requests (ticket_no, request_type, name, email, phone, message, status, user_id) VALUES (?,?,?,?,?,?,?,?)');
                $stmt->execute([
                    $ticket,
                    $requestType,
                    $name,
                    $email,
                    $phone ?: null,
                    $message ?: null,
                    'baru',
                    null,
                ]);

                // cocokkan dengan pengguna terdaftar (hanya untuk ditampilkan ke pengurus)
                $match = db()->prepare('SELECT id, name, role, is_active FROM users WHERE email = ? LIMIT 1');
                $match->execute([$email]);
                $matched = $match->fetch() ?: null;
                if ($matched) {
                    db()->prepare('UPDATE access_requests SET user_id = ? WHERE ticket_no = ?')->execute([(int) $matched['id'], $ticket]);
                }

                log_activity('create', 'access_requests', 'Permintaan akses baru: ' . $ticket);
                $created = ['ticket' => $ticket, 'request_type' => $requestType, 'email' => $email, 'matched' => $matched];
                flash('success', 'Permintaan akses tercatat dengan nomor tiket ' . $ticket . '.');
            } catch (Throwable $e) {
                $errors[] = 'Gagal mengirim permintaan: ' . $e->getMessage();
            }
        }
    }

    if ($action === 'check') {
        $ticket = strtoupper(trim((string) post('ticket_no')));
        if ($ticket === '') {
            $errors[] = 'Masukkan nomor tiket Anda.';
        } else {
            $stmt = db()->prepare('SELECT * FROM access_requests WHERE ticket_no = ? LIMIT 1');
            $stmt->execute([$ticket]);
            $row = $stmt->fetch();
            if (!$row) {
                $errors[] = 'Nomor tiket "' . $ticket . '" tidak ditemukan. Periksa kembali penulisannya.';
            } else {
                $checked = $row;
            }
        }
    }
}

$statusLabel = ['baru' => 'Baru', 'diproses' => 'Diproses', 'selesai' => 'Selesai'];
$statusBadge = ['baru' => 'info', 'diproses' => 'gold', 'selesai' => 'success'];

$pageTitle = 'Lupa Password / Lupa Akun - ' . APP_NAME;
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
        <span class="brand-sub d-block" style="color:rgba(255,255,255,.45)">Aplikasi Amin</span>
      </span>
    </a>
    <div>
      <div class="hero-eyebrow mb-3"><i class="bi bi-key"></i> Pemulihan Akses</div>
      <h2>Tenang, akun Anda bisa dibantu kembali.</h2>
      <p class="mt-3">Kirim permintaan pemulihan, lalu pengurus masjid akan memprosesnya. Pantau prosesnya menggunakan nomor tiket.</p>
      <div class="mt-4 p-3" style="background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1);border-radius:16px;max-width:430px">
        <div class="d-flex gap-3 align-items-start mb-3">
          <i class="bi bi-1-circle text-gold fs-5"></i>
          <div><div class="text-white fw-bold" style="font-size:.86rem">Isi formulir permintaan</div><div style="font-size:.75rem;color:rgba(255,255,255,.55);line-height:1.6">Sertakan email terdaftar agar pengurus dapat menemukan akun Anda.</div></div>
        </div>
        <div class="d-flex gap-3 align-items-start mb-3">
          <i class="bi bi-2-circle text-gold fs-5"></i>
          <div><div class="text-white fw-bold" style="font-size:.86rem">Simpan nomor tiket</div><div style="font-size:.75rem;color:rgba(255,255,255,.55);line-height:1.6">Nomor tiket dipakai untuk memantau status permintaan Anda.</div></div>
        </div>
        <div class="d-flex gap-3 align-items-start">
          <i class="bi bi-3-circle text-gold fs-5"></i>
          <div><div class="text-white fw-bold" style="font-size:.86rem">Pengurus memproses</div><div style="font-size:.75rem;color:rgba(255,255,255,.55);line-height:1.6">Password baru diberikan langsung melalui kanal resmi masjid.</div></div>
        </div>
      </div>
    </div>
    <p class="mb-0 small" style="color:rgba(255,255,255,.4);line-height:1.3">&copy; 2027 Masjid Nusantara v<?= APP_VERSION ?></p>
    <p class="mb-0 small" style="color:rgba(255,255,255,.4);line-height:1.3">UI/UX Design: M. Sukma Wijaya</p>
  </section>

  <section class="auth-form-wrap">
    <div class="auth-card" style="max-width:520px">
      <img src="<?= e(masjid_logo_url()) ?>" alt="Logo" class="logo">
      <h1>Lupa Password / Lupa Akun</h1>
      <p class="text-muted mb-4" style="font-size:.88rem">Aplikasi ini tidak mengirim email otomatis. Permintaan Anda dicatat dan diproses oleh pengurus masjid.</p>

      <?php foreach (flashes() as $flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?> alert-auto"><?= e($flash['message']) ?></div>
      <?php endforeach; ?>
      <?php if ($errors): ?>
        <div class="alert alert-danger alert-auto"><ul class="mb-0 ps-3" style="font-size:.82rem"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
      <?php endif; ?>

      <?php if ($created): ?>
        <div class="ticket-success">
          <div class="ticket-icon"><i class="bi bi-check2-circle"></i></div>
          <div class="fw-bold mb-1">Permintaan tercatat</div>
          <div class="ticket-no"><?= e($created['ticket']) ?></div>
          <div class="small text-muted mb-3">Simpan nomor tiket ini untuk memantau status permintaan Anda.</div>
          <div class="ticket-info">
            <div><span>Jenis</span><strong><?= $created['request_type'] === 'account' ? 'Lupa akun / belum punya akun' : 'Lupa password' ?></strong></div>
            <div><span>Email</span><strong><?= e($created['email']) ?></strong></div>
            <div><span>Status</span><strong>Baru — menunggu diproses</strong></div>
          </div>
          <?php if ($created['matched']): ?>
            <div class="alert alert-success mt-3 mb-2 py-2" style="font-size:.78rem"><i class="bi bi-person-check me-1"></i>Email cocok dengan akun <strong><?= e($created['matched']['name']) ?></strong> (<?= e(user_role_label($created['matched']['role'])) ?>)<?= (int) $created['matched']['is_active'] ? '' : ' — akun sedang nonaktif' ?>.</div>
          <?php else: ?>
            <div class="alert alert-warning mt-3 mb-2 py-2" style="font-size:.78rem"><i class="bi bi-person-x me-1"></i>Email belum terdaftar sebagai akun. Pengurus akan membantu membuatkan akun baru bila diperlukan.</div>
          <?php endif; ?>
          <?php if ($waNumber): ?>
            <a class="btn btn-success w-100 mb-2" target="_blank" rel="noopener" href="https://wa.me/<?= e($waNumber) ?>?text=<?= rawurlencode($waMessage . ' Nomor tiket: ' . $created['ticket']) ?>"><i class="bi bi-whatsapp me-1"></i>Kirim via WhatsApp ke Pengurus</a>
          <?php endif; ?>
          <a href="<?= base_url('login.php') ?>" class="btn btn-soft w-100"><i class="bi bi-arrow-left me-1"></i>Kembali ke halaman masuk</a>
        </div>
      <?php else: ?>
        <form method="post" novalidate>
          <?= csrf_field() ?><input type="hidden" name="action" value="request">
          <div class="mb-3">
            <label class="form-label">Saya mengalami</label>
            <div class="d-flex gap-3">
              <div class="form-check">
                <input class="form-check-input" type="radio" name="request_type" id="typePassword" value="password" <?= post('request_type', 'password') !== 'account' ? 'checked' : '' ?>>
                <label class="form-check-label" for="typePassword">Lupa password</label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="radio" name="request_type" id="typeAccount" value="account" <?= post('request_type') === 'account' ? 'checked' : '' ?>>
                <label class="form-check-label" for="typeAccount">Lupa akun / belum punya akun</label>
              </div>
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="name">Nama Lengkap <span class="text-danger">*</span></label>
            <div class="input-group">
              <span class="input-group-text"><i class="bi bi-person"></i></span>
              <input type="text" class="form-control" id="name" name="name" value="<?= e(post('name')) ?>" placeholder="Nama sesuai data jamaah" required>
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="email">Email Terdaftar <span class="text-danger">*</span></label>
            <div class="input-group">
              <span class="input-group-text"><i class="bi bi-envelope"></i></span>
              <input type="email" class="form-control" id="email" name="email" value="<?= e(post('email')) ?>" placeholder="nama@email.com" required>
            </div>
            <div class="form-text">Gunakan email yang dipakai saat mendaftar akun jamaah.</div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="phone">No. WhatsApp</label>
            <div class="input-group">
              <span class="input-group-text"><i class="bi bi-whatsapp"></i></span>
              <input type="text" class="form-control" id="phone" name="phone" value="<?= e(post('phone')) ?>" placeholder="08xxxxxxxxxx">
            </div>
            <div class="form-text">Mempercepat verifikasi oleh pengurus.</div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="message">Keterangan Tambahan</label>
            <textarea class="form-control" id="message" name="message" rows="3" placeholder="Contoh: saya sudah ganti HP dan tidak ingat password"><?= e(post('message')) ?></textarea>
          </div>
          <button class="btn btn-primary w-100 btn-lg" type="submit"><i class="bi bi-send me-2"></i>Kirim Permintaan</button>
        </form>

        <div class="auth-divider">sudah punya nomor tiket?</div>

        <form method="post" class="mb-3">
          <?= csrf_field() ?><input type="hidden" name="action" value="check">
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-ticket-detailed"></i></span>
            <input type="text" class="form-control font-monospace" name="ticket_no" value="<?= e(post('ticket_no')) ?>" placeholder="AKS-20261111-0001">
            <button class="btn btn-soft" type="submit"><i class="bi bi-search me-1"></i>Cek</button>
          </div>
        </form>

        <?php if ($checked): ?>
          <div class="ticket-status badge-soft-<?= e($statusBadge[$checked['status']] ?? 'muted') ?>">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <span class="font-monospace fw-bold"><?= e($checked['ticket_no']) ?></span>
              <span class="badge badge-soft-<?= e($statusBadge[$checked['status']] ?? 'muted') ?>"><?= e($statusLabel[$checked['status']] ?? $checked['status']) ?></span>
            </div>
            <div class="small text-muted">Diajukan <?= e(tanggal_id($checked['created_at'], true)) ?> · <?= $checked['request_type'] === 'account' ? 'Permintaan akun' : 'Permintaan password' ?></div>
            <div class="small mt-2"><?= match ($checked['status']) {
                'baru' => 'Permintaan Anda sudah tercatat dan menunggu diproses pengurus.',
                'diproses' => 'Pengurus sedang memproses permintaan Anda. Mohon tunggu konfirmasi.',
                default => 'Permintaan Anda telah selesai diproses. Password baru disampaikan langsung oleh pengurus melalui kanal resmi masjid.',
            } ?></div>
          </div>
        <?php endif; ?>

        <div class="text-center mt-3">
          <a href="<?= base_url('login.php') ?>" class="text-muted small"><i class="bi bi-arrow-left me-1"></i>Kembali ke halaman masuk</a>
        </div>
      <?php endif; ?>
      <div class="auth-credit auth-credit-mobile d-lg-none mt-4 text-center">
        <span>&copy; 2027 Masjid Nusantara v<?= APP_VERSION ?></span>
        <span>UI/UX Design: M. Sukma Wijaya</span>
      </div>
    </div>
  </section>
</div>
</body>
</html>
