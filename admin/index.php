<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();


$today = date('Y-m-d');
$monthStart = date('Y-m-01');
$monthEnd = date('Y-m-t');
$summaryMonth = finance_summary($monthStart, $monthEnd);
$cash = cash_balance();
$assetValue = (float) db()->query("SELECT COALESCE(SUM(value), 0) FROM assets")->fetchColumn();
$totalJamaah = (int) db()->query("SELECT COUNT(*) FROM jamaah WHERE is_active = 1")->fetchColumn();
$pendingDonations = (int) db()->query("SELECT COUNT(*) FROM donations WHERE status = 'pending'")->fetchColumn();
$newServices = (int) db()->query("SELECT COUNT(*) FROM service_requests WHERE status = 'baru'")->fetchColumn();

$upcomingEvents = db()->query("SELECT * FROM events WHERE is_published = 1 AND event_date >= CURDATE() ORDER BY event_date ASC LIMIT 3")->fetchAll();
$pendingList = db()->query("SELECT d.*, b.bank_name FROM donations d LEFT JOIN bank_accounts b ON b.id = d.bank_account_id WHERE d.status = 'pending' ORDER BY d.created_at DESC LIMIT 5")->fetchAll();
$recentJournals = db()->query("SELECT j.*, COALESCE(SUM(CASE WHEN l.debit > l.credit THEN l.debit ELSE l.credit END), 0) AS nominal FROM journals j LEFT JOIN journal_lines l ON l.journal_id = j.id GROUP BY j.id ORDER BY j.journal_date DESC, j.id DESC LIMIT 6")->fetchAll();
$recentServices = db()->query("SELECT * FROM service_requests ORDER BY created_at DESC LIMIT 4")->fetchAll();
$donationTypeRows = db()->query("SELECT donation_type, COUNT(*) jumlah, SUM(amount) total FROM donations WHERE status = 'verified' AND transfer_date BETWEEN '{$monthStart}' AND '{$monthEnd}' GROUP BY donation_type ORDER BY total DESC")->fetchAll();

