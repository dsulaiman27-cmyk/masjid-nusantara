<?php
require_once __DIR__ . '/includes/bootstrap.php';

$missions = array_values(array_filter(array_map('trim', explode('|', (string) setting('mission', '')))));
$lat = (float) setting('latitude', '-3.296700');
$lng = (float) setting('longitude', '102.861200');

$pageTitle = 'Tentang Kami - ' . setting('masjid_name');
$metaDescription = 'Sejarah, visi, misi, dan fasilitas ' . setting('masjid_name') . ' di ' . setting('city') . '.';
$activeNav = 'about';
include __DIR__ . '/includes/layout_public_header.php';
?>
<section class="hero-small">
  <div class="container">
    <div class="breadcrumb-amin"><a href="<?= base_url() ?>">Beranda</a><span class="sep">/</span>Tentang Kami</div>
    <h1>Tentang <?= e(setting('masjid_name')) ?></h1>
    <p>Rumah ibadah, pusat dakwah, dan keluarga bagi seluruh jamaah di <?= e(setting('city')) ?>. Berdiri sejak <?= e(setting('founded_year', '1987')) ?> dengan semangat memakmurkan masjid dan menyejahterakan umat.</p>
  </div>
</section>

<section class="section-sm">
  <div class="container">
    <div class="row g-4 align-items-center mb-5">
      <div class="col-lg-6">
        <img src="<?= e(masjid_image_url()) ?>" alt="<?= e(has_custom_masjid_image() ? 'Foto ' : 'Ilustrasi ') . e(setting('masjid_name')) ?>" class="w-100 <?= has_custom_masjid_image() ? 'about-photo' : '' ?>" style="<?= has_custom_masjid_image() ? 'border-radius:18px;object-fit:cover;aspect-ratio:4/3;' : 'border-radius:18px;background:linear-gradient(160deg,#f4f8f5,#eaf3ed);padding:16px;' ?>">
      </div>
      <div class="col-lg-6">
        <div class="eyebrow">Profil Masjid</div>
        <h2 class="h3 mb-3">Masjid yang tumbuh bersama jamaah</h2>
        <p class="text-muted" style="line-height:1.9"><?= nl2br(e(setting('about'))) ?></p>
        <div class="row g-3 mt-2">
          <div class="col-6"><div class="p-3 rounded-3" style="background:#f7faf8"><div class="fw-800 text-green" style="font-size:1.3rem"><?= e(setting('founded_year', '1987')) ?></div><div class="text-muted" style="font-size:.74rem">Tahun berdiri</div></div></div>
          <div class="col-6"><div class="p-3 rounded-3" style="background:#faf7ec"><div class="fw-800" style="font-size:1.3rem;color:#8a6d16"><?= e(setting('capacity', '450')) ?></div><div class="text-muted" style="font-size:.74rem">Kapasitas jamaah</div></div></div>
          <div class="col-6"><div class="p-3 rounded-3" style="background:#faf7ec"><div class="fw-800" style="font-size:1.3rem;color:#8a6d16"><?= e(setting('land_area', '-')) ?></div><div class="text-muted" style="font-size:.74rem">Luas lahan</div></div></div>
          <div class="col-6"><div class="p-3 rounded-3" style="background:#f7faf8"><div class="fw-800 text-green" style="font-size:1.3rem"><?= e(setting('city')) ?></div><div class="text-muted" style="font-size:.74rem">Lokasi masjid</div></div></div>
        </div>
      </div>
    </div>

    <div class="row g-4 mb-5">
      <div class="col-lg-5">
        <div class="card-amin p-4 h-100" style="background:linear-gradient(160deg,#073b2d,#0b5d46);color:#fff">
          <div class="eyebrow" style="color:var(--amin-gold)">Visi</div>
          <h2 class="h5" style="color:#fff;line-height:1.6"><?= e(setting('vision')) ?></h2>
          <div style="height:1px;background:rgba(255,255,255,.15);margin:18px 0"></div>
          <p class="mb-0" style="color:rgba(255,255,255,.75);font-size:.84rem;line-height:1.85">Visi ini menjadi arah pengelolaan masjid dalam ibadah, dakwah, pendidikan, sosial, dan pemberdayaan ekonomi jamaah.</p>
        </div>
      </div>
      <div class="col-lg-7">
        <div class="card-amin p-4 h-100">
          <div class="eyebrow">Misi</div>
          <h2 class="h5 mb-3">Langkah mewujudkan visi</h2>
          <div class="row g-3">
            <?php foreach ($missions as $i => $mission): ?>
              <div class="col-md-6">
                <div class="d-flex gap-3">
                  <div class="timeline-dot" style="flex-shrink:0"><?= $i + 1 ?></div>
                  <div class="text-muted" style="font-size:.82rem;line-height:1.75"><?= e($mission) ?></div>
                </div>
              </div>
            <?php endforeach; ?>
            <?php if (!$missions): ?><div class="col-12 text-muted small">Misi masjid belum diisi.</div><?php endif; ?>
          </div>
        </div>
      </div>
    </div>

    <div class="mb-5">
      <div class="text-center mb-4"><div class="eyebrow justify-content-center d-flex">Perjalanan</div><h2 class="h3">Sejarah singkat masjid</h2></div>
      <div class="row g-3">
        <div class="col-md-6 col-lg-3"><div class="card-amin h-100 p-4"><div class="fw-800 text-gold mb-1" style="font-size:1.05rem"><?= e(setting('founded_year', '1987')) ?></div><div class="fw-bold small mb-1">Berdiri</div><p class="text-muted mb-0" style="font-size:.76rem;line-height:1.7">Masjid dibangun atas gotong royong warga dan mulai digunakan untuk ibadah berjamaah.</p></div></div>
        <div class="col-md-6 col-lg-3"><div class="card-amin h-100 p-4"><div class="fw-800 text-gold mb-1" style="font-size:1.05rem">2005</div><div class="fw-bold small mb-1">Pengembangan</div><p class="text-muted mb-0" style="font-size:.76rem;line-height:1.7">Perluasan ruang utama dan penataan area serambi untuk kenyamanan jamaah.</p></div></div>
        <div class="col-md-6 col-lg-3"><div class="card-amin h-100 p-4"><div class="fw-800 text-gold mb-1" style="font-size:1.05rem">2016</div><div class="fw-bold small mb-1">Pendidikan</div><p class="text-muted mb-0" style="font-size:.76rem;line-height:1.7">Pembentukan majelis kajian, perpustakaan, dan pembinaan remaja masjid.</p></div></div>
        <div class="col-md-6 col-lg-3"><div class="card-amin h-100 p-4"><div class="fw-800 text-gold mb-1" style="font-size:1.05rem">Kini</div><div class="fw-bold small mb-1">Digitalisasi</div><p class="text-muted mb-0" style="font-size:.76rem;line-height:1.7">Layanan jamaah, laporan keuangan, dan donasi dikelola secara digital dan transparan.</p></div></div>
      </div>
    </div>

    <div class="card-amin p-4 p-md-5 mb-4">
      <div class="row g-4 align-items-center">
        <div class="col-lg-4"><div class="eyebrow">Fasilitas</div><h2 class="h4 mb-2">Sarana untuk jamaah</h2><p class="text-muted small mb-0">Masjid terus merawat dan melengkapi fasilitas agar ibadah dan kegiatan jamaah berjalan nyaman.</p></div>
        <div class="col-lg-8">
          <div class="row g-3">
            <?php $facilities = [['Ruang Ibadah Utama', 'bi-mosque'], ['Aula Kegiatan', 'bi-building'], ['Perpustakaan', 'bi-book'], ['Area Parkir', 'bi-p-square'], ['Ruang Wudhu', 'bi-droplet'], ['Pos Layanan Jenazah', 'bi-heart-pulse'], ['Taman & Serambi', 'bi-tree'], ['CCTV & Keamanan', 'bi-shield-check']]; ?>
            <?php foreach ($facilities as $facility): ?>
              <div class="col-6 col-md-3"><div class="text-center p-2"><div class="icon-tile mx-auto mb-2"><i class="bi <?= e($facility[1]) ?>"></i></div><div class="fw-semibold" style="font-size:.74rem"><?= e($facility[0]) ?></div></div></div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>

    <div class="card-amin overflow-hidden">
      <div class="card-header-amin"><div><h2 class="h6 mb-1">Lokasi Masjid</h2><div class="text-muted small"><?= e(setting('address')) ?>, <?= e(setting('city')) ?></div></div><a href="https://www.openstreetmap.org/?mlat=<?= e($lat) ?>&mlon=<?= e($lng) ?>#map=16/<?= e($lat) ?>/<?= e($lng) ?>" target="_blank" rel="noopener" class="btn btn-soft btn-sm">Buka Peta</a></div>
      <div id="aboutMap" style="height:320px;width:100%"></div>
    </div>

    <div class="row g-3 mt-2">
      <div class="col-md-4"><a href="<?= base_url('jadwal-sholat.php') ?>" class="card-amin p-4 d-flex align-items-center gap-3 text-decoration-none h-100"><div class="icon-tile"><i class="bi bi-clock"></i></div><div><div class="fw-bold small" style="color:var(--amin-ink)">Jadwal Sholat</div><div class="text-muted" style="font-size:.72rem">Waktu sholat hari ini</div></div></a></div>
      <div class="col-md-4"><a href="<?= base_url('kajian.php') ?>" class="card-amin p-4 d-flex align-items-center gap-3 text-decoration-none h-100"><div class="icon-tile gold"><i class="bi bi-calendar-event"></i></div><div><div class="fw-bold small" style="color:var(--amin-ink)">Kajian & Agenda</div><div class="text-muted" style="font-size:.72rem">Jadwal kegiatan terdekat</div></div></a></div>
      <div class="col-md-4"><a href="<?= base_url('layanan.php') ?>" class="card-amin p-4 d-flex align-items-center gap-3 text-decoration-none h-100"><div class="icon-tile"><i class="bi bi-people"></i></div><div><div class="fw-bold small" style="color:var(--amin-ink)">Layanan Jamaah</div><div class="text-muted" style="font-size:.72rem">Ajukan kebutuhan Anda</div></div></a></div>
    </div>
  </div>
</section>
<?php
$masjidNameJs = json_encode(setting('masjid_name'), JSON_UNESCAPED_UNICODE);
$addressJs = json_encode(setting('address'), JSON_UNESCAPED_UNICODE);
$inlineScript = <<<JS
(function(){
  var el = document.getElementById('aboutMap');
  if (el && typeof L !== 'undefined') {
    var map = L.map('aboutMap', {scrollWheelZoom:false}).setView([{$lat}, {$lng}], 15);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom:19, attribution:'&copy; OpenStreetMap'}).addTo(map);
    L.circleMarker([{$lat}, {$lng}], {radius:9, color:'#073b2d', fillColor:'#c9a227', fillOpacity:1, weight:3}).addTo(map).bindPopup('<strong>' + {$masjidNameJs} + '</strong><br>' + {$addressJs}).openPopup();
  }
})();
JS;
?>
<?php include __DIR__ . '/includes/layout_public_footer.php'; ?>
