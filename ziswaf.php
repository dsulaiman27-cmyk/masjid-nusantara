<?php
require_once __DIR__ . '/includes/bootstrap.php';

$ziswafBalance = restricted_fund_balance('2002');
$totalReceived = (float) db()->query("SELECT COALESCE(SUM(amount), 0) FROM ziswaf_records")->fetchColumn();
$totalDistributed = (float) db()->query("SELECT COALESCE(SUM(amount), 0) FROM ziswaf_distributions")->fetchColumn();

$typeLabels = ['zakat' => 'Zakat', 'infak' => 'Infak', 'sedekah' => 'Sedekah', 'wakaf' => 'Wakaf'];
$receivedByType = [];
$distByType = [];
foreach (db()->query("SELECT type, COUNT(*) jumlah, COALESCE(SUM(amount),0) total FROM ziswaf_records GROUP BY type")->fetchAll() as $row) {
    $receivedByType[$row['type']] = $row;
}
foreach (db()->query("SELECT type, COUNT(*) jumlah, COALESCE(SUM(amount),0) total FROM ziswaf_distributions GROUP BY type")->fetchAll() as $row) {
    $distByType[$row['type']] = $row;
}
$distributions = db()->query("SELECT * FROM ziswaf_distributions ORDER BY distribution_date DESC, id DESC LIMIT 10")->fetchAll();
$monthly = db()->query("SELECT DATE_FORMAT(received_date, '%Y-%m') ym, SUM(amount) total, COUNT(*) jumlah FROM ziswaf_records GROUP BY ym ORDER BY ym DESC LIMIT 6")->fetchAll();

$pageTitle = 'ZISWAF - ' . setting('masjid_name');
$metaDescription = 'Pengelolaan zakat, infak, sedekah, dan wakaf ' . setting('masjid_name') . ' beserta kalkulator zakat dan laporan penyaluran.';
$activeNav = 'ziswaf';
include __DIR__ . '/includes/layout_public_header.php';
?>
<section class="hero-small">
  <div class="container">
    <div class="breadcrumb-amin"><a href="<?= base_url() ?>">Beranda</a><span class="sep">/</span>ZISWAF</div>
    <h1>Zakat, Infak, Sedekah & Wakaf</h1>
    <p>Dana ZISWAF dikelola secara terpisah dari kas operasional masjid, disalurkan sesuai ketentuan syariat, dan dilaporkan kepada jamaah.</p>
  </div>
</section>

