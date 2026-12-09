<?php
require_once __DIR__ . '/includes/bootstrap.php';

$receiptNo = trim((string) get('no', ''));
$stmt = db()->prepare('SELECT d.*, b.bank_name, b.account_number, b.account_holder FROM donations d LEFT JOIN bank_accounts b ON b.id = d.bank_account_id WHERE d.receipt_no = ? LIMIT 1');
$stmt->execute([$receiptNo]);
$donation = $stmt->fetch();
if (!$donation) {
    flash('warning', 'Data konfirmasi donasi tidak ditemukan.');
    redirect('donasi.php');
}
$displayName = $donation['is_anonymous'] ? 'Hamba Allah' : $donation['donor_name'];
$statusMap = [
    'pending' => ['Menunggu Verifikasi', 'warning', 'bi-hourglass-split'],
    'verified' => ['Donasi Terverifikasi', 'success', 'bi-check-circle'],
    'rejected' => ['Perlu Konfirmasi Ulang', 'danger', 'bi-exclamation-circle'],
];
[$statusText, $statusColor, $statusIcon] = $statusMap[$donation['status']] ?? $statusMap['pending'];

$pageTitle = 'Konfirmasi Donasi ' . $donation['receipt_no'] . ' - ' . setting('masjid_name');
$metaDescription = 'Status konfirmasi donasi ' . $donation['receipt_no'] . '.';
$activeNav = 'donation';
include __DIR__ . '/includes/layout_public_header.php';
?>
<section class="hero-small">
  <div class="container">
    <div class="breadcrumb-amin"><a href="<?= base_url() ?>">Beranda</a><span class="sep">/</span><a href="<?= base_url('donasi.php') ?>">Donasi</a><span class="sep">/</span>Konfirmasi</div>
    <h1>Konfirmasi Donasi</h1>
    <p>Simpan halaman ini atau catat nomor konfirmasi untuk pengecekan status donasi Anda.</p>
  </div>
</section>