$chartKeys = [];
for ($i = 5; $i >= 0; $i--) $chartKeys[] = date('Y-m', strtotime("-{$i} months"));
$chartStmt = db()->prepare("SELECT DATE_FORMAT(j.journal_date, '%Y-%m') ym,
    SUM(CASE WHEN a.type = 'income' THEN l.credit - l.debit ELSE 0 END) income,
    SUM(CASE WHEN a.type = 'expense' THEN l.debit - l.credit ELSE 0 END) expense
    FROM journals j JOIN journal_lines l ON l.journal_id = j.id JOIN accounts a ON a.id = l.account_id
    WHERE j.journal_date BETWEEN ? AND ? GROUP BY ym ORDER BY ym");
$chartStmt->execute([$chartKeys[0] . '-01', $monthEnd]);
$chartRows = [];
foreach ($chartStmt->fetchAll() as $row) $chartRows[$row['ym']] = $row;
$chartLabels = $chartIncome = $chartExpense = [];
foreach ($chartKeys as $ym) {
    $chartLabels[] = bulan_id((int) date('n', strtotime($ym . '-01')));
    $chartIncome[] = (float) ($chartRows[$ym]['income'] ?? 0);
    $chartExpense[] = (float) ($chartRows[$ym]['expense'] ?? 0);
}

$qurbanSeason = db()->query("SELECT * FROM qurban_seasons WHERE is_active = 1 ORDER BY year DESC, id DESC LIMIT 1")->fetch();
$qurbanShares = 0;
$qurbanCapacity = 0;
if ($qurbanSeason) {
    $stmt = db()->prepare("SELECT
        SUM(CASE WHEN p.payment_status = 'verified' THEN 1 ELSE 0 END) verified_shares,
        (SELECT SUM(share_capacity) FROM qurban_animals WHERE season_id = ?) capacity
        FROM qurban_participants p JOIN qurban_animals a ON a.id = p.animal_id WHERE a.season_id = ?");
    $stmt->execute([$qurbanSeason['id'], $qurbanSeason['id']]);
    $row = $stmt->fetch();
    $qurbanShares = (int) ($row['verified_shares'] ?? 0);
    $qurbanCapacity = (int) ($row['capacity'] ?? 0);
}

$prayerToday = prayer_today();
$prayerMain = ['Fajr' => 'Subuh', 'Dhuhr' => 'Dzuhur', 'Asr' => 'Ashar', 'Maghrib' => 'Maghrib', 'Isha' => 'Isya'];
$prayerIcons = ['Fajr' => 'bi-moon-stars', 'Dhuhr' => 'bi-sun', 'Asr' => 'bi-cloud-sun', 'Maghrib' => 'bi-sunset', 'Isha' => 'bi-moon'];
$nowMinutes = ((int) date('G')) * 60 + (int) date('i');
$nextPrayerKey = null;
$nextPrayerTomorrow = false;
foreach (array_keys($prayerMain) as $key) {
    $rawTime = $prayerToday['timings'][$key] ?? null;
    if (!$rawTime) continue;
    $time = substr((string) $rawTime, 0, 5);
    [$hour, $minute] = array_map('intval', explode(':', $time));
    if ($hour * 60 + $minute > $nowMinutes) {
        $nextPrayerKey = $key;
        break;
    }
}
if (!$nextPrayerKey) {
    $nextPrayerKey = 'Fajr';
    $nextPrayerTomorrow = true;
}
$facilities = [
    ['Sarana Ibadah', 'bi-mosque'],
    ['Tempat Wudhu', 'bi-droplet'],
    ['Kamar Mandi/WC', 'bi-water'],
    ['Pembangkit Listrik/Genset', 'bi-lightning-charge'],
    ['Sound System dan Multimedia', 'bi-speaker'],
    ['Pendingin Udara/AC', 'bi-snow'],
    ['Perlengkapan Pengurusan Jenazah', 'bi-heart-pulse'],
    ['Ruang Belajar (TPA/Madrasah)', 'bi-book'],
    ['Tempat Penitipan Sepatu/Sandal', 'bi-box-seam'],
    ['Gudang', 'bi-archive'],
    ['Parkir', 'bi-p-square'],
];
$routineActivities = [
    ['Menyelenggarakan Ibadah Sholat Fardhu', 'bi-people'],
    ['Menyelenggarakan Sholat Jumat', 'bi-mosque'],
    ['Menyelenggarakan Kegiatan Hari Besar Islam', 'bi-star'],
    ['Menyelenggarakan Dakwah Islam/Tabligh Akbar', 'bi-megaphone'],
    ['Menyelenggarakan Pengajian Rutin', 'bi-journal-text'],
    ['Menyelenggarakan kegiatan pendidikan (TPA, Madrasah, Pusat Kegiatan Belajar Masyarakat)', 'bi-mortarboard'],
    ['Pemberdayaan Zakat, Infaq, Shodaqoh dan Wakaf', 'bi-cash-coin'],
];

$pageTitle = 'Dashboard';
$pageSubtitle = 'Ringkasan operasional dan keuangan ' . tanggal_id($today, true);
$activeNav = 'dashboard';
include __DIR__ . '/../includes/layout_admin_header.php';
?>
<div class="page-heading">
  <div>
    <h1>Assalamualaikum, <?= e(explode(' ', auth_user()['name'])[0]) ?></h1>
    <p>Berikut ringkasan kondisi masjid per <?= e(tanggal_id($today, true)) ?>.</p>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= base_url('admin/keuangan.php?action=new') ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Catat Transaksi</a>
    <a href="<?= base_url('admin/laporan.php') ?>" class="btn btn-soft btn-sm"><i class="bi bi-download me-1"></i>Laporan</a>
  </div>
</div>

<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3">
    <div class="stat-card-admin">
      <div class="icon" style="background:#e7f6ee;color:#178349"><i class="bi bi-wallet2"></i></div>
      <div class="label">Saldo Kas & Bank</div>
      <div class="value"><?= e(rupiah($cash)) ?></div>
      <div class="meta">Posisi per hari ini</div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="stat-card-admin">
      <div class="icon" style="background:#e7f3f7;color:#1a6d80"><i class="bi bi-arrow-down-left-circle"></i></div>
      <div class="label">Pemasukan Bulan Ini</div>
      <div class="value" style="color:#178349"><?= e(rupiah($summaryMonth['income'])) ?></div>
      <div class="meta"><?= e(bulan_id((int) date('n'))) ?> <?= e(date('Y')) ?></div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="stat-card-admin">
      <div class="icon" style="background:#fbe9e7;color:#b4443a"><i class="bi bi-arrow-up-right-circle"></i></div>
      <div class="label">Pengeluaran Bulan Ini</div>
      <div class="value" style="color:#b4443a"><?= e(rupiah($summaryMonth['expense'])) ?></div>
      <div class="meta">Surplus <?= e(rupiah($summaryMonth['surplus'])) ?></div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="stat-card-admin">
      <div class="icon" style="background:#faf3dd;color:#9b7a12"><i class="bi bi-box-seam"></i></div>
      <div class="label">Nilai Aset</div>
      <div class="value"><?= e(rupiah($assetValue)) ?></div>
      <div class="meta"><?= e((string) $totalJamaah) ?> jamaah aktif</div>
    </div>
  </div>
</div>

<?php if ($pendingDonations > 0 || $newServices > 0): ?>
  <div class="row g-3 mb-3">
    <?php if ($pendingDonations > 0): ?>
      <div class="col-md-6"><a href="<?= base_url('admin/donasi.php?status=pending') ?>" class="card-amin p-3 d-flex align-items-center gap-3 text-decoration-none"><div class="icon" style="width:40px;height:40px;border-radius:11px;background:#fbf2d7;color:#8c6908;display:flex;align-items:center;justify-content:center"><i class="bi bi-hourglass-split"></i></div><div><div class="fw-bold small" style="color:var(--amin-ink)"><?= $pendingDonations ?> donasi menunggu verifikasi</div><div class="text-muted" style="font-size:.74rem">Periksa bukti transfer dan verifikasi</div></div><i class="bi bi-arrow-right ms-auto text-muted"></i></a></div>
    <?php endif; ?>
    <?php if ($newServices > 0): ?>
      <div class="col-md-6"><a href="<?= base_url('admin/layanan.php?status=baru') ?>" class="card-amin p-3 d-flex align-items-center gap-3 text-decoration-none"><div class="icon" style="width:40px;height:40px;border-radius:11px;background:#e7f3f7;color:#1a6d80;display:flex;align-items:center;justify-content:center"><i class="bi bi-headset"></i></div><div><div class="fw-bold small" style="color:var(--amin-ink)"><?= $newServices ?> permintaan layanan baru</div><div class="text-muted" style="font-size:.74rem">Tindak lanjuti kebutuhan jamaah</div></div><i class="bi bi-arrow-right ms-auto text-muted"></i></a></div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<div class="card-amin widget-card prayer-widget mb-3">
  <div class="card-header-amin">
    <div class="d-flex align-items-center gap-2">
      <div class="widget-head-icon green"><i class="bi bi-clock-history"></i></div>
      <div><h2 class="h6 mb-1">Jadwal Sholat Hari Ini</h2><div class="text-muted" style="font-size:.72rem">Kec. <?= e(setting('city')) ?>, Kab. <?= e(setting('province')) ?></div></div>
    </div>
    <div class="d-flex align-items-center gap-2">
      <span class="prayer-live"><span class="prayer-live-dot"></span>Hari ini</span>
      <span class="badge badge-soft-<?= !empty($prayerToday['fallback']) ? 'gold' : 'green' ?>"><?= !empty($prayerToday['fallback']) ? 'Perkiraan' : 'Terbaru' ?></span>
    </div>
  </div>
  <div class="prayer-ribbon-inner admin-prayer-ribbon">
    <?php foreach ($prayerMain as $key => $label): $isNext = $key === $nextPrayerKey; ?>
      <div class="prayer-chip <?= $isNext ? 'active' : '' ?>">
        <span class="name"><i class="bi <?= e($prayerIcons[$key] ?? 'bi-clock') ?> me-1"></i><?= e($label) ?></span>
        <span class="time"><?= e(isset($prayerToday['timings'][$key]) ? substr((string) $prayerToday['timings'][$key], 0, 5) : '--:--') ?></span>
        <span class="meta"><?= $isNext ? ($nextPrayerTomorrow ? 'Berikutnya besok' : 'Berikutnya') : 'Waktu ' . e(strtolower($label)) ?></span>
      </div>
    <?php endforeach; ?>
    <div class="prayer-chip admin-prayer-hijri">
      <span class="name"><i class="bi bi-moon-stars me-1 text-gold"></i>Hijriah</span>
      <span class="time" style="font-size:.87rem"><?= e(hijri_label($prayerToday['date']['hijri'] ?? null)) ?: '-' ?></span>
      <span class="meta"><?= e(tanggal_id($today)) ?></span>
    </div>
  </div>
  <div class="admin-prayer-foot">
    <span><i class="bi bi-moon-stars"></i> Imsak <strong><?= e(isset($prayerToday['timings']['Imsak']) ? substr((string) $prayerToday['timings']['Imsak'], 0, 5) : '--:--') ?></strong></span>
    <span><i class="bi bi-sunrise"></i> Terbit <strong><?= e(isset($prayerToday['timings']['Sunrise']) ? substr((string) $prayerToday['timings']['Sunrise'], 0, 5) : '--:--') ?></strong></span>
    <a href="<?= base_url('jadwal-sholat.php') ?>" class="ms-auto">Jadwal lengkap <i class="bi bi-arrow-right"></i></a>
  </div>
</div>

<div class="row g-3 mb-3">
  <div class="col-xl-6">
    <div class="card-amin h-100 d-flex flex-column widget-card facility-widget">
      <div class="card-header-amin">
        <div class="d-flex align-items-center gap-2">
          <div class="widget-head-icon teal"><i class="bi bi-building-check"></i></div>
          <div><h2 class="h6 mb-1">Fasilitas</h2><div class="text-muted" style="font-size:.72rem">Sarana &amp; prasarana yang tersedia</div></div>
        </div>
        <span class="badge badge-soft-green"><?= count($facilities) ?></span>
      </div>
      <div class="p-3 flex-grow-1 d-flex flex-column">
        <div class="facility-grid">
          <?php foreach ($facilities as $facility): ?>
            <div class="facility-item"><span class="facility-icon"><i class="bi <?= e($facility[1]) ?>"></i></span><span class="facility-name"><?= e($facility[0]) ?></span></div>
          <?php endforeach; ?>
        </div>
        <div class="facility-note mt-auto"><i class="bi bi-check2-circle"></i><span><?= count($facilities) ?> fasilitas siap mendukung ibadah dan kegiatan jamaah.</span></div>
      </div>
      <a href="<?= base_url('tentang.php') ?>" class="widget-footer-link">Lihat profil masjid <i class="bi bi-arrow-right"></i></a>
    </div>
  </div>

  <div class="col-xl-6">
    <div class="card-amin h-100 d-flex flex-column widget-card activity-widget">
      <div class="card-header-amin">
        <div class="d-flex align-items-center gap-2">
          <div class="widget-head-icon orange"><i class="bi bi-calendar2-week"></i></div>
          <div><h2 class="h6 mb-1">Kegiatan Rutin</h2><div class="text-muted" style="font-size:.72rem">Aktivitas keagamaan &amp; sosial</div></div>
        </div>
        <span class="badge badge-soft-gold"><?= count($routineActivities) ?></span>
      </div>
      <div class="p-3 flex-grow-1">
        <div class="routine-list">
          <?php foreach ($routineActivities as $activity): ?>
            <a href="<?= base_url('admin/kegiatan.php') ?>" class="routine-item"><span class="routine-icon"><i class="bi <?= e($activity[1]) ?>"></i></span><span class="routine-title"><?= e($activity[0]) ?></span><i class="bi bi-arrow-up-right routine-arrow"></i></a>
          <?php endforeach; ?>
        </div>
      </div>
      <a href="<?= base_url('admin/kegiatan.php') ?>" class="widget-footer-link">Kelola kegiatan <i class="bi bi-arrow-right"></i></a>
    </div>
  </div>
</div>

<div class="row g-3 mb-3">
  <div class="col-xl-8">
    <div class="card-amin h-100">
      <div class="card-header-amin"><div><h2 class="h6 mb-1">Arus Kas 6 Bulan</h2><div class="text-muted" style="font-size:.74rem">Pemasukan dan pengeluaran per bulan</div></div><a href="<?= base_url('admin/laporan.php') ?>" class="btn btn-soft btn-sm">Detail</a></div>
      <div class="p-3"><div style="height:260px"><canvas id="adminCashChart"></canvas></div></div>
    </div>
  </div>
  <div class="col-xl-4">
    <div class="card-amin h-100 p-4">
      <div class="d-flex justify-content-between align-items-center mb-3"><h2 class="h6 mb-0">Donasi Bulan Ini</h2><a href="<?= base_url('admin/donasi.php') ?>" class="small fw-bold text-green">Semua</a></div>
      <?php if ($donationTypeRows): foreach ($donationTypeRows as $d): ?>
        <div class="d-flex justify-content-between align-items-center py-2 border-bottom"><div><div class="fw-semibold small"><?= e(donation_type_label($d['donation_type'])) ?></div><div class="text-muted" style="font-size:.7rem"><?= e((string) $d['jumlah']) ?> donasi</div></div><div class="fw-800 small"><?= e(rupiah($d['total'])) ?></div></div>
      <?php endforeach; else: ?>
        <div class="empty-state py-4"><i class="bi bi-heart"></i><p>Belum ada donasi terverifikasi bulan ini.</p></div>
      <?php endif; ?>
      <?php if ($qurbanSeason): ?>
        <div class="mt-3 p-3 rounded-3" style="background:#f8faf8">
          <div class="d-flex justify-content-between mb-1"><span class="fw-bold small">Kurban <?= e((string) $qurbanSeason['year']) ?></span><span class="text-muted small"><?= e((string) $qurbanShares) ?>/<?= e((string) $qurbanCapacity) ?> share</span></div>
          <div class="progress-thin"><div class="progress-bar" style="width:<?= $qurbanCapacity > 0 ? e(number_format(min(100, $qurbanShares / $qurbanCapacity * 100), 0, '.', '')) : 0 ?>%"></div></div>
        </div>
      <?php endif; ?>
      <a href="<?= base_url('admin/keuangan.php?action=new') ?>" class="btn btn-soft w-100 mt-3"><i class="bi bi-plus-lg me-1"></i>Catat Pemasukan</a>
    </div>
  </div>
</div>

<div class="row g-3 mb-3">
  <div class="col-xl-7">
    <div class="card-amin">
      <div class="card-header-amin"><h2 class="h6 mb-0">Transaksi Terbaru</h2><a href="<?= base_url('admin/keuangan.php') ?>" class="btn btn-soft btn-sm">Lihat Semua</a></div>
      <div class="table-responsive">
        <table class="table table-amin">
          <thead><tr><th>Tanggal</th><th>Keterangan</th><th>Sumber</th><th class="text-end">Nominal</th></tr></thead>
          <tbody>
            <?php if ($recentJournals): foreach ($recentJournals as $j): ?>
              <tr>
                <td class="text-muted"><?= e(date('d/m/Y', strtotime($j['journal_date']))) ?></td>
                <td class="strong"><?= e(truncate_text($j['description'], 60)) ?><div class="sub"><?= e($j['reference'] ?: '-') ?></div></td>
                <td><span class="badge badge-soft-secondary"><?= e(ucfirst(str_replace('_', ' ', $j['source_type']))) ?></span></td>
                <td class="text-end fw-bold"><?= e(rupiah($j['nominal'])) ?></td>
              </tr>
            <?php endforeach; else: ?><tr><td colspan="4"><div class="empty-state py-4"><p>Belum ada transaksi.</p></div></td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <div class="col-xl-5">
    <div class="card-amin mb-3">
      <div class="card-header-amin"><h2 class="h6 mb-0">Agenda Terdekat</h2><a href="<?= base_url('admin/kegiatan.php') ?>" class="small fw-bold text-green">Kelola</a></div>
      <div class="p-3">
        <?php if ($upcomingEvents): foreach ($upcomingEvents as $ev): ?>
          <div class="d-flex gap-3 py-2 border-bottom">
            <div class="text-center" style="min-width:42px"><div class="fw-800 text-green" style="font-size:1.1rem;line-height:1"><?= e(date('d', strtotime($ev['event_date']))) ?></div><div class="text-muted" style="font-size:.6rem;text-transform:uppercase;font-weight:700"><?= e(date('M', strtotime($ev['event_date']))) ?></div></div>
            <div><div class="fw-bold small"><?= e($ev['title']) ?></div><div class="text-muted" style="font-size:.72rem"><?= e(jam_id($ev['start_time'])) ?> · <?= e($ev['location']) ?></div></div>
          </div>
        <?php endforeach; else: ?><div class="empty-state py-3"><p>Belum ada agenda mendatang.</p></div><?php endif; ?>
      </div>
    </div>
    <div class="card-amin">
      <div class="card-header-amin"><h2 class="h6 mb-0">Layanan Terbaru</h2><a href="<?= base_url('admin/layanan.php') ?>" class="small fw-bold text-green">Kelola</a></div>
      <div class="p-3">
        <?php if ($recentServices): foreach ($recentServices as $svc): $color = $svc['status'] === 'baru' ? 'warning' : ($svc['status'] === 'diproses' ? 'info' : 'success'); ?>
          <div class="d-flex justify-content-between align-items-start gap-2 py-2 border-bottom"><div><div class="fw-semibold small"><?= e(truncate_text($svc['subject'], 45)) ?></div><div class="text-muted" style="font-size:.7rem"><?= e($svc['name']) ?> · <?= e($svc['type']) ?></div></div><span class="badge badge-soft-<?= $color ?>"><?= e(ucfirst($svc['status'])) ?></span></div>
        <?php endforeach; else: ?><div class="empty-state py-3"><p>Belum ada permintaan layanan.</p></div><?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php if ($pendingList): ?>
<div class="card-amin">
  <div class="card-header-amin"><div><h2 class="h6 mb-1">Donasi Menunggu Verifikasi</h2><div class="text-muted" style="font-size:.74rem">Pastikan mutasi rekening sesuai sebelum memverifikasi</div></div><a href="<?= base_url('admin/donasi.php?status=pending') ?>" class="btn btn-gold btn-sm">Verifikasi</a></div>
  <div class="table-responsive">
    <table class="table table-amin">
      <thead><tr><th>Tanggal</th><th>Donatur</th><th>Program</th><th>Bank</th><th class="text-end">Nominal</th></tr></thead>
      <tbody>
        <?php foreach ($pendingList as $d): ?>
          <tr><td class="text-muted"><?= e(tanggal_id($d['transfer_date'])) ?></td><td class="strong"><?= e($d['donor_name']) ?> <?php if ($d['is_anonymous']): ?><span class="badge badge-soft-secondary ms-1">Anonim</span><?php endif; ?><div class="sub"><?= e($d['receipt_no']) ?></div></td><td><span class="badge badge-soft-gold"><?= e(donation_type_label($d['donation_type'])) ?></span></td><td class="small"><?= e($d['bank_name'] ?? '-') ?></td><td class="text-end fw-800"><?= e(rupiah($d['amount'])) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<script src="<?= asset_url('vendor/chartjs/chart.umd.min.js') ?>"></script>
<?php
$labelsJson = json_encode($chartLabels, JSON_UNESCAPED_UNICODE);
$incomeJson = json_encode($chartIncome);
$expenseJson = json_encode($chartExpense);
$inlineScript = <<<JS
(function(){
  var el = document.getElementById('adminCashChart');
  if (!el || typeof Chart === 'undefined') return;
  new Chart(el, {type:'line', data:{labels:{$labelsJson}, datasets:[
    {label:'Pemasukan', data:{$incomeJson}, borderColor:'#0b5d46', backgroundColor:'rgba(11,93,70,.08)', fill:true, tension:.35, borderWidth:2.5, pointRadius:3, pointBackgroundColor:'#0b5d46'},
    {label:'Pengeluaran', data:{$expenseJson}, borderColor:'#c9a227', backgroundColor:'rgba(201,162,39,.06)', fill:true, tension:.35, borderWidth:2.5, pointRadius:3, pointBackgroundColor:'#c9a227'}
  ]}, options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom',labels:{usePointStyle:true,boxWidth:8,font:{size:11,weight:'600'}}},tooltip:{callbacks:{label:function(c){return c.dataset.label+': Rp '+Number(c.raw).toLocaleString('id-ID');}}}},scales:{x:{grid:{display:false},ticks:{font:{size:10}}},y:{beginAtZero:true,grid:{color:'#edf1ee'},ticks:{font:{size:10},callback:function(v){return 'Rp '+(v/1000000)+' jt';}}}}}});
})();
JS;
?>
<?php include __DIR__ . '/../includes/layout_admin_footer.php'; ?>

