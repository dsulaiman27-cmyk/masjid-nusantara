<?php
require_once __DIR__ . '/includes/bootstrap.php';

$month = (int) get('bulan', date('n'));
$year = (int) get('tahun', date('Y'));
if ($month < 1 || $month > 12) $month = (int) date('n');
if ($year < 2024 || $year > 2035) $year = (int) date('Y');

$calendar = prayer_month($year, $month);
$today = prayer_today();
$mainPrayers = ['Fajr' => 'Subuh', 'Dhuhr' => 'Dzuhur', 'Asr' => 'Ashar', 'Maghrib' => 'Maghrib', 'Isha' => 'Isya'];
$prev = strtotime('-1 month', strtotime(sprintf('%04d-%02d-01', $year, $month)));
$next = strtotime('+1 month', strtotime(sprintf('%04d-%02d-01', $year, $month)));
$dayNames = ['Sunday' => 'Ahad', 'Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'];

$pageTitle = 'Jadwal Sholat - ' . setting('masjid_name');
$metaDescription = 'Jadwal sholat harian dan bulanan ' . setting('masjid_name') . ', ' . setting('city') . '.';
$activeNav = 'prayer';
include __DIR__ . '/includes/layout_public_header.php';
?>
<section class="hero-small">
  <div class="container">
    <div class="breadcrumb-amin"><a href="<?= base_url() ?>">Beranda</a><span class="sep">/</span>Jadwal Sholat</div>
    <div class="row align-items-end g-3">
      <div class="col-lg-8">
        <h1>Jadwal Sholat</h1>
        <p>Waktu sholat untuk <?= e(setting('city')) ?>, <?= e(setting('province')) ?>. Dihitung dengan metode Kemenag dan disesuaikan dengan lokasi masjid.</p>
      </div>
      <div class="col-lg-4 text-lg-end">
        <span class="badge badge-soft-gold" style="font-size:.78rem"><i class="bi bi-geo-alt me-1"></i><?= e(setting('latitude')) ?>, <?= e(setting('longitude')) ?></span>
      </div>
    </div>
  </div>
</section>

