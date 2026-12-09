<?php
require_once __DIR__ . '/includes/bootstrap.php';

$receiptNo = trim((string) get('no', ''));
$stmt = db()->prepare('SELECT d.*, b.bank_name, b.account_number FROM donations d LEFT JOIN bank_accounts b ON b.id = d.bank_account_id WHERE d.receipt_no = ? LIMIT 1');
$stmt->execute([$receiptNo]);
$donation = $stmt->fetch();
if (!$donation) {
    flash('warning', 'Kwitansi tidak ditemukan.');
    redirect('donasi.php');
}
if ($donation['status'] !== 'verified') {
    flash('warning', 'Kwitansi resmi tersedia setelah donasi diverifikasi bendahara.');
    redirect('donasi-sukses.php?no=' . urlencode($donation['receipt_no']));
}

$displayName = $donation['is_anonymous'] ? 'Hamba Allah' : $donation['donor_name'];
$treasurer = db()->query("SELECT name FROM users WHERE role = 'bendahara' ORDER BY id LIMIT 1")->fetchColumn() ?: 'Bendahara Masjid';

function terbilang_id($number): string
{
    $number = (int) floor(abs((float) $number));
    if ($number === 0) return 'nol';
    $satuan = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
    if ($number < 12) return $satuan[$number];
    if ($number < 20) return terbilang_id($number - 10) . ' belas';
    if ($number < 100) return terbilang_id(intdiv($number, 10)) . ' puluh ' . terbilang_id($number % 10);
    if ($number < 200) return 'seratus ' . terbilang_id($number - 100);
    if ($number < 1000) return terbilang_id(intdiv($number, 100)) . ' ratus ' . terbilang_id($number % 100);
    if ($number < 2000) return 'seribu ' . terbilang_id($number - 1000);
    if ($number < 1000000) return terbilang_id(intdiv($number, 1000)) . ' ribu ' . terbilang_id($number % 1000);
    if ($number < 1000000000) return terbilang_id(intdiv($number, 1000000)) . ' juta ' . terbilang_id($number % 1000000);
    if ($number < 1000000000000) return terbilang_id(intdiv($number, 1000000000)) . ' miliar ' . terbilang_id($number % 1000000000);
    return (string) $number;
}
$amountWords = trim(preg_replace('/\s+/', ' ', terbilang_id($donation['amount']))) . ' rupiah';

