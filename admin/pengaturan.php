<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin_only();

$errors = [];
$bankErrors = [];
$brandErrors = [];
$dataErrors = [];

require_once __DIR__ . '/../includes/data_tools.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) post('action');

    if ($action === 'save_settings') {
        $textKeys = [
            'masjid_name', 'tagline', 'address', 'city', 'province', 'postal_code', 'phone', 'whatsapp', 'email',
            'latitude', 'longitude', 'timezone', 'prayer_method', 'hero_text', 'about', 'vision', 'mission',
            'simas_id', 'simas_status', 'admin_whatsapp', 'instagram', 'facebook', 'youtube', 'founded_year',
            'capacity', 'land_area',
        ];
        $values = [];
        foreach ($textKeys as $key) $values[$key] = trim((string) post($key));
        $values['masjid_name'] = $values['masjid_name'] ?: 'Masjid Jami\' Nusantara';
        foreach (['public_finance', 'public_donation', 'public_qurban'] as $key) $values[$key] = post($key) === '1' ? '1' : '0';

        if ($values['email'] !== '' && !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Email masjid tidak valid.';
        if (!is_numeric($values['latitude']) || (float) $values['latitude'] < -90 || (float) $values['latitude'] > 90) $errors[] = 'Latitude tidak valid.';
        if (!is_numeric($values['longitude']) || (float) $values['longitude'] < -180 || (float) $values['longitude'] > 180) $errors[] = 'Longitude tidak valid.';
        if (!in_array($values['timezone'], ['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura'], true)) $errors[] = 'Zona waktu tidak valid.';
        if (!in_array($values['prayer_method'], ['20', '11', '4', '2'], true)) $errors[] = 'Metode jadwal sholat tidak valid.';

        $offsets = [];
        foreach (['subuh', 'dzuhur', 'ashar', 'maghrib', 'isya'] as $prayer) {
            $offset = (int) post('offset_' . $prayer, 0);
            if ($offset < -30 || $offset > 30) $errors[] = 'Koreksi waktu ' . $prayer . ' harus antara -30 sampai 30 menit.';
            $offsets[$prayer] = $offset;
        }
        $values['prayer_offsets'] = json_encode($offsets);

        if (!$errors) {
            $stmt = db()->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
            db()->beginTransaction();
            try {
                foreach ($values as $key => $value) $stmt->execute([$key, $value]);
                db()->commit();
                prayer_cache_clear();
                log_activity('settings', 'settings', 'Memperbarui pengaturan masjid');
                flash('success', 'Pengaturan masjid berhasil disimpan.');
                redirect('admin/pengaturan.php');
            } catch (Throwable $e) {
                db()->rollBack();
                $errors[] = 'Gagal menyimpan pengaturan: ' . $e->getMessage();
            }
        }
    }

    if ($action === 'save_bank') {
        $bankId = (int) post('bank_id');
        $bankName = trim((string) post('bank_name'));
        $accountNumber = trim((string) post('account_number'));
        $accountHolder = trim((string) post('account_holder'));
        $branch = trim((string) post('branch'));
        $sortOrder = (int) post('sort_order', 0);
        $isActive = post('is_active') === '1' ? 1 : 0;

        if (mb_strlen($bankName) < 2) $bankErrors[] = 'Nama bank minimal 2 karakter.';
        if (!preg_match('/^[0-9\-\s]{6,30}$/', $accountNumber)) $bankErrors[] = 'Nomor rekening tidak valid.';
        if (mb_strlen($accountHolder) < 3) $bankErrors[] = 'Nama pemilik rekening minimal 3 karakter.';

        if (!$bankErrors) {
            if ($bankId > 0) {
                db()->prepare('UPDATE bank_accounts SET bank_name=?, account_number=?, account_holder=?, branch=?, sort_order=?, is_active=? WHERE id=?')
                    ->execute([$bankName, $accountNumber, $accountHolder, $branch ?: null, $sortOrder, $isActive, $bankId]);
                log_activity('update', 'settings', 'Memperbarui rekening donasi #' . $bankId);
                flash('success', 'Rekening donasi berhasil diperbarui.');
            } else {
                db()->prepare('INSERT INTO bank_accounts (bank_name, account_number, account_holder, branch, sort_order, is_active) VALUES (?,?,?,?,?,?)')
                    ->execute([$bankName, $accountNumber, $accountHolder, $branch ?: null, $sortOrder, $isActive]);
                log_activity('create', 'settings', 'Menambah rekening donasi');
                flash('success', 'Rekening donasi berhasil ditambahkan.');
            }
            redirect('admin/pengaturan.php');
        }
    }

    if ($action === 'toggle_bank') {
        db()->prepare('UPDATE bank_accounts SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?')->execute([(int) post('bank_id')]);
        log_activity('update', 'settings', 'Mengubah status rekening donasi');
        flash('success', 'Status rekening diperbarui.');
        redirect('admin/pengaturan.php');
    }

    if ($action === 'delete_bank') {
        $bankId = (int) post('bank_id');
        $stmt = db()->prepare('SELECT * FROM bank_accounts WHERE id = ? LIMIT 1');
        $stmt->execute([$bankId]);
        $bank = $stmt->fetch();
        if (!$bank) {
            flash('warning', 'Rekening donasi tidak ditemukan.');
        } elseif ((int) $bank['is_active'] === 1 && (int) db()->query('SELECT COUNT(*) FROM bank_accounts WHERE is_active = 1 AND id <> ' . $bankId)->fetchColumn() === 0) {
            flash('warning', 'Rekening aktif terakhir tidak bisa dihapus. Tambahkan rekening lain atau nonaktifkan dulu.');
        } else {
            try {
                db()->prepare('DELETE FROM bank_accounts WHERE id = ?')->execute([$bankId]);
                log_activity('delete', 'settings', 'Menghapus rekening donasi #' . $bankId . ' (' . $bank['bank_name'] . ')');
                flash('success', 'Rekening donasi berhasil dihapus.');
            } catch (Throwable $e) {
                flash('danger', 'Gagal menghapus rekening: ' . $e->getMessage());
            }
        }
        redirect('admin/pengaturan.php');
    }

    if ($action === 'save_branding') {
        $letterCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) post('letter_code')));
        if ($letterCode === '' || strlen($letterCode) > 12) {
            $brandErrors[] = 'Kode surat wajib 1-12 karakter (huruf/angka) untuk format nomor surat.';
        }
        $letterCode = $letterCode !== '' ? $letterCode : 'MJN';

        $newLogo = null;
        $newImage = null;
        try {
            if (!empty($_FILES['logo_file']['name'])) {
                $newLogo = upload_file('logo_file', 'branding', ['jpg', 'jpeg', 'png', 'webp'], 2 * 1048576);
            }
            if (!empty($_FILES['image_file']['name'])) {
                $newImage = upload_file('image_file', 'branding', ['jpg', 'jpeg', 'png', 'webp'], 5 * 1048576);
            }
        } catch (Throwable $e) {
            $brandErrors[] = $e->getMessage();
        }

        if (!$brandErrors) {
            $currentLogo = (string) setting('logo_path');
            $currentImage = (string) setting('masjid_image_path');

            $logoToStore = $currentLogo;
            if ($newLogo) {
                delete_upload($currentLogo);
                $logoToStore = $newLogo;
            } elseif (post('remove_logo') === '1') {
                delete_upload($currentLogo);
                $logoToStore = '';
            }

            $imageToStore = $currentImage;
            if ($newImage) {
                delete_upload($currentImage);
                $imageToStore = $newImage;
            } elseif (post('remove_image') === '1') {
                delete_upload($currentImage);
                $imageToStore = '';
            }

            $stmt = db()->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
            db()->beginTransaction();
            try {
                $stmt->execute(['logo_path', $logoToStore]);
                $stmt->execute(['masjid_image_path', $imageToStore]);
                $stmt->execute(['letter_code', $letterCode]);
                db()->commit();
                log_activity('update', 'settings', 'Memperbarui branding masjid');
                flash('success', 'Branding masjid berhasil disimpan.');
                redirect('admin/pengaturan.php');
            } catch (Throwable $e) {
                db()->rollBack();
                $brandErrors[] = 'Gagal menyimpan branding: ' . $e->getMessage();
            }
        }

        if ($newLogo) delete_upload($newLogo);
        if ($newImage) delete_upload($newImage);
    }

    if ($action === 'backup_db') {
        data_download_sql();
    }

    if ($action === 'backup_full') {
        data_download_zip();
    }

    if ($action === 'restore_data') {
        if (empty($_FILES['restore_file']) || ($_FILES['restore_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $dataErrors[] = 'Pilih berkas cadangan (.sql atau .zip) terlebih dahulu.';
        } else {
            [$ok, $message] = data_restore_from_upload($_FILES['restore_file'], (string) post('restore_uploads'));
            if ($ok) {
                data_set_setting('last_restore_at', date('Y-m-d H:i:s'));
                log_activity('update', 'settings', 'Memulihkan data dari berkas cadangan');
                $_SESSION = [];
                session_regenerate_id(true);
                $_SESSION['_csrf'] = bin2hex(random_bytes(32));
                $_SESSION['flash'] = [['type' => 'success', 'message' => 'Data berhasil dipulihkan. Silakan masuk kembali.']];
                redirect('login.php');
            }
            $dataErrors[] = $message;
        }
    }

    if ($action === 'reset_data') {
        $confirm = trim((string) post('confirm_phrase'));
        if ($confirm !== 'HAPUS DATA') {
            $dataErrors[] = 'Konfirmasi reset ditolak: ketik persis "HAPUS DATA" pada kolom konfirmasi.';
        } elseif (post('confirm_admin') === '') {
            $dataErrors[] = 'Masukkan ulang password admin untuk melanjutkan reset.';
        } else {
            $okPass = false;
            try {
                $stmt = db()->prepare("SELECT password FROM users WHERE role = 'admin' AND id = ? LIMIT 1");
                $stmt->execute([(int) auth_user()['id']]);
                $hash = (string) $stmt->fetchColumn();
                $okPass = $hash !== '' && password_verify((string) post('confirm_admin'), $hash);
            } catch (Throwable $e) {
            }
            if (!$okPass) {
                $dataErrors[] = 'Password admin tidak sesuai.';
            } else {
                [$ok, $deleted, $resetErrors] = data_reset_operational();
                if ($ok) {
                    data_set_setting('last_reset_at', date('Y-m-d H:i:s'));
                    log_activity('delete', 'settings', 'Mengosongkan data operasional (' . count($deleted) . ' tabel)');
                    flash('success', 'Data operasional berhasil dikosongkan. Pengaturan, COA, rekening bank, dan akun pengurus tetap tersimpan.');
                    redirect('admin/pengaturan.php');
                }
                $dataErrors[] = 'Reset gagal: ' . implode(' | ', array_slice($resetErrors, 0, 3));
            }
        }
    }
}

$banks = db()->query('SELECT * FROM bank_accounts ORDER BY sort_order ASC, id ASC')->fetchAll();

// mode edit rekening donasi (?edit_bank=ID, atau dipertahankan saat validasi POST gagal)
$editBank = null;
$editBankId = (int) get('edit_bank', 0);
if ($editBankId <= 0 && $bankErrors) {
    $editBankId = (int) post('bank_id', 0);
}
if ($editBankId > 0) {
    $stmt = db()->prepare('SELECT * FROM bank_accounts WHERE id = ? LIMIT 1');
    $stmt->execute([$editBankId]);
    $editBank = $stmt->fetch() ?: null;
    if (!$editBank) {
        flash('warning', 'Rekening tidak ditemukan.');
        redirect('admin/pengaturan.php');
    }
}

$stats = data_stats();
$offsets = json_decode((string) setting('prayer_offsets', '{}'), true) ?: [];
$current = function (string $key, $default = '') use ($offsets) {
    return setting($key, $default);
};

$pageTitle = 'Pengaturan';
$pageSubtitle = 'Identitas, branding, surat, dan pemeliharaan data';
$activeNav = 'settings';
include __DIR__ . '/../includes/layout_admin_header.php';
?>
<div class="page-heading">
  <div><h1>Pengaturan</h1><p>Atur identitas masjid, lokasi, metode jadwal sholat, dan rekening donasi.</p></div>
  <a href="<?= base_url('index.php') ?>" target="_blank" class="btn btn-soft btn-sm"><i class="bi bi-box-arrow-up-right me-1"></i>Lihat Situs</a>
</div>

<?php if ($errors): ?><div class="alert alert-danger"><div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle me-2"></i>Periksa kembali pengaturan</div><ul class="mb-0 ps-3" style="font-size:.82rem"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if ($bankErrors): ?><div class="alert alert-danger"><ul class="mb-0 ps-3" style="font-size:.82rem"><?php foreach ($bankErrors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if ($brandErrors): ?><div class="alert alert-danger"><div class="fw-bold mb-1"><i class="bi bi-palette me-2"></i>Periksa kembali branding</div><ul class="mb-0 ps-3" style="font-size:.82rem"><?php foreach ($brandErrors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if ($dataErrors): ?><div class="alert alert-danger"><div class="fw-bold mb-1"><i class="bi bi-exclamation-diamond me-2"></i>Pemeliharaan data</div><ul class="mb-0 ps-3" style="font-size:.82rem"><?php foreach ($dataErrors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<form method="post" action="<?= base_url('admin/pengaturan.php') ?>">
  <?= csrf_field() ?><input type="hidden" name="action" value="save_settings">
  <div class="row g-3">
    <div class="col-xl-8">
      <div class="card-amin mb-3">
        <div class="card-header-amin"><h2 class="h6 mb-0">Identitas Masjid</h2></div>
        <div class="p-4">
          <div class="row g-3">
            <div class="col-md-8"><label class="form-label">Nama Masjid</label><input type="text" name="masjid_name" class="form-control" value="<?= e($current('masjid_name')) ?>" required></div>
            <div class="col-md-4"><label class="form-label">Tahun Berdiri</label><input type="text" name="founded_year" class="form-control" value="<?= e($current('founded_year')) ?>"></div>
            <div class="col-12"><label class="form-label">Tagline</label><input type="text" name="tagline" class="form-control" value="<?= e($current('tagline')) ?>"></div>
            <div class="col-12"><label class="form-label">Alamat</label><textarea name="address" class="form-control" rows="2"><?= e($current('address')) ?></textarea></div>
            <div class="col-md-4"><label class="form-label">Kota / Kabupaten</label><input type="text" name="city" class="form-control" value="<?= e($current('city')) ?>"></div>
            <div class="col-md-4"><label class="form-label">Provinsi</label><input type="text" name="province" class="form-control" value="<?= e($current('province')) ?>"></div>
            <div class="col-md-4"><label class="form-label">Kode Pos</label><input type="text" name="postal_code" class="form-control" value="<?= e($current('postal_code')) ?>"></div>
            <div class="col-md-4"><label class="form-label">Telepon</label><input type="text" name="phone" class="form-control" value="<?= e($current('phone')) ?>"></div>
            <div class="col-md-4"><label class="form-label">WhatsApp Resmi</label><input type="text" name="whatsapp" class="form-control" value="<?= e($current('whatsapp')) ?>" placeholder="628xxx"></div>
            <div class="col-md-4"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="<?= e($current('email')) ?>"></div>
            <div class="col-md-4"><label class="form-label">Kapasitas Jamaah</label><input type="text" name="capacity" class="form-control" value="<?= e($current('capacity')) ?>"></div>
            <div class="col-md-4"><label class="form-label">Luas Lahan</label><input type="text" name="land_area" class="form-control" value="<?= e($current('land_area')) ?>"></div>
            <div class="col-md-4"><label class="form-label">ID SIMAS</label><input type="text" name="simas_id" class="form-control" value="<?= e($current('simas_id')) ?>"></div>
            <div class="col-md-4"><label class="form-label">Status SIMAS</label><input type="text" name="simas_status" class="form-control" value="<?= e($current('simas_status')) ?>"></div>
          </div>
        </div>
      </div>

      <div class="card-amin mb-3">
        <div class="card-header-amin"><h2 class="h6 mb-0">Lokasi & Jadwal Sholat</h2></div>
        <div class="p-4">
          <div class="row g-3">
            <div class="col-md-4"><label class="form-label">Latitude</label><input type="text" name="latitude" class="form-control" value="<?= e($current('latitude')) ?>"></div>
            <div class="col-md-4"><label class="form-label">Longitude</label><input type="text" name="longitude" class="form-control" value="<?= e($current('longitude')) ?>"></div>
            <div class="col-md-4"><label class="form-label">Zona Waktu</label><select name="timezone" class="form-select"><?php foreach (['Asia/Jakarta' => 'WIB (Asia/Jakarta)', 'Asia/Makassar' => 'WITA (Asia/Makassar)', 'Asia/Jayapura' => 'WIT (Asia/Jayapura)'] as $k => $v): ?><option value="<?= $k ?>" <?= $current('timezone') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
            <div class="col-md-6"><label class="form-label">Metode Perhitungan</label><select name="prayer_method" class="form-select"><option value="20" <?= $current('prayer_method') === '20' ? 'selected' : '' ?>>Kemenag RI (20)</option><option value="11" <?= $current('prayer_method') === '11' ? 'selected' : '' ?>>Singapura (11)</option><option value="4" <?= $current('prayer_method') === '4' ? 'selected' : '' ?>>Umm Al-Qura (4)</option><option value="2" <?= $current('prayer_method') === '2' ? 'selected' : '' ?>>ISNA (2)</option></select></div>
            <div class="col-md-6"><div class="alert alert-info mb-0 py-2" style="font-size:.74rem"><i class="bi bi-info-circle me-1"></i>Jadwal diambil dari Aladhan API dan disimpan dalam cache. Koreksi waktu dalam menit.</div></div>
            <?php foreach (['subuh' => 'Subuh', 'dzuhur' => 'Dzuhur', 'ashar' => 'Ashar', 'maghrib' => 'Maghrib', 'isya' => 'Isya'] as $key => $label): ?>
              <div class="col-6 col-md-2"><label class="form-label" style="font-size:.74rem"><?= $label ?></label><input type="number" name="offset_<?= $key ?>" class="form-control" value="<?= e((string) ($offsets[$key] ?? 0)) ?>" min="-30" max="30" step="1"></div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <div class="card-amin mb-3">
        <div class="card-header-amin"><h2 class="h6 mb-0">Profil & Publikasi</h2></div>
        <div class="p-4">
          <div class="row g-3">
            <div class="col-12"><label class="form-label">Teks Hero Beranda</label><textarea name="hero_text" class="form-control" rows="2"><?= e($current('hero_text')) ?></textarea></div>
            <div class="col-12"><label class="form-label">Tentang Masjid</label><textarea name="about" class="form-control" rows="3"><?= e($current('about')) ?></textarea></div>
            <div class="col-md-6"><label class="form-label">Visi</label><textarea name="vision" class="form-control" rows="2"><?= e($current('vision')) ?></textarea></div>
            <div class="col-md-6"><label class="form-label">Misi</label><textarea name="mission" class="form-control" rows="2"><?= e($current('mission')) ?></textarea></div>
            <div class="col-12"><div class="p-3 rounded-3" style="background:#f7faf8;border:1px solid var(--amin-border)"><div class="fw-bold small mb-2">Halaman Publik</div><div class="d-flex flex-wrap gap-4">
              <?php foreach (['public_finance' => 'Laporan keuangan publik', 'public_donation' => 'Form donasi publik', 'public_qurban' => 'Pendaftaran kurban publik'] as $key => $label): ?><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="<?= $key ?>" id="<?= $key ?>" value="1" <?= setting($key, '1') === '1' ? 'checked' : '' ?>><label class="form-check-label small" for="<?= $key ?>"><?= $label ?></label></div><?php endforeach; ?>
            </div></div></div>
          </div>
        </div>
      </div>
    </div>

    <div class="col-xl-4">
      <div class="card-amin mb-3">
        <div class="card-header-amin"><h2 class="h6 mb-0">Administrasi</h2></div>
        <div class="p-4">
          <a class="quick-link" href="<?= base_url('admin/surat.php') ?>">
            <span class="ql-icon"><i class="bi bi-file-earmark-text"></i></span>
            <span><span class="fw-bold">Surat & Dokumen</span><span class="d-block small text-muted">Nomor otomatis, template, dan cetak kop surat</span></span>
            <i class="bi bi-chevron-right ms-auto"></i>
          </a>
          <a class="quick-link mt-2" href="<?= base_url('admin/permintaan-akses.php') ?>">
            <span class="ql-icon"><i class="bi bi-key"></i></span>
            <span><span class="fw-bold">Permintaan Akses</span><span class="d-block small text-muted">Lupa password / lupa akun dari jamaah</span></span>
            <i class="bi bi-chevron-right ms-auto"></i>
          </a>
        </div>
      </div>

      <div class="card-amin mb-3">
        <div class="card-header-amin"><h2 class="h6 mb-0">Sosial Media</h2></div>
        <div class="p-4">
          <div class="mb-3"><label class="form-label">WhatsApp Admin</label><input type="text" name="admin_whatsapp" class="form-control" value="<?= e($current('admin_whatsapp')) ?>" placeholder="628xxx"></div>
          <div class="mb-3"><label class="form-label">Instagram</label><div class="input-group"><span class="input-group-text">@</span><input type="text" name="instagram" class="form-control" value="<?= e($current('instagram')) ?>"></div></div>
          <div class="mb-3"><label class="form-label">Facebook</label><input type="text" name="facebook" class="form-control" value="<?= e($current('facebook')) ?>"></div>
          <div><label class="form-label">YouTube</label><input type="text" name="youtube" class="form-control" value="<?= e($current('youtube')) ?>" placeholder="@channel"></div>
        </div>
      </div>
      <div class="card-amin p-3">
        <button type="submit" class="btn btn-primary w-100"><i class="bi bi-check-lg me-1"></i>Simpan Semua Pengaturan</button>
        <div class="text-muted mt-2" style="font-size:.72rem">Perubahan langsung diterapkan pada halaman publik setelah disimpan.</div>
      </div>
    </div>
  </div>
</form>

<div class="card-amin mt-3">
  <div class="card-header-amin"><div><h2 class="h6 mb-1">Branding & Kop Surat</h2><div class="text-muted" style="font-size:.74rem">Logo dipakai di navbar, favicon, kop surat, kwitansi, dan cetak laporan. Gambar masjid dipakai sebagai desain website.</div></div></div>
  <div class="p-4">
    <form method="post" action="<?= base_url('admin/pengaturan.php') ?>" enctype="multipart/form-data">
      <?= csrf_field() ?><input type="hidden" name="action" value="save_branding">
      <div class="row g-4 align-items-start">
        <div class="col-lg-4">
          <label class="form-label fw-semibold">Logo Masjid</label>
          <div class="brand-preview <?= has_custom_logo() ? 'is-custom' : '' ?>">
            <img src="<?= e(masjid_logo_url()) ?>" alt="Pratinjau logo">
            <span class="brand-preview-tag"><?= has_custom_logo() ? 'Logo unggahan' : 'Logo bawaan' ?></span>
          </div>
          <input type="file" class="form-control form-control-sm mt-2" name="logo_file" id="logo_file" accept="image/png,image/jpeg,image/webp">
          <div class="form-text">PNG/JPG/WEBP, maksimal 2 MB. Disarankan kotak/simetris.</div>
          <?php if (has_custom_logo()): ?>
            <div class="form-check mt-1">
              <input class="form-check-input" type="checkbox" name="remove_logo" id="remove_logo" value="1">
              <label class="form-check-label small text-muted" for="remove_logo">Hapus logo unggahan (kembali ke logo bawaan)</label>
            </div>
          <?php endif; ?>
        </div>

        <div class="col-lg-4">
          <label class="form-label fw-semibold">Gambar Masjid (Desain Website)</label>
          <div class="brand-preview brand-preview-wide <?= has_custom_masjid_image() ? 'is-custom' : '' ?>">
            <img src="<?= e(masjid_image_url()) ?>" alt="Pratinjau gambar masjid">
            <span class="brand-preview-tag"><?= has_custom_masjid_image() ? 'Foto unggahan' : 'Ilustrasi bawaan' ?></span>
          </div>
          <input type="file" class="form-control form-control-sm mt-2" name="image_file" id="image_file" accept="image/png,image/jpeg,image/webp">
          <div class="form-text">PNG/JPG/WEBP, maksimal 5 MB. Rasio 16:9 disarankan untuk banner hero.</div>
          <?php if (has_custom_masjid_image()): ?>
            <div class="form-check mt-1">
              <input class="form-check-input" type="checkbox" name="remove_image" id="remove_image" value="1">
              <label class="form-check-label small text-muted" for="remove_image">Hapus gambar unggahan (kembali ke ilustrasi bawaan)</label>
            </div>
          <?php endif; ?>
        </div>

        <div class="col-lg-4">
          <label class="form-label fw-semibold">Format Nomor Surat</label>
          <div class="mb-2">
            <label class="form-label small text-muted mb-1">Kode Masjid</label>
            <input type="text" class="form-control" name="letter_code" maxlength="12" value="<?= e(setting('letter_code', 'MJN')) ?>" placeholder="MJN">
          </div>
          <div class="letter-format-demo">
            <div class="small text-muted mb-1">Contoh nomor surat</div>
            <code class="fs-6">001/<?= e(strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) setting('letter_code', 'MJN')) ?: 'MJN')) ?>/<?= roman_month((int) date('n')) ?>/<?= date('Y') ?></code>
            <div class="form-text mt-1">Urutan otomatis per bulan, format: <code>[nomor]/[kode]/[bulan romawi]/[tahun]</code></div>
          </div>
          <button class="btn btn-primary w-100 mt-3" type="submit"><i class="bi bi-check-lg me-1"></i>Simpan Branding</button>
        </div>
      </div>
    </form>
  </div>
