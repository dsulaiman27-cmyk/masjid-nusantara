<?php
require_once __DIR__ . '/includes/bootstrap.php';

$serviceTypes = [
    'jenazah' => ['Pemulasaran Jenazah', 'bi-heart-pulse', 'Pemulasaran, sholat jenazah, dan pendampingan keluarga.'],
    'konsultasi' => ['Konsultasi Syariah', 'bi-chat-square-text', 'Konsultasi ibadah, zakat, keluarga, dan muamalah.'],
    'aula' => ['Penggunaan Aula', 'bi-building', 'Peminjaman aula untuk kegiatan sosial dan pendidikan.'],
    'kurban' => ['Kurban', 'bi-calendar-check', 'Informasi pendaftaran, pembayaran, dan distribusi kurban.'],
    'lainnya' => ['Layanan Lainnya', 'bi-three-dots', 'Kebutuhan jamaah yang belum tercantum pada pilihan.'],
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type = (string) post('type');
    $name = trim((string) post('name'));
    $phone = trim((string) post('phone'));
    $address = trim((string) post('address'));
    $subject = trim((string) post('subject'));
    $details = trim((string) post('details'));

    if (!isset($serviceTypes[$type])) $errors[] = 'Pilih jenis layanan.';
    if ($name === '' || mb_strlen($name) < 3) $errors[] = 'Nama minimal 3 karakter.';
    if ($phone === '' || !preg_match('/^[0-9+\-\s]{8,20}$/', $phone)) $errors[] = 'Nomor WhatsApp wajib diisi dengan benar.';
    if ($subject === '' || mb_strlen($subject) < 5) $errors[] = 'Subjek minimal 5 karakter.';
    if (mb_strlen($details) < 20) $errors[] = 'Detail kebutuhan minimal 20 karakter agar petugas dapat memahami permintaan.';
    if (mb_strlen($details) > 2000) $errors[] = 'Detail maksimal 2.000 karakter.';

    if (!$errors) {
        try {
            $stmt = db()->prepare('INSERT INTO service_requests (type, name, phone, address, subject, details, status, user_id) VALUES (?, ?, ?, ?, ?, ?, "baru", ?)');
            $stmt->execute([$type, $name, $phone, $address ?: null, $subject, $details, $_SESSION['user_id'] ?? null]);
            log_activity('service_request', 'layanan', 'Permintaan layanan: ' . $subject);
            flash('success', 'Permintaan layanan berhasil dikirim. Petugas akan menghubungi Anda melalui WhatsApp.');
            redirect('layanan.php?kirim=sukses#form-layanan');
        } catch (Throwable $e) {
            $errors[] = 'Permintaan belum dapat dikirim. Silakan coba lagi atau hubungi sekretariat.';
        }
    }
    keep_old($_POST);
}

$pageTitle = 'Layanan Jamaah - ' . setting('masjid_name');
$metaDescription = 'Layanan jamaah ' . setting('masjid_name') . ': pemulasaran jenazah, konsultasi syariah, penggunaan aula, dan bantuan sosial.';
$activeNav = 'services';
include __DIR__ . '/includes/layout_public_header.php';
?>
<section class="hero-small">
  <div class="container">
    <div class="breadcrumb-amin"><a href="<?= base_url() ?>">Beranda</a><span class="sep">/</span>Layanan Jamaah</div>
    <div class="row align-items-end g-3">
      <div class="col-lg-8"><h1>Layanan untuk Jamaah</h1><p>Masjid hadir tidak hanya untuk ibadah, tetapi juga untuk membantu kebutuhan jamaah dalam suka dan duka. Sampaikan kebutuhan Anda melalui layanan berikut.</p></div>
      <div class="col-lg-4 text-lg-end"><a href="#form-layanan" class="btn btn-gold"><i class="bi bi-send me-2"></i>Ajukan Layanan</a></div>
    </div>
  </div>
</section>

