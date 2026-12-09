<?php
require_once __DIR__ . '/includes/bootstrap.php';

$bulan = (string) get('bulan', date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) {
    $bulan = date('Y-m');
}
$monthStartTs = strtotime($bulan . '-01');
$start = date('Y-m-01', $monthStartTs);
$end = date('Y-m-t', $monthStartTs);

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
    ORDER BY j.journal_date DESC, j.id DESC LIMIT 60");
$trxStmt->execute([$start, $end]);
$transactions = $trxStmt->fetchAll();

$donationStmt = db()->prepare("SELECT donation_type, COUNT(*) AS jumlah, SUM(amount) AS total FROM donations WHERE status = 'verified' AND transfer_date BETWEEN ? AND ? GROUP BY donation_type ORDER BY total DESC");
$donationStmt->execute([$start, $end]);
$donationsByType = $donationStmt->fetchAll();
$totalDonationMonth = 0.0;
foreach ($donationsByType as $d) $totalDonationMonth += (float) $d['total'];

$chartKeys = [];
for ($i = 5; $i >= 0; $i--) {
    $chartKeys[] = date('Y-m', strtotime("-{$i} months", $monthStartTs));
}
$firstChart = $chartKeys[0] . '-01';
$chartStmt = db()->prepare("SELECT DATE_FORMAT(j.journal_date, '%Y-%m') ym,
    SUM(CASE WHEN a.type = 'income' THEN l.credit - l.debit ELSE 0 END) AS income,
    SUM(CASE WHEN a.type = 'expense' THEN l.debit - l.credit ELSE 0 END) AS expense
    FROM journals j JOIN journal_lines l ON l.journal_id = j.id JOIN accounts a ON a.id = l.account_id
    WHERE j.journal_date BETWEEN ? AND ?
    GROUP BY ym ORDER BY ym");
$chartStmt->execute([$firstChart, $end]);
$chartMap = [];
foreach ($chartStmt->fetchAll() as $row) $chartMap[$row['ym']] = $row;
$chartLabels = [];
$chartIncome = [];
$chartExpense = [];
foreach ($chartKeys as $ym) {
    [$y, $m] = explode('-', $ym);
    $chartLabels[] = substr(bulan_id((int) $m), 0, 3) . ' ' . $y;
    $chartIncome[] = isset($chartMap[$ym]) ? (float) $chartMap[$ym]['income'] : 0;
    $chartExpense[] = isset($chartMap[$ym]) ? (float) $chartMap[$ym]['expense'] : 0;
}

$pageTitle = 'Transparansi Keuangan - ' . setting('masjid_name');
$metaDescription = 'Laporan keuangan terbuka ' . setting('masjid_name') . ': pemasukan, pengeluaran, saldo, dana ZISWAF, dan dana kurban.';
$activeNav = 'finance';
include __DIR__ . '/includes/layout_public_header.php';
?>
<section class="hero-small">
  <div class="container">
    <div class="breadcrumb-amin"><a href="<?= base_url() ?>">Beranda</a><span class="sep">/</span>Transparansi Keuangan</div>
    <div class="row align-items-end g-3">
      <div class="col-lg-8"><h1>Transparansi Keuangan</h1><p>Kami percaya amanah jamaah harus dikelola dan dilaporkan dengan terbuka. Berikut ringkasan keuangan masjid untuk periode <?= e(bulan_id((int) date('n', $monthStartTs)) . ' ' . date('Y', $monthStartTs)) ?>.</p></div>
      <div class="col-lg-4 text-lg-end">
        <form method="get" class="d-inline-flex gap-2">
          <input type="month" name="bulan" value="<?= e($bulan) ?>" class="form-control form-control-sm" style="min-width:150px">
          <button class="btn btn-gold btn-sm" type="submit">Tampilkan</button>
        </form>
      </div>
    </div>
  </div>
</section>

<section class="section-sm">
  <div class="container">
    <div class="row g-3 mb-4">
      <div class="col-md-6 col-lg-3"><div class="card-amin stat-card"><div class="stat-icon green"><i class="bi bi-arrow-down-left"></i></div><div class="stat-label">Pemasukan</div><div class="stat-value" style="font-size:1.25rem"><?= e(rupiah($summary['income'])) ?></div><div class="stat-meta">Periode <?= e(bulan_id((int) date('n', $monthStartTs))) ?></div></div></div>
      <div class="col-md-6 col-lg-3"><div class="card-amin stat-card"><div class="stat-icon rose"><i class="bi bi-arrow-up-right"></i></div><div class="stat-label">Pengeluaran</div><div class="stat-value" style="font-size:1.25rem"><?= e(rupiah($summary['expense'])) ?></div><div class="stat-meta">Operasional dan kegiatan</div></div></div>
      <div class="col-md-6 col-lg-3"><div class="card-amin stat-card"><div class="stat-icon gold"><i class="bi bi-wallet2"></i></div><div class="stat-label">Saldo Kas & Bank</div><div class="stat-value" style="font-size:1.25rem"><?= e(rupiah($cash)) ?></div><div class="stat-meta">Per <?= e(tanggal_id($end)) ?></div></div></div>
      <div class="col-md-6 col-lg-3"><div class="card-amin stat-card"><div class="stat-icon blue"><i class="bi bi-piggy-bank"></i></div><div class="stat-label">Surplus / Defisit</div><div class="stat-value" style="font-size:1.25rem;color:<?= $summary['surplus'] >= 0 ? 'var(--amin-green)' : 'var(--amin-danger)' ?>"><?= e(rupiah($summary['surplus'])) ?></div><div class="stat-meta">Pemasukan dikurangi pengeluaran</div></div></div>
    </div>

    <div class="row g-4 mb-4">
      <div class="col-lg-8">
        <div class="card-amin">
          <div class="card-header-amin"><div><h2 class="h6 mb-1">Arus Kas 6 Bulan</h2><div class="text-muted small">Pemasukan dan pengeluaran masjid</div></div><a href="<?= base_url('laporan-publik.php?bulan=' . $bulan) ?>" class="btn btn-soft btn-sm" target="_blank"><i class="bi bi-printer me-1"></i>Cetak Laporan</a></div>
          <div class="p-4"><div class="chart-box"><canvas id="publicCashChart"></canvas></div></div>
        </div>
      </div>
      <div class="col-lg-4">
        <div class="card-amin p-4 h-100">
          <h2 class="h6 mb-3">Saldo Dana Amanah</h2>
          <div class="d-flex justify-content-between align-items-center py-2 border-bottom"><div><div class="fw-bold small">Dana ZISWAF</div><div class="text-muted" style="font-size:.72rem">Zakat, infak, sedekah, wakaf</div></div><div class="fw-800 text-green"><?= e(rupiah($ziswafFund)) ?></div></div>
          <div class="d-flex justify-content-between align-items-center py-2 border-bottom"><div><div class="fw-bold small">Dana Kurban</div><div class="text-muted" style="font-size:.72rem">Titipan peserta kurban</div></div><div class="fw-800 text-green"><?= e(rupiah($qurbanFund)) ?></div></div>
          <div class="d-flex justify-content-between align-items-center py-2"><div><div class="fw-bold small">Donasi Terverifikasi</div><div class="text-muted" style="font-size:.72rem">Bulan ini</div></div><div class="fw-800"><?= e(rupiah($totalDonationMonth)) ?></div></div>
          <a href="<?= base_url('donasi.php') ?>" class="btn btn-gold btn-sm w-100 mt-3"><i class="bi bi-heart me-1"></i>Salurkan Donasi</a>
        </div>
      </div>
    </div>

    <div class="row g-4 mb-4">
      <div class="col-lg-5">
        <div class="card-amin h-100">
          <div class="card-header-amin"><h2 class="h6 mb-0">Rincian Pengeluaran</h2><span class="badge badge-soft-secondary"><?= e(bulan_id((int) date('n', $monthStartTs))) ?></span></div>
          <div class="p-4">
            <?php if ($expenseCats): ?>
              <div class="chart-box-sm mb-3"><canvas id="publicExpenseChart"></canvas></div>
              <?php foreach ($expenseCats as $cat): ?>
                <div class="d-flex justify-content-between py-2 border-bottom"><span class="small"><?= e($cat['name']) ?></span><span class="fw-bold small"><?= e(rupiah($cat['total'])) ?></span></div>
              <?php endforeach; ?>
            <?php else: ?>
              <div class="empty-state py-4"><i class="bi bi-receipt"></i><p>Belum ada pengeluaran pada periode ini.</p></div>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <div class="col-lg-7">
        <div class="card-amin h-100">
          <div class="card-header-amin"><h2 class="h6 mb-0">Pemasukan per Kategori</h2><span class="badge badge-soft-green"><?= e(bulan_id((int) date('n', $monthStartTs))) ?></span></div>
          <div class="p-4">
            <?php if ($incomeCats): foreach ($incomeCats as $cat): ?>
              <?php $pct = $summary['income'] > 0 ? min(100, ((float) $cat['total'] / $summary['income']) * 100) : 0; ?>
              <div class="mb-3">
                <div class="d-flex justify-content-between mb-1"><span class="small fw-semibold"><?= e($cat['name']) ?></span><span class="fw-bold small"><?= e(rupiah($cat['total'])) ?></span></div>
                <div class="progress-thin"><div class="progress-bar" style="width:<?= e(number_format($pct, 1, '.', '')) ?>%"></div></div>
              </div>
            <?php endforeach; else: ?>
              <div class="empty-state py-4"><i class="bi bi-graph-up"></i><p>Belum ada pemasukan pada periode ini.</p></div>
            <?php endif; ?>
            <div class="alert alert-info mb-0 mt-3" style="font-size:.78rem"><i class="bi bi-shield-check me-2"></i>Nama donatur tidak ditampilkan pada halaman publik. Rincian lengkap tersedia di sekretariat masjid.</div>
          </div>
        </div>
      </div>
    </div>

    <div class="card-amin">
      <div class="card-header-amin flex-wrap gap-2"><div><h2 class="h6 mb-1">Transaksi Periode Ini</h2><div class="text-muted small"><?= e(tanggal_id($start)) ?> – <?= e(tanggal_id($end)) ?></div></div><div class="d-flex gap-2"><a href="<?= base_url('laporan-publik.php?bulan=' . $bulan . '&format=csv') ?>" class="btn btn-soft btn-sm"><i class="bi bi-download me-1"></i>CSV</a><a href="<?= base_url('laporan-publik.php?bulan=' . $bulan) ?>" target="_blank" class="btn btn-primary btn-sm"><i class="bi bi-printer me-1"></i>Cetak / PDF</a></div></div>
      <div class="table-responsive">
        <table class="table table-amin">
          <thead><tr><th>Tanggal</th><th>Keterangan</th><th>Kategori Akun</th><th class="text-end">Nominal</th></tr></thead>
          <tbody>
            <?php if ($transactions): foreach ($transactions as $trx): $isIncome = (int) $trx['income_count'] > 0;
                $label = $trx['description'];
                if ($trx['source_type'] === 'donation') $label = 'Donasi masuk terverifikasi';
                elseif ($trx['source_type'] === 'ziswaf') $label = 'Penerimaan ZISWAF';
                elseif ($trx['source_type'] === 'qurban') $label = 'Pembayaran kurban peserta';
                elseif ($trx['source_type'] === 'ziswaf_distribution') $label = 'Penyaluran dana ZISWAF';
            ?>
              <tr>
                <td class="text-muted"><?= e(tanggal_id($trx['journal_date'])) ?></td>
                <td class="strong"><?= e($label) ?><?php if ($trx['account_names']): ?><div class="sub"><?= e($trx['account_names']) ?></div><?php endif; ?></td>
                <td><span class="badge badge-soft-<?= $isIncome ? 'success' : 'danger' ?>"><?= $isIncome ? 'Pemasukan' : 'Pengeluaran' ?></span></td>
                <td class="text-end fw-800" style="color:<?= $isIncome ? '#178349' : '#b34739' ?>"><?= $isIncome ? '+' : '-' ?> <?= e(rupiah($trx['amount'])) ?></td>
              </tr>
            <?php endforeach; else: ?>
              <tr><td colspan="4"><div class="empty-state"><i class="bi bi-receipt"></i><p>Belum ada transaksi pada periode ini.</p></div></td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <p class="text-center text-muted mt-3 mb-0" style="font-size:.74rem"><i class="bi bi-shield-check me-1"></i>Laporan disusun otomatis dari jurnal keuangan masjid. Pertanyaan dapat disampaikan kepada bendahara melalui sekretariat.</p>
  </div>
</section>
<?php
$labelsJson = json_encode($chartLabels, JSON_UNESCAPED_UNICODE);
$incomeJson = json_encode($chartIncome);
$expenseJson = json_encode($chartExpense);
$expenseLabels = json_encode(array_map(fn($c) => $c['name'], $expenseCats), JSON_UNESCAPED_UNICODE);
$expenseValues = json_encode(array_map(fn($c) => (float) $c['total'], $expenseCats));
$inlineScript = <<<JS
(function(){
  var cashEl = document.getElementById('publicCashChart');
  if (cashEl && typeof Chart !== 'undefined') {
    new Chart(cashEl, {type:'bar', data:{labels:{$labelsJson}, datasets:[
      {label:'Pemasukan', data:{$incomeJson}, backgroundColor:'#2b9a73', borderRadius:6, barPercentage:.6},
      {label:'Pengeluaran', data:{$expenseJson}, backgroundColor:'#d9b24c', borderRadius:6, barPercentage:.6}
    ]}, options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom',labels:{usePointStyle:true,boxWidth:8,font:{size:10,weight:'600'}}},tooltip:{callbacks:{label:function(c){return c.dataset.label+': Rp '+Number(c.raw).toLocaleString('id-ID');}}}},scales:{x:{grid:{display:false},ticks:{font:{size:10}}},y:{beginAtZero:true,grid:{color:'#edf1ee'},ticks:{font:{size:10},callback:function(v){return 'Rp '+(v/1000000)+' jt';}}}}}});
  }
  var expEl = document.getElementById('publicExpenseChart');
  if (expEl && typeof Chart !== 'undefined' && {$expenseValues}.length) {
    new Chart(expEl, {type:'doughnut', data:{labels:{$expenseLabels}, datasets:[{data:{$expenseValues}, backgroundColor:['#0b5d46','#2b9a73','#c9a227','#d9b24c','#7ea79a','#6b51a8'], borderWidth:0}]}, options:{responsive:true,maintainAspectRatio:false,cutout:'68%',plugins:{legend:{position:'bottom',labels:{usePointStyle:true,boxWidth:8,font:{size:10,weight:'600'}}},tooltip:{callbacks:{label:function(c){return c.label+': Rp '+Number(c.raw).toLocaleString('id-ID');}}}}}});
  }
})();
JS;
?>
<script src="<?= asset_url('vendor/chartjs/chart.umd.min.js') ?>"></script>
<?php include __DIR__ . '/includes/layout_public_footer.php'; ?>
