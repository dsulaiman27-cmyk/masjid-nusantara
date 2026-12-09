<?php
require_once __DIR__ . '/includes/bootstrap.php';

$prayer = prayer_today();
$timings = $prayer['timings'];
$mainPrayers = ['Fajr' => 'Subuh', 'Dhuhr' => 'Dzuhur', 'Asr' => 'Ashar', 'Maghrib' => 'Maghrib', 'Isha' => 'Isya'];
$nowTime = date('H:i');
$activePrayer = null;
$passed = true;
foreach ($mainPrayers as $key => $label) {
    $time = isset($timings[$key]) ? substr($timings[$key], 0, 5) : '';
    if ($time && $nowTime >= $time) {
        $activePrayer = $label;
        $passed = false;
    }
}
if ($passed) {
    $activePrayer = 'Subuh';
}

$tomorrow = prayer_today(date('Y-m-d', strtotime('+1 day')));
$countdownData = [];
foreach ($mainPrayers as $key => $label) {
    if (!isset($timings[$key])) continue;
    $countdownData[] = [
        'name' => $label,
        'time' => substr($timings[$key], 0, 5),
        'ts' => strtotime(date('Y-m-d') . ' ' . substr($timings[$key], 0, 5)),
        'label' => 'Hari ini · ' . tanggal_id(date('Y-m-d')),
    ];
}
if (isset($tomorrow['timings']['Fajr'])) {
    $countdownData[] = [
        'name' => 'Subuh',
        'time' => substr($tomorrow['timings']['Fajr'], 0, 5),
        'ts' => strtotime(date('Y-m-d', strtotime('+1 day')) . ' ' . substr($tomorrow['timings']['Fajr'], 0, 5)),
        'label' => 'Besok · ' . tanggal_id(date('Y-m-d', strtotime('+1 day'))),
    ];
}

$monthStart = date('Y-m-01');
$monthEnd = date('Y-m-t');
$summary = finance_summary($monthStart, $monthEnd);
$cash = cash_balance();
$ziswafFund = restricted_fund_balance('2002');
$qurbanFund = restricted_fund_balance('2003');
$jamaahCount = table_count('jamaah', 'is_active = 1');
$upcomingCount = table_count('events', 'is_published = 1 AND event_date >= CURDATE()');
$monthDonation = db()->prepare("SELECT COALESCE(SUM(amount),0) FROM donations WHERE status = 'verified' AND transfer_date BETWEEN ? AND ?");
$monthDonation->execute([$monthStart, $monthEnd]);
$monthDonationTotal = (float) $monthDonation->fetchColumn();

$events = db()->query("SELECT * FROM events WHERE is_published = 1 AND event_date >= CURDATE() ORDER BY event_date ASC LIMIT 3")->fetchAll();
$announcements = db()->query("SELECT * FROM announcements WHERE is_published = 1 ORDER BY is_pinned DESC, published_at DESC LIMIT 4")->fetchAll();
$banks = db()->query('SELECT * FROM bank_accounts WHERE is_active = 1 ORDER BY sort_order, id LIMIT 3')->fetchAll();