<section class="section-sm">
  <div class="container">
    <div class="row g-3 mb-4">
      <div class="col-md-4"><div class="card-amin stat-card"><div class="stat-icon green"><i class="bi bi-arrow-down-left"></i></div><div class="stat-label">Total Penerimaan</div><div class="stat-value" style="font-size:1.3rem"><?= e(rupiah($totalReceived)) ?></div><div class="stat-meta">Seluruh catatan ZISWAF</div></div></div>
      <div class="col-md-4"><div class="card-amin stat-card"><div class="stat-icon gold"><i class="bi bi-arrow-up-right"></i></div><div class="stat-label">Total Penyaluran</div><div class="stat-value" style="font-size:1.3rem"><?= e(rupiah($totalDistributed)) ?></div><div class="stat-meta">Kepada mustahik dan penerima manfaat</div></div></div>
      <div class="col-md-4"><div class="card-amin stat-card"><div class="stat-icon blue"><i class="bi bi-piggy-bank"></i></div><div class="stat-label">Saldo Dana ZISWAF</div><div class="stat-value" style="font-size:1.3rem"><?= e(rupiah($ziswafBalance)) ?></div><div class="stat-meta">Dana amanah yang tersedia</div></div></div>
    </div>

    <div class="row g-4 mb-4">
      <div class="col-lg-4">
        <div class="card-amin p-4 h-100">
          <div class="icon-tile mb-3"><i class="bi bi-cash-stack"></i></div>
          <h2 class="h5">Zakat</h2>
          <p class="text-muted small">Zakat maal, penghasilan, dan fitrah. Disalurkan kepada 8 asnaf sesuai ketentuan Al-Qur'an dan hadis.</p>
          <div class="d-flex justify-content-between py-2 border-top"><span class="text-muted small">Diterima</span><span class="fw-bold small"><?= e(rupiah($receivedByType['zakat']['total'] ?? 0)) ?></span></div>
          <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted small">Disalurkan</span><span class="fw-bold small"><?= e(rupiah($distByType['zakat']['total'] ?? 0)) ?></span></div>
          <a href="<?= base_url('donasi.php') ?>" class="btn btn-soft w-100 mt-3">Tunaikan Zakat <i class="bi bi-arrow-right ms-1"></i></a>
        </div>
      </div>
      <div class="col-lg-4">
        <div class="card-amin p-4 h-100">
          <div class="icon-tile gold mb-3"><i class="bi bi-heart"></i></div>
          <h2 class="h5">Infak & Sedekah</h2>
          <p class="text-muted small">Mendukung operasional masjid, santunan anak yatim, bantuan pendidikan, dan kepedulian sosial bagi jamaah.</p>
          <div class="d-flex justify-content-between py-2 border-top"><span class="text-muted small">Infak diterima</span><span class="fw-bold small"><?= e(rupiah($receivedByType['infak']['total'] ?? 0)) ?></span></div>
          <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted small">Sedekah diterima</span><span class="fw-bold small"><?= e(rupiah($receivedByType['sedekah']['total'] ?? 0)) ?></span></div>
          <a href="<?= base_url('donasi.php') ?>" class="btn btn-soft w-100 mt-3">Bersedekah <i class="bi bi-arrow-right ms-1"></i></a>
        </div>
      </div>
      <div class="col-lg-4">
        <div class="card-amin p-4 h-100">
          <div class="icon-tile blue mb-3"><i class="bi bi-bank"></i></div>
          <h2 class="h5">Wakaf</h2>
          <p class="text-muted small">Wakaf uang untuk pengembangan perpustakaan, sarana pendidikan, dan aset produktif umat yang manfaatnya berkelanjutan.</p>
          <div class="d-flex justify-content-between py-2 border-top"><span class="text-muted small">Wakaf diterima</span><span class="fw-bold small"><?= e(rupiah($receivedByType['wakaf']['total'] ?? 0)) ?></span></div>
          <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted small">Jumlah wakif</span><span class="fw-bold small"><?= e((string) ($receivedByType['wakaf']['jumlah'] ?? 0)) ?> orang</span></div>
          <a href="<?= base_url('donasi.php') ?>" class="btn btn-soft w-100 mt-3">Berwakaf <i class="bi bi-arrow-right ms-1"></i></a>
        </div>
      </div>
    </div>

    <div class="row g-4 mb-4">
      <div class="col-lg-6">
        <div class="card-amin p-4 h-100">
          <div class="eyebrow">Kalkulator</div>
          <h2 class="h5 mb-1">Hitung Zakat Maal</h2>
          <p class="text-muted small mb-3">Perkiraan zakat 2,5% dari harta simpanan yang telah mencapai nisab 85 gram emas dan tersimpan satu tahun.</p>
          <div id="zakatCalculator">
            <div class="mb-3">
              <label class="form-label">Total harta simpanan</label>
              <div class="input-group"><span class="input-group-text">Rp</span><input type="number" id="zakatHarta" class="form-control" min="0" step="10000" placeholder="100000000"></div>
            </div>
            <div class="mb-3">
              <label class="form-label">Harga emas per gram</label>
              <div class="input-group"><span class="input-group-text">Rp</span><input type="number" id="zakatHargaEmas" class="form-control" min="0" step="1000" value="1500000"></div>
            </div>
            <div class="text-muted small mb-3" id="zakatNisab">Nisab (85 gr emas): Rp 127.500.000</div>
            <button type="button" class="btn btn-primary w-100" id="hitungZakat"><i class="bi bi-calculator me-2"></i>Hitung Zakat</button>
            <div class="zakat-result mt-3" id="zakatHasil"><div class="label">Hasil perhitungan</div><div class="amount">Rp 0</div></div>
          </div>
          <p class="text-muted mt-3 mb-0" style="font-size:.72rem">Hasil bersifat perkiraan. Untuk perhitungan harta usaha, piutang, dan utang, silakan konsultasi dengan amil zakat masjid.</p>
        </div>
      </div>
      <div class="col-lg-6">
        <div class="card-amin h-100">
          <div class="card-header-amin"><h2 class="h6 mb-0">Penerimaan 6 Bulan Terakhir</h2><a href="<?= base_url('transparansi.php') ?>" class="btn btn-soft btn-sm">Laporan</a></div>
          <div class="p-4">
            <?php if ($monthly): foreach ($monthly as $m): $max = max(array_map(fn($r) => (float) $r['total'], $monthly)); $pct = $max > 0 ? ((float) $m['total'] / $max) * 100 : 0; ?>
              <div class="mb-3">
                <div class="d-flex justify-content-between mb-1"><span class="small fw-semibold"><?= e(bulan_id((int) date('n', strtotime($m['ym'] . '-01'))) . ' ' . date('Y', strtotime($m['ym'] . '-01'))) ?></span><span class="fw-bold small"><?= e(rupiah($m['total'])) ?></span></div>
                <div class="progress-thin"><div class="progress-bar" style="width:<?= e(number_format($pct, 1, '.', '')) ?>%"></div></div>
              </div>
            <?php endforeach; else: ?><div class="empty-state py-4"><i class="bi bi-graph-up"></i><p>Belum ada catatan penerimaan ZISWAF.</p></div><?php endif; ?>
            <div class="alert alert-info mb-0 mt-2" style="font-size:.76rem"><i class="bi bi-info-circle me-2"></i>Dana ZISWAF tidak digunakan untuk biaya operasional masjid dan dikelola pada akun dana amanah terpisah.</div>
          </div>
        </div>
      </div>
    </div>

    <div class="card-amin">
      <div class="card-header-amin"><div><h2 class="h6 mb-1">Penyaluran Terbaru</h2><div class="text-muted small">Laporan ringkas penyaluran dana ZISWAF</div></div><span class="badge badge-soft-gold"><?= e((string) count($distributions)) ?> penyaluran</span></div>
      <div class="table-responsive">
        <table class="table table-amin mb-0">
          <thead><tr><th>Tanggal</th><th>Jenis</th><th>Penerima Manfaat</th><th>Keterangan</th><th class="text-end">Nominal</th></tr></thead>
          <tbody>
            <?php if ($distributions): foreach ($distributions as $dist): ?>
              <tr>
                <td class="text-muted"><?= e(tanggal_id($dist['distribution_date'])) ?></td>
                <td><span class="badge badge-soft-green"><?= e($typeLabels[$dist['type']] ?? ucfirst($dist['type'])) ?></span></td>
                <td class="strong"><?= e($dist['recipient']) ?></td>
                <td class="text-muted small"><?= e(truncate_text($dist['description'] ?? '', 90)) ?></td>
                <td class="text-end fw-800"><?= e(rupiah($dist['amount'])) ?></td>
              </tr>
            <?php endforeach; else: ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-box-seam"></i><p>Belum ada penyaluran tercatat.</p></div></td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="row g-4 mt-2">
      <div class="col-lg-8">
        <div class="card-amin p-4">
          <h2 class="h5 mb-3">Prinsip Pengelolaan ZISWAF</h2>
          <div class="row g-3">
            <div class="col-md-6"><div class="d-flex gap-3"><div class="icon-tile"><i class="bi bi-shield-check"></i></div><div><div class="fw-bold small">Amanah & terpisah</div><div class="text-muted" style="font-size:.78rem;line-height:1.7">Dana disimpan pada akun dana amanah, terpisah dari kas operasional masjid.</div></div></div></div>
            <div class="col-md-6"><div class="d-flex gap-3"><div class="icon-tile gold"><i class="bi bi-people"></i></div><div><div class="fw-bold small">Tepat sasaran</div><div class="text-muted" style="font-size:.78rem;line-height:1.7">Penyaluran berdasarkan data mustahik dan kebutuhan yang terverifikasi.</div></div></div></div>
            <div class="col-md-6"><div class="d-flex gap-3"><div class="icon-tile"><i class="bi bi-file-earmark-check"></i></div><div><div class="fw-bold small">Tercatat rapi</div><div class="text-muted" style="font-size:.78rem;line-height:1.7">Setiap penerimaan dan penyaluran memiliki bukti serta nomor referensi.</div></div></div></div>
            <div class="col-md-6"><div class="d-flex gap-3"><div class="icon-tile gold"><i class="bi bi-megaphone"></i></div><div><div class="fw-bold small">Dilaporkan terbuka</div><div class="text-muted" style="font-size:.78rem;line-height:1.7">Ringkasan penerimaan dan penyaluran dipublikasikan secara berkala.</div></div></div></div>
          </div>
        </div>
      </div>
      <div class="col-lg-4">
        <div class="card-amin p-4 h-100" style="background:linear-gradient(160deg,#073b2d,#0b5d46);color:#fff">
          <div class="eyebrow" style="color:var(--amin-gold)">Ayat Pilihan</div>
          <p class="mb-3" style="font-size:.9rem;line-height:1.9;color:rgba(255,255,255,.9)">"Ambillah zakat dari harta mereka, guna membersihkan dan menyucikan mereka..."</p>
          <div class="fw-bold mb-3" style="font-size:.76rem;color:var(--amin-gold)">QS. At-Taubah: 103</div>
          <a href="<?= base_url('donasi.php') ?>" class="btn btn-gold w-100"><i class="bi bi-heart me-2"></i>Tunaikan Sekarang</a>
        </div>
      </div>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/layout_public_footer.php'; ?>
