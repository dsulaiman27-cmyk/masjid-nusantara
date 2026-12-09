<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();

$tabs = [
    'kas-umum' => 'Buku Kas Umum',
    'kas-pembantu' => 'Buku Kas Pembantu',
    'buku-besar' => 'Buku Besar',
    'neraca' => 'Neraca',
    'laba-rugi' => 'Laba Rugi',
    'neraca-lajur' => 'Neraca Lajur',
    'rekap' => 'Rekap Transaksi',
];
$tab = (string) get('tab', 'kas-umum');
if (!isset($tabs[$tab])) $tab = 'kas-umum';

$dari = (string) get('dari', date('Y-m-01'));
$sampai = (string) get('sampai', date('Y-m-t'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari) || strtotime($dari) === false) $dari = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai) || strtotime($sampai) === false) $sampai = date('Y-m-t');
if ($dari > $sampai) {
    $tmp = $dari;
    $dari = $sampai;
    $sampai = $tmp;
}
$prevEnd = date('Y-m-d', strtotime($dari . ' -1 day'));
$periodLabel = tanggal_id($dari) . ' – ' . tanggal_id($sampai);
$akunId = (int) get('akun', 0);

$summary = finance_summary($dari, $sampai);
$cash = cash_balance($sampai);
$ziswafFund = restricted_fund_balance('2002', $sampai);
$qurbanFund = restricted_fund_balance('2003', $sampai);

$cashOpening = 0.0;
$cashRows = [];
$cashTotalIn = 0.0;
$cashTotalOut = 0.0;
$cashClosing = 0.0;
$cashSections = [];
$ledgerSections = [];
$balanceSheet = null;
$prevBalanceSheet = null;
$incomeStatement = null;
$worksheet = null;
$transactions = [];

