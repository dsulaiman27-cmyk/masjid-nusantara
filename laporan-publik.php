<?php
require_once __DIR__ . '/includes/bootstrap.php';

$bulan = (string) get('bulan', date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) {
    $bulan = date('Y-m');
}
$monthTs = strtotime($bulan . '-01');
$start = date('Y-m-01', $monthTs);
$end = date('Y-m-t', $monthTs);
$periodLabel = bulan_id((int) date('n', $monthTs)) . ' ' . date('Y', $monthTs);

$summary = finance_summary($start, $end);
$cash = cash_balance($end);
$ziswafFund = restricted_fund_balance('2002', $end);
$qurbanFund = restricted_fund_balance('2003', $end);

$catStmt = db()->prepare("SELECT a.code, a.name, a.type,
    COALESCE(SUM(CASE WHEN a.type = 'income' THEN l.credit - l.debit ELSE l.debit - l.credit END), 0) AS total
    FROM journal_lines l
    JOIN journals j ON j.id = l.journal_id
    JOIN accounts a ON a.id = l.account_id
    WHERE j.journal_date BETWEEN ? AND ? AND a.type IN ('income','expense')
    GROUP BY a.id, a.code, a.name, a.type
    HAVING total <> 0
    ORDER BY a.type ASC, total DESC");
$catStmt->execute([$start, $end]);
$categories = $catStmt->fetchAll();
$incomeCats = array_values(array_filter($categories, fn($c) => $c['type'] === 'income'));
$expenseCats = array_values(array_filter($categories, fn($c) => $c['type'] === 'expense'));

$trxStmt = db()->prepare("SELECT j.id, j.journal_date, j.description, j.source_type,
    COALESCE(SUM(CASE WHEN a.type = 'income' THEN l.credit - l.debit WHEN a.type = 'expense' THEN l.debit - l.credit ELSE 0 END), 0) AS amount,
    SUM(CASE WHEN a.type = 'income' THEN 1 ELSE 0 END) AS income_count,
    GROUP_CONCAT(DISTINCT a.name ORDER BY a.name SEPARATOR ', ') AS account_names
    FROM journals j
    JOIN journal_lines l ON l.journal_id = j.id
    JOIN accounts a ON a.id = l.account_id
    WHERE j.journal_date BETWEEN ? AND ? AND a.type IN ('income','expense')
    GROUP BY j.id
    HAVING amount <> 0
    ORDER BY j.journal_date ASC, j.id ASC");
$trxStmt->execute([$start, $end]);
$transactions = $trxStmt->fetchAll();

$treasurer = db()->query("SELECT name FROM users WHERE role = 'bendahara' ORDER BY id LIMIT 1")->fetchColumn() ?: 'Bendahara Masjid';
$chair = db()->query("SELECT name FROM users WHERE role = 'takmir' ORDER BY id LIMIT 1")->fetchColumn() ?: 'Ketua Takmir';

if (get('format') === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="laporan-keuangan-amin-' . $bulan . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, [setting('masjid_name') . ' - Laporan Keuangan']);
    fputcsv($out, ['Periode', $periodLabel]);
    fputcsv($out, ['Alamat', setting('address') . ', ' . setting('city')]);
    fputcsv($out, []);
    fputcsv($out, ['RINGKASAN', 'Nominal']);
    fputcsv($out, ['Pemasukan', $summary['income']]);
    fputcsv($out, ['Pengeluaran', $summary['expense']]);
    fputcsv($out, ['Surplus/Defisit', $summary['surplus']]);
    fputcsv($out, ['Saldo Kas & Bank', $cash]);
    fputcsv($out, ['Dana ZISWAF', $ziswafFund]);
    fputcsv($out, ['Dana Kurban', $qurbanFund]);
    fputcsv($out, []);
    fputcsv($out, ['RINCIAN PEMASUKAN']);
    fputcsv($out, ['Kode', 'Akun', 'Nominal']);
    foreach ($incomeCats as $cat) fputcsv($out, [$cat['code'], $cat['name'], $cat['total']]);
    fputcsv($out, []);
    fputcsv($out, ['RINCIAN PENGELUARAN']);
    fputcsv($out, ['Kode', 'Akun', 'Nominal']);
    foreach ($expenseCats as $cat) fputcsv($out, [$cat['code'], $cat['name'], $cat['total']]);
    fputcsv($out, []);
    fputcsv($out, ['TRANSAKSI']);
    fputcsv($out, ['Tanggal', 'Keterangan', 'Kategori Akun', 'Jenis', 'Nominal']);
    foreach ($transactions as $trx) {
        $isIncome = (int) $trx['income_count'] > 0;
        $label = $trx['description'];
        if ($trx['source_type'] === 'donation') $label = 'Donasi masuk terverifikasi';
        elseif ($trx['source_type'] === 'ziswaf') $label = 'Penerimaan ZISWAF';
        elseif ($trx['source_type'] === 'qurban') $label = 'Pembayaran kurban peserta';
        elseif ($trx['source_type'] === 'ziswaf_distribution') $label = 'Penyaluran dana ZISWAF';
        fputcsv($out, [$trx['journal_date'], $label, $trx['account_names'], $isIncome ? 'Pemasukan' : 'Pengeluaran', $trx['amount']]);
    }
    fputcsv($out, []);
    fputcsv($out, ['Dibuat', date('d-m-Y H:i') . ' WIB']);
    fclose($out);
    exit;
}

$pageTitle = 'Laporan Keuangan ' . $periodLabel . ' - ' . setting('masjid_name');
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
<link rel="stylesheet" href="<?= asset_url('css/app.css') ?>">
<style>
  body { background: #eef2ef; font-family: "Inter", system-ui, sans-serif; }
  .report-toolbar { max-width: 210mm; margin: 18px auto 0; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
  .report-sheet { max-width: 210mm; margin: 14px auto 40px; background: #fff; padding: 16mm 15mm; box-shadow: 0 10px 40px rgba(7,59,45,.12); color: #1f2a26; }
  .report-head { display: flex; align-items: center; gap: 16px; border-bottom: 3px double #073b2d; padding-bottom: 14px; }
  .report-head img { width: 62px; height: 62px; }
  .report-head h1 { font-size: 1.18rem; font-weight: 800; margin: 0; color: #073b2d; }
  .report-head p { font-size: .72rem; margin: 2px 0 0; color: #6b756f; }
  .report-title { text-align: center; margin: 22px 0 18px; }
  .report-title h2 { font-size: 1rem; font-weight: 800; text-transform: uppercase; letter-spacing: .08em; margin: 0; color: #073b2d; }
  .report-title p { font-size: .78rem; color: #6b756f; margin: 4px 0 0; }
  .report-table { width: 100%; border-collapse: collapse; font-size: .76rem; }
  .report-table th, .report-table td { border: 1px solid #d9e3dd; padding: 7px 9px; vertical-align: top; }
  .report-table thead th { background: #f1f7f3; color: #073b2d; font-weight: 800; font-size: .7rem; text-transform: uppercase; letter-spacing: .04em; }
  .report-table .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
  .report-table .total-row td { background: #faf7ec; font-weight: 800; }
  .report-section-title { font-size: .78rem; font-weight: 800; color: #073b2d; margin: 18px 0 7px; text-transform: uppercase; letter-spacing: .05em; }
  .report-summary { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-bottom: 14px; }
  .report-summary .box { border: 1px solid #d9e3dd; padding: 9px 11px; border-radius: 6px; }
  .report-summary .label { font-size: .64rem; text-transform: uppercase; letter-spacing: .05em; color: #6b756f; font-weight: 700; }
  .report-summary .value { font-size: .86rem; font-weight: 800; margin-top: 2px; }
  .signature { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 26px; font-size: .76rem; text-align: center; }
  .signature .space { height: 58px; }
  .signature .name { font-weight: 800; text-decoration: underline; }
  .report-foot { margin-top: 18px; border-top: 1px solid #d9e3dd; padding-top: 8px; font-size: .64rem; color: #8a948e; display: flex; justify-content: space-between; gap: 10px; }
  @media (max-width: 700px) { .report-sheet { padding: 18px; } .report-summary { grid-template-columns: 1fr 1fr; } }
  @media print {
    @page { size: A4; margin: 12mm; }
    body { background: #fff; }
    .no-print { display: none !important; }
    .report-sheet { margin: 0; padding: 0; box-shadow: none; max-width: 100%; }
    .report-table { font-size: .68rem; }
    .report-table th, .report-table td { padding: 4px 6px; }
    .report-table tr { break-inside: avoid; }
    .signature { break-inside: avoid; }
  }
</style>
</head>
<body>
<div class="report-toolbar no-print">
  <a href="<?= base_url('transparansi.php?bulan=' . $bulan) ?>" class="btn btn-soft btn-sm"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
  <button type="button" onclick="window.print()" class="btn btn-primary btn-sm"><i class="bi bi-printer me-1"></i>Cetak / Simpan PDF</button>
  <a href="<?= base_url('laporan-publik.php?bulan=' . $bulan . '&format=csv') ?>" class="btn btn-gold btn-sm"><i class="bi bi-download me-1"></i>Unduh CSV</a>
  <span class="text-muted ms-auto" style="font-size:.72rem">Pilih "Save as PDF" pada dialog cetak untuk menyimpan berkas.</span>
</div>
<div class="report-sheet">
  <div class="report-head">
    <img src="<?= e(masjid_logo_url()) ?>" alt="Logo">
    <div>
      <h1><?= e(setting('masjid_name')) ?></h1>
      <p><?= e(setting('address')) ?>, <?= e(setting('city')) ?> <?= e(setting('postal_code')) ?></p>
      <p>Telp. <?= e(setting('phone')) ?> · <?= e(setting('email')) ?></p>
    </div>
  </div>
  <div class="report-title">
    <h2>Laporan Transparansi Keuangan</h2>
    <p>Periode <?= e($periodLabel) ?> · Dicetak <?= e(tanggal_id(date('Y-m-d'), true)) ?></p>
  </div>

  <div class="report-summary">
    <div class="box"><div class="label">Pemasukan</div><div class="value" style="color:#178349"><?= e(rupiah($summary['income'])) ?></div></div>
    <div class="box"><div class="label">Pengeluaran</div><div class="value" style="color:#b34739"><?= e(rupiah($summary['expense'])) ?></div></div>
    <div class="box"><div class="label">Surplus / Defisit</div><div class="value"><?= e(rupiah($summary['surplus'])) ?></div></div>
    <div class="box"><div class="label">Saldo Kas & Bank</div><div class="value"><?= e(rupiah($cash)) ?></div></div>
    <div class="box"><div class="label">Dana ZISWAF</div><div class="value"><?= e(rupiah($ziswafFund)) ?></div></div>
    <div class="box"><div class="label">Dana Kurban</div><div class="value"><?= e(rupiah($qurbanFund)) ?></div></div>
  </div>

  <div class="report-section-title">A. Rincian Pemasukan</div>
  <table class="report-table">
    <thead><tr><th style="width:65px">Kode</th><th>Akun</th><th style="width:140px" class="num">Nominal</th></tr></thead>
    <tbody>
      <?php foreach ($incomeCats as $cat): ?><tr><td><?= e($cat['code']) ?></td><td><?= e($cat['name']) ?></td><td class="num"><?= e(rupiah($cat['total'])) ?></td></tr><?php endforeach; ?>
      <tr class="total-row"><td colspan="2">Total Pemasukan</td><td class="num"><?= e(rupiah($summary['income'])) ?></td></tr>
    </tbody>
  </table>

  <div class="report-section-title">B. Rincian Pengeluaran</div>
  <table class="report-table">
    <thead><tr><th style="width:65px">Kode</th><th>Akun</th><th style="width:140px" class="num">Nominal</th></tr></thead>
    <tbody>
      <?php foreach ($expenseCats as $cat): ?><tr><td><?= e($cat['code']) ?></td><td><?= e($cat['name']) ?></td><td class="num"><?= e(rupiah($cat['total'])) ?></td></tr><?php endforeach; ?>
      <tr class="total-row"><td colspan="2">Total Pengeluaran</td><td class="num"><?= e(rupiah($summary['expense'])) ?></td></tr>
    </tbody>
  </table>

  <div class="report-section-title">C. Daftar Transaksi</div>
  <table class="report-table">
    <thead><tr><th style="width:78px">Tanggal</th><th>Keterangan</th><th>Kategori Akun</th><th style="width:70px">Jenis</th><th style="width:110px" class="num">Nominal</th></tr></thead>
    <tbody>
      <?php if ($transactions): foreach ($transactions as $trx): $isIncome = (int) $trx['income_count'] > 0;
          $label = $trx['description'];
          if ($trx['source_type'] === 'donation') $label = 'Donasi masuk terverifikasi';
          elseif ($trx['source_type'] === 'ziswaf') $label = 'Penerimaan ZISWAF';
          elseif ($trx['source_type'] === 'qurban') $label = 'Pembayaran kurban peserta';
          elseif ($trx['source_type'] === 'ziswaf_distribution') $label = 'Penyaluran dana ZISWAF';
      ?>
        <tr><td><?= e(date('d/m/Y', strtotime($trx['journal_date']))) ?></td><td><?= e($label) ?></td><td><?= e($trx['account_names']) ?></td><td><?= $isIncome ? 'Masuk' : 'Keluar' ?></td><td class="num"><?= e(rupiah($trx['amount'])) ?></td></tr>
      <?php endforeach; else: ?><tr><td colspan="5" style="text-align:center;color:#8a948e">Belum ada transaksi.</td></tr><?php endif; ?>
      <tr class="total-row"><td colspan="4">Saldo akhir periode</td><td class="num"><?= e(rupiah($summary['surplus'])) ?></td></tr>
    </tbody>
  </table>

  <div class="signature">
    <div>
      <div>Mengetahui,<br>Ketua Takmir</div>
      <div class="space"></div>
      <div class="name"><?= e($chair) ?></div>
    </div>
    <div>
      <div><?= e(setting('city')) ?>, <?= e(tanggal_id(date('Y-m-d'))) ?><br>Bendahara</div>
      <div class="space"></div>
      <div class="name"><?= e($treasurer) ?></div>
    </div>
  </div>
  <div class="report-foot">
    <span>Laporan dibuat otomatis dari sistem Aplikasi Amin.</span>
    <span><?= e(setting('masjid_name')) ?> · <?= e($periodLabel) ?></span>
  </div>
</div>
</body>
</html>