$pageTitle = 'Kwitansi ' . $donation['receipt_no'] . ' - ' . setting('masjid_name');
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
  body { background: #eef2ef; font-family: "Inter", system-ui, sans-serif; color: #1f2a26; }
  .receipt-toolbar { max-width: 190mm; margin: 18px auto 0; display: flex; flex-wrap: wrap; gap: 8px; }
  .receipt { max-width: 190mm; margin: 14px auto 40px; background: #fff; padding: 12mm 13mm; border-radius: 6px; box-shadow: 0 10px 40px rgba(7,59,45,.12); position: relative; overflow: hidden; }
  .receipt:before { content: "KWITANSI RESMI"; position: absolute; top: 42%; left: 50%; transform: translate(-50%,-50%) rotate(-18deg); font-size: 4.2rem; font-weight: 900; color: rgba(7,59,45,.035); letter-spacing: .08em; white-space: nowrap; pointer-events: none; }
  .receipt-head { display: flex; align-items: center; gap: 14px; border-bottom: 2px solid #073b2d; padding-bottom: 12px; position: relative; }
  .receipt-head img { width: 58px; height: 58px; }
  .receipt-head h1 { font-size: 1.1rem; font-weight: 800; margin: 0; color: #073b2d; }
  .receipt-head p { margin: 1px 0 0; font-size: .7rem; color: #6b756f; line-height: 1.5; }
  .receipt-no { margin-left: auto; text-align: right; font-size: .7rem; color: #6b756f; }
  .receipt-no strong { display: block; font-size: .82rem; color: #073b2d; }
  .receipt-title { text-align: center; margin: 16px 0; font-size: .88rem; font-weight: 800; letter-spacing: .16em; color: #073b2d; text-transform: uppercase; }
  .receipt-row { display: flex; gap: 10px; padding: 7px 0; border-bottom: 1px dashed #dbe5df; font-size: .82rem; }
  .receipt-row .label { width: 33%; color: #6b756f; }
  .receipt-row .value { flex: 1; font-weight: 600; }
  .receipt-amount { margin: 16px 0; padding: 12px 14px; background: #f7f2df; border-left: 4px solid #c9a227; }
  .receipt-amount .label { font-size: .66rem; text-transform: uppercase; letter-spacing: .08em; color: #8a7a3e; font-weight: 800; }
  .receipt-amount .value { font-size: 1.45rem; font-weight: 900; color: #073b2d; letter-spacing: -.02em; }
  .receipt-amount .words { font-size: .72rem; color: #6b6250; font-style: italic; }
  .receipt-sign { display: flex; justify-content: flex-end; margin-top: 22px; }
  .receipt-sign .box { width: 62mm; text-align: center; font-size: .76rem; }
  .receipt-sign .space { height: 52px; }
  .receipt-sign .name { font-weight: 800; text-decoration: underline; }
  .receipt-foot { margin-top: 14px; border-top: 1px solid #e2e9e5; padding-top: 8px; font-size: .62rem; color: #8a948e; line-height: 1.6; }
  @media print { @page { size: A5 landscape; margin: 8mm; } body { background: #fff; } .no-print { display: none !important; } .receipt { margin: 0; padding: 0; box-shadow: none; max-width: 100%; } .receipt:before { font-size: 3.5rem; } }
</style>
</head>
<body>
<div class="receipt-toolbar no-print">
  <a href="<?= base_url('donasi-sukses.php?no=' . urlencode($donation['receipt_no'])) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
  <button type="button" onclick="window.print()" class="btn btn-primary btn-sm"><i class="bi bi-printer me-1"></i>Cetak / Simpan PDF</button>
</div>
<div class="receipt">
  <div class="receipt-head">
    <img src="<?= e(masjid_logo_url()) ?>" alt="Logo">
    <div>
      <h1><?= e(setting('masjid_name')) ?></h1>
      <p><?= e(setting('address')) ?>, <?= e(setting('city')) ?> <?= e(setting('postal_code')) ?></p>
      <p>Telp. <?= e(setting('phone')) ?> · <?= e(setting('email')) ?></p>
    </div>
    <div class="receipt-no">No. Kwitansi<strong><?= e($donation['receipt_no']) ?></strong></div>
  </div>

  <div class="receipt-title">Kwitansi Penerimaan Donasi</div>

  <div class="receipt-row"><div class="label">Telah diterima dari</div><div class="value"><?= e($displayName) ?></div></div>
  <div class="receipt-row"><div class="label">Program</div><div class="value"><?= e(donation_type_label($donation['donation_type'])) ?></div></div>
  <div class="receipt-row"><div class="label">Metode pembayaran</div><div class="value">Transfer <?= e($donation['bank_name'] ?: 'Bank') ?><?php if ($donation['account_number']): ?> · <?= e($donation['account_number']) ?><?php endif; ?></div></div>
  <div class="receipt-row"><div class="label">Tanggal transfer</div><div class="value"><?= e(tanggal_id($donation['transfer_date'])) ?></div></div>
  <div class="receipt-row"><div class="label">Tanggal verifikasi</div><div class="value"><?= e(tanggal_id($donation['verified_at'], true)) ?></div></div>

  <div class="receipt-amount">
    <div class="label">Nominal diterima</div>
    <div class="value"><?= e(rupiah($donation['amount'])) ?></div>
    <div class="words">(<?= e(ucfirst($amountWords)) ?>)</div>
  </div>

  <p style="font-size:.76rem;color:#6b756f;margin:0">Terima kasih atas amanah yang telah dititipkan. Semoga Allah menerima amal ibadah dan melipatgandakan pahalanya.</p>

  <div class="receipt-sign">
    <div class="box">
      <div><?= e(setting('city')) ?>, <?= e(tanggal_id($donation['verified_at'] ? date('Y-m-d', strtotime($donation['verified_at'])) : date('Y-m-d'))) ?><br>Bendahara <?= e(setting('masjid_name')) ?></div>
      <div class="space"></div>
      <div class="name"><?= e($treasurer) ?></div>
    </div>
  </div>

  <div class="receipt-foot">
    Kwitansi ini sah dan diterbitkan secara elektronik oleh sistem Aplikasi Amin. Keaslian dapat diperiksa melalui halaman transparansi keuangan masjid dengan nomor <?= e($donation['receipt_no']) ?>.
  </div>
</div>
</body>
</html>