if ($tab === 'kas-umum') {
    $cashOpening = cash_balance($prevEnd);
    $cashRows = journal_line_rows($dari, $sampai, null, true);
    $running = $cashOpening;
    foreach ($cashRows as &$row) {
        $running += (float) $row['debit'] - (float) $row['credit'];
        $row['saldo'] = $running;
        $cashTotalIn += (float) $row['debit'];
        $cashTotalOut += (float) $row['credit'];
    }
    unset($row);
    $cashClosing = $running;
} elseif ($tab === 'kas-pembantu') {
    $cashAccounts = db()->query('SELECT * FROM accounts WHERE is_cash = 1 AND is_active = 1 ORDER BY code')->fetchAll();
    foreach ($cashAccounts as $account) {
        $opening = normal_balance($account, null, $prevEnd);
        $rows = journal_line_rows($dari, $sampai, (int) $account['id']);
        $running = $opening;
        $totalIn = 0.0;
        $totalOut = 0.0;
        foreach ($rows as &$row) {
            $running += (float) $row['debit'] - (float) $row['credit'];
            $row['saldo'] = $running;
            $totalIn += (float) $row['debit'];
            $totalOut += (float) $row['credit'];
        }
        unset($row);
        $cashSections[] = [
            'account' => $account,
            'opening' => $opening,
            'rows' => $rows,
            'closing' => $running,
            'total_in' => $totalIn,
            'total_out' => $totalOut,
        ];
    }
} elseif ($tab === 'buku-besar') {
    $ledgerAccounts = [];
    if ($akunId > 0) {
        $stmt = db()->prepare('SELECT * FROM accounts WHERE id = ? LIMIT 1');
        $stmt->execute([$akunId]);
        $one = $stmt->fetch();
        if ($one) $ledgerAccounts[] = $one;
    } else {
        $ledgerAccounts = account_rows();
    }
    foreach ($ledgerAccounts as $account) {
        $opening = normal_balance($account, null, $prevEnd);
        $rows = journal_line_rows($dari, $sampai, (int) $account['id']);
        if (!$rows && abs($opening) < 0.005) continue;
        $isDebitNormal = in_array($account['type'], ['asset', 'expense'], true);
        $running = $opening;
        $totalDebit = 0.0;
        $totalCredit = 0.0;
        foreach ($rows as &$row) {
            $running += $isDebitNormal
                ? (float) $row['debit'] - (float) $row['credit']
                : (float) $row['credit'] - (float) $row['debit'];
            $row['saldo'] = $running;
            $totalDebit += (float) $row['debit'];
            $totalCredit += (float) $row['credit'];
        }
        unset($row);
        $ledgerSections[] = [
            'account' => $account,
            'opening' => $opening,
            'rows' => $rows,
            'closing' => $running,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
        ];
    }
} elseif ($tab === 'neraca') {
    $balanceSheet = balance_sheet($sampai);
    $prevBalanceSheet = balance_sheet($prevEnd);
} elseif ($tab === 'laba-rugi') {
    $incomeStatement = income_statement($dari, $sampai);
} elseif ($tab === 'neraca-lajur') {
    $worksheet = worksheet_rows($sampai);
} else {
    $trxStmt = db()->prepare("SELECT j.id, j.journal_date, j.reference, j.description, j.source_type,
        COALESCE(SUM(CASE WHEN a.type = 'income' THEN l.credit - l.debit WHEN a.type = 'expense' THEN l.debit - l.credit ELSE 0 END), 0) AS amount,
        SUM(CASE WHEN a.type = 'income' THEN 1 ELSE 0 END) AS income_count,
        GROUP_CONCAT(DISTINCT a.name ORDER BY a.name SEPARATOR ', ') AS account_names
        FROM journals j JOIN journal_lines l ON l.journal_id = j.id JOIN accounts a ON a.id = l.account_id
        WHERE j.journal_date BETWEEN ? AND ? AND a.type IN ('income','expense')
        GROUP BY j.id HAVING amount <> 0 ORDER BY j.journal_date ASC, j.id ASC");
    $trxStmt->execute([$dari, $sampai]);
    $transactions = $trxStmt->fetchAll();
}

if (get('format') === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="laporan-' . $tab . '-' . $dari . '-' . $sampai . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    $money = fn($v) => number_format((float) $v, 2, ',', '');
    fputcsv($out, [setting('masjid_name') . ' - ' . $tabs[$tab]]);
    fputcsv($out, ['Periode', $dari . ' s.d. ' . $sampai]);
    fputcsv($out, []);

    if ($tab === 'kas-umum') {
        fputcsv($out, ['Tanggal', 'Referensi', 'Keterangan', 'Akun Kas/Bank', 'Masuk (Debit)', 'Keluar (Kredit)', 'Saldo']);
        fputcsv($out, [$dari, '', 'Saldo awal periode', '', '', '', $money($cashOpening)]);
        foreach ($cashRows as $row) {
            fputcsv($out, [$row['journal_date'], $row['reference'], $row['description'], $row['account_name'], $money($row['debit']), $money($row['credit']), $money($row['saldo'])]);
        }
        fputcsv($out, ['', '', 'Total mutasi', '', $money($cashTotalIn), $money($cashTotalOut), $money($cashClosing)]);
    } elseif ($tab === 'kas-pembantu') {
        foreach ($cashSections as $section) {
            fputcsv($out, ['REKENING', $section['account']['code'] . ' - ' . $section['account']['name']]);
            fputcsv($out, ['Tanggal', 'Referensi', 'Keterangan', 'Masuk (Debit)', 'Keluar (Kredit)', 'Saldo']);
            fputcsv($out, [$dari, '', 'Saldo awal', '', '', $money($section['opening'])]);
            foreach ($section['rows'] as $row) {
                fputcsv($out, [$row['journal_date'], $row['reference'], $row['description'], $money($row['debit']), $money($row['credit']), $money($row['saldo'])]);
            }
            fputcsv($out, ['', '', 'Saldo akhir', $money($section['total_in']), $money($section['total_out']), $money($section['closing'])]);
            fputcsv($out, []);
        }
    } elseif ($tab === 'buku-besar') {
        foreach ($ledgerSections as $section) {
            fputcsv($out, ['AKUN', $section['account']['code'] . ' - ' . $section['account']['name']]);
            fputcsv($out, ['Tanggal', 'Referensi', 'Keterangan', 'Debit', 'Kredit', 'Saldo']);
            fputcsv($out, [$dari, '', 'Saldo awal', '', '', $money($section['opening'])]);
            foreach ($section['rows'] as $row) {
                fputcsv($out, [$row['journal_date'], $row['reference'], $row['description'], $money($row['debit']), $money($row['credit']), $money($row['saldo'])]);
            }
            fputcsv($out, ['', '', 'Saldo akhir', $money($section['total_debit']), $money($section['total_credit']), $money($section['closing'])]);
            fputcsv($out, []);
        }
    } elseif ($tab === 'neraca' && $balanceSheet) {
        fputcsv($out, ['ASET', 'Nominal']);
        foreach ($balanceSheet['assets'] as $row) fputcsv($out, [$row['code'] . ' - ' . $row['name'], $money($row['balance'])]);
        fputcsv($out, ['Total Aset', $money($balanceSheet['total_assets'])]);
        fputcsv($out, []);
        fputcsv($out, ['KEWAJIBAN', 'Nominal']);
        foreach ($balanceSheet['liabilities'] as $row) fputcsv($out, [$row['code'] . ' - ' . $row['name'], $money($row['balance'])]);
        fputcsv($out, ['Total Kewajiban', $money($balanceSheet['total_liabilities'])]);
        fputcsv($out, []);
        fputcsv($out, ['EKUITAS', 'Nominal']);
        foreach ($balanceSheet['equity'] as $row) fputcsv($out, [$row['code'] . ' - ' . $row['name'], $money($row['balance'])]);
        fputcsv($out, ['Surplus / Defisit Kumulatif', $money($balanceSheet['surplus'])]);
        fputcsv($out, ['Total Ekuitas', $money($balanceSheet['total_equity_all'])]);
        fputcsv($out, ['Total Kewajiban + Ekuitas', $money($balanceSheet['total_right'])]);
        fputcsv($out, ['Status', $balanceSheet['balanced'] ? 'BALANCE' : 'SELISIH ' . $money($balanceSheet['difference'])]);
    } elseif ($tab === 'laba-rugi' && $incomeStatement) {
        fputcsv($out, ['PENDAPATAN', 'Nominal']);
        foreach ($incomeStatement['income_rows'] as $row) fputcsv($out, [$row['code'] . ' - ' . $row['name'], $money($row['total'])]);
        fputcsv($out, ['Total Pendapatan', $money($incomeStatement['income'])]);
        fputcsv($out, []);
        fputcsv($out, ['BEBAN', 'Nominal']);
        foreach ($incomeStatement['expense_rows'] as $row) fputcsv($out, [$row['code'] . ' - ' . $row['name'], $money($row['total'])]);
        fputcsv($out, ['Total Beban', $money($incomeStatement['expense'])]);
        fputcsv($out, ['Surplus / Defisit', $money($incomeStatement['surplus'])]);
    } elseif ($tab === 'neraca-lajur' && $worksheet) {
        fputcsv($out, ['Kode', 'Akun', 'Neraca Saldo Debit', 'Neraca Saldo Kredit', 'Laba Rugi Debit', 'Laba Rugi Kredit', 'Neraca Debit', 'Neraca Kredit']);
        foreach ($worksheet['rows'] as $row) {
            fputcsv($out, [$row['code'], $row['name'], $money($row['tb_debit']), $money($row['tb_credit']), $money($row['pl_debit']), $money($row['pl_credit']), $money($row['bs_debit']), $money($row['bs_credit'])]);
        }
        $t = $worksheet['totals'];
        fputcsv($out, ['', 'TOTAL', $money($t['tb_debit']), $money($t['tb_credit']), $money($t['pl_debit']), $money($t['pl_credit']), $money($t['bs_debit']), $money($t['bs_credit'])]);
        fputcsv($out, ['', 'Status', $t['balanced'] ? 'BALANCE' : 'TIDAK BALANCE']);
    } else {
        fputcsv($out, ['Tanggal', 'Referensi', 'Keterangan', 'Akun', 'Jenis', 'Nominal']);
        foreach ($transactions as $trx) {
            $isIncome = (int) $trx['income_count'] > 0;
            fputcsv($out, [$trx['journal_date'], $trx['reference'], $trx['description'], $trx['account_names'], $isIncome ? 'Pemasukan' : 'Pengeluaran', $money($trx['amount'])]);
        }
    }

    fputcsv($out, []);
    fputcsv($out, ['Dibuat', date('d-m-Y H:i') . ' WIB oleh ' . auth_user()['name']]);
    fclose($out);
    exit;
}

$accountsList = account_rows();
$pageTitle = 'Laporan Keuangan';
$pageSubtitle = $tabs[$tab] . ' · ' . $periodLabel;
$activeNav = 'reports';
include __DIR__ . '/../includes/layout_admin_header.php';
?>
<style>
@media print {
  @page { size: A4 <?= $tab === 'neraca-lajur' ? 'landscape' : 'portrait' ?>; margin: 12mm; }
  .page-heading { display: none !important; }
  .card-amin { break-inside: avoid; margin-bottom: 10px; }
  .table-amin { font-size: .68rem; }
  .table-amin th, .table-amin td { padding: 4px 6px; }
  .stat-card-admin { box-shadow: none; border: 1px solid #ddd; }
}
</style>
<div class="page-heading">
  <div><h1>Laporan Keuangan</h1><p><?= e($tabs[$tab]) ?> periode <?= e($periodLabel) ?>.</p></div>
  <div class="d-flex flex-wrap gap-2 no-print">
    <a href="<?= base_url('admin/laporan.php?tab=' . $tab . '&dari=' . $dari . '&sampai=' . $sampai . '&akun=' . $akunId . '&format=csv') ?>" class="btn btn-soft btn-sm"><i class="bi bi-download me-1"></i>CSV</a>
    <button type="button" class="btn btn-soft btn-sm" onclick="exportReportPdf()"><i class="bi bi-file-earmark-pdf me-1"></i>Export PDF</button>
    <button type="button" class="btn btn-primary btn-sm" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>
    <a href="<?= base_url('laporan-publik.php?bulan=' . date('Y-m', strtotime($sampai))) ?>" target="_blank" class="btn btn-soft btn-sm"><i class="bi bi-file-earmark-text me-1"></i>Laporan Publik</a>
  </div>
</div>

<div class="filter-bar no-print">
  <form method="get" class="row g-2 align-items-end">
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <div class="col-md-3"><label class="form-label mb-1" style="font-size:.68rem">Dari tanggal</label><input type="date" name="dari" value="<?= e($dari) ?>" class="form-control form-control-sm"></div>
    <div class="col-md-3"><label class="form-label mb-1" style="font-size:.68rem">Sampai tanggal</label><input type="date" name="sampai" value="<?= e($sampai) ?>" class="form-control form-control-sm"></div>
    <?php if ($tab === 'buku-besar'): ?>
      <div class="col-md-3"><label class="form-label mb-1" style="font-size:.68rem">Akun</label><select name="akun" class="form-select form-select-sm"><option value="0">Semua akun</option><?php foreach ($accountsList as $acc): ?><option value="<?= (int) $acc['id'] ?>" <?= selected($akunId, (int) $acc['id']) ?>><?= e($acc['code'] . ' · ' . $acc['name']) ?></option><?php endforeach; ?></select></div>
    <?php endif; ?>
    <div class="col-md-3"><button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-arrow-repeat me-1"></i>Tampilkan</button></div>
    <div class="col-12 text-muted" style="font-size:.7rem"><i class="bi bi-info-circle me-1"></i>Export PDF membuka dialog cetak browser — pilih tujuan <strong>Save as PDF</strong>. Laporan dihitung dari jurnal double-entry sehingga debit dan kredit selalu seimbang.</div>
  </form>
</div>

<ul class="nav nav-tabs mb-3 no-print">
  <?php foreach ($tabs as $key => $label): ?>
    <li class="nav-item"><a class="nav-link <?= $tab === $key ? 'active' : '' ?>" href="<?= base_url('admin/laporan.php?tab=' . $key . '&dari=' . $dari . '&sampai=' . $sampai) ?>"><?= e($label) ?></a></li>
  <?php endforeach; ?>
</ul>

<div class="d-none d-print-block mb-3">
  <div class="d-flex align-items-center gap-3 border-bottom pb-2">
    <img src="<?= e(masjid_logo_url()) ?>" style="width:50px" alt="Logo">
    <div><div class="fw-800" style="font-size:1.1rem;color:#073b2d"><?= e(setting('masjid_name')) ?></div><div class="text-muted small"><?= e(setting('address')) ?>, <?= e(setting('city')) ?></div></div>
  </div>
  <h2 class="h5 text-center mt-3 mb-0"><?= e($tabs[$tab]) ?></h2>
  <div class="text-center text-muted small mb-3">Periode <?= e($periodLabel) ?> · Dicetak <?= e(tanggal_id(date('Y-m-d'), true)) ?></div>
</div>

<?php if (in_array($tab, ['kas-umum', 'kas-pembantu', 'buku-besar', 'rekap'], true)): ?>
<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f6ee;color:#178349"><i class="bi bi-arrow-down-left"></i></div><div class="label">Pemasukan</div><div class="value" style="font-size:1.2rem"><?= e(rupiah($summary['income'])) ?></div><div class="meta">Periode <?= e($periodLabel) ?></div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#fbe9e7;color:#b4443a"><i class="bi bi-arrow-up-right"></i></div><div class="label">Pengeluaran</div><div class="value" style="font-size:1.2rem"><?= e(rupiah($summary['expense'])) ?></div><div class="meta">Operasional & kegiatan</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#faf3dd;color:#9b7a12"><i class="bi bi-wallet2"></i></div><div class="label">Saldo Kas & Bank</div><div class="value" style="font-size:1.2rem"><?= e(rupiah($cash)) ?></div><div class="meta">Per <?= e(tanggal_id($sampai)) ?></div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f3f7;color:#1a6d80"><i class="bi bi-piggy-bank"></i></div><div class="label">Surplus / Defisit</div><div class="value" style="font-size:1.2rem;color:<?= $summary['surplus'] >= 0 ? '#178349' : '#b4443a' ?>"><?= e(rupiah($summary['surplus'])) ?></div><div class="meta">Dana ZISWAF <?= e(rupiah($ziswafFund)) ?></div></div></div>
</div>
<?php endif; ?>

<?php if ($tab === 'kas-umum'): ?>
  <div class="card-amin">
    <div class="card-header-amin"><div><h2 class="h6 mb-1">Buku Kas Umum</h2><div class="text-muted" style="font-size:.74rem">Seluruh mutasi kas dan bank · <?= e($periodLabel) ?></div></div><span class="badge badge-soft-green">Saldo <?= e(rupiah($cashClosing)) ?></span></div>
    <div class="table-responsive">
      <table class="table table-amin">
        <thead><tr><th>Tanggal</th><th>Referensi</th><th>Keterangan</th><th>Akun Kas/Bank</th><th class="text-end">Masuk</th><th class="text-end">Keluar</th><th class="text-end">Saldo</th></tr></thead>
        <tbody>
          <tr style="background:#faf7ec"><td colspan="4" class="fw-800">Saldo awal periode (<?= e(tanggal_id($prevEnd)) ?>)</td><td class="text-end">-</td><td class="text-end">-</td><td class="text-end fw-800"><?= e(rupiah($cashOpening)) ?></td></tr>
          <?php if ($cashRows): foreach ($cashRows as $row): ?>
            <tr>
              <td class="text-muted"><?= e(date('d/m/Y', strtotime($row['journal_date']))) ?></td>
              <td class="small font-monospace"><?= e($row['reference'] ?: '-') ?></td>
              <td class="strong"><?= e($row['description']) ?><?php if ($row['memo']): ?><div class="sub"><?= e($row['memo']) ?></div><?php endif; ?></td>
              <td class="small"><?= e($row['code'] . ' · ' . $row['account_name']) ?></td>
              <td class="text-end" style="color:#178349"><?= (float) $row['debit'] > 0 ? e(rupiah($row['debit'])) : '-' ?></td>
              <td class="text-end" style="color:#b4443a"><?= (float) $row['credit'] > 0 ? e(rupiah($row['credit'])) : '-' ?></td>
              <td class="text-end fw-bold"><?= e(rupiah($row['saldo'])) ?></td>
            </tr>
          <?php endforeach; else: ?>
            <tr><td colspan="7"><div class="empty-state py-4"><p>Tidak ada mutasi kas pada periode ini.</p></div></td></tr>
          <?php endif; ?>
          <tr style="background:#faf7ec"><td colspan="4" class="fw-800">Total mutasi &amp; saldo akhir</td><td class="text-end fw-800"><?= e(rupiah($cashTotalIn)) ?></td><td class="text-end fw-800"><?= e(rupiah($cashTotalOut)) ?></td><td class="text-end fw-800"><?= e(rupiah($cashClosing)) ?></td></tr>
        </tbody>
      </table>
    </div>
  </div>

<?php elseif ($tab === 'kas-pembantu'): ?>
  <?php foreach ($cashSections as $section): ?>
    <div class="card-amin mb-3">
      <div class="card-header-amin"><div><h2 class="h6 mb-1"><?= e($section['account']['name']) ?></h2><div class="text-muted" style="font-size:.74rem">Kode <?= e($section['account']['code']) ?> · <?= e($periodLabel) ?></div></div><span class="badge badge-soft-<?= $section['closing'] >= 0 ? 'green' : 'danger' ?>">Saldo <?= e(rupiah($section['closing'])) ?></span></div>
      <div class="table-responsive">
        <table class="table table-amin">
          <thead><tr><th>Tanggal</th><th>Referensi</th><th>Keterangan</th><th class="text-end">Masuk</th><th class="text-end">Keluar</th><th class="text-end">Saldo</th></tr></thead>
          <tbody>
            <tr style="background:#faf7ec"><td colspan="3" class="fw-800">Saldo awal periode</td><td class="text-end">-</td><td class="text-end">-</td><td class="text-end fw-800"><?= e(rupiah($section['opening'])) ?></td></tr>
            <?php if ($section['rows']): foreach ($section['rows'] as $row): ?>
              <tr>
                <td class="text-muted"><?= e(date('d/m/Y', strtotime($row['journal_date']))) ?></td>
                <td class="small font-monospace"><?= e($row['reference'] ?: '-') ?></td>
                <td class="strong"><?= e($row['description']) ?><?php if ($row['memo']): ?><div class="sub"><?= e($row['memo']) ?></div><?php endif; ?></td>
                <td class="text-end" style="color:#178349"><?= (float) $row['debit'] > 0 ? e(rupiah($row['debit'])) : '-' ?></td>
                <td class="text-end" style="color:#b4443a"><?= (float) $row['credit'] > 0 ? e(rupiah($row['credit'])) : '-' ?></td>
                <td class="text-end fw-bold"><?= e(rupiah($row['saldo'])) ?></td>
              </tr>
            <?php endforeach; else: ?>
              <tr><td colspan="6"><div class="empty-state py-3"><p>Tidak ada mutasi pada rekening ini.</p></div></td></tr>
            <?php endif; ?>
            <tr style="background:#faf7ec"><td colspan="3" class="fw-800">Saldo akhir</td><td class="text-end fw-800"><?= e(rupiah($section['total_in'])) ?></td><td class="text-end fw-800"><?= e(rupiah($section['total_out'])) ?></td><td class="text-end fw-800"><?= e(rupiah($section['closing'])) ?></td></tr>
          </tbody>
        </table>
      </div>
    </div>
  <?php endforeach; ?>

<?php elseif ($tab === 'buku-besar'): ?>
  <?php if (!$ledgerSections): ?>
    <div class="card-amin p-4"><div class="empty-state"><i class="bi bi-journal-text"></i><p>Tidak ada akun dengan mutasi pada periode ini.</p></div></div>
  <?php endif; ?>
  <?php foreach ($ledgerSections as $section): ?>
    <div class="card-amin mb-3">
      <div class="card-header-amin"><div><h2 class="h6 mb-1"><?= e($section['account']['code'] . ' · ' . $section['account']['name']) ?></h2><div class="text-muted" style="font-size:.74rem"><?= e(ucfirst($section['account']['type'])) ?> · <?= e($periodLabel) ?></div></div><span class="badge badge-soft-<?= $section['closing'] >= 0 ? 'green' : 'danger' ?>">Saldo <?= e(rupiah($section['closing'])) ?></span></div>
      <div class="table-responsive">
        <table class="table table-amin">
          <thead><tr><th>Tanggal</th><th>Referensi</th><th>Keterangan</th><th class="text-end">Debit</th><th class="text-end">Kredit</th><th class="text-end">Saldo</th></tr></thead>
          <tbody>
            <tr style="background:#faf7ec"><td colspan="3" class="fw-800">Saldo awal periode</td><td class="text-end">-</td><td class="text-end">-</td><td class="text-end fw-800"><?= e(rupiah($section['opening'])) ?></td></tr>
            <?php foreach ($section['rows'] as $row): ?>
              <tr>
                <td class="text-muted"><?= e(date('d/m/Y', strtotime($row['journal_date']))) ?></td>
                <td class="small font-monospace"><?= e($row['reference'] ?: '-') ?></td>
                <td class="strong"><?= e($row['description']) ?><?php if ($row['memo']): ?><div class="sub"><?= e($row['memo']) ?></div><?php endif; ?></td>
                <td class="text-end"><?= (float) $row['debit'] > 0 ? e(rupiah($row['debit'])) : '-' ?></td>
                <td class="text-end"><?= (float) $row['credit'] > 0 ? e(rupiah($row['credit'])) : '-' ?></td>
                <td class="text-end fw-bold"><?= e(rupiah($row['saldo'])) ?></td>
              </tr>
            <?php endforeach; ?>
            <tr style="background:#faf7ec"><td colspan="3" class="fw-800">Saldo akhir</td><td class="text-end fw-800"><?= e(rupiah($section['total_debit'])) ?></td><td class="text-end fw-800"><?= e(rupiah($section['total_credit'])) ?></td><td class="text-end fw-800"><?= e(rupiah($section['closing'])) ?></td></tr>
          </tbody>
        </table>
      </div>
    </div>
  <?php endforeach; ?>

<?php elseif ($tab === 'neraca' && $balanceSheet): ?>
  <div class="row g-3 mb-3">
    <div class="col-md-3"><div class="stat-card-admin"><div class="label">Total Aset</div><div class="value" style="font-size:1.1rem"><?= e(rupiah($balanceSheet['total_assets'])) ?></div><div class="meta">Per <?= e(tanggal_id($sampai)) ?></div></div></div>
    <div class="col-md-3"><div class="stat-card-admin"><div class="label">Total Kewajiban</div><div class="value" style="font-size:1.1rem"><?= e(rupiah($balanceSheet['total_liabilities'])) ?></div><div class="meta">Dana amanah & utang</div></div></div>
    <div class="col-md-3"><div class="stat-card-admin"><div class="label">Total Ekuitas</div><div class="value" style="font-size:1.1rem"><?= e(rupiah($balanceSheet['total_equity_all'])) ?></div><div class="meta">Termasuk surplus kumulatif</div></div></div>
    <div class="col-md-3"><div class="stat-card-admin"><div class="label">Status Neraca</div><div class="value" style="font-size:1.05rem;color:<?= $balanceSheet['balanced'] ? '#178349' : '#b4443a' ?>"><?= $balanceSheet['balanced'] ? 'Balance ✓' : 'Selisih ' . e(rupiah($balanceSheet['difference'])) ?></div><div class="meta">Aset = Kewajiban + Ekuitas</div></div></div>
  </div>
  <div class="row g-3">
    <div class="col-lg-6">
      <div class="card-amin h-100">
        <div class="card-header-amin"><h2 class="h6 mb-0">Aset</h2><span class="badge badge-soft-green"><?= e(rupiah($balanceSheet['total_assets'])) ?></span></div>
        <div class="table-responsive"><table class="table table-amin"><thead><tr><th>Kode</th><th>Akun</th><th class="text-end">Saldo</th></tr></thead><tbody>
          <?php foreach ($balanceSheet['assets'] as $row): ?><tr><td class="text-muted"><?= e($row['code']) ?></td><td><?= e($row['name']) ?></td><td class="text-end fw-semibold"><?= e(rupiah($row['balance'])) ?></td></tr><?php endforeach; ?>
          <?php if (!$balanceSheet['assets']): ?><tr><td colspan="3"><div class="empty-state py-3"><p>Belum ada aset.</p></div></td></tr><?php endif; ?>
          <tr style="background:#faf7ec"><td colspan="2" class="fw-800">Total Aset</td><td class="text-end fw-800"><?= e(rupiah($balanceSheet['total_assets'])) ?></td></tr>
        </tbody></table></div>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="card-amin h-100">
        <div class="card-header-amin"><h2 class="h6 mb-0">Kewajiban &amp; Ekuitas</h2><span class="badge badge-soft-gold"><?= e(rupiah($balanceSheet['total_right'])) ?></span></div>
        <div class="table-responsive"><table class="table table-amin"><thead><tr><th>Kode</th><th>Akun</th><th class="text-end">Saldo</th></tr></thead><tbody>
          <tr><td colspan="3" class="fw-800" style="background:#f8faf8">Kewajiban</td></tr>
          <?php foreach ($balanceSheet['liabilities'] as $row): ?><tr><td class="text-muted"><?= e($row['code']) ?></td><td><?= e($row['name']) ?></td><td class="text-end fw-semibold"><?= e(rupiah($row['balance'])) ?></td></tr><?php endforeach; ?>
          <tr><td colspan="2" class="fw-bold">Total Kewajiban</td><td class="text-end fw-bold"><?= e(rupiah($balanceSheet['total_liabilities'])) ?></td></tr>
          <tr><td colspan="3" class="fw-800" style="background:#f8faf8">Ekuitas</td></tr>
          <?php foreach ($balanceSheet['equity'] as $row): ?><tr><td class="text-muted"><?= e($row['code']) ?></td><td><?= e($row['name']) ?></td><td class="text-end fw-semibold"><?= e(rupiah($row['balance'])) ?></td></tr><?php endforeach; ?>
          <tr><td></td><td>Surplus / Defisit Kumulatif</td><td class="text-end fw-semibold"><?= e(rupiah($balanceSheet['surplus'])) ?></td></tr>
          <tr><td colspan="2" class="fw-bold">Total Ekuitas</td><td class="text-end fw-bold"><?= e(rupiah($balanceSheet['total_equity_all'])) ?></td></tr>
          <tr style="background:#faf7ec"><td colspan="2" class="fw-800">Total Kewajiban + Ekuitas</td><td class="text-end fw-800"><?= e(rupiah($balanceSheet['total_right'])) ?></td></tr>
        </tbody></table></div>
      </div>
    </div>
  </div>

<?php elseif ($tab === 'laba-rugi' && $incomeStatement): ?>
  <div class="row g-3 mb-3">
    <div class="col-md-4"><div class="stat-card-admin"><div class="label">Total Pendapatan</div><div class="value" style="font-size:1.15rem;color:#178349"><?= e(rupiah($incomeStatement['income'])) ?></div><div class="meta"><?= e($periodLabel) ?></div></div></div>
    <div class="col-md-4"><div class="stat-card-admin"><div class="label">Total Beban</div><div class="value" style="font-size:1.15rem;color:#b4443a"><?= e(rupiah($incomeStatement['expense'])) ?></div><div class="meta"><?= e($periodLabel) ?></div></div></div>
    <div class="col-md-4"><div class="stat-card-admin"><div class="label">Surplus / Defisit</div><div class="value" style="font-size:1.15rem;color:<?= $incomeStatement['surplus'] >= 0 ? '#178349' : '#b4443a' ?>"><?= e(rupiah($incomeStatement['surplus'])) ?></div><div class="meta">Pendapatan − Beban</div></div></div>
  </div>
  <div class="row g-3">
    <div class="col-lg-6">
      <div class="card-amin h-100">
        <div class="card-header-amin"><h2 class="h6 mb-0">Pendapatan</h2><span class="badge badge-soft-green"><?= e(rupiah($incomeStatement['income'])) ?></span></div>
        <div class="table-responsive"><table class="table table-amin"><thead><tr><th>Kode</th><th>Akun</th><th class="text-end">Nominal</th></tr></thead><tbody>
          <?php foreach ($incomeStatement['income_rows'] as $row): ?><tr><td class="text-muted"><?= e($row['code']) ?></td><td><?= e($row['name']) ?></td><td class="text-end fw-semibold"><?= e(rupiah($row['total'])) ?></td></tr><?php endforeach; ?>
          <?php if (!$incomeStatement['income_rows']): ?><tr><td colspan="3"><div class="empty-state py-3"><p>Belum ada pendapatan.</p></div></td></tr><?php endif; ?>
          <tr style="background:#faf7ec"><td colspan="2" class="fw-800">Total Pendapatan</td><td class="text-end fw-800"><?= e(rupiah($incomeStatement['income'])) ?></td></tr>
        </tbody></table></div>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="card-amin h-100">
        <div class="card-header-amin"><h2 class="h6 mb-0">Beban</h2><span class="badge badge-soft-danger"><?= e(rupiah($incomeStatement['expense'])) ?></span></div>
        <div class="table-responsive"><table class="table table-amin"><thead><tr><th>Kode</th><th>Akun</th><th class="text-end">Nominal</th></tr></thead><tbody>
          <?php foreach ($incomeStatement['expense_rows'] as $row): ?><tr><td class="text-muted"><?= e($row['code']) ?></td><td><?= e($row['name']) ?></td><td class="text-end fw-semibold"><?= e(rupiah($row['total'])) ?></td></tr><?php endforeach; ?>
          <?php if (!$incomeStatement['expense_rows']): ?><tr><td colspan="3"><div class="empty-state py-3"><p>Belum ada beban.</p></div></td></tr><?php endif; ?>
          <tr style="background:#faf7ec"><td colspan="2" class="fw-800">Total Beban</td><td class="text-end fw-800"><?= e(rupiah($incomeStatement['expense'])) ?></td></tr>
        </tbody></table></div>
      </div>
    </div>
  </div>

<?php elseif ($tab === 'neraca-lajur' && $worksheet): ?>
  <div class="card-amin">
    <div class="card-header-amin"><div><h2 class="h6 mb-1">Neraca Lajur (Worksheet)</h2><div class="text-muted" style="font-size:.74rem">Neraca saldo per <?= e(tanggal_id($sampai)) ?> · 6 kolom</div></div><span class="badge badge-soft-<?= $worksheet['totals']['balanced'] ? 'green' : 'danger' ?>"><?= $worksheet['totals']['balanced'] ? 'Balance ✓' : 'Tidak Balance' ?></span></div>
    <div class="table-responsive">
      <table class="table table-amin" style="font-size:.76rem">
        <thead>
          <tr><th rowspan="2">Kode</th><th rowspan="2">Akun</th><th colspan="2" class="text-center">Neraca Saldo</th><th colspan="2" class="text-center">Laba Rugi</th><th colspan="2" class="text-center">Neraca</th></tr>
          <tr><th class="text-end">Debit</th><th class="text-end">Kredit</th><th class="text-end">Debit</th><th class="text-end">Kredit</th><th class="text-end">Debit</th><th class="text-end">Kredit</th></tr>
        </thead>
        <tbody>
          <?php foreach ($worksheet['rows'] as $row): ?>
            <tr>
              <td class="text-muted"><?= e($row['code']) ?></td>
              <td class="strong"><?= e($row['name']) ?></td>
              <td class="text-end"><?= $row['tb_debit'] != 0 ? e(rupiah($row['tb_debit'])) : '-' ?></td>
              <td class="text-end"><?= $row['tb_credit'] != 0 ? e(rupiah($row['tb_credit'])) : '-' ?></td>
              <td class="text-end"><?= $row['pl_debit'] != 0 ? e(rupiah($row['pl_debit'])) : '-' ?></td>
              <td class="text-end"><?= $row['pl_credit'] != 0 ? e(rupiah($row['pl_credit'])) : '-' ?></td>
              <td class="text-end"><?= $row['bs_debit'] != 0 ? e(rupiah($row['bs_debit'])) : '-' ?></td>
              <td class="text-end"><?= $row['bs_credit'] != 0 ? e(rupiah($row['bs_credit'])) : '-' ?></td>
            </tr>
          <?php endforeach; ?>
          <?php $t = $worksheet['totals']; ?>
          <tr style="background:#faf7ec">
            <td colspan="2" class="fw-800">TOTAL</td>
            <td class="text-end fw-800"><?= e(rupiah($t['tb_debit'])) ?></td>
            <td class="text-end fw-800"><?= e(rupiah($t['tb_credit'])) ?></td>
            <td class="text-end fw-800"><?= e(rupiah($t['pl_debit'])) ?></td>
            <td class="text-end fw-800"><?= e(rupiah($t['pl_credit'])) ?></td>
            <td class="text-end fw-800"><?= e(rupiah($t['bs_debit'])) ?></td>
            <td class="text-end fw-800"><?= e(rupiah($t['bs_credit'])) ?></td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>

<?php else: ?>
  <div class="card-amin">
    <div class="card-header-amin"><div><h2 class="h6 mb-1">Rekap Transaksi</h2><div class="text-muted" style="font-size:.74rem"><?= e(tanggal_id($dari)) ?> – <?= e(tanggal_id($sampai)) ?> · <?= e((string) count($transactions)) ?> transaksi</div></div></div>
    <div class="table-responsive">
      <table class="table table-amin">
        <thead><tr><th>Tanggal</th><th>Keterangan</th><th>Akun</th><th>Jenis</th><th class="text-end">Nominal</th><th class="text-end no-print">Aksi</th></tr></thead>
        <tbody>
          <?php if ($transactions): foreach ($transactions as $trx): $isIncome = (int) $trx['income_count'] > 0; ?>
            <tr>
              <td class="text-muted"><?= e(date('d/m/Y', strtotime($trx['journal_date']))) ?></td>
              <td class="strong"><?= e($trx['description']) ?><?php if ($trx['reference']): ?><div class="sub"><?= e($trx['reference']) ?></div><?php endif; ?></td>
              <td class="text-muted small"><?= e($trx['account_names']) ?></td>
              <td><span class="badge badge-soft-<?= $isIncome ? 'success' : 'danger' ?>"><?= $isIncome ? 'Masuk' : 'Keluar' ?></span></td>
              <td class="text-end fw-800" style="color:<?= $isIncome ? '#178349' : '#b4443a' ?>"><?= e(rupiah($trx['amount'])) ?></td>
              <td class="text-end no-print"><div class="d-flex justify-content-end gap-1">
                <a href="<?= base_url('admin/keuangan.php?edit=' . $trx['id']) ?>" class="btn btn-soft btn-sm py-0 px-2" title="Edit"><i class="bi bi-pencil"></i></a>
                <?php if (is_admin_role()): ?>
                  <form method="post" action="<?= base_url('admin/keuangan.php') ?>" onsubmit="return confirm('Hapus transaksi ini secara permanen?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $trx['id'] ?>"><button class="btn btn-outline-danger btn-sm py-0 px-2" title="Hapus"><i class="bi bi-trash"></i></button></form>
                <?php endif; ?>
              </div></td>
            </tr>
          <?php endforeach; else: ?><tr><td colspan="6"><div class="empty-state"><i class="bi bi-receipt"></i><p>Tidak ada transaksi pada periode ini.</p></div></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<div class="d-none d-print-flex justify-content-between mt-4 pt-3 border-top" style="font-size:.75rem">
  <div>Mengetahui,<br>Ketua Takmir<div style="height:50px"></div><strong>__________________________</strong></div>
  <div class="text-end"><?= e(setting('city')) ?>, <?= e(tanggal_id(date('Y-m-d'))) ?><br>Bendahara<div style="height:50px"></div><strong><?= e(auth_user()['name']) ?></strong></div>
</div>

<script>
function exportReportPdf() {
  var original = document.title;
  document.title = <?= json_encode('Laporan ' . $tabs[$tab] . ' ' . $dari . ' s.d. ' . $sampai, JSON_UNESCAPED_UNICODE) ?>;
  window.print();
  window.addEventListener('afterprint', function () { document.title = original; }, { once: true });
}
</script>
<?php include __DIR__ . '/../includes/layout_admin_footer.php'; ?>