<section class="section-sm">
  <div class="container">
    <div class="row g-3 mb-4">
      <?php foreach ($serviceTypes as $type => $service): ?>
        <div class="col-6 col-lg">
          <div class="card-amin h-100 p-3 p-md-4 hover-lift">
            <div class="icon-tile <?= in_array($type, ['jenazah', 'aula'], true) ? 'gold' : '' ?> mb-3"><i class="bi <?= e($service[1]) ?>"></i></div>
            <h2 class="h6 fw-800 mb-1"><?= e($service[0]) ?></h2>
            <p class="text-muted mb-0" style="font-size:.74rem;line-height:1.7"><?= e($service[2]) ?></p>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="row g-4">
      <div class="col-lg-7">
        <div class="card-amin p-4 p-md-5" id="form-layanan">
          <div class="eyebrow">Formulir Layanan</div>
          <h2 class="h4 mb-1">Ajukan Permintaan</h2>
          <p class="text-muted small mb-4">Petugas sekretariat akan menghubungi Anda pada jam layanan. Untuk keadaan darurat jenazah, mohon langsung telepon atau WhatsApp pengurus.</p>

          <?php if ($errors): ?>
            <div class="alert alert-danger"><div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle me-2"></i>Periksa kembali data Anda</div><ul class="mb-0 ps-3" style="font-size:.82rem"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
          <?php endif; ?>

          <form method="post" novalidate>
            <?= csrf_field() ?>
            <div class="row g-3">
              <div class="col-md-6"><label class="form-label">Jenis Layanan <span class="text-danger">*</span></label><select name="type" class="form-select" required><option value="">Pilih layanan</option><?php foreach ($serviceTypes as $type => $service): ?><option value="<?= e($type) ?>" <?= selected(post('type', old('type')), $type) ?>><?= e($service[0]) ?></option><?php endforeach; ?></select></div>
              <div class="col-md-6"><label class="form-label">Nomor WhatsApp <span class="text-danger">*</span></label><input type="tel" name="phone" class="form-control" value="<?= e(post('phone', old('phone'))) ?>" placeholder="08xxxxxxxxxx" required></div>
              <div class="col-12"><label class="form-label">Nama Lengkap <span class="text-danger">*</span></label><input type="text" name="name" class="form-control" value="<?= e(post('name', old('name'))) ?>" placeholder="Nama Anda" required></div>
              <div class="col-12"><label class="form-label">Alamat <span class="text-muted fw-normal">(opsional)</span></label><input type="text" name="address" class="form-control" value="<?= e(post('address', old('address'))) ?>" placeholder="Alamat di lingkungan masjid"></div>
              <div class="col-12"><label class="form-label">Subjek <span class="text-danger">*</span></label><input type="text" name="subject" class="form-control" value="<?= e(post('subject', old('subject'))) ?>" placeholder="Ringkasan singkat kebutuhan" required></div>
              <div class="col-12"><label class="form-label">Detail Kebutuhan <span class="text-danger">*</span></label><textarea name="details" class="form-control" rows="5" maxlength="2000" placeholder="Jelaskan kebutuhan, waktu, dan lokasi bila diperlukan..." required><?= e(post('details', old('details'))) ?></textarea><div class="form-text">Minimal 20 karakter. Mohon tidak mengirim data sensitif seperti PIN atau OTP.</div></div>
              <div class="col-12"><button type="submit" class="btn btn-primary btn-lg w-100"><i class="bi bi-send me-2"></i>Kirim Permintaan Layanan</button></div>
            </div>
          </form>
        </div>
      </div>
      <div class="col-lg-5">
        <div class="card-amin p-4 mb-4">
          <h2 class="h6 mb-3">Jam Layanan Sekretariat</h2>
          <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted small">Senin – Jumat</span><span class="fw-bold small">08.00 – 16.00 WIB</span></div>
          <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted small">Sabtu</span><span class="fw-bold small">08.00 – 12.00 WIB</span></div>
          <div class="d-flex justify-content-between py-2"><span class="text-muted small">Ahad & hari besar</span><span class="fw-bold small">Setelah sholat</span></div>
          <div class="alert alert-info mt-3 mb-0" style="font-size:.76rem"><i class="bi bi-telephone me-2"></i>Layanan jenazah tersedia 24 jam. Hubungi pengurus melalui nomor darurat.</div>
        </div>
        <div class="card-amin p-4 mb-4">
          <h2 class="h6 mb-3">Kontak Pengurus</h2>
          <div class="d-flex align-items-center gap-3 mb-3"><div class="icon-tile"><i class="bi bi-whatsapp"></i></div><div><div class="fw-bold small">WhatsApp Sekretariat</div><div class="text-muted" style="font-size:.76rem"><?= e(setting('phone')) ?></div></div></div>
          <div class="d-flex align-items-center gap-3 mb-3"><div class="icon-tile gold"><i class="bi bi-envelope"></i></div><div><div class="fw-bold small">Email</div><div class="text-muted" style="font-size:.76rem"><?= e(setting('email')) ?></div></div></div>
          <div class="d-flex align-items-center gap-3"><div class="icon-tile"><i class="bi bi-geo-alt"></i></div><div><div class="fw-bold small">Alamat</div><div class="text-muted" style="font-size:.76rem"><?= e(setting('address')) ?></div></div></div>
          <a href="<?= e(wa_link(setting('whatsapp'), 'Assalamualaikum, saya ingin menyampaikan kebutuhan layanan jamaah.')) ?>" target="_blank" rel="noopener" class="btn btn-gold w-100 mt-3"><i class="bi bi-whatsapp me-2"></i>WhatsApp Pengurus</a>
        </div>
        <div class="card-amin p-4">
          <h2 class="h6 mb-3">Alur Layanan</h2>
          <div class="timeline">
            <div class="timeline-item"><div class="timeline-dot">1</div><div><div class="fw-bold small">Kirim permintaan</div><div class="text-muted" style="font-size:.74rem">Lengkapi formulir dengan kebutuhan Anda.</div></div></div>
            <div class="timeline-item"><div class="timeline-dot">2</div><div><div class="fw-bold small">Petugas meninjau</div><div class="text-muted" style="font-size:.74rem">Permintaan diteruskan kepada petugas terkait.</div></div></div>
            <div class="timeline-item"><div class="timeline-dot">3</div><div><div class="fw-bold small">Dihubungi</div><div class="text-muted" style="font-size:.74rem">Petugas menghubungi melalui WhatsApp.</div></div></div>
            <div class="timeline-item"><div class="timeline-dot">4</div><div><div class="fw-bold small">Tindak lanjut</div><div class="text-muted" style="font-size:.74rem">Layanan diselesaikan sesuai kebutuhan.</div></div></div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/layout_public_footer.php'; ?>