$monthKeys = [];
for ($i = 5; $i >= 0; $i--) {
    $monthKeys[] = date('Y-m', strtotime("-{$i} months"));
}
$chartRows = db()->query("SELECT DATE_FORMAT(j.journal_date, '%Y-%m') ym,
    SUM(CASE WHEN a.type = 'income' THEN l.credit - l.debit ELSE 0 END) AS income,
    SUM(CASE WHEN a.type = 'expense' THEN l.debit - l.credit ELSE 0 END) AS expense
    FROM journals j
    JOIN journal_lines l ON l.journal_id = j.id
    JOIN accounts a ON a.id = l.account_id
    WHERE j.journal_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY ym ORDER BY ym")->fetchAll();
$chartMap = [];
foreach ($chartRows as $row) {
    $chartMap[$row['ym']] = $row;
}
$chartLabels = [];
$chartIncome = [];
$chartExpense = [];
foreach ($monthKeys as $ym) {
    [$y, $m] = explode('-', $ym);
    $chartLabels[] = substr(bulan_id((int) $m), 0, 3) . ' ' . $y;
    $chartIncome[] = isset($chartMap[$ym]) ? (float) $chartMap[$ym]['income'] : 0;
    $chartExpense[] = isset($chartMap[$ym]) ? (float) $chartMap[$ym]['expense'] : 0;
}

$youtubeUrl = 'https://youtube.com/' . setting('youtube');
$pageTitle = setting('masjid_name') . ' - ' . setting('tagline');
$metaDescription = setting('about');
$activeNav = 'home';
include __DIR__ . '/includes/layout_public_header.php';
?>
<section class="hero">
  <div class="container">
    <div class="row align-items-center g-4">
      <div class="col-lg-7">
        <div class="hero-eyebrow"><i class="bi bi-moon-stars"></i> Aplikasi Masjid Nusantara</div>
        <div class="hero-mosque-name mt-4"><span class="line"></span><?= e(setting('masjid_name')) ?></div>
        <h1>Rumah ibadah,<br><span class="gold">pusat dakwah,</span><br>keluarga jamaah.</h1>
        <p class="hero-copy"><?= e(setting('hero_text')) ?> Mari bersama memakmurkan masjid dengan ibadah yang khusyuk, ilmu yang bertumbuh, dan kepedulian yang nyata.</p>
        <div class="hero-address mt-3"><i class="bi bi-geo-alt mt-1"></i><span><?= e(setting('address')) ?>, <?= e(setting('city')) ?>, <?= e(setting('province')) ?></span></div>
        <div class="d-flex flex-wrap gap-2 mt-4">
          <a href="<?= base_url('jadwal-sholat.php') ?>" class="btn btn-gold"><i class="bi bi-clock me-2"></i>Jadwal Sholat</a>
          <a href="<?= base_url('donasi.php') ?>" class="btn btn-outline-light" style="border-color:rgba(255,255,255,.25);color:#fff"><i class="bi bi-heart me-2"></i>Salurkan Donasi</a>
        </div>
        <div class="hero-stats">
          <div class="hero-stat"><strong><?= number_format($jamaahCount, 0, ',', '.') ?>+</strong><span>Jamaah terdata</span></div>
          <div class="hero-stat"><strong><?= e(rupiah($cash)) ?></strong><span>Saldo kas & bank</span></div>
          <div class="hero-stat"><strong><?= (int) $upcomingCount ?></strong><span>Agenda mendatang</span></div>
        </div>
      </div>
      <div class="col-lg-5">
        <img src="<?= e(masjid_image_url()) ?>" alt="<?= e(has_custom_masjid_image() ? 'Foto ' : 'Ilustrasi ') . e(setting('masjid_name')) ?>" class="hero-illustration <?= has_custom_masjid_image() ? 'hero-photo' : '' ?>">
        <div class="countdown-card" id="prayerCountdown" data-prayers="<?= e(json_encode($countdownData, JSON_UNESCAPED_UNICODE)) ?>">
          <div class="d-flex justify-content-between align-items-start gap-3">
            <div>
              <div class="countdown-label">Waktu sholat berikutnya</div>
              <div class="countdown-name" id="nextPrayerName">—</div>
            </div>
            <span class="badge badge-soft-gold"><i class="bi bi-geo-alt me-1"></i><?= e(setting('city')) ?></span>
          </div>
          <div class="d-flex align-items-end justify-content-between gap-3 mt-2">
            <div>
              <div class="countdown-time" id="nextPrayerCountdown">00:00:00</div>
              <div class="countdown-meta"><span id="nextPrayerDate"></span></div>
            </div>
            <div class="text-end">
              <div class="countdown-label">Pukul</div>
              <div class="countdown-name" id="nextPrayerTime">--:--</div>
            </div>
          </div>
          <div class="countdown-actions d-flex gap-2 mt-3">
            <a href="<?= base_url('jadwal-sholat.php') ?>" class="btn btn-gold btn-sm flex-fill"><i class="bi bi-calendar3 me-1"></i>Jadwal</a>
            <a href="<?= base_url('arah-kiblat.php') ?>" class="btn btn-outline-light btn-sm flex-fill" style="border-color:rgba(255,255,255,.22)"><i class="bi bi-compass me-1"></i>Kiblat</a>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<div class="prayer-ribbon">
  <div class="container">
    <div class="prayer-ribbon-inner">
      <?php foreach ($mainPrayers as $key => $label): $isActive = $activePrayer === $label; ?>
        <div class="prayer-chip <?= $isActive ? 'active' : '' ?>">
          <span class="name"><?= e($label) ?></span>
          <span class="time"><?= e(isset($timings[$key]) ? substr($timings[$key], 0, 5) : '--:--') ?></span>
          <span style="font-size:.63rem;color:var(--amin-muted)"><?= $isActive ? 'Waktu sholat saat ini' : 'Waktu <?= e(strtolower($label)) ?>' ?></span>
        </div>
      <?php endforeach; ?>
      <div class="prayer-chip" style="background:#fbfaf4">
        <span class="name"><i class="bi bi-moon-stars me-1 text-gold"></i>Hijriah</span>
        <span class="time" style="font-size:.87rem"><?= e(hijri_label($prayer['date']['hijri'] ?? null) ?: '—') ?></span>
        <span style="font-size:.63rem;color:var(--amin-muted)"><?= e(tanggal_id(date('Y-m-d'))) ?></span>
      </div>
    </div>
  </div>
</div>

<section class="section-sm bg-cream">
  <div class="container">
    <div class="row g-3">
      <div class="col-md-6 col-lg-3">
        <div class="card-amin stat-card hover-lift">
          <div class="stat-icon green"><i class="bi bi-people"></i></div>
          <div class="stat-label">Jamaah Terdata</div>
          <div class="stat-value"><?= number_format($jamaahCount, 0, ',', '.') ?></div>
          <div class="stat-meta">Tumbuh bersama keluarga masjid</div>
        </div>
      </div>
      <div class="col-md-6 col-lg-3">
        <div class="card-amin stat-card hover-lift">
          <div class="stat-icon gold"><i class="bi bi-wallet2"></i></div>
          <div class="stat-label">Saldo Kas & Bank</div>
          <div class="stat-value" style="font-size:1.25rem"><?= e(rupiah($cash)) ?></div>
          <div class="stat-meta">Transparan dan dapat diaudit</div>
        </div>
      </div>
      <div class="col-md-6 col-lg-3">
        <div class="card-amin stat-card hover-lift">
          <div class="stat-icon blue"><i class="bi bi-heart"></i></div>
          <div class="stat-label">Donasi Bulan Ini</div>
          <div class="stat-value" style="font-size:1.25rem"><?= e(rupiah($monthDonationTotal)) ?></div>
          <div class="stat-meta">Dari jamaah yang terverifikasi</div>
        </div>
      </div>
      <div class="col-md-6 col-lg-3">
        <div class="card-amin stat-card hover-lift">
          <div class="stat-icon purple"><i class="bi bi-calendar-event"></i></div>
          <div class="stat-label">Agenda Mendatang</div>
          <div class="stat-value"><?= (int) $upcomingCount ?></div>
          <div class="stat-meta">Kajian dan kegiatan jamaah</div>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="section">
  <div class="container">
    <div class="row g-4 align-items-center">
      <div class="col-lg-6">
        <div class="eyebrow">Transparansi Keuangan</div>
        <h2 class="section-title">Amanah umat, dikelola dengan terbuka.</h2>
        <p class="section-desc">Setiap rupiah yang dititipkan jamaah dicatat dalam pembukuan yang rapi. Laporan pemasukan, pengeluaran, saldo dana ZISWAF, dan dana kurban dapat diakses secara terbuka.</p>
        <div class="d-flex gap-2 mt-3">
          <a href="<?= base_url('transparansi.php') ?>" class="btn btn-primary"><i class="bi bi-graph-up-arrow me-2"></i>Lihat Transparansi</a>
          <a href="<?= base_url('laporan-publik.php') ?>" class="btn btn-soft"><i class="bi bi-file-earmark-text me-2"></i>Laporan Publik</a>
        </div>
        <div class="row g-3 mt-4">
          <div class="col-6"><div class="card-amin p-3"><div class="stat-label">Pemasukan Bulan Ini</div><div class="fw-800 text-green" style="font-size:1.05rem"><?= e(rupiah($summary['income'])) ?></div></div></div>
          <div class="col-6"><div class="card-amin p-3"><div class="stat-label">Pengeluaran Bulan Ini</div><div class="fw-800" style="font-size:1.05rem;color:var(--amin-danger)"><?= e(rupiah($summary['expense'])) ?></div></div></div>
        </div>
      </div>
      <div class="col-lg-6">
        <div class="finance-panel">
          <div class="row g-3 position-relative" style="z-index:1">
            <div class="col-12">
              <div class="label">Saldo kas dan bank</div>
              <div class="amount"><?= e(rupiah($cash)) ?></div>
              <div class="sub">Per <?= e(tanggal_id(date('Y-m-d'))) ?></div>
            </div>
            <div class="col-6"><div class="finance-mini"><div class="v"><?= e(rupiah($ziswafFund)) ?></div><div class="l">Dana ZISWAF</div></div></div>
            <div class="col-6"><div class="finance-mini"><div class="v"><?= e(rupiah($qurbanFund)) ?></div><div class="l">Dana Kurban</div></div></div>
            <div class="col-12 mt-2">
              <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="label mb-0">Arus kas 6 bulan</span>
                <a href="<?= base_url('transparansi.php') ?>" class="small" style="color:var(--amin-gold-2)">Detail <i class="bi bi-arrow-right"></i></a>
              </div>
              <div style="height:130px;background:rgba(255,255,255,.96);border-radius:12px;padding:.55rem"><canvas id="homeFinanceChart"></canvas></div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="section-sm" style="background:#fff;border-top:1px solid var(--amin-border);border-bottom:1px solid var(--amin-border)">
  <div class="container">
    <div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-4">
      <div>
        <div class="eyebrow">Agenda Masjid</div>
        <h2 class="section-title mb-0">Kajian dan kegiatan mendatang</h2>
      </div>
      <a href="<?= base_url('kajian.php') ?>" class="btn btn-soft btn-sm">Semua Agenda <i class="bi bi-arrow-right ms-1"></i></a>
    </div>
    <div class="row g-4">
      <?php if ($events): foreach ($events as $event): ?>
        <div class="col-md-4">
          <article class="card-amin event-card hover-lift">
            <a href="<?= base_url('kajian.php?id=' . $event['id']) ?>" class="position-relative d-block">
              <?php if ($event['poster']): ?>
                <img src="<?= upload_url($event['poster']) ?>" class="event-poster" alt="<?= e($event['title']) ?>">
              <?php else: ?>
                <div class="poster-placeholder"><i class="bi bi-mosque"></i></div>
              <?php endif; ?>
              <div class="event-date-badge"><span class="d"><?= e(date('d', strtotime($event['event_date']))) ?></span><span class="m"><?= e(date('M', strtotime($event['event_date']))) ?></span></div>
            </a>
            <div class="event-card-body">
              <span class="badge badge-soft-gold mb-2"><?= e(event_category_label($event['category'])) ?></span>
              <h3 class="event-title"><a href="<?= base_url('kajian.php?id=' . $event['id']) ?>"><?= e($event['title']) ?></a></h3>
              <div class="event-meta">
                <span><i class="bi bi-person"></i><?= e($event['speaker'] ?: 'Panitia Masjid') ?></span>
                <span><i class="bi bi-clock"></i><?= e(jam_id($event['start_time'])) ?> WIB</span>
                <span><i class="bi bi-geo-alt"></i><?= e($event['location']) ?></span>
              </div>
            </div>
          </article>
        </div>
      <?php endforeach; else: ?>
        <div class="col-12"><div class="empty-state card-amin"><i class="bi bi-calendar-check"></i><p>Belum ada agenda mendatang.</p></div></div>
      <?php endif; ?>
    </div>
  </div>
</section>

<section class="section">
  <div class="container">
    <div class="row g-4">
      <div class="col-lg-7">
        <div class="eyebrow">Program Donasi</div>
        <h2 class="section-title">Bersama membangun masjid yang bermanfaat.</h2>
        <p class="section-desc mb-4">Salurkan donasi melalui rekening resmi masjid. Setiap donasi akan diverifikasi, dicatat, dan dilaporkan secara transparan.</p>
        <div class="row g-3">
          <div class="col-sm-6">
            <a class="program-card d-block hover-lift" href="<?= base_url('donasi.php?type=infak') ?>">
              <div class="program-icon" style="background:#e8f5ee;color:#178349"><i class="bi bi-hand-thumbs-up"></i></div>
              <h3>Infak & Sedekah</h3>
              <p>Dukung operasional masjid, dakwah, dan kegiatan sosial untuk jamaah.</p>
            </a>
          </div>
          <div class="col-sm-6">
            <a class="program-card d-block hover-lift" href="<?= base_url('ziswaf.php') ?>">
              <div class="program-icon" style="background:#fdf4dd;color:#947112"><i class="bi bi-cash-stack"></i></div>
              <h3>Zakat & Wakaf</h3>
              <p>Tunaikan zakat dan wakaf dengan pengelolaan amanah sesuai syariat.</p>
            </a>
          </div>
          <div class="col-sm-6">
            <a class="program-card d-block hover-lift" href="<?= base_url('donasi.php?type=pembangunan') ?>">
              <div class="program-icon" style="background:#e9f2f5;color:#24748a"><i class="bi bi-building"></i></div>
              <h3>Pembangunan Masjid</h3>
              <p>Bantu perawatan dan pengembangan fasilitas ibadah serta pendidikan.</p>
            </a>
          </div>
          <div class="col-sm-6">
            <a class="program-card d-block hover-lift" href="<?= base_url('kurban.php') ?>">
              <div class="program-icon" style="background:#f0edf8;color:#6b51a8"><i class="bi bi-piggy-bank"></i></div>
              <h3>Kurban Berkah</h3>
              <p>Daftar kurban bersama dan berbagi kebahagiaan dengan sesama.</p>
            </a>
          </div>
        </div>
      </div>
      <div class="col-lg-5">
        <div class="card-amin p-4 h-100">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h6 mb-0"><i class="bi bi-megaphone me-2 text-gold"></i>Papan Pengumuman</h2>
            <a href="<?= base_url('pengumuman.php') ?>" class="small fw-bold">Semua</a>
          </div>
          <?php foreach ($announcements as $announcement): ?>
            <div class="announce-item">
              <div class="announce-icon <?= e($announcement['category']) ?>"><i class="bi <?= $announcement['category'] === 'duka' ? 'bi-flower1' : ($announcement['category'] === 'laporan_kas' ? 'bi-file-earmark-bar-graph' : ($announcement['category'] === 'sosial' ? 'bi-people' : 'bi-info-circle')) ?>"></i></div>
              <div>
                <div class="announce-title"><a href="<?= base_url('pengumuman.php?id=' . $announcement['id']) ?>"><?= e($announcement['title']) ?></a></div>
                <div class="announce-meta"><?= e(announcement_category_label($announcement['category'])) ?> · <?= e(tanggal_id($announcement['published_at'])) ?><?= $announcement['is_pinned'] ? ' · <span class="text-gold fw-bold">Penting</span>' : '' ?></div>
              </div>
            </div>
          <?php endforeach; ?>
          <?php if (!$announcements): ?><div class="empty-state"><i class="bi bi-megaphone"></i><p>Belum ada pengumuman.</p></div><?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="section-sm" style="background:linear-gradient(135deg,#0a5c46,#073b2d);color:#fff;position:relative;overflow:hidden">
  <div class="container position-relative" style="z-index:1">
    <div class="row align-items-center g-4">
      <div class="col-lg-7">
        <div class="hero-eyebrow mb-3"><i class="bi bi-heart"></i> Donasi via Transfer</div>
        <h2 class="section-title text-white mb-2">Salurkan kebaikan, titipkan amanah.</h2>
        <p style="color:rgba(255,255,255,.6);max-width:560px">Transfer ke rekening resmi masjid, lalu unggah bukti transfer pada halaman donasi. Pengurus akan memverifikasi dan menerbitkan kwitansi digital.</p>
        <a href="<?= base_url('donasi.php') ?>" class="btn btn-gold mt-1"><i class="bi bi-send me-2"></i>Donasi Sekarang</a>
      </div>
      <div class="col-lg-5">
        <?php foreach ($banks as $index => $bank): ?>
          <div class="bank-card mb-2" style="background:rgba(255,255,255,.07);border-color:rgba(255,255,255,.12)">
            <div class="d-flex justify-content-between align-items-center gap-3">
              <div>
                <div class="bank-name" style="color:rgba(255,255,255,.45)"><?= e($bank['bank_name']) ?></div>
                <div class="bank-number text-white" style="font-size:.98rem"><?= e($bank['account_number']) ?></div>
                <div style="font-size:.7rem;color:rgba(255,255,255,.45)">a.n. <?= e($bank['account_holder']) ?></div>
              </div>
              <button type="button" class="copy-btn" style="color:var(--amin-gold-2)" data-copy="<?= e($bank['account_number']) ?>"><i class="bi bi-copy fs-6"></i></button>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>

<?php
$inlineScript = <<<JS
(function(){
  const el = document.getElementById('homeFinanceChart');
  if (!el || typeof Chart === 'undefined') return;
  new Chart(el, {
    type: 'bar',
    data: {
      labels: ['Pemasukan','Pengeluaran'],
      datasets: [{
        data: [{$summary['income']}, {$summary['expense']}],
        backgroundColor: ['#2b9a73','#d9b24c'],
        borderRadius: 6,
        barThickness: 34
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false }, tooltip: { callbacks: { label: function(c){ return 'Rp ' + Number(c.raw).toLocaleString('id-ID'); } } } },
      scales: {
        x: { grid: { display: false }, ticks: { color: '#6c7c75', font: { size: 10, family: 'Plus Jakarta Sans', weight: '700' } } },
        y: { display: false, beginAtZero: true }
      }
    }
  });
})();
JS;
?>
<script src="<?= asset_url('vendor/chartjs/chart.umd.min.js') ?>"></script>
<?php include __DIR__ . '/includes/layout_public_footer.php'; ?>
