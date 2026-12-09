<?php
require_once __DIR__ . '/includes/bootstrap.php';

$banks = db()->query('SELECT * FROM bank_accounts WHERE is_active = 1 ORDER BY sort_order, id')->fetchAll();
$programs = [
    'infak' => ['Infak Masjid', 'Mendukung operasional ibadah, kebersihan, dan pelayanan jamaah setiap hari.', 'bi-cash-coin'],
    'sedekah' => ['Sedekah Jamaah', 'Bantuan sosial, santunan anak yatim, dan kepedulian bagi keluarga prasejahtera.', 'bi-heart'],
    'zakat' => ['Zakat', 'Zakat maal, penghasilan, dan fitrah yang disalurkan kepada mustahik yang berhak.', 'bi-shield-check'],
    'wakaf' => ['Wakaf', 'Wakaf uang untuk pengembangan sarana ibadah, pendidikan, dan perpustakaan masjid.', 'bi-bank'],
    'pembangunan' => ['Pembangunan', 'Renovasi serambi, perbaikan fasilitas, dan perluasan area pelayanan jamaah.', 'bi-buildings'],
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $donorName = trim((string) post('donor_name'));
    $donorPhone = trim((string) post('donor_phone'));
    $donorEmail = trim((string) post('donor_email'));
    $donationType = (string) post('donation_type');
    $amount = (float) preg_replace('/[^0-9]/', '', (string) post('amount'));
    $bankId = (int) post('bank_account_id');
    $transferDate = (string) post('transfer_date');
    $notes = trim((string) post('notes'));
    $isAnonymous = post('is_anonymous') ? 1 : 0;

    if ($donorName === '' || mb_strlen($donorName) < 3) $errors[] = 'Nama donatur minimal 3 karakter.';
    if ($donorPhone !== '' && !preg_match('/^[0-9+\-\s]{8,20}$/', $donorPhone)) $errors[] = 'Nomor telepon tidak valid.';
    if ($donorEmail !== '' && !filter_var($donorEmail, FILTER_VALIDATE_EMAIL)) $errors[] = 'Alamat email tidak valid.';
    if (!isset($programs[$donationType])) $errors[] = 'Pilih program donasi yang tersedia.';
    if ($amount < 10000) $errors[] = 'Nominal donasi minimal Rp 10.000.';
    if ($amount > 1000000000) $errors[] = 'Nominal donasi melebihi batas wajar.';
    if ($bankId <= 0) $errors[] = 'Pilih rekening tujuan transfer.';

    $bankCheck = null;
    if ($bankId > 0) {
        $stmt = db()->prepare('SELECT * FROM bank_accounts WHERE id = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$bankId]);
        $bankCheck = $stmt->fetch();
        if (!$bankCheck) $errors[] = 'Rekening tujuan tidak ditemukan.';
    }

    if ($transferDate === '') $transferDate = date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $transferDate)) {
        $errors[] = 'Tanggal transfer tidak valid.';
    } else {
        $ts = strtotime($transferDate);
        if (!$ts || $ts > strtotime(date('Y-m-d')) || $ts < strtotime('-30 days')) {
            $errors[] = 'Tanggal transfer harus antara 30 hari lalu dan hari ini.';
        }
    }
    if (mb_strlen($notes) > 1000) $errors[] = 'Catatan maksimal 1.000 karakter.';
    if (empty($_FILES['proof']) || ($_FILES['proof']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $errors[] = 'Bukti transfer wajib diunggah.';
    }

    $proofPath = null;
    if (!$errors) {
        try {
            $proofPath = upload_file('proof', 'donations', ['jpg', 'jpeg', 'png', 'webp', 'pdf'], 4194304);
            if (!$proofPath) $errors[] = 'Bukti transfer wajib diunggah.';
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }

    if (!$errors) {
        try {
            $year = date('Y');
            $seq = (int) db()->query("SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(receipt_no, '-', -1) AS UNSIGNED)), 0) FROM donations WHERE receipt_no LIKE 'DON-{$year}-%'")->fetchColumn() + 1;
            $receiptNo = 'DON-' . $year . '-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $stmt = db()->prepare('INSERT INTO donations (receipt_no, donor_name, donor_phone, donor_email, user_id, donation_type, amount, bank_account_id, transfer_date, proof, status, notes, is_anonymous) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "pending", ?, ?)');
            $stmt->execute([
                $receiptNo,
                $donorName,
                $donorPhone ?: null,
                $donorEmail ?: null,
                $_SESSION['user_id'] ?? null,
                $donationType,
                $amount,
                $bankId,
                $transferDate,
                $proofPath,
                $notes ?: null,
                $isAnonymous,
            ]);
            log_activity('donation_submit', 'donasi', 'Donasi publik ' . $receiptNo . ' sebesar ' . rupiah($amount, false));
            flash('success', 'Alhamdulillah, konfirmasi donasi berhasil dikirim. Bendahara akan memverifikasi dalam 1x24 jam kerja.');
            redirect('donasi-sukses.php?no=' . urlencode($receiptNo));
        } catch (Throwable $e) {
            if ($proofPath && is_file(dirname(__DIR__) . '/' . $proofPath)) @unlink(dirname(__DIR__) . '/' . $proofPath);
            $errors[] = 'Donasi belum dapat disimpan. Silakan coba kembali atau hubungi sekretariat.';
        }
    }
    keep_old($_POST);
}

