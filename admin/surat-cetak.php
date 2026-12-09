<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();

$id = (int) get('id', 0);
$stmt = db()->prepare('SELECT l.*, u.name AS creator_name FROM letters l LEFT JOIN users u ON u.id = l.created_by WHERE l.id = ? LIMIT 1');
$stmt->execute([$id]);
$letter = $stmt->fetch();
if (!$letter) {
    flash('warning', 'Surat tidak ditemukan.');
    redirect('admin/surat.php');
}

$masjidName = setting('masjid_name');
$address = trim(setting('address') . ', ' . setting('city') . ' ' . setting('postal_code'), ', ');
$contacts = [];
if (setting('phone')) $contacts[] = 'Telp. ' . setting('phone');
if (setting('whatsapp')) $contacts[] = 'WA ' . setting('whatsapp');
if (setting('email')) $contacts[] = setting('email');

$signerName = $letter['signer_name'] ?: (db()->query("SELECT name FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn() ?: 'Pengurus Masjid');
$signerPosition = $letter['signer_position'] ?: 'Ketua Takmir';

$pageTitle = 'Cetak Surat ' . $letter['letter_number'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<link rel="icon" href="<?= e(masjid_logo_url()) ?>">
<link rel="stylesheet" href="<?= asset_url('vendor/bootstrap/bootstrap.min.css') ?>">
<link rel="stylesheet" href="<?= asset_url('vendor/bootstrap-icons/bootstrap-icons.css') ?>">
<style>
  :root { --ink: #10221c; --green: #073b2d; }
  * { box-sizing: border-box; }
  body { background: #eef2ef; font-family: "Times New Roman", "Liberation Serif", Georgia, serif; color: var(--ink); margin: 0; padding: 18px 0 46px; }
  .print-toolbar { max-width: 210mm; margin: 0 auto 14px; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; font-family: "Inter", system-ui, sans-serif; }
  .print-toolbar .meta { margin-left: auto; font-size: .74rem; color: #6b756f; }
  .pdf-hint { max-width: 210mm; margin: -6px auto 14px; font-family: "Inter", system-ui, sans-serif; font-size: .72rem; color: #6b756f; background: #f4f7f5; border: 1px dashed #c9d5cf; border-radius: 8px; padding: 7px 11px; }
  .pdf-hint i { color: #073b2d; }
  .sheet { max-width: 210mm; min-height: 297mm; margin: 0 auto; background: #fff; padding: 16mm 18mm; box-shadow: 0 12px 44px rgba(7,59,45,.14); }

  .kop { display: flex; align-items: center; gap: 14px; border-bottom: 3px double var(--green); padding-bottom: 10px; }
  .kop img { width: 74px; height: 74px; object-fit: contain; flex: 0 0 auto; }
  .kop .info { flex: 1; text-align: center; }
  .kop h1 { font-size: 1.42rem; font-weight: 800; letter-spacing: .04em; margin: 0; color: var(--green); text-transform: uppercase; }
  .kop p { margin: 2px 0 0; font-size: .8rem; line-height: 1.45; }
  .kop .contacts { font-size: .74rem; color: #46564f; }

  .meta-block { margin-top: 18px; font-size: .93rem; line-height: 1.62; }
  .meta-block .meta-row { display: flex; align-items: baseline; gap: 4px; }
  .meta-block .lbl { width: 72px; flex: 0 0 72px; }
  .meta-block .sep { width: 10px; flex: 0 0 10px; }
  .meta-block .val { flex: 1; }
  .meta-block .val strong { font-weight: 700; }

  .address-block { font-size: .92rem; line-height: 1.55; margin: 18px 0 16px; }
  .address-block .yth { font-weight: 700; }

  .body { font-size: .95rem; line-height: 1.7; text-align: justify; white-space: pre-wrap; }

  .sign { margin-top: 34px; display: flex; justify-content: flex-end; }
  .sign .box { width: 68mm; text-align: center; font-size: .92rem; line-height: 1.5; }
  .sign .space { height: 74px; }
  .sign .name { font-weight: 800; text-decoration: underline; }

  .foot { margin-top: 26px; border-top: 1px solid #d9e2dd; padding-top: 7px; font-family: "Inter", system-ui, sans-serif; font-size: .64rem; color: #8a948e; line-height: 1.6; }

  @media print {
    @page { size: A4; margin: 14mm 16mm; }
    body { background: #fff; padding: 0; }
    .print-toolbar { display: none !important; }
    .pdf-hint { display: none !important; }
    .sheet { box-shadow: none; margin: 0; padding: 0; max-width: 100%; min-height: 0; }
  }
</style>
</head>
<body>

<div class="print-toolbar">
  <a href="<?= base_url('admin/surat.php') ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
  <a href="<?= base_url('admin/surat.php?edit=' . (int) $letter['id']) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-pencil me-1"></i>Edit</a>
  <button type="button" onclick="saveAsPdf()" class="btn btn-success btn-sm"><i class="bi bi-file-earmark-pdf me-1"></i>Unduh PDF</button>
  <button type="button" onclick="window.print()" class="btn btn-primary btn-sm"><i class="bi bi-printer me-1"></i>Cetak</button>
  <span class="meta"><?= e(letter_type_label($letter['letter_type'])) ?> · Diterbitkan <?= e(tanggal_id($letter['letter_date'], true)) ?></span>
</div>

<p class="pdf-hint"><i class="bi bi-info-circle me-1"></i><strong>Unduh PDF</strong> membuka dialog cetak — pilih tujuan <strong>Save as PDF</strong> (atau "Microsoft Print to PDF"). Nama berkas otomatis <code><?= e($letter['letter_number']) ?> - <?= e(truncate_text($letter['subject'], 40)) ?></code>.</p>

<div class="sheet">
  <div class="kop">
    <img src="<?= e(masjid_logo_url()) ?>" alt="Logo <?= e($masjidName) ?>">
    <div class="info">
      <h1><?= e($masjidName) ?></h1>
      <?php if ($address): ?><p><?= e($address) ?></p><?php endif; ?>
      <?php if ($contacts): ?><p class="contacts"><?= e(implode(' &nbsp;·&nbsp; ', $contacts)) ?></p><?php endif; ?>
    </div>
    <div style="width:74px;flex:0 0 auto"></div>
  </div>

  <div class="meta-block">
    <div class="meta-row"><span class="lbl">Nomor</span><span class="sep">:</span><span class="val"><strong><?= e($letter['letter_number']) ?></strong></span></div>
    <div class="meta-row"><span class="lbl">Lamp.</span><span class="sep">:</span><span class="val"><?= e($letter['lampiran'] ?: '—') ?></span></div>
    <div class="meta-row"><span class="lbl">Perihal</span><span class="sep">:</span><span class="val"><strong><?= e($letter['subject']) ?></strong></span></div>
  </div>

  <?php if ($letter['recipient']): ?>
    <div class="address-block">
      <div>Yth. <?= e($letter['recipient']) ?></div>
      <?php if ($letter['recipient_address']): ?><div><?= e($letter['recipient_address']) ?></div><?php endif; ?>
      <div>di tempat</div>
    </div>
  <?php endif; ?>

  <div class="body"><?= e($letter['body']) ?></div>

  <div class="sign">
    <div class="box">
      <div><?= e(setting('city') ?: '........................') ?>, <?= e(tanggal_id($letter['letter_date'], true)) ?><br><?= e($signerPosition) ?></div>
      <div class="space"></div>
      <div class="name"><?= e($signerName) ?></div>
    </div>
  </div>

  <div class="foot">
    Surat ini diterbitkan melalui <?= e(APP_NAME) ?> dengan nomor <strong><?= e($letter['letter_number']) ?></strong>.
    Keaslian surat dapat diverifikasi oleh pengurus <?= e($masjidName) ?>.
    <?php if ($letter['notes']): ?>Catatan internal: <?= e($letter['notes']) ?>.<?php endif; ?>
  </div>
</div>

<script>
(function () {
  var originalTitle = document.title;
  var pdfName = <?= json_encode($letter['letter_number'] . ' - ' . $letter['subject'], JSON_UNESCAPED_UNICODE) ?>;
  window.saveAsPdf = function () {
    document.title = pdfName;
    window.print();
  };
  window.addEventListener('afterprint', function () {
    document.title = originalTitle;
  });
})();
</script>

</body>
</html>
