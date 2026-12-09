<?php
require_once __DIR__ . '/includes/bootstrap.php';

$season = db()->query('SELECT * FROM qurban_seasons WHERE is_active = 1 ORDER BY year DESC, id DESC LIMIT 1')->fetch();
$animals = [];
$banks = db()->query('SELECT * FROM bank_accounts WHERE is_active = 1 ORDER BY sort_order, id')->fetchAll();
$errors = [];

if ($season) {
    $stmt = db()->prepare("SELECT a.*,
        (SELECT COUNT(*) FROM qurban_participants p WHERE p.animal_id = a.id AND p.payment_status IN ('pending','verified')) AS used_shares,
        (SELECT COUNT(*) FROM qurban_participants p WHERE p.animal_id = a.id AND p.payment_status = 'verified') AS paid_shares
        FROM qurban_animals a WHERE a.season_id = ? ORDER BY a.type DESC, a.id ASC");
    $stmt->execute([$season['id']]);
    $animals = $stmt->fetchAll();
}

$verifiedShares = 0;
$verifiedAmount = 0.0;
$pendingShares = 0;
if ($season) {
    $stmt = db()->prepare("SELECT
        SUM(CASE WHEN p.payment_status = 'verified' THEN 1 ELSE 0 END) verified_shares,
        SUM(CASE WHEN p.payment_status = 'verified' THEN p.amount ELSE 0 END) verified_amount,
        SUM(CASE WHEN p.payment_status = 'pending' THEN 1 ELSE 0 END) pending_shares
        FROM qurban_participants p JOIN qurban_animals a ON a.id = p.animal_id WHERE a.season_id = ?");
    $stmt->execute([$season['id']]);
    $totals = $stmt->fetch() ?: [];
    $verifiedShares = (int) ($totals['verified_shares'] ?? 0);
    $verifiedAmount = (float) ($totals['verified_amount'] ?? 0);
    $pendingShares = (int) ($totals['pending_shares'] ?? 0);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $season) {
    $name = trim((string) post('name'));
    $phone = trim((string) post('phone'));
    $animalId = (int) post('animal_id');
    $notes = trim((string) post('notes'));

    if (!$season['registration_open']) $errors[] = 'Pendaftaran kurban tahun ini telah ditutup.';
    if ($name === '' || mb_strlen($name) < 3) $errors[] = 'Nama peserta minimal 3 karakter.';
    if ($phone === '' || !preg_match('/^[0-9+\-\s]{8,20}$/', $phone)) $errors[] = 'Nomor WhatsApp wajib diisi dengan benar.';
    if (mb_strlen($notes) > 500) $errors[] = 'Catatan maksimal 500 karakter.';
    if (empty($_FILES['proof']) || ($_FILES['proof']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) $errors[] = 'Bukti transfer wajib diunggah.';

    $animal = null;
    $usedShares = 0;
    if ($animalId <= 0) {
        $errors[] = 'Pilih hewan kurban.';
    } else {
        $stmt = db()->prepare("SELECT a.*,
            (SELECT COUNT(*) FROM qurban_participants p WHERE p.animal_id = a.id AND p.payment_status IN ('pending','verified')) AS used_shares
            FROM qurban_animals a WHERE a.id = ? AND a.season_id = ? LIMIT 1");
        $stmt->execute([$animalId, $season['id']]);
        $animal = $stmt->fetch();
        if (!$animal) {
            $errors[] = 'Hewan kurban tidak ditemukan pada periode ini.';
        } else {
            $usedShares = (int) $animal['used_shares'];
            if ($usedShares >= (int) $animal['share_capacity']) $errors[] = 'Share pada hewan ini sudah penuh. Silakan pilih hewan lain.';
        }
    }

    $proofPath = null;
    if (!$errors) {
        try {
            $proofPath = upload_file('proof', 'qurban', ['jpg', 'jpeg', 'png', 'webp', 'pdf'], 4194304);
            if (!$proofPath) $errors[] = 'Bukti transfer wajib diunggah.';
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }

    if (!$errors && $animal) {
        $shareNumber = 1;
        $taken = db()->prepare("SELECT share_number FROM qurban_participants WHERE animal_id = ? AND payment_status IN ('pending','verified')");
        $taken->execute([$animalId]);
        $takenShares = array_map('intval', $taken->fetchAll(PDO::FETCH_COLUMN));
        while (in_array($shareNumber, $takenShares, true) && $shareNumber <= (int) $animal['share_capacity']) $shareNumber++;

        try {
            $amount = ((float) $animal['price']) / max(1, (int) $animal['share_capacity']);
            $stmt = db()->prepare('INSERT INTO qurban_participants (animal_id, user_id, name, phone, share_number, amount, payment_status, proof, notes) VALUES (?, ?, ?, ?, ?, ?, "pending", ?, ?)');
            $stmt->execute([
                $animalId,
                $_SESSION['user_id'] ?? null,
                $name,
                $phone,
                $shareNumber,
                $amount,
                $proofPath,
                $notes ?: null,
            ]);
            log_activity('qurban_register', 'kurban', 'Pendaftaran kurban publik: ' . $name . ' - ' . $animal['name']);
            flash('success', 'Pendaftaran kurban berhasil dikirim. Panitia akan memverifikasi pembayaran dan menghubungi Anda melalui WhatsApp.');
            redirect('kurban.php?daftar=sukses');
        } catch (Throwable $e) {
            if ($proofPath && is_file(dirname(__DIR__) . '/' . $proofPath)) @unlink(dirname(__DIR__) . '/' . $proofPath);
            $errors[] = 'Pendaftaran belum dapat disimpan. Silakan coba kembali atau hubungi panitia.';
        }
    }
    keep_old($_POST);
}

$pageTitle = 'Kurban - ' . setting('masjid_name');
$metaDescription = 'Program kurban ' . ($season['title'] ?? 'Masjid Jami Nusantara') . '. Daftar share sapi atau kambing, bayar, dan pantau pelaksanaannya.';
$activeNav = 'qurban';
include __DIR__ . '/includes/layout_public_header.php';
?>
<section class="hero-small">
  <div class="container">
    <div class="breadcrumb-amin"><a href="<?= base_url() ?>">Beranda</a><span class="sep">/</span>Kurban</div>
    <div class="row align-items-end g-3">
      <div class="col-lg-8">
        <h1>Program Kurban</h1>
        <p><?= e($season['title'] ?? 'Kurban bersama jamaah') ?>. <?= e($season['description'] ?? 'Daftarkan kurban Anda dan tunaikan bersama jamaah masjid.') ?></p>
      </div>
      <div class="col-lg-4 text-lg-end">
        <?php if ($season && $season['registration_open']): ?><a href="#daftar" class="btn btn-gold"><i class="bi bi-pencil-square me-2"></i>Daftar Kurban</a><?php else: ?><span class="badge badge-soft-secondary">Pendaftaran ditutup</span><?php endif; ?>
      </div>
    </div>
  </div>
</section>

<section class="section-sm">
  <div class="container">
    <?php if (!$season): ?>
      <div class="card-amin empty-state"><i class="bi bi-calendar-x"></i><p>Belum ada periode kurban yang aktif. Silakan hubungi sekretariat masjid untuk informasi.</p></div>
    <?php else: ?>
      <div class="row g-3 mb-4">
        <div class="col-6 col-md-3"><div class="card-amin stat-card"><div class="stat-icon green"><i class="bi bi-people"></i></div><div class="stat-label">Share Terverifikasi</div><div class="stat-value" style="font-size:1.3rem"><?= e((string) $verifiedShares) ?></div><div class="stat-meta">Peserta kurban</div></div></div>
        <div class="col-6 col-md-3"><div class="card-amin stat-card"><div class="stat-icon gold"><i class="bi bi-cash-stack"></i></div><div class="stat-label">Dana Terkumpul</div><div class="stat-value" style="font-size:1.1rem"><?= e(rupiah($verifiedAmount)) ?></div><div class="stat-meta">Pembayaran terverifikasi</div></div></div>
        <div class="col-6 col-md-3"><div class="card-amin stat-card"><div class="stat-icon blue"><i class="bi bi-hourglass-split"></i></div><div class="stat-label">Menunggu Verifikasi</div><div class="stat-value" style="font-size:1.3rem"><?= e((string) $pendingShares) ?></div><div class="stat-meta">Pendaftaran baru</div></div></div>
        <div class="col-6 col-md-3"><div class="card-amin stat-card"><div class="stat-icon green"><i class="bi bi-calendar-check"></i></div><div class="stat-label">Tahun</div><div class="stat-value" style="font-size:1.3rem"><?= e((string) $season['year']) ?></div><div class="stat-meta"><?= $season['registration_open'] ? 'Pendaftaran dibuka' : 'Pendaftaran ditutup' ?></div></div></div>
      </div>

      <div class="d-flex align-items-center justify-content-between mb-3">
        <h2 class="h5 mb-0">Pilihan Hewan Kurban</h2>
        <span class="text-muted small">Harga per share · update otomatis</span>
      </div>
      <div class="row g-3 mb-4">
        <?php foreach ($animals as $animal): $remaining = max(0, (int) $animal['share_capacity'] - (int) $animal['used_shares']); $pct = (int) $animal['share_capacity'] > 0 ? ((int) $animal['used_shares'] / (int) $animal['share_capacity']) * 100 : 0; $pricePerShare = ((float) $animal['price']) / max(1, (int) $animal['share_capacity']); ?>
          <div class="col-md-6 col-lg-4">
            <div class="card-amin h-100 p-4 <?= $remaining <= 0 ? 'opacity-75' : '' ?>">
              <div class="d-flex justify-content-between align-items-start mb-2">
                <div class="icon-tile <?= $animal['type'] === 'kambing' ? 'gold' : '' ?>"><i class="bi <?= $animal['type'] === 'kambing' ? 'bi-github' : 'bi-heptagon' ?>"></i></div>
                <span class="badge badge-soft-<?= $remaining > 0 ? 'green' : 'secondary' ?>"><?= $remaining > 0 ? $remaining . ' share tersedia' : 'Share penuh' ?></span>
              </div>
              <h3 class="h6 fw-800 mb-1"><?= e($animal['name']) ?></h3>
              <div class="text-muted small mb-2"><?= e(ucfirst($animal['type'])) ?> · kapasitas <?= e((string) $animal['share_capacity']) ?> share</div>
              <div class="fw-800 text-green mb-1" style="font-size:1.15rem"><?= e(rupiah($pricePerShare)) ?> <span class="text-muted fw-normal" style="font-size:.72rem">/ share</span></div>
              <div class="text-muted small mb-3"><?= e($animal['notes'] ?: 'Hewan sehat dan sesuai syariat.') ?></div>
              <div class="progress-thin mb-2"><div class="progress-bar" style="width:<?= e(number_format($pct, 0, '.', '')) ?>%"></div></div>
              <div class="text-muted mb-3" style="font-size:.7rem"><?= e((string) $animal['used_shares']) ?> dari <?= e((string) $animal['share_capacity']) ?> share terisi</div>
              <?php if ($remaining > 0 && $season['registration_open']): ?>
                <button type="button" class="btn btn-soft w-100 pick-animal" data-id="<?= (int) $animal['id'] ?>" data-price="<?= e(number_format($pricePerShare, 0, '.', '')) ?>">Pilih & Daftar <i class="bi bi-arrow-right ms-1"></i></button>
              <?php else: ?>
                <button type="button" class="btn btn-soft w-100" disabled>Tidak tersedia</button>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
        <?php if (!$animals): ?><div class="col-12"><div class="card-amin empty-state"><i class="bi bi-box"></i><p>Belum ada hewan kurban terdaftar.</p></div></div><?php endif; ?>
      </div>

      <div class="row g-4">
        <div class="col-lg-7">
          <div class="card-amin p-4 p-md-5" id="daftar">
            <div class="eyebrow">Pendaftaran</div>
            <h2 class="h4 mb-1">Daftar Kurban</h2>
            <p class="text-muted small mb-4">Satu formulir untuk satu share. Untuk beberapa share, silakan kirim formulir terpisah atau hubungi panitia.</p>

            <?php if (!$season['registration_open']): ?>
              <div class="alert alert-warning mb-0"><i class="bi bi-info-circle me-2"></i>Pendaftaran kurban tahun ini telah ditutup. Hubungi panitia untuk informasi lebih lanjut.</div>
            <?php else: ?>
              <?php if ($errors): ?>
                <div class="alert alert-danger"><div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle me-2"></i>Periksa kembali data Anda</div><ul class="mb-0 ps-3" style="font-size:.82rem"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
              <?php endif; ?>
              <form method="post" enctype="multipart/form-data" novalidate>
                <?= csrf_field() ?>
                <div class="row g-3">
                  <div class="col-md-6"><label class="form-label">Nama Peserta / Keluarga <span class="text-danger">*</span></label><input type="text" name="name" class="form-control" value="<?= e(post('name', old('name'))) ?>" placeholder="Contoh: Keluarga Ahmad" required></div>
                  <div class="col-md-6"><label class="form-label">Nomor WhatsApp <span class="text-danger">*</span></label><input type="tel" name="phone" class="form-control" value="<?= e(post('phone', old('phone'))) ?>" placeholder="08xxxxxxxxxx" required></div>
                  <div class="col-12">
                    <label class="form-label">Pilih Hewan <span class="text-danger">*</span></label>
                    <select name="animal_id" id="qurbanAnimal" class="form-select" required>
                      <option value="">Pilih hewan kurban</option>
                      <?php foreach ($animals as $animal): $remaining = (int) $animal['share_capacity'] - (int) $animal['used_shares']; if ($remaining <= 0) continue; $pricePerShare = ((float) $animal['price']) / max(1, (int) $animal['share_capacity']); ?>
                        <option value="<?= (int) $animal['id'] ?>" data-price="<?= e(number_format($pricePerShare, 0, '.', '')) ?>" <?= selected(post('animal_id', old('animal_id')), $animal['id']) ?>><?= e($animal['name']) ?> · <?= e(rupiah($pricePerShare)) ?>/share · sisa <?= $remaining ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="col-12"><div class="p-3 rounded-3" style="background:#f7faf8"><div class="d-flex justify-content-between"><span class="text-muted small">Nominal yang perlu dibayar</span><span class="fw-800 text-green" id="qurbanPrice">Pilih hewan</span></div></div></div>
                  <div class="col-12"><label class="form-label">Bukti Transfer <span class="text-danger">*</span></label><input type="file" name="proof" class="form-control" accept="image/jpeg,image/png,image/webp,application/pdf" data-preview="#qurbanProof" required><div class="form-text">JPG, PNG, WEBP, atau PDF maksimal 4 MB.</div><div id="qurbanProof" class="mt-2"></div></div>
                  <div class="col-12"><label class="form-label">Catatan <span class="text-muted fw-normal">(opsional)</span></label><textarea name="notes" class="form-control" rows="2" maxlength="500" placeholder="Nama perwakilan kurban, permintaan khusus, dan lain-lain"><?= e(post('notes', old('notes'))) ?></textarea></div>
                  <div class="col-12"><button type="submit" class="btn btn-primary btn-lg w-100"><i class="bi bi-send me-2"></i>Kirim Pendaftaran Kurban</button></div>
                </div>
              </form>
            <?php endif; ?>
          </div>
        </div>
        <div class="col-lg-5">
          <div class="card-amin p-4 mb-4">
            <h2 class="h6 mb-3">Rekening Pembayaran</h2>
            <?php foreach ($banks as $bank): ?>
              <div class="bank-card mb-2">
                <div class="d-flex justify-content-between align-items-start gap-2"><div><div class="bank-name"><?= e($bank['bank_name']) ?></div><div class="bank-number"><?= e($bank['account_number']) ?></div><div class="bank-holder">a.n. <?= e($bank['account_holder']) ?></div></div><button type="button" class="btn btn-soft btn-sm copy-btn" data-copy="<?= e($bank['account_number']) ?>"><i class="bi bi-copy"></i></button></div>
              </div>
            <?php endforeach; ?>
          </div>
          <div class="card-amin p-4 mb-4">
            <h2 class="h6 mb-3">Ketentuan Kurban</h2>
            <ul class="list-check small text-muted mb-0">
              <li>Hewan sehat, cukup umur, dan memenuhi syarat syariat.</li>
              <li>Satu sapi untuk 7 share, satu kambing untuk 1 share.</li>
              <li>Pembayaran diverifikasi panitia maksimal 1x24 jam kerja.</li>
              <li>Peserta menerima informasi jadwal penyembelihan dan distribusi.</li>
              <li>Dana kurban dikelola pada akun dana amanah terpisah.</li>
            </ul>
          </div>
          <div class="card-amin p-4" style="background:linear-gradient(160deg,#073b2d,#0b5d46);color:#fff">
            <h2 class="h6 mb-2" style="color:var(--amin-gold)">Butuh Bantuan?</h2>
            <p class="small mb-3" style="color:rgba(255,255,255,.8)">Hubungi panitia kurban untuk konsultasi share, pembayaran, atau penyaluran daging.</p>
            <a href="<?= e(wa_link(setting('whatsapp'), 'Assalamualaikum, saya ingin bertanya tentang pendaftaran kurban.')) ?>" target="_blank" rel="noopener" class="btn btn-gold w-100"><i class="bi bi-whatsapp me-2"></i>Hubungi Panitia</a>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php
$inlineScript = <<<JS
(function(){
  var animal = document.getElementById('qurbanAnimal');
  var priceEl = document.getElementById('qurbanPrice');
  function refreshPrice(){
    if (!animal || !priceEl) return;
    var opt = animal.options[animal.selectedIndex];
    var price = opt ? opt.getAttribute('data-price') : null;
    priceEl.textContent = price ? 'Rp ' + Number(price).toLocaleString('id-ID') : 'Pilih hewan';
  }
  if (animal) { animal.addEventListener('change', refreshPrice); refreshPrice(); }
  document.querySelectorAll('.pick-animal').forEach(function(btn){
    btn.addEventListener('click', function(){
      if (animal) {
        animal.value = btn.getAttribute('data-id');
        refreshPrice();
        document.getElementById('daftar').scrollIntoView({behavior:'smooth', block:'start'});
      }
    });
  });
})();
JS;
?>
<?php include __DIR__ . '/includes/layout_public_footer.php'; ?>