<section class="section-sm">
  <div class="container">
    <div class="row g-4 justify-content-center">
      <div class="col-lg-8">
        <div class="card-amin p-4 p-md-5 text-center mb-4">
          <div class="mx-auto mb-3 d-flex align-items-center justify-content-center" style="width:78px;height:78px;border-radius:50%;background:<?= $donation['status'] === 'verified' ? '#e7f6ee' : ($donation['status'] === 'rejected' ? '#fdecea' : '#fff8e1') ?>">
            <i class="bi <?= e($statusIcon) ?>" style="font-size:2.2rem;color:<?= $donation['status'] === 'verified' ? '#178349' : ($donation['status'] === 'rejected' ? '#b34739' : '#b3871a') ?>"></i>
          </div>
          <span class="badge badge-soft-<?= e($statusColor) ?> mb-2"><?= e($statusText) ?></span>
          <h2 class="h4 mb-2">Terima kasih, <?= e($displayName) ?></h2>
          <?php if ($donation['status'] === 'pending'): ?>
            <p class="text-muted mb-0">Konfirmasi donasi Anda telah kami terima. Bendahara akan memverifikasi bukti transfer maksimal 1x24 jam kerja.</p>
          <?php elseif ($donation['status'] === 'verified'): ?>
            <p class="text-muted mb-0">Alhamdulillah, donasi Anda telah diverifikasi dan tercatat dalam laporan keuangan masjid. Semoga menjadi amal jariyah.</p>
          <?php else: ?>
            <p class="text-muted mb-0">Bukti transfer belum dapat diverifikasi. Silakan hubungi sekretariat masjid dengan menyertakan nomor konfirmasi di bawah.</p>
          <?php endif; ?>
        </div>

        <div class="card-amin mb-4">
          <div class="card-header-amin"><h2 class="h6 mb-0">Rincian Konfirmasi</h2><span class="badge badge-soft-gold"><?= e($donation['receipt_no']) ?></span></div>
          <div class="table-responsive">
            <table class="table table-amin mb-0">
              <tbody>
                <tr><td class="text-muted" style="width:40%">Nomor konfirmasi</td><td class="fw-bold"><?= e($donation['receipt_no']) ?></td></tr>
                <tr><td class="text-muted">Nama donatur</td><td class="fw-bold"><?= e($displayName) ?></td></tr>
                <tr><td class="text-muted">Program</td><td class="fw-bold"><?= e(donation_type_label($donation['donation_type'])) ?></td></tr>
                <tr><td class="text-muted">Nominal</td><td class="fw-800 text-green" style="font-size:1.15rem"><?= e(rupiah($donation['amount'])) ?></td></tr>
                <tr><td class="text-muted">Tanggal transfer</td><td><?= e(tanggal_id($donation['transfer_date'])) ?></td></tr>
                <tr><td class="text-muted">Rekening tujuan</td><td><?= e($donation['bank_name'] ?: '-') ?><?php if ($donation['account_number']): ?><div class="small text-muted"><?= e($donation['account_number']) ?> a.n. <?= e($donation['account_holder']) ?></div><?php endif; ?></td></tr>
                <tr><td class="text-muted">Status</td><td><span class="badge badge-soft-<?= e($statusColor) ?>"><?= e($statusText) ?></span></td></tr>
                <?php if ($donation['notes']): ?><tr><td class="text-muted">Catatan</td><td><?= e($donation['notes']) ?></td></tr><?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>

        <div class="d-flex flex-wrap gap-2">
          <?php if ($donation['status'] === 'verified'): ?>
            <a href="<?= base_url('donasi-kwitansi.php?no=' . urlencode($donation['receipt_no'])) ?>" class="btn btn-primary"><i class="bi bi-receipt me-2"></i>Lihat Kwitansi</a>
          <?php endif; ?>
          <a href="<?= e(wa_link(setting('whatsapp'), 'Assalamualaikum, saya ingin menanyakan status konfirmasi donasi dengan nomor ' . $donation['receipt_no'] . '.')) ?>" target="_blank" rel="noopener" class="btn btn-soft"><i class="bi bi-whatsapp me-2"></i>Konfirmasi ke Bendahara</a>
          <a href="<?= base_url('donasi.php') ?>" class="btn btn-outline-secondary ms-auto"><i class="bi bi-plus-circle me-1"></i>Donasi Lagi</a>
        </div>
      </div>

      <div class="col-lg-4">
        <div class="card-amin p-4 mb-4">
          <h2 class="h6 mb-3">Langkah Berikutnya</h2>
          <div class="timeline">
            <div class="timeline-item <?= $donation['status'] !== 'pending' ? 'done' : '' ?>"><div class="timeline-dot"><i class="bi bi-check"></i></div><div><div class="fw-bold small">Konfirmasi diterima</div><div class="text-muted" style="font-size:.74rem">Data dan bukti transfer tersimpan.</div></div></div>
            <div class="timeline-item <?= $donation['status'] === 'verified' ? 'done' : '' ?>"><div class="timeline-dot">2</div><div><div class="fw-bold small">Verifikasi bendahara</div><div class="text-muted" style="font-size:.74rem">Pengecekan mutasi rekening masjid.</div></div></div>
            <div class="timeline-item <?= $donation['status'] === 'verified' ? 'done' : '' ?>"><div class="timeline-dot">3</div><div><div class="fw-bold small">Tercatat & dilaporkan</div><div class="text-muted" style="font-size:.74rem">Masuk jurnal dan laporan transparansi.</div></div></div>
          </div>
        </div>
        <div class="card-amin p-4">
          <h2 class="h6 mb-2">Simpan Informasi</h2>
          <p class="text-muted small">Tautan halaman ini dapat dibuka kembali kapan saja menggunakan nomor konfirmasi.</p>
          <button type="button" class="btn btn-soft w-100 copy-btn" data-copy="<?= e($donation['receipt_no']) ?>"><i class="bi bi-copy me-2"></i>Salin Nomor Konfirmasi</button>
          <a href="<?= base_url('transparansi.php') ?>" class="btn btn-gold w-100 mt-2"><i class="bi bi-file-earmark-bar-graph me-2"></i>Lihat Laporan Publik</a>
        </div>
      </div>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/layout_public_footer.php'; ?>