</div>

<div class="card-amin mt-3">
  <div class="card-header-amin"><div><h2 class="h6 mb-1">Rekening Donasi</h2><div class="text-muted" style="font-size:.74rem">Rekening aktif ditampilkan pada halaman donasi publik.</div></div></div>
  <div class="p-4">
    <div class="row g-4">
      <div class="col-lg-7">
        <div class="table-responsive">
          <table class="table table-amin">
            <thead><tr><th>Bank</th><th>Nomor</th><th>Pemilik</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
            <tbody>
              <?php if ($banks): foreach ($banks as $b): ?>
                <tr><td class="strong"><?= e($b['bank_name']) ?><div class="sub"><?= e($b['branch'] ?: '-') ?></div></td><td style="font-family:monospace"><?= e($b['account_number']) ?></td><td class="small"><?= e($b['account_holder']) ?></td><td><span class="badge badge-soft-<?= (int) $b['is_active'] ? 'success' : 'muted' ?>"><?= (int) $b['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td><td class="text-end"><div class="d-flex justify-content-end gap-1"><a href="<?= base_url('admin/pengaturan.php?edit_bank=' . (int) $b['id']) ?>" class="btn btn-soft btn-sm py-0 px-2" title="Edit rekening" aria-label="Edit rekening"><i class="bi bi-pencil"></i></a><form method="post" action="<?= base_url('admin/pengaturan.php') ?>" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_bank"><input type="hidden" name="bank_id" value="<?= (int) $b['id'] ?>"><button class="btn btn-soft btn-sm py-0 px-2" title="Aktif/nonaktif" aria-label="Aktif atau nonaktifkan rekening"><i class="bi bi-power"></i></button></form><form method="post" action="<?= base_url('admin/pengaturan.php') ?>" class="d-inline" onsubmit="return confirm('Hapus rekening ini? Donasi lama yang memakai rekening ini akan kehilangan tautan rekening.')"><?= csrf_field() ?><input type="hidden" name="action" value="delete_bank"><input type="hidden" name="bank_id" value="<?= (int) $b['id'] ?>"><button class="btn btn-soft btn-sm py-0 px-2 text-danger" title="Hapus rekening" aria-label="Hapus rekening"><i class="bi bi-trash3"></i></button></form></div></td></tr>
              <?php endforeach; else: ?><tr><td colspan="5"><div class="empty-state py-3"><p>Belum ada rekening donasi.</p></div></td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
      <div class="col-lg-5">
        <form method="post" action="<?= base_url('admin/pengaturan.php') ?>" class="p-3 rounded-3" style="background:#f8faf8;border:1px solid var(--amin-border)">
          <?= csrf_field() ?><input type="hidden" name="action" value="save_bank"><input type="hidden" name="bank_id" value="<?= (int) ($editBank['id'] ?? 0) ?>">
          <div class="d-flex align-items-center justify-content-between mb-3">
            <h3 class="h6 mb-0"><?= $editBank ? 'Ubah Rekening' : 'Tambah Rekening' ?></h3>
            <?php if ($editBank): ?><a href="<?= base_url('admin/pengaturan.php') ?>" class="btn btn-soft btn-sm py-0 px-2" title="Batal edit"><i class="bi bi-x-lg"></i></a><?php endif; ?>
          </div>
          <?php if ($editBank): ?><div class="alert alert-warning py-2 mb-3" style="font-size:.78rem">Mengubah rekening <strong><?= e($editBank['bank_name']) ?> · <?= e($editBank['account_number']) ?></strong>.</div><?php endif; ?>
          <div class="row g-2">
            <div class="col-6"><label class="form-label small">Bank</label><input type="text" name="bank_name" class="form-control form-control-sm" placeholder="BSI" value="<?= e($editBank['bank_name'] ?? '') ?>" required></div>
            <div class="col-6"><label class="form-label small">Cabang</label><input type="text" name="branch" class="form-control form-control-sm" placeholder="Lubuklinggau" value="<?= e($editBank['branch'] ?? '') ?>"></div>
            <div class="col-12"><label class="form-label small">Nomor Rekening</label><input type="text" name="account_number" class="form-control form-control-sm" placeholder="7201xxxxxx" value="<?= e($editBank['account_number'] ?? '') ?>" required></div>
            <div class="col-12"><label class="form-label small">Atas Nama</label><input type="text" name="account_holder" class="form-control form-control-sm" placeholder="Masjid Jami' Nusantara" value="<?= e($editBank['account_holder'] ?? '') ?>" required></div>
            <div class="col-6"><label class="form-label small">Urutan</label><input type="number" name="sort_order" class="form-control form-control-sm" value="<?= (int) ($editBank['sort_order'] ?? 0) ?>"></div>
            <div class="col-6"><label class="form-label small">Status</label><select name="is_active" class="form-select form-select-sm"><option value="1" <?= ((int) ($editBank['is_active'] ?? 1)) === 1 ? 'selected' : '' ?>>Aktif</option><option value="0" <?= ((int) ($editBank['is_active'] ?? 1)) === 0 ? 'selected' : '' ?>>Nonaktif</option></select></div>
            <div class="col-12"><button class="btn btn-primary btn-sm w-100 mt-1"><i class="bi <?= $editBank ? 'bi-check-lg' : 'bi-plus-lg' ?> me-1"></i><?= $editBank ? 'Simpan Perubahan' : 'Tambah Rekening' ?></button></div>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<div class="card-amin mt-3 data-tools">
  <div class="card-header-amin">
    <div>
      <h2 class="h6 mb-1"><i class="bi bi-database-gear me-1 text-green"></i>Pemeliharaan Data</h2>
      <div class="text-muted" style="font-size:.74rem">Pencadangan, pemulihan, dan pengosongan data operasional. Selalu unduh cadangan sebelum melakukan perubahan besar.</div>
    </div>
    <span class="badge badge-soft-success">Skema v<?= e(APP_SCHEMA_VERSION) ?></span>
  </div>
  <div class="p-4">
    <div class="row g-3 mb-4">
      <div class="col-6 col-lg-3">
        <div class="stat-tile">
          <span class="stat-icon"><i class="bi bi-table"></i></span>
          <span class="v"><?= (int) $stats['tables'] ?></span>
          <span class="l">Tabel database</span>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="stat-tile">
          <span class="stat-icon"><i class="bi bi-list-ol"></i></span>
          <span class="v"><?= number_format((int) $stats['rows']) ?></span>
          <span class="l">Total baris data</span>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="stat-tile">
          <span class="stat-icon"><i class="bi bi-folder2-open"></i></span>
          <span class="v"><?= (int) $stats['upload_files'] ?></span>
          <span class="l">Berkas upload</span>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="stat-tile">
          <span class="stat-icon"><i class="bi bi-hdd"></i></span>
          <span class="v"><?= e(data_bytes_label((int) $stats['upload_bytes'])) ?></span>
          <span class="l">Ukuran upload</span>
        </div>
      </div>
    </div>

    <div class="row g-4">
      <div class="col-lg-6">
        <div class="tool-panel">
          <h3 class="h6 d-flex align-items-center"><i class="bi bi-download me-2 text-green"></i>Cadangkan Data</h3>
          <p class="small text-muted">Dua pilihan format. Keduanya memuat seluruh tabel database.</p>
          <div class="d-flex flex-wrap gap-2">
            <form method="post" action="<?= base_url('admin/pengaturan.php') ?>" class="d-inline">
              <?= csrf_field() ?><input type="hidden" name="action" value="backup_db">
              <button class="btn btn-soft btn-sm"><i class="bi bi-filetype-sql me-1"></i>Unduh SQL</button>
            </form>
            <form method="post" action="<?= base_url('admin/pengaturan.php') ?>" class="d-inline">
              <?= csrf_field() ?><input type="hidden" name="action" value="backup_full">
              <button class="btn btn-primary btn-sm"><i class="bi bi-file-earmark-zip me-1"></i>Unduh SQL + Upload (ZIP)</button>
            </form>
          </div>
          <div class="form-text mt-2">ZIP juga memuat seluruh isi folder <code>uploads/</code> (logo, gambar, bukti, kwitansi).</div>
          <div class="tool-meta mt-3">
            <div><i class="bi bi-clock-history me-1"></i>Cadangan terakhir: <strong><?= setting('last_backup_at') !== '' ? e(setting('last_backup_at')) : 'belum pernah' ?></strong></div>
            <div><i class="bi bi-arrow-counterclockwise me-1"></i>Pemulihan terakhir: <strong><?= setting('last_restore_at') !== '' ? e(setting('last_restore_at')) : 'belum pernah' ?></strong></div>
            <div><i class="bi bi-eraser me-1"></i>Reset terakhir: <strong><?= setting('last_reset_at') !== '' ? e(setting('last_reset_at')) : 'belum pernah' ?></strong></div>
          </div>
        </div>
      </div>

      <div class="col-lg-6">
        <div class="tool-panel">
          <h3 class="h6 d-flex align-items-center"><i class="bi bi-arrow-bar-up me-2 text-green"></i>Pulihkan dari Cadangan</h3>
          <p class="small text-muted">Menerima berkas <code>.sql</code> atau <code>.zip</code> hasil unduhan dari menu di samping. Seluruh tabel akan ditimpa.</p>
          <form method="post" action="<?= base_url('admin/pengaturan.php') ?>" enctype="multipart/form-data">
            <?= csrf_field() ?><input type="hidden" name="action" value="restore_data">
            <div class="mb-2">
              <input type="file" class="form-control form-control-sm" name="restore_file" accept=".sql,.zip,application/zip,application/sql" required>
            </div>
            <div class="form-check mb-3">
              <input class="form-check-input" type="checkbox" name="restore_uploads" id="restore_uploads" value="1" checked>
              <label class="form-check-label small" for="restore_uploads">Pulihkan juga berkas <code>uploads/</code> dari ZIP</label>
            </div>
            <button class="btn btn-soft btn-sm" type="submit" onclick="return confirm('Pemulihan akan menimpa seluruh data saat ini. Lanjutkan?')"><i class="bi bi-arrow-repeat me-1"></i>Mulai Pemulihan</button>
          </form>
          <div class="alert alert-warning mt-3 mb-0 py-2" style="font-size:.75rem">
            <i class="bi bi-exclamation-triangle me-1"></i>Setelah berhasil, Anda akan diminta masuk kembali karena data akun ikut dipulihkan. Batas ukuran mengikuti <code>upload_max_filesize</code> PHP (saat ini <?= e(ini_get('upload_max_filesize')) ?>).
          </div>
        </div>
      </div>
    </div>

    <div class="danger-zone mt-4" id="reset-data">
      <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
          <h3 class="h6 mb-1"><i class="bi bi-exclamation-octagon me-2 text-danger"></i>Hapus Data Operasional</h3>
          <p class="small text-muted mb-0">Menghapus seluruh transaksi dan catatan operasional, tanpa menghapus aplikasinya. Tidak dapat dibatalkan.</p>
        </div>
      </div>

      <div class="row g-3 mb-3">
        <div class="col-md-6">
          <div class="keep-list">
            <div class="keep-title text-success"><i class="bi bi-shield-check me-1"></i>Tetap tersimpan</div>
            <ul class="mb-0 small">
              <li>Pengaturan masjid &amp; branding</li>
              <li>COA / bagan akun (<?= (int) ($stats['preserved']['accounts'] ?? 0) ?> akun)</li>
              <li>Rekening donasi (<?= (int) ($stats['preserved']['bank_accounts'] ?? 0) ?> rekening)</li>
              <li>Seluruh akun pengurus (<?= (int) ($stats['preserved']['users'] ?? 0) ?> pengguna: admin, takmir, sekretaris, bendahara)</li>
            </ul>
          </div>
        </div>
        <div class="col-md-6">
          <div class="keep-list keep-list-danger">
            <div class="keep-title text-danger"><i class="bi bi-trash3 me-1"></i>Akan dihapus</div>
            <ul class="mb-0 small">
              <li>Donasi, jurnal &amp; jamaah (<?= (int) ($stats['operational']['donations'] ?? 0) + (int) ($stats['operational']['journal_lines'] ?? 0) + (int) ($stats['operational']['journals'] ?? 0) + (int) ($stats['operational']['jamaah'] ?? 0) ?> baris)</li>
              <li>ZISWAF, kurban, aset, kegiatan, pengumuman</li>
              <li>Layanan jamaah, log aktivitas, cache sholat</li>
              <li>Surat &amp; permintaan akses</li>
            </ul>
          </div>
        </div>
      </div>

      <div class="alert alert-danger py-2" style="font-size:.78rem">
        <i class="bi bi-exclamation-triangle me-1"></i>Isi form konfirmasi di bawah untuk menghapus data. Tindakan ini permanen.
      </div>
      <form method="post" action="<?= base_url('admin/pengaturan.php') ?>" onsubmit="return confirm('Seluruh data operasional akan dihapus permanen. Lanjutkan?')">
        <?= csrf_field() ?><input type="hidden" name="action" value="reset_data">
        <div class="row g-3">
          <div class="col-md-5">
            <label class="form-label small fw-semibold">Ketik <code>HAPUS DATA</code></label>
            <input type="text" class="form-control form-control-sm font-monospace" name="confirm_phrase" placeholder="HAPUS DATA" autocomplete="off" required>
          </div>
          <div class="col-md-5">
            <label class="form-label small fw-semibold">Password admin</label>
            <input type="password" class="form-control form-control-sm" name="confirm_admin" placeholder="Password Anda" autocomplete="current-password" required>
          </div>
          <div class="col-md-2 d-flex align-items-end">
            <button class="btn btn-danger w-100 btn-sm" type="submit"><i class="bi bi-trash3 me-1"></i>Hapus Data</button>
          </div>
        </div>
      </form>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../includes/layout_admin_footer.php'; ?>