$pageTitle = 'Donasi & Infak - ' . setting('masjid_name');
$metaDescription = 'Salurkan infak, sedekah, zakat, wakaf, dan donasi pembangunan untuk ' . setting('masjid_name') . '. Transfer bank dan konfirmasi bukti secara aman.';
$activeNav = 'donation';
include __DIR__ . '/includes/layout_public_header.php';
?>
<section class="hero-small">
  <div class="container">
    <div class="breadcrumb-amin"><a href="<?= base_url() ?>">Beranda</a><span class="sep">/</span>Donasi</div>
    <div class="row align-items-end g-3">
      <div class="col-lg-8"><h1>Donasi & Infak Masjid</h1><p>Setiap rupiah yang dititipkan adalah amanah. Salurkan melalui rekening resmi masjid dan konfirmasikan bukti transfer untuk pencatatan yang transparan.</p></div>
      <div class="col-lg-4 text-lg-end"><a href="<?= base_url('transparansi.php') ?>" class="btn btn-soft"><i class="bi bi-file-earmark-bar-graph me-2"></i>Lihat Laporan</a></div>
    </div>
  </div>
</section>

<section class="section-sm">
  <div class="container">
    <div class="row g-3 mb-4">
      <?php foreach ($programs as $type => $prog): ?>
        <div class="col-6 col-md-4 col-lg">
          <button type="button" class="card-amin program-pick w-100 h-100 p-3 text-start border-0 <?= post('donation_type') === $type ? 'active' : '' ?>" data-type="<?= e($type) ?>">
            <div class="icon-tile mb-2"><i class="bi <?= e($prog[2]) ?>"></i></div>
            <div class="fw-800 small" style="color:var(--amin-ink)"><?= e($prog[0]) ?></div>
            <div class="text-muted mt-1" style="font-size:.72rem;line-height:1.6"><?= e($prog[1]) ?></div>
          </button>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="row g-4">
      <div class="col-lg-7">
        <div class="card-amin p-4 p-md-5" id="form-donasi">
          <div class="eyebrow">Formulir Konfirmasi</div>
          <h2 class="h4 mb-1">Konfirmasi Donasi</h2>
          <p class="text-muted small mb-4">Isi data berikut setelah melakukan transfer. Bukti transfer wajib dilampirkan.</p>

          <?php if ($errors): ?>
            <div class="alert alert-danger">
              <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle me-2"></i>Periksa kembali data Anda</div>
              <ul class="mb-0 ps-3" style="font-size:.82rem"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
            </div>
          <?php endif; ?>

          <form method="post" enctype="multipart/form-data" novalidate>
            <?= csrf_field() ?>
            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label">Nama Donatur <span class="text-danger">*</span></label>
                <input type="text" name="donor_name" class="form-control" value="<?= e(post('donor_name', old('donor_name'))) ?>" placeholder="Nama lengkap" required>
              </div>
              <div class="col-md-6">
                <label class="form-label">Nomor WhatsApp</label>
                <input type="tel" name="donor_phone" class="form-control" value="<?= e(post('donor_phone', old('donor_phone'))) ?>" placeholder="08xxxxxxxxxx">
              </div>
              <div class="col-12">
                <label class="form-label">Email <span class="text-muted fw-normal">(opsional)</span></label>
                <input type="email" name="donor_email" class="form-control" value="<?= e(post('donor_email', old('donor_email'))) ?>" placeholder="nama@email.com">
              </div>
              <div class="col-md-6">
                <label class="form-label">Program Donasi <span class="text-danger">*</span></label>
                <select name="donation_type" id="donationType" class="form-select" required>
                  <?php foreach ($programs as $type => $prog): ?>
                    <option value="<?= e($type) ?>" <?= selected(post('donation_type', old('donation_type', 'infak')), $type) ?>><?= e($prog[0]) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label">Nominal Transfer <span class="text-danger">*</span></label>
                <div class="input-group">
                  <span class="input-group-text">Rp</span>
                  <input type="text" name="amount" id="donationAmount" class="form-control" value="<?= e(post('amount', old('amount'))) ?>" placeholder="100.000" inputmode="numeric" required>
                </div>
                <div class="d-flex flex-wrap gap-1 mt-2">
                  <?php foreach ([50000, 100000, 250000, 500000, 1000000] as $quick): ?>
                    <button type="button" class="btn btn-soft btn-sm quick-amount" data-amount="<?= $quick ?>"><?= e(rupiah($quick)) ?></button>
                  <?php endforeach; ?>
                </div>
              </div>
              <div class="col-md-6">
                <label class="form-label">Rekening Tujuan <span class="text-danger">*</span></label>
                <select name="bank_account_id" class="form-select" required>
                  <option value="">Pilih rekening</option>
                  <?php foreach ($banks as $bank): ?>
                    <option value="<?= (int) $bank['id'] ?>" <?= selected(post('bank_account_id', old('bank_account_id')), $bank['id']) ?>><?= e($bank['bank_name'] . ' - ' . $bank['account_number']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label">Tanggal Transfer <span class="text-danger">*</span></label>
                <input type="date" name="transfer_date" class="form-control" value="<?= e(post('transfer_date', old('transfer_date', date('Y-m-d')))) ?>" max="<?= e(date('Y-m-d')) ?>" min="<?= e(date('Y-m-d', strtotime('-30 days'))) ?>" required>
              </div>
              <div class="col-12">
                <label class="form-label">Bukti Transfer <span class="text-danger">*</span></label>
                <input type="file" name="proof" class="form-control" accept="image/jpeg,image/png,image/webp,application/pdf" data-preview="#proofPreview" required>
                <div class="form-text">JPG, PNG, WEBP, atau PDF. Maksimal 4 MB. Pastikan nominal dan tanggal terlihat jelas.</div>
                <div id="proofPreview" class="mt-2"></div>
              </div>
              <div class="col-12">
                <label class="form-label">Catatan <span class="text-muted fw-normal">(opsional)</span></label>
                <textarea name="notes" class="form-control" rows="2" maxlength="1000" placeholder="Contoh: donasi untuk renovasi serambi"><?= e(post('notes', old('notes'))) ?></textarea>
              </div>
              <div class="col-12">
                <div class="form-check">
                  <input class="form-check-input" type="checkbox" name="is_anonymous" id="isAnonymous" value="1" <?= checked(post('is_anonymous', old('is_anonymous'))) ?>>
                  <label class="form-check-label small" for="isAnonymous">Sembunyikan nama saya sebagai "Hamba Allah" pada laporan publik</label>
                </div>
              </div>
              <div class="col-12">
                <button type="submit" class="btn btn-primary btn-lg w-100"><i class="bi bi-send me-2"></i>Kirim Konfirmasi Donasi</button>
                <p class="text-muted text-center mt-2 mb-0" style="font-size:.72rem"><i class="bi bi-lock me-1"></i>Data Anda hanya digunakan untuk pencatatan donasi masjid.</p>
              </div>
            </div>
          </form>
        </div>
      </div>

      <div class="col-lg-5">
        <div class="card-amin p-4 mb-4">
          <div class="eyebrow">Rekening Resmi</div>
          <h2 class="h5 mb-3">Transfer ke Rekening Masjid</h2>
          <?php foreach ($banks as $bank): ?>
            <div class="bank-card mb-3">
              <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                  <div class="bank-name"><?= e($bank['bank_name']) ?></div>
                  <div class="bank-number"><?= e($bank['account_number']) ?></div>
                  <div class="bank-holder">a.n. <?= e($bank['account_holder']) ?></div>
                </div>
                <button type="button" class="btn btn-soft btn-sm copy-btn" data-copy="<?= e($bank['account_number']) ?>" title="Salin nomor rekening"><i class="bi bi-copy"></i></button>
              </div>
            </div>
          <?php endforeach; ?>
          <div class="alert alert-warning mb-0" style="font-size:.78rem"><i class="bi bi-exclamation-triangle me-2"></i>Pastikan nama penerima adalah <strong><?= e(setting('masjid_name')) ?></strong>. Masjid tidak pernah meminta transfer ke rekening pribadi.</div>
        </div>

        <div class="card-amin p-4 mb-4">
          <h2 class="h6 mb-3">Alur Donasi</h2>
          <div class="timeline">
            <div class="timeline-item"><div class="timeline-dot">1</div><div><div class="fw-bold small">Pilih program & transfer</div><div class="text-muted" style="font-size:.75rem">Transfer sesuai nominal ke rekening resmi masjid.</div></div></div>
            <div class="timeline-item"><div class="timeline-dot">2</div><div><div class="fw-bold small">Kirim konfirmasi</div><div class="text-muted" style="font-size:.75rem">Lengkapi formulir dan unggah bukti transfer.</div></div></div>
            <div class="timeline-item"><div class="timeline-dot">3</div><div><div class="fw-bold small">Verifikasi bendahara</div><div class="text-muted" style="font-size:.75rem">Bendahara memverifikasi maksimal 1x24 jam kerja.</div></div></div>
            <div class="timeline-item"><div class="timeline-dot">4</div><div><div class="fw-bold small">Donasi tercatat</div><div class="text-muted" style="font-size:.75rem">Donasi masuk jurnal dan laporan transparansi.</div></div></div>
          </div>
        </div>

        <div class="card-amin p-4">
          <h2 class="h6 mb-2">Butuh Bantuan?</h2>
          <p class="text-muted small mb-3">Hubungi sekretariat masjid untuk konfirmasi atau pertanyaan seputar donasi.</p>
          <a href="<?= e(wa_link(setting('whatsapp'), 'Assalamualaikum, saya ingin bertanya tentang donasi masjid.')) ?>" target="_blank" rel="noopener" class="btn btn-gold w-100"><i class="bi bi-whatsapp me-2"></i>Hubungi Bendahara</a>
          <div class="text-center text-muted mt-2" style="font-size:.74rem"><?= e(setting('phone')) ?> · <?= e(setting('email')) ?></div>
        </div>
      </div>
    </div>

    <div class="row g-4 mt-2">
      <div class="col-lg-8">
        <div class="card-amin p-4">
          <h2 class="h5 mb-3">Pertanyaan yang Sering Diajukan</h2>
          <div class="accordion accordion-amin" id="faqDonasi">
            <div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#faq1">Apakah donasi saya akan dilaporkan?</button></h3><div id="faq1" class="accordion-collapse collapse show" data-bs-parent="#faqDonasi"><div class="accordion-body">Ya. Setiap donasi yang telah diverifikasi dicatat dalam jurnal keuangan dan dirangkum pada halaman Transparansi Keuangan. Nama donatur tidak ditampilkan pada halaman publik.</div></div></div>
            <div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq2">Berapa lama proses verifikasi?</button></h3><div id="faq2" class="accordion-collapse collapse" data-bs-parent="#faqDonasi"><div class="accordion-body">Bendahara memverifikasi pada hari kerja, maksimal 1x24 jam setelah konfirmasi diterima. Jika lebih dari itu, silakan hubungi sekretariat dengan menyertakan nomor konfirmasi.</div></div></div>
            <div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq3">Apakah bisa mendapat kwitansi?</button></h3><div id="faq3" class="accordion-collapse collapse" data-bs-parent="#faqDonasi"><div class="accordion-body">Bisa. Setelah donasi diverifikasi, buka halaman kwitansi melalui tautan yang tampil setelah konfirmasi atau hubungi sekretariat dengan nomor konfirmasi Anda.</div></div></div>
            <div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq4">Bagaimana jika salah transfer?</button></h3><div id="faq4" class="accordion-collapse collapse" data-bs-parent="#faqDonasi"><div class="accordion-body">Segera hubungi sekretariat masjid melalui WhatsApp dengan menyertakan bukti transfer. Tim akan membantu pengecekan dan penyelesaian tanpa meminta data rahasia seperti PIN atau OTP.</div></div></div>
          </div>
        </div>
      </div>
      <div class="col-lg-4">
        <div class="card-amin p-4 h-100" style="background:linear-gradient(160deg,#073b2d,#0b5d46);color:#fff">
          <i class="bi bi-quote" style="font-size:2.5rem;color:var(--amin-gold);line-height:1"></i>
          <p class="mb-3" style="font-size:.92rem;line-height:1.85;color:rgba(255,255,255,.9)">"Perumpamaan orang yang menginfakkan hartanya di jalan Allah seperti sebutir biji yang menumbuhkan tujuh tangkai, pada setiap tangkai ada seratus biji."</p>
          <div class="fw-bold" style="font-size:.8rem;color:var(--amin-gold)">QS. Al-Baqarah: 261</div>
        </div>
      </div>
    </div>
  </div>
</section>
<?php
$defaultType = json_encode(post('donation_type', old('donation_type', 'infak')));
$inlineScript = <<<JS
(function(){
  var typeSelect = document.getElementById('donationType');
  document.querySelectorAll('.program-pick').forEach(function(btn){
    btn.addEventListener('click', function(){
      if (typeSelect) typeSelect.value = btn.getAttribute('data-type');
      document.querySelectorAll('.program-pick').forEach(function(b){ b.classList.remove('active'); });
      btn.classList.add('active');
      document.getElementById('form-donasi').scrollIntoView({behavior:'smooth', block:'start'});
    });
  });
  document.querySelectorAll('.quick-amount').forEach(function(btn){
    btn.addEventListener('click', function(){
      var input = document.getElementById('donationAmount');
      if (input) { input.value = Number(btn.getAttribute('data-amount')).toLocaleString('id-ID'); }
    });
  });
})();
JS;
?>
<?php include __DIR__ . '/includes/layout_public_footer.php'; ?>

