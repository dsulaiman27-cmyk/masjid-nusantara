<?php
$footerPrayer = $GLOBALS['amin_layout_prayer'] ?? null;
$footerTimings = $footerPrayer['timings'] ?? [];
$mainPrayers = [
    'Fajr' => 'Subuh',
    'Dhuhr' => 'Dzuhur',
    'Asr' => 'Ashar',
    'Maghrib' => 'Maghrib',
    'Isha' => 'Isya',
];
?>
<footer class="footer">
  <div class="container">
    <div class="row g-4">
      <div class="col-lg-4 col-md-6">
        <a class="brand-lockup mb-3" href="<?= base_url() ?>">
          <img src="<?= e(masjid_logo_url()) ?>" alt="Logo <?= e(setting('masjid_name')) ?>" style="width:46px;height:46px">
          <span>
            <span class="brand-name d-block"><?= e(setting('masjid_name')) ?></span>
            <span class="brand-sub d-block">Aplikasi Masjid Nusantara</span>
          </span>
        </a>
        <p class="mb-2"><?= e(setting('tagline')) ?></p>
        <p class="mb-1"><i class="bi bi-geo-alt me-2 text-gold"></i><?= e(setting('address')) ?>, <?= e(setting('city')) ?></p>
        <p class="mb-1"><i class="bi bi-telephone me-2 text-gold"></i><?= e(setting('phone')) ?></p>
        <p class="mb-0"><i class="bi bi-envelope me-2 text-gold"></i><?= e(setting('email')) ?></p>
        <div class="social">
          <a href="https://instagram.com/<?= e(ltrim(setting('instagram'), '@')) ?>" target="_blank" rel="noopener" aria-label="Instagram"><i class="bi bi-instagram"></i></a>
          <a href="https://facebook.com/<?= e(setting('facebook')) ?>" target="_blank" rel="noopener" aria-label="Facebook"><i class="bi bi-facebook"></i></a>
          <a href="https://youtube.com/<?= e(setting('youtube')) ?>" target="_blank" rel="noopener" aria-label="YouTube"><i class="bi bi-youtube"></i></a>
          <a href="<?= e(wa_link(setting('whatsapp'), 'Assalamualaikum, saya ingin bertanya kepada pengurus masjid.')) ?>" target="_blank" rel="noopener" aria-label="WhatsApp"><i class="bi bi-whatsapp"></i></a>
        </div>
      </div>
      <div class="col-lg-2 col-md-6 col-6">
        <h5>Informasi</h5>
        <ul>
          <li><a href="<?= base_url('jadwal-sholat.php') ?>">Jadwal Sholat</a></li>
          <li><a href="<?= base_url('kajian.php') ?>">Kajian & Agenda</a></li>
          <li><a href="<?= base_url('pengumuman.php') ?>">Pengumuman</a></li>
          <li><a href="<?= base_url('transparansi.php') ?>">Transparansi</a></li>
          <li><a href="<?= base_url('tentang.php') ?>">Tentang Masjid</a></li>
        </ul>
      </div>
      <div class="col-lg-2 col-md-6 col-6">
        <h5>Layanan</h5>
        <ul>
          <li><a href="<?= base_url('donasi.php') ?>">Donasi Online</a></li>
          <li><a href="<?= base_url('ziswaf.php') ?>">ZISWAF</a></li>
          <li><a href="<?= base_url('kurban.php') ?>">Program Kurban</a></li>
          <li><a href="<?= base_url('layanan.php') ?>">Layanan Jenazah</a></li>
          <li><a href="<?= base_url('layanan.php') ?>">Halo Dai</a></li>
        </ul>
      </div>
      <div class="col-lg-4 col-md-6">
        <h5>Waktu Sholat Hari Ini</h5>
        <div class="row g-2">
          <?php foreach ($mainPrayers as $key => $label): ?>
            <div class="col-6 col-lg-4">
              <div class="prayer-mini">
                <div class="n"><?= e($label) ?></div>
                <div class="t"><?= e(isset($footerTimings[$key]) ? substr($footerTimings[$key], 0, 5) : '--:--') ?></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="mt-3">
          <a href="<?= base_url('jadwal-sholat.php') ?>" class="btn btn-gold btn-sm w-100"><i class="bi bi-calendar3 me-1"></i>Lihat Jadwal Lengkap</a>
        </div>
        <p class="mt-3 mb-0" style="font-size:.72rem"><i class="bi bi-info-circle me-1"></i>Jadwal berdasarkan metode Kemenag dan lokasi <?= e(setting('city')) ?>.</p>
      </div>
    </div>
    <div class="footer-bottom d-flex flex-wrap justify-content-between gap-2">
      <div style="line-height:1.3">
        <span>&copy; 2027 Masjid Nusantara v<?= APP_VERSION ?></span>
        <span class="d-block">UI/UX Design: M. Sukma Wijaya</span>
      </div>
      <span>Dibangun untuk kemakmuran masjid dan kemaslahatan jamaah.</span>
    </div>
  </div>
</footer>

<a class="whatsapp-float" href="<?= e(wa_link(setting('admin_whatsapp'), 'Assalamualaikum, saya ingin bertanya.')) ?>" target="_blank" rel="noopener" aria-label="Hubungi pengurus via WhatsApp">
  <i class="bi bi-whatsapp"></i>
</a>

<script src="<?= asset_url('vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= asset_url('js/app.js') ?>"></script>
<?php if (!empty($pageScripts)): foreach ($pageScripts as $script): ?><script src="<?= e($script) ?>"></script><?php endforeach; endif; ?>
<?php if (!empty($inlineScript)): ?><script><?= $inlineScript ?></script><?php endif; ?>
</body>
</html>
