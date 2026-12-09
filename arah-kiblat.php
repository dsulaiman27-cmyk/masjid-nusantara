<?php
require_once __DIR__ . '/includes/bootstrap.php';

$lat = (float) setting('latitude', '-3.296700');
$lng = (float) setting('longitude', '102.861200');
$bearing = qibla_bearing($lat, $lng);
$cardinal = ['Utara', 'Timur Laut', 'Timur', 'Tenggara', 'Selatan', 'Barat Daya', 'Barat', 'Barat Laut'];
$direction = $cardinal[(int) round($bearing / 45) % 8];

function destination_point(float $lat, float $lng, float $bearing, float $km): array
{
    $r = 6371.0;
    $d = $km / $r;
    $brng = deg2rad($bearing);
    $lat1 = deg2rad($lat);
    $lng1 = deg2rad($lng);
    $lat2 = asin(sin($lat1) * cos($d) + cos($lat1) * sin($d) * cos($brng));
    $lng2 = $lng1 + atan2(sin($brng) * sin($d) * cos($lat1), cos($d) - sin($lat1) * sin($lat2));
    return [rad2deg($lat2), rad2deg($lng2)];
}
[$destLat, $destLng] = destination_point($lat, $lng, $bearing, 3);

$pageTitle = 'Arah Kiblat - ' . setting('masjid_name');
$metaDescription = 'Penunjuk arah kiblat digital dari ' . setting('masjid_name') . ', ' . setting('city') . '.';
$activeNav = 'qibla';
$pageStyles = [asset_url('vendor/leaflet/leaflet.css')];
$pageScripts = [asset_url('vendor/leaflet/leaflet.js')];
include __DIR__ . '/includes/layout_public_header.php';
?>
<section class="hero-small">
  <div class="container">
    <div class="breadcrumb-amin"><a href="<?= base_url() ?>">Beranda</a><span class="sep">/</span>Arah Kiblat</div>
    <h1>Arah Kiblat</h1>
    <p>Ketahui arah kiblat dari lokasi <?= e(setting('masjid_name')) ?>. Gunakan kompas perangkat atau arahkan pandangan sesuai bearing yang ditampilkan.</p>
  </div>
</section>

<section class="section-sm">
  <div class="container">
    <div class="row g-4">
      <div class="col-lg-5">
        <div class="card-amin p-4 text-center">
          <div class="eyebrow justify-content-center d-flex mb-2">Kompas Kiblat</div>
          <div class="compass mx-auto mb-4">
            <span class="n">U</span><span class="e">T</span><span class="s">S</span><span class="w">B</span>
            <div class="needle" id="qiblaNeedle" data-bearing="<?= e(number_format($bearing, 2, '.', '')) ?>"></div>
            <div class="kaaba"><i class="bi bi-building"></i></div>
          </div>
          <div class="qibla-angle"><?= e(number_format($bearing, 1, ',', '.')) ?>°</div>
          <div class="text-muted small mb-1">dari arah Utara searah jarum jam</div>
          <div class="fw-bold mb-3"><?= e($direction) ?></div>
          <button class="btn btn-primary w-100" id="enableCompass" type="button"><i class="bi bi-compass me-2"></i>Aktifkan Kompas</button>
          <div class="text-muted mt-2" id="qiblaStatus" style="font-size:.72rem;line-height:1.6">Kompas perangkat membutuhkan izin browser dan sensor magnetik.</div>
          <div class="text-muted mt-2" id="qiblaDegrees" style="font-size:.72rem"></div>
        </div>
      </div>
      <div class="col-lg-7">
        <div class="card-amin p-4 mb-4">
          <div class="eyebrow">Panduan</div>
          <h2 class="h5 mb-3">Cara menentukan arah kiblat</h2>
          <div class="row g-3">
            <div class="col-md-6">
              <div class="d-flex gap-3">
                <div class="icon-tile"><i class="bi bi-phone"></i></div>
                <div><div class="fw-bold small">Gunakan kompas</div><div class="text-muted" style="font-size:.8rem;line-height:1.65">Aktifkan kompas, letakkan perangkat mendatar, lalu putar hingga panah emas menunjuk ke atas.</div></div>
              </div>
            </div>
            <div class="col-md-6">
              <div class="d-flex gap-3">
                <div class="icon-tile gold"><i class="bi bi-compass"></i></div>
                <div><div class="fw-bold small">Ikuti bearing</div><div class="text-muted" style="font-size:.8rem;line-height:1.65">Arah kiblat berada pada <?= e(number_format($bearing, 1, ',', '.')) ?>° dari utara. Gunakan aplikasi kompas bila sensor tidak tersedia.</div></div>
              </div>
            </div>
            <div class="col-md-6">
              <div class="d-flex gap-3">
                <div class="icon-tile"><i class="bi bi-geo-alt"></i></div>
                <div><div class="fw-bold small">Koordinat masjid</div><div class="text-muted" style="font-size:.8rem;line-height:1.65"><?= e(setting('latitude')) ?>, <?= e(setting('longitude')) ?></div></div>
              </div>
            </div>
            <div class="col-md-6">
              <div class="d-flex gap-3">
                <div class="icon-tile gold"><i class="bi bi-building"></i></div>
                <div><div class="fw-bold small">Arah Ka'bah</div><div class="text-muted" style="font-size:.8rem;line-height:1.65">21,4225° LU / 39,8262° BT. Arah dihitung dengan rumus great-circle dari lokasi masjid.</div></div>
              </div>
            </div>
          </div>
        </div>
        <div class="card-amin overflow-hidden">
          <div class="card-header-amin"><h2 class="h6 mb-0">Peta Lokasi & Arah</h2><a href="https://www.openstreetmap.org/?mlat=<?= e($lat) ?>&mlon=<?= e($lng) ?>#map=16/<?= e($lat) ?>/<?= e($lng) ?>" target="_blank" rel="noopener" class="btn btn-soft btn-sm">Buka Peta</a></div>
          <div id="qiblaMap" style="height:330px;width:100%"></div>
        </div>
      </div>
    </div>
  </div>
</section>
<?php
$masjidNameEscaped = addslashes(setting('masjid_name'));
$inlineScript = <<<JS
(function(){
  var mapEl = document.getElementById('qiblaMap');
  if (mapEl && typeof L !== 'undefined') {
    var lat = {$lat}, lng = {$lng}, destLat = {$destLat}, destLng = {$destLng};
    var map = L.map('qiblaMap', {scrollWheelZoom: false}).setView([lat, lng], 14);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; OpenStreetMap'
    }).addTo(map);
    L.circleMarker([lat, lng], {radius: 8, color: '#073b2d', fillColor: '#c9a227', fillOpacity: 1, weight: 3}).addTo(map)
      .bindPopup('<strong>{$masjidNameEscaped}</strong><br>Lokasi masjid').openPopup();
    L.polyline([[lat, lng], [destLat, destLng]], {color: '#c9a227', weight: 4, dashArray: '8 8'}).addTo(map)
      .bindPopup('Arah menuju kiblat (sekitar 3 km dari masjid)');
    L.circleMarker([destLat, destLng], {radius: 5, color: '#0b5d46', fillColor: '#0b5d46', fillOpacity: 1}).addTo(map);
  }
})();
JS;
?>
<?php include __DIR__ . '/includes/layout_public_footer.php'; ?>


