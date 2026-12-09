<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();

$errors = [];
$templates = letter_templates();
$templateKeys = array_column($templates, null, 'key');

$editId = (int) get('edit', 0);
$showForm = get('action') === 'new' || $editId > 0;
$editData = null;
if ($editId > 0) {
    $stmt = db()->prepare('SELECT l.*, u.name AS creator_name FROM letters l LEFT JOIN users u ON u.id = l.created_by WHERE l.id = ? LIMIT 1');
    $stmt->execute([$editId]);
    $editData = $stmt->fetch() ?: null;
    if (!$editData) {
        flash('warning', 'Surat tidak ditemukan.');
        redirect('admin/surat.php');
    }
}

$nextNumber = next_letter_number();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) post('action');
    $id = (int) post('id');

    if ($action === 'save') {
        $letterType = (string) post('letter_type');
        $subject = trim((string) post('subject'));
        $lampiran = trim((string) post('lampiran'));
        $recipient = trim((string) post('recipient'));
        $recipientAddress = trim((string) post('recipient_address'));
        $letterDate = trim((string) post('letter_date'));
        $body = trim((string) post('body'));
        $notes = trim((string) post('notes'));
        $signerName = trim((string) post('signer_name'));
        $signerPosition = trim((string) post('signer_position'));
        $letterNumber = trim((string) post('letter_number'));

        if (!isset($templateKeys[$letterType]) && !isset(letter_types()[$letterType])) $errors[] = 'Jenis surat tidak valid.';
        if (mb_strlen($subject) < 3) $errors[] = 'Perihal/judul surat minimal 3 karakter.';
        if (mb_strlen($subject) > 255) $errors[] = 'Perihal surat maksimal 255 karakter.';
        if (mb_strlen($lampiran) > 255) $errors[] = 'Lampiran maksimal 255 karakter.';
        if (mb_strlen($body) < 10) $errors[] = 'Isi surat minimal 10 karakter.';
        if (mb_strlen($body) > 60000) $errors[] = 'Isi surat terlalu panjang.';
        if ($letterDate === '' || strtotime($letterDate) === false) $errors[] = 'Tanggal surat tidak valid.';
        if (mb_strlen($recipient) > 255) $errors[] = 'Nama penerima maksimal 255 karakter.';
        if (mb_strlen($signerName) > 150 || mb_strlen($signerPosition) > 150) $errors[] = 'Data penandatangan maksimal 150 karakter.';
        if ($signerName === '') $signerName = null;
        if ($signerPosition === '') $signerPosition = null;
        if ($recipient === '') $recipient = null;
        if ($recipientAddress === '') $recipientAddress = null;
        if ($notes === '') $notes = null;
        if ($lampiran === '') $lampiran = null;

        if ($letterNumber === '' && $id === 0) {
            $letterNumber = next_letter_number($letterDate);
        }
        if ($letterNumber === '') {
            $errors[] = 'Nomor surat wajib diisi.';
        } elseif (mb_strlen($letterNumber) > 80) {
            $errors[] = 'Nomor surat maksimal 80 karakter.';
        }

        if (!$errors) {
            try {
                if ($id > 0) {
                    $stmt = db()->prepare('UPDATE letters SET letter_number=?, letter_type=?, subject=?, lampiran=?, recipient=?, recipient_address=?, letter_date=?, body=?, notes=?, signer_name=?, signer_position=? WHERE id=?');
                    $stmt->execute([$letterNumber, $letterType, $subject, $lampiran, $recipient, $recipientAddress, date('Y-m-d', strtotime($letterDate)), $body, $notes, $signerName, $signerPosition, $id]);
                    log_activity('update', 'letters', 'Memperbarui surat ' . $letterNumber);
                    flash('success', 'Surat berhasil diperbarui.');
                } else {
                    $stmt = db()->prepare('INSERT INTO letters (letter_number, letter_type, subject, lampiran, recipient, recipient_address, letter_date, body, notes, signer_name, signer_position, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
                    $stmt->execute([$letterNumber, $letterType, $subject, $lampiran, $recipient, $recipientAddress, date('Y-m-d', strtotime($letterDate)), $body, $notes, $signerName, $signerPosition, (int) auth_user()['id']]);
                    log_activity('create', 'letters', 'Menerbitkan surat ' . $letterNumber);
                    flash('success', 'Surat berhasil diterbitkan dengan nomor ' . $letterNumber . '.');
                }
                redirect('admin/surat.php');
            } catch (PDOException $e) {
                if (strpos((string) $e->getMessage(), 'uq_letters_number') !== false || (int) ($e->errorInfo[1] ?? 0) === 1062) {
                    $errors[] = 'Nomor surat "' . $letterNumber . '" sudah dipakai surat lain. Gunakan nomor lain atau biarkan kosong untuk nomor otomatis.';
                } else {
                    $errors[] = 'Gagal menyimpan surat: ' . $e->getMessage();
                }
            } catch (Throwable $e) {
                $errors[] = 'Gagal menyimpan surat: ' . $e->getMessage();
            }
        }
    }

    if ($action === 'duplicate') {
        $stmt = db()->prepare('SELECT * FROM letters WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $source = $stmt->fetch();
        if ($source) {
            try {
                $newNumber = next_letter_number($source['letter_date']);
                $ins = db()->prepare('INSERT INTO letters (letter_number, letter_type, subject, lampiran, recipient, recipient_address, letter_date, body, notes, signer_name, signer_position, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
                $ins->execute([$newNumber, $source['letter_type'], $source['subject'], $source['lampiran'], $source['recipient'], $source['recipient_address'], $source['letter_date'], $source['body'], $source['notes'], $source['signer_name'], $source['signer_position'], (int) auth_user()['id']]);
                log_activity('create', 'letters', 'Menyalin surat ' . $source['letter_number'] . ' menjadi ' . $newNumber);
                flash('success', 'Surat disalin menjadi ' . $newNumber . '.');
            } catch (Throwable $e) {
                flash('danger', 'Gagal menyalin surat: ' . $e->getMessage());
            }
        } else {
            flash('warning', 'Surat tidak ditemukan.');
        }
        redirect('admin/surat.php');
    }

    if ($action === 'delete') {
        if (!is_admin_role()) {
            flash('danger', 'Hapus surat hanya dapat dilakukan administrator.');
            redirect('admin/surat.php');
        }
        $stmt = db()->prepare('DELETE FROM letters WHERE id = ?');
        $stmt->execute([$id]);
        log_activity('delete', 'letters', 'Menghapus surat #' . $id);
        flash('success', 'Surat berhasil dihapus.');
        redirect('admin/surat.php');
    }
}

// pertahankan formulir terbuka bila pengisian gagal validasi
if ($errors && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $showForm = true;
}

$search = trim((string) get('q', ''));
$typeFilter = (string) get('type', '');
if (!isset($templateKeys[$typeFilter])) $typeFilter = '';

$where = [];
$params = [];
if ($search !== '') {
    $where[] = '(letter_number LIKE ? OR subject LIKE ? OR recipient LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like);
}
if ($typeFilter !== '') {
    $where[] = 'letter_type = ?';
    $params[] = $typeFilter;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$stmt = db()->prepare('SELECT l.*, u.name AS creator_name FROM letters l LEFT JOIN users u ON u.id = l.created_by ' . $whereSql . ' ORDER BY l.letter_date DESC, l.id DESC LIMIT 200');
$stmt->execute($params);
$letters = $stmt->fetchAll();

$totalLetters = (int) db()->query('SELECT COUNT(*) FROM letters')->fetchColumn();
$thisMonthCount = (int) db()->query('SELECT COUNT(*) FROM letters WHERE YEAR(letter_date) = YEAR(CURDATE()) AND MONTH(letter_date) = MONTH(CURDATE())')->fetchColumn();
$latestNumber = (string) db()->query('SELECT letter_number FROM letters ORDER BY id DESC LIMIT 1')->fetchColumn();

$form = $editData ?: [];
$value = function (string $key, $default = '') use ($form) {
    $v = post($key, $form[$key] ?? $default);
    return $v === null ? '' : $v;
};
$letterDateDisplay = (string) $value('letter_date', date('Y-m-d'));
$letterDateDisplay = strtotime($letterDateDisplay) ? date('Y-m-d', strtotime($letterDateDisplay)) : date('Y-m-d');

$templateJson = htmlspecialchars(json_encode($templates, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP), ENT_QUOTES);
$previewNumber = $editId > 0 ? (string) $form['letter_number'] : $nextNumber;

$pageTitle = 'Surat & Dokumen';
$pageSubtitle = 'Penerbitan surat resmi dengan nomor otomatis dan kop surat';
$activeNav = 'letters';
include __DIR__ . '/../includes/layout_admin_header.php';
?>
<div class="page-heading">
  <div><h1>Surat &amp; Dokumen</h1><p>Kelola surat keterangan, undangan, tugas, dan surat resmi lainnya.</p></div>
  <?php if ($showForm): ?>
    <a href="<?= base_url('admin/surat.php') ?>" class="btn btn-soft btn-sm"><i class="bi bi-x-lg me-1"></i>Tutup Formulir</a>
  <?php else: ?>
    <a href="<?= base_url('admin/surat.php?action=new') ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Tulis Surat</a>
  <?php endif; ?>
</div>

<?php if ($errors): ?><div class="alert alert-danger"><div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle me-2"></i>Periksa kembali surat</div><ul class="mb-0 ps-3" style="font-size:.82rem"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<?php if ($showForm): ?>
  <div class="card-amin mb-3">
    <div class="card-header-amin">
      <div><h2 class="h6 mb-1"><?= $editId ? 'Edit Surat' : 'Tulis Surat Baru' ?></h2><div class="text-muted" style="font-size:.74rem">Nomor surat dibentuk otomatis: <code>[nomor]/[kode]/[bulan romawi]/[tahun]</code></div></div>
      <span class="badge badge-soft-green">Nomor berikutnya<br><strong><?= e($previewNumber) ?></strong></span>
    </div>
    <div class="p-4">
      <form method="post" action="<?= base_url('admin/surat.php') ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $editId ?>">

        <div class="row g-3 mb-3">
          <div class="col-lg-6">
            <label class="form-label">Mulai dari Template</label>
            <div class="input-group">
              <select id="templatePicker" class="form-select">
                <option value="">— pilih template isi surat —</option>
                <?php foreach ($templates as $tpl): ?><option value="<?= e($tpl['key']) ?>"><?= e($tpl['label']) ?></option><?php endforeach; ?>
              </select>
              <button type="button" class="btn btn-soft" id="applyTemplate"><i class="bi bi-file-earmark-richtext me-1"></i>Terapkan</button>
            </div>
            <div class="form-text">Template hanya mengisi kolom perihal &amp; isi; Anda tetap dapat mengeditnya.</div>
          </div>
          <div class="col-lg-3">
            <label class="form-label">Jenis Surat <span class="text-danger">*</span></label>
            <select name="letter_type" id="letterType" class="form-select" required>
              <?php $currentType = (string) $value('letter_type', 'keterangan'); ?>
              <?php if ($currentType !== '' && !isset($templateKeys[$currentType])): ?><option value="<?= e($currentType) ?>" selected><?= e(letter_type_label($currentType)) ?> (jenis lama)</option><?php endif; ?>
              <?php foreach ($templates as $tpl): ?><option value="<?= e($tpl['key']) ?>" <?= $currentType === $tpl['key'] ? 'selected' : '' ?>><?= e($tpl['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-lg-3">
            <label class="form-label">Tanggal Surat <span class="text-danger">*</span></label>
            <input type="date" name="letter_date" class="form-control" value="<?= e($letterDateDisplay) ?>" required>
          </div>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-lg-4">
            <label class="form-label">Perihal / Judul <span class="text-danger">*</span></label>
            <input type="text" name="subject" id="subjectField" class="form-control" value="<?= e($value('subject')) ?>" placeholder="Surat Keterangan / Undangan ..." required>
          </div>
          <div class="col-lg-2">
            <label class="form-label">Lampiran</label>
            <input type="text" name="lampiran" class="form-control" value="<?= e($value('lampiran')) ?>" placeholder="1 berkas">
            <div class="form-text">Kosongkan bila tidak ada.</div>
          </div>
          <div class="col-lg-3">
            <label class="form-label">Nomor Surat</label>
            <input type="text" name="letter_number" class="form-control font-monospace" value="<?= e($value('letter_number', $editId > 0 ? '' : $nextNumber)) ?>" placeholder="<?= e($nextNumber) ?>">
            <div class="form-text">Kosongkan untuk nomor otomatis.</div>
          </div>
          <div class="col-lg-3">
            <label class="form-label">Catatan Internal</label>
            <input type="text" name="notes" class="form-control" value="<?= e($value('notes')) ?>" placeholder="Arsip / keperluan">
          </div>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-lg-6">
            <label class="form-label">Nama Penerima</label>
            <input type="text" name="recipient" class="form-control" value="<?= e($value('recipient')) ?>" placeholder="Kepala Kelurahan / Yth. ...">
          </div>
          <div class="col-lg-6">
            <label class="form-label">Alamat Penerima</label>
            <input type="text" name="recipient_address" class="form-control" value="<?= e($value('recipient_address')) ?>" placeholder="Jl. ... , Kota">
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label">Isi Surat <span class="text-danger">*</span></label>
          <textarea name="body" id="bodyField" class="form-control letter-body" rows="14" required placeholder="Tulis isi surat di sini..."><?= e($value('body')) ?></textarea>
          <div class="form-text">Gunakan tab atau spasi untuk merapikan data identitas. Baris baru dipertahankan saat dicetak.</div>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-lg-5">
            <label class="form-label">Penandatangan</label>
            <input type="text" name="signer_name" class="form-control" value="<?= e($value('signer_name')) ?>" placeholder="Nama penandatangan">
          </div>
          <div class="col-lg-5">
            <label class="form-label">Jabatan Penandatangan</label>
            <input type="text" name="signer_position" class="form-control" value="<?= e($value('signer_position')) ?>" placeholder="Ketua Takmir">
          </div>
          <div class="col-lg-2 d-flex align-items-end">
            <div class="form-text mb-1">Kosongkan untuk memakai default masjid.</div>
          </div>
        </div>

        <div class="d-flex flex-wrap gap-2">
          <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i><?= $editId ? 'Simpan Perubahan' : 'Terbitkan Surat' ?></button>
          <a href="<?= base_url('admin/surat.php') ?>" class="btn btn-soft">Batal</a>
          <?php if ($editId): ?>
            <a href="<?= base_url('admin/surat-cetak.php?id=' . (int) $editId) ?>" target="_blank" class="btn btn-soft"><i class="bi bi-printer me-1"></i>Cetak / PDF</a>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f6ee;color:#178349"><i class="bi bi-file-earmark-text"></i></div><div class="label">Total Surat</div><div class="value"><?= e((string) $totalLetters) ?></div><div class="meta">Seluruh surat terbit</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#faf3dd;color:#9b7a12"><i class="bi bi-calendar3"></i></div><div class="label">Bulan Ini</div><div class="value"><?= e((string) $thisMonthCount) ?></div><div class="meta"><?= e(bulan_id((int) date('n'))) ?> <?= e(date('Y')) ?></div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f3f7;color:#1a6d80"><i class="bi bi-hash"></i></div><div class="label">Nomor Terakhir</div><div class="value" style="font-size:.95rem;font-family:monospace"><?= e($latestNumber ?: '-') ?></div><div class="meta">Penerbitan terbaru</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#f1edfa;color:#6b51a8"><i class="bi bi-card-checklist"></i></div><div class="label">Template Siap</div><div class="value"><?= e((string) count($templates)) ?></div><div class="meta">Jenis surat tersedia</div></div></div>
</div>

<div class="filter-bar">
  <form method="get" class="row g-2 align-items-end">
    <div class="col-md-5"><label class="form-label mb-1" style="font-size:.68rem">Cari</label><input type="search" name="q" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="Nomor surat, perihal, atau penerima"></div>
    <div class="col-6 col-md-4"><label class="form-label mb-1" style="font-size:.68rem">Jenis Surat</label><select name="type" class="form-select form-select-sm"><option value="">Semua jenis</option><?php foreach ($templates as $tpl): ?><option value="<?= e($tpl['key']) ?>" <?= $typeFilter === $tpl['key'] ? 'selected' : '' ?>><?= e($tpl['label']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><button class="btn btn-primary btn-sm w-100" type="submit"><i class="bi bi-funnel me-1"></i>Filter</button></div>
  </form>
</div>

<div class="card-amin">
  <div class="card-header-amin"><div><h2 class="h6 mb-1">Daftar Surat</h2><div class="text-muted" style="font-size:.74rem"><?= e((string) count($letters)) ?> surat ditemukan</div></div></div>
  <div class="table-responsive">
    <table class="table table-amin">
      <thead><tr><th>Nomor</th><th>Surat</th><th>Penerima</th><th>Tanggal</th><th>Penandatangan</th><th class="text-end">Aksi</th></tr></thead>
      <tbody>
        <?php if ($letters): foreach ($letters as $l): ?>
          <tr>
            <td class="font-monospace small"><?= e($l['letter_number']) ?></td>
            <td><div class="strong"><?= e($l['subject']) ?></div><div class="sub"><span class="badge badge-soft-<?= $l['letter_type'] === 'undangan' ? 'gold' : ($l['letter_type'] === 'tugas' ? 'info' : 'green') ?>"><?= e(letter_type_label($l['letter_type'])) ?></span><?php if ($l['notes']): ?> <span class="text-muted"><?= e($l['notes']) ?></span><?php endif; ?></div></td>
            <td class="small"><?= e($l['recipient'] ?: '-') ?></td>
            <td class="text-muted small"><?= e(tanggal_id($l['letter_date'])) ?></td>
            <td class="small"><?= e($l['signer_name'] ?: '-') ?><?php if ($l['signer_position']): ?><div class="sub"><?= e($l['signer_position']) ?></div><?php endif; ?></td>
            <td class="text-end"><div class="d-flex justify-content-end gap-1">
              <a href="<?= base_url('admin/surat-cetak.php?id=' . (int) $l['id']) ?>" target="_blank" class="btn btn-soft btn-sm py-0 px-2" title="Cetak / PDF"><i class="bi bi-printer"></i></a>
              <a href="<?= base_url('admin/surat.php?edit=' . (int) $l['id']) ?>" class="btn btn-soft btn-sm py-0 px-2" title="Edit"><i class="bi bi-pencil"></i></a>
              <form method="post" action="<?= base_url('admin/surat.php') ?>" title="Salin dengan nomor baru"><?= csrf_field() ?><input type="hidden" name="action" value="duplicate"><input type="hidden" name="id" value="<?= (int) $l['id'] ?>"><button class="btn btn-soft btn-sm py-0 px-2"><i class="bi bi-copy"></i></button></form>
              <?php if (is_admin_role()): ?><form method="post" action="<?= base_url('admin/surat.php') ?>" onsubmit="return confirm('Hapus surat <?= e($l['letter_number']) ?>?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $l['id'] ?>"><button class="btn btn-outline-danger btn-sm py-0 px-2" title="Hapus"><i class="bi bi-trash"></i></button></form><?php endif; ?>
            </div></td>
          </tr>
        <?php endforeach; else: ?>
          <tr><td colspan="6"><div class="empty-state"><i class="bi bi-file-earmark-text"></i><p>Belum ada surat sesuai filter.</p><a href="<?= base_url('admin/surat.php?action=new') ?>" class="btn btn-primary btn-sm mt-2"><i class="bi bi-plus-lg me-1"></i>Tulis Surat Pertama</a></div></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script type="application/json" id="letterTemplates"><?= $templateJson ?></script>
<script>
(function () {
  var templates = JSON.parse(document.getElementById('letterTemplates').textContent);
  var picker = document.getElementById('templatePicker');
  var applyBtn = document.getElementById('applyTemplate');
  if (!picker || !applyBtn) return;

  function fill(key) {
    var tpl = templates[key];
    if (!tpl) return;
    var type = document.getElementById('letterType');
    var subject = document.getElementById('subjectField');
    var body = document.getElementById('bodyField');
    if (type) type.value = key;
    if (subject && (subject.value.trim() === '' || confirm('Ganti perihal & isi surat dengan template "' + tpl.label + '"?'))) {
      subject.value = tpl.subject;
      body.value = tpl.body;
      body.focus();
    }
  }

  applyBtn.addEventListener('click', function () {
    if (!picker.value) { picker.focus(); return; }
    fill(picker.value);
  });
})();
</script>
<?php include __DIR__ . '/../includes/layout_admin_footer.php'; ?>