<section class="section-sm">
  <div class="container">
    <div class="row g-4 mb-4">
      <div class="col-lg-8">
        <div class="card-amin p-4 h-100">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
              <div class="eyebrow mb-1">Hari Ini</div>
              <h2 class="h5 mb-0"><?= e(tanggal_id(date('Y-m-d'), true)) ?></h2>
              <div class="text-muted small mt-1"><?= e(hijri_label($today['date']['hijri'] ?? null)) ?: 'Kalender Hijriah' ?></div>
            </div>
            <span class="badge badge-soft-green"><i class="bi bi-broadcast me-1"></i><?= !empty($today['fallback']) ? 'Jadwal perkiraan' : 'Jadwal terbaru' ?></span>
          </div>
          <div class="row g-2">
            <?php foreach ($mainPrayers as $key => $label): ?>
              <div class="col">
                <div class="p-3 rounded-3 text-center" style="background:#f6faf7;border:1px solid #e6eee9">
                  <div class="text-muted fw-bold" style="font-size:.68rem;letter-spacing:.08em;text-transform:uppercase"><?= e($label) ?></div>
                  <div class="fw-800 mt-1" style="font-size:1.2rem;color:var(--amin-green)"><?= e(isset($today['timings'][$key]) ? substr($today['timings'][$key], 0, 5) : '--:--') ?></div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
          <div class="d-flex justify-content-between align-items-center mt-3 flex-wrap gap-2">
            <div class="text-muted small"><i class="bi bi-info-circle me-1"></i>Imsak <?= e(isset($today['timings']['Imsak']) ? substr($today['timings']['Imsak'], 0, 5) : '--:--') ?> · Terbit <?= e(isset($today['timings']['Sunrise']) ? substr($today['timings']['Sunrise'], 0, 5) : '--:--') ?></div>
            <a href="<?= base_url('arah-kiblat.php') ?>" class="btn btn-soft btn-sm"><i class="bi bi-compass me-1"></i>Arah Kiblat</a>
          </div>
        </div>
      </div>
      <div class="col-lg-4">
        <div class="card-amin p-4 h-100" style="background:linear-gradient(135deg,#0a5c46,#073b2d);border:0;color:#fff">
          <div class="hero-eyebrow mb-2"><i class="bi bi-info-circle"></i> Catatan</div>
          <h3 class="h6 text-white">Metode perhitungan</h3>
          <p style="color:rgba(255,255,255,.6);font-size:.82rem;line-height:1.7">Jadwal dihitung menggunakan metode Kementerian Agama Republik Indonesia (Kemenag) dengan koreksi waktu sesuai pengaturan masjid.</p>
          <div class="d-flex justify-content-between border-top border-white border-opacity-10 pt-3 mt-auto">
            <div><div class="text-white-50" style="font-size:.68rem">METODE</div><div class="fw-bold small">Kemenag</div></div>
            <div class="text-end"><div class="text-white-50" style="font-size:.68rem">ZONA</div><div class="fw-bold small">Asia/Jakarta</div></div>
          </div>
        </div>
      </div>
    </div>

    <div class="card-amin">
      <div class="card-header-amin flex-wrap gap-2">
        <div>
          <h2 class="h6 mb-1">Jadwal Bulanan</h2>
          <div class="text-muted small"><?= e(bulan_id($month)) ?> <?= $year ?></div>
        </div>
        <div class="d-flex align-items-center gap-2">
          <a href="<?= base_url('jadwal-sholat.php?bulan=' . date('n', $prev) . '&tahun=' . date('Y', $prev)) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-chevron-left"></i></a>
          <form method="get" class="d-flex gap-1">
            <select name="bulan" class="form-select form-select-sm" style="width:auto">
              <?php for ($m = 1; $m <= 12; $m++): ?><option value="<?= $m ?>" <?= selected($m, $month) ?>><?= e(bulan_id($m)) ?></option><?php endfor; ?>
            </select>
            <select name="tahun" class="form-select form-select-sm" style="width:auto">
              <?php for ($y = (int) date('Y') - 1; $y <= (int) date('Y') + 2; $y++): ?><option value="<?= $y ?>" <?= selected($y, $year) ?>><?= $y ?></option><?php endfor; ?>
            </select>
            <button class="btn btn-primary btn-sm" type="submit">Lihat</button>
          </form>
          <a href="<?= base_url('jadwal-sholat.php?bulan=' . date('n', $next) . '&tahun=' . date('Y', $next)) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-chevron-right"></i></a>
        </div>
      </div>
      <?php if (!empty($calendar['fallback'])): ?>
        <div class="alert alert-warning m-3 mb-0"><i class="bi bi-wifi-off me-2"></i>Jadwal bulanan tidak dapat dimuat. Menampilkan jadwal hari ini sebagai perkiraan.</div>
      <?php endif; ?>
      <div class="table-responsive">
        <table class="table table-amin prayer-table mb-0">
          <thead>
            <tr><th>Tanggal</th><th>Hijriah</th><th>Imsak</th><th>Subuh</th><th>Terbit</th><th>Dzuhur</th><th>Ashar</th><th>Maghrib</th><th>Isya</th></tr>
          </thead>
          <tbody>
            <?php if (!empty($calendar['days'])): foreach ($calendar['days'] as $day): ?>
              <?php
                $dt = DateTime::createFromFormat('d-m-Y', $day['date']);
                $iso = $dt ? $dt->format('Y-m-d') : '';
                $isToday = $iso === date('Y-m-d');
              ?>
              <tr class="<?= $isToday ? 'today' : '' ?>">
                <td><span class="fw-bold"><?= e($dt ? tanggal_id($iso, true) : $day['date']) ?></span></td>
                <td class="text-muted"><?= e(hijri_label($day['hijri'] ?? null)) ?></td>
                <?php foreach (['Imsak', 'Fajr', 'Sunrise', 'Dhuhr', 'Asr', 'Maghrib', 'Isha'] as $key): ?>
                  <td><?= e(isset($day['timings'][$key]) ? substr($day['timings'][$key], 0, 5) : '--:--') ?></td>
                <?php endforeach; ?>
              </tr>
            <?php endforeach; else: ?>
              <?php foreach ($mainPrayers as $key => $label): ?>
                <tr><td><?= e($label) ?></td><td colspan="8"><?= e(isset($today['timings'][$key]) ? substr($today['timings'][$key], 0, 6) : '--:--') ?></td></tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <p class="text-muted text-center mt-3 mb-0" style="font-size:.75rem"><i class="bi bi-info-circle me-1"></i>Jadwal dapat berbeda satu hingga dua menit dengan kondisi di lapangan. Ikuti jadwal adzan masjid setempat.</p>
  </div>
</section>
<?php include __DIR__ . '/includes/layout_public_footer.php'; ?>
