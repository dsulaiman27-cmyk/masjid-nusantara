<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();

$canManage = is_admin_role() || (auth_user()['role'] ?? '') === 'bendahara';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $donationId = (int) post('donation_id');
    $action = (string) post('action');
    $reason = trim((string) post('reason'));

    if (!$canManage) {
        flash('danger', 'Verifikasi donasi hanya dapat dilakukan administrator atau bendahara.');
        redirect('admin/donasi.php');
    }

    $stmt = db()->prepare('SELECT * FROM donations WHERE id = ? LIMIT 1');
    $stmt->execute([$donationId]);
    $donation = $stmt->fetch();
    if (!$donation) {
        flash('warning', 'Donasi tidak ditemukan.');
        redirect('admin/donasi.php');
    }

    if ($action === 'verify') {
        try {
            if (verify_donation($donationId, (int) auth_user()['id'])) {
                log_activity('donation_verify', 'donasi', 'Verifikasi donasi ' . $donation['receipt_no']);
                flash('success', 'Donasi ' . $donation['receipt_no'] . ' berhasil diverifikasi dan dicatat ke jurnal.');
            } else {
                flash('warning', 'Donasi tidak dapat diverifikasi. Mungkin sudah diverifikasi sebelumnya.');
            }
        } catch (Throwable $e) {
            flash('danger', 'Verifikasi gagal: ' . $e->getMessage());
        }
        redirect('admin/donasi.php?view=' . $donationId);
    }

    if ($action === 'reject') {
        if ($reason === '') {
            flash('danger', 'Alasan penolakan wajib diisi.');
            redirect('admin/donasi.php?view=' . $donationId);
        }
        $newNotes = trim((string) $donation['notes']);
        $newNotes = ($newNotes !== '' ? $newNotes . "\n" : '') . 'Ditolak: ' . $reason;
        $stmt = db()->prepare("UPDATE donations SET status = 'rejected', notes = ? WHERE id = ? AND status = 'pending'");
        $stmt->execute([$newNotes, $donationId]);
        log_activity('donation_reject', 'donasi', 'Tolak donasi ' . $donation['receipt_no'] . ': ' . $reason);
        flash('success', 'Donasi ' . $donation['receipt_no'] . ' ditandai ditolak.');
        redirect('admin/donasi.php?view=' . $donationId);
    }
}

$viewId = (int) get('view', 0);
$viewDonation = null;
if ($viewId > 0) {
    $stmt = db()->prepare('SELECT d.*, b.bank_name, b.account_number, b.account_holder, u.name verifier_name FROM donations d LEFT JOIN bank_accounts b ON b.id = d.bank_account_id LEFT JOIN users u ON u.id = d.verified_by WHERE d.id = ? LIMIT 1');
    $stmt->execute([$viewId]);
    $viewDonation = $stmt->fetch();
    if (!$viewDonation) {
        flash('warning', 'Donasi tidak ditemukan.');
        redirect('admin/donasi.php');
    }
}

$status = (string) get('status', '');
$type = (string) get('type', '');
$search = trim((string) get('q', ''));
$bulan = (string) get('bulan', '');
$where = [];
$params = [];
if (in_array($status, ['pending', 'verified', 'rejected'], true)) {
    $where[] = 'd.status = ?';
    $params[] = $status;
}
if ($type !== '') {
    $where[] = 'd.donation_type = ?';
    $params[] = $type;
}
if ($bulan !== '' && preg_match('/^\d{4}-\d{2}$/', $bulan)) {
    $where[] = 'd.transfer_date BETWEEN ? AND ?';
    $params[] = $bulan . '-01';
    $params[] = date('Y-m-t', strtotime($bulan . '-01'));
}
if ($search !== '') {
    $where[] = '(d.donor_name LIKE ? OR d.receipt_no LIKE ? OR d.donor_phone LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
$sql = 'SELECT d.*, b.bank_name FROM donations d LEFT JOIN bank_accounts b ON b.id = d.bank_account_id'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
    . ' ORDER BY CASE d.status WHEN "pending" THEN 0 WHEN "verified" THEN 1 ELSE 2 END, d.transfer_date DESC, d.id DESC LIMIT 200';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$donations = $stmt->fetchAll();

$pendingCount = (int) db()->query("SELECT COUNT(*) FROM donations WHERE status = 'pending'")->fetchColumn();
$verifiedMonth = (float) db()->query("SELECT COALESCE(SUM(amount), 0) FROM donations WHERE status = 'verified' AND transfer_date BETWEEN '" . date('Y-m-01') . "' AND '" . date('Y-m-t') . "'")->fetchColumn();
$rejectedCount = (int) db()->query("SELECT COUNT(*) FROM donations WHERE status = 'rejected'")->fetchColumn();
$totalVerified = (float) db()->query("SELECT COALESCE(SUM(amount), 0) FROM donations WHERE status = 'verified'")->fetchColumn();

$pageTitle = $viewDonation ? 'Detail Donasi' : 'Verifikasi Donasi';
$pageSubtitle = $viewDonation ? $viewDonation['receipt_no'] : 'Konfirmasi transfer dan bukti donasi jamaah';
$activeNav = 'donations';
include __DIR__ . '/../includes/layout_admin_header.php';
?>
<?php if ($viewDonation): ?>
  <div class="page-heading">
    <div><a href="<?= base_url('admin/donasi.php') ?>" class="small text-muted text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Kembali ke daftar</a><h1 class="mt-1">Detail Donasi</h1><p><?= e($viewDonation['receipt_no']) ?></p></div>
    <span class="badge badge-soft-<?= $viewDonation['status'] === 'verified' ? 'success' : ($viewDonation['status'] === 'rejected' ? 'danger' : 'warning') ?>" style="font-size:.8rem;padding:.55rem .8rem"><?= e(ucfirst($viewDonation['status'])) ?></span>
  </div>
  <div class="row g-3">
    <div class="col-lg-7">
      <div class="card-amin p-4 mb-3">
        <h2 class="h6 mb-3">Data Donatur</h2>
        <div class="row g-3">
          <div class="col-sm-6"><div class="text-muted small">Nama</div><div class="fw-bold"><?= e($viewDonation['donor_name']) ?> <?php if ($viewDonation['is_anonymous']): ?><span class="badge badge-soft-secondary ms-1">Anonim</span><?php endif; ?></div></div>
          <div class="col-sm-6"><div class="text-muted small">WhatsApp</div><div class="fw-semibold"><?= e($viewDonation['donor_phone'] ?: '-') ?></div></div>
          <div class="col-sm-6"><div class="text-muted small">Email</div><div class="fw-semibold"><?= e($viewDonation['donor_email'] ?: '-') ?></div></div>
          <div class="col-sm-6"><div class="text-muted small">Program</div><div><span class="badge badge-soft-gold"><?= e(donation_type_label($viewDonation['donation_type'])) ?></span></div></div>
          <div class="col-sm-6"><div class="text-muted small">Nominal</div><div class="fw-800 text-green" style="font-size:1.3rem"><?= e(rupiah($viewDonation['amount'])) ?></div></div>
          <div class="col-sm-6"><div class="text-muted small">Tanggal Transfer</div><div class="fw-semibold"><?= e(tanggal_id($viewDonation['transfer_date'], true)) ?></div></div>
          <div class="col-sm-6"><div class="text-muted small">Rekening Tujuan</div><div class="fw-semibold"><?= e($viewDonation['bank_name'] ?: '-') ?><?php if ($viewDonation['account_number']): ?><div class="text-muted small"><?= e($viewDonation['account_number']) ?></div><?php endif; ?></div></div>
          <div class="col-sm-6"><div class="text-muted small">Waktu Konfirmasi</div><div class="fw-semibold"><?= e(tanggal_id($viewDonation['created_at'], true)) ?></div></div>
          <?php if ($viewDonation['notes']): ?><div class="col-12"><div class="text-muted small">Catatan</div><div class="p-2 rounded-2" style="background:#f8faf8;font-size:.82rem;white-space:pre-line"><?= e($viewDonation['notes']) ?></div></div><?php endif; ?>
        </div>
      </div>
      <div class="card-amin p-4">
        <h2 class="h6 mb-3">Bukti Transfer</h2>
        <?php if ($viewDonation['proof']): ?>
          <?php $ext = strtolower(pathinfo($viewDonation['proof'], PATHINFO_EXTENSION)); ?>
          <?php if ($ext === 'pdf'): ?>
            <a href="<?= upload_url($viewDonation['proof']) ?>" target="_blank" class="btn btn-soft"><i class="bi bi-file-earmark-pdf me-2"></i>Buka PDF Bukti Transfer</a>
          <?php else: ?>
            <a href="<?= upload_url($viewDonation['proof']) ?>" target="_blank"><img src="<?= upload_url($viewDonation['proof']) ?>" alt="Bukti transfer" class="w-100" style="border-radius:12px;border:1px solid var(--amin-border);max-height:520px;object-fit:contain;background:#f6f8f7"></a>
            <div class="text-muted small mt-2">Klik gambar untuk membuka ukuran penuh.</div>
          <?php endif; ?>
        <?php else: ?>
          <p class="text-muted mb-0">Bukti transfer tidak tersedia.</p>
        <?php endif; ?>
      </div>
    </div>
    <div class="col-lg-5">
      <div class="card-amin p-4 mb-3">
        <h2 class="h6 mb-3">Status Verifikasi</h2>
        <div class="timeline">
          <div class="timeline-item done"><div class="timeline-dot"><i class="bi bi-check"></i></div><div><div class="fw-bold small">Konfirmasi diterima</div><div class="text-muted" style="font-size:.74rem"><?= e(tanggal_id($viewDonation['created_at'], true)) ?></div></div></div>
          <div class="timeline-item <?= $viewDonation['status'] !== 'pending' ? 'done' : '' ?>"><div class="timeline-dot">2</div><div><div class="fw-bold small">Peninjauan bukti</div><div class="text-muted" style="font-size:.74rem">Cocokkan nominal dan rekening tujuan.</div></div></div>
          <div class="timeline-item <?= $viewDonation['status'] === 'verified' ? 'done' : '' ?>"><div class="timeline-dot">3</div><div><div class="fw-bold small">Dicatat ke jurnal</div><div class="text-muted" style="font-size:.74rem"><?= e($viewDonation['verified_at'] ? tanggal_id($viewDonation['verified_at'], true) : 'Belum diverifikasi') ?></div></div></div>
        </div>
        <?php if ($viewDonation['verifier_name']): ?><div class="text-muted small mt-2">Diverifikasi oleh <?= e($viewDonation['verifier_name']) ?>.</div><?php endif; ?>
      </div>

      <?php if ($viewDonation['status'] === 'pending' && $canManage): ?>
        <div class="card-amin p-4 mb-3">
          <h2 class="h6 mb-3">Tindakan</h2>
          <form method="post" class="mb-3">
            <?= csrf_field() ?><input type="hidden" name="donation_id" value="<?= (int) $viewDonation['id'] ?>"><input type="hidden" name="action" value="verify">
            <button type="submit" class="btn btn-primary w-100" onclick="return confirm('Verifikasi donasi ini? Jurnal keuangan akan otomatis dibuat.')"><i class="bi bi-check-circle me-2"></i>Verifikasi & Catat Jurnal</button>
          </form>
          <hr>
          <form method="post">
            <?= csrf_field() ?><input type="hidden" name="donation_id" value="<?= (int) $viewDonation['id'] ?>"><input type="hidden" name="action" value="reject">
            <label class="form-label small">Alasan penolakan</label>
            <textarea name="reason" class="form-control form-control-sm mb-2" rows="2" placeholder="Contoh: Bukti transfer tidak sesuai mutasi" required></textarea>
            <button type="submit" class="btn btn-outline-danger w-100 btn-sm" onclick="return confirm('Tolak donasi ini?')"><i class="bi bi-x-circle me-1"></i>Tolak Donasi</button>
          </form>
        </div>
      <?php endif; ?>

      <div class="card-amin p-4">
        <h2 class="h6 mb-2">Tautan Publik</h2>
        <p class="text-muted small mb-2">Bagikan tautan status dan kwitansi kepada donatur bila diperlukan.</p>
        <a href="<?= base_url('donasi-sukses.php?no=' . urlencode($viewDonation['receipt_no'])) ?>" target="_blank" class="btn btn-soft btn-sm w-100 mb-2"><i class="bi bi-box-arrow-up-right me-1"></i>Status Donasi</a>
        <?php if ($viewDonation['status'] === 'verified'): ?><a href="<?= base_url('donasi-kwitansi.php?no=' . urlencode($viewDonation['receipt_no'])) ?>" target="_blank" class="btn btn-gold btn-sm w-100"><i class="bi bi-receipt me-1"></i>Kwitansi</a><?php endif; ?>
      </div>
    </div>
  </div>
<?php else: ?>
  <div class="page-heading">
    <div><h1>Verifikasi Donasi</h1><p>Periksa bukti transfer sebelum mencatat donasi ke jurnal.</p></div>
    <a href="<?= base_url('admin/laporan.php') ?>" class="btn btn-soft btn-sm"><i class="bi bi-bar-chart-line me-1"></i>Laporan</a>
  </div>

  <div class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><div class="stat-card-admin"><div class="icon" style="background:#fbf2d7;color:#8c6908"><i class="bi bi-hourglass-split"></i></div><div class="label">Menunggu</div><div class="value"><?= e((string) $pendingCount) ?></div><div class="meta">Perlu diverifikasi</div></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f6ee;color:#178349"><i class="bi bi-check-circle"></i></div><div class="label">Bulan Ini</div><div class="value" style="font-size:1.1rem"><?= e(rupiah($verifiedMonth)) ?></div><div class="meta">Donasi terverifikasi</div></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f3f7;color:#1a6d80"><i class="bi bi-heart"></i></div><div class="label">Total Terverifikasi</div><div class="value" style="font-size:1.1rem"><?= e(rupiah($totalVerified)) ?></div><div class="meta">Sepanjang periode</div></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card-admin"><div class="icon" style="background:#fbe9e7;color:#b4443a"><i class="bi bi-x-circle"></i></div><div class="label">Ditolak</div><div class="value"><?= e((string) $rejectedCount) ?></div><div class="meta">Perlu konfirmasi ulang</div></div></div>
  </div>

  <div class="filter-bar d-flex flex-wrap align-items-end gap-2">
    <form method="get" class="d-flex flex-wrap align-items-end gap-2">
      <div><label class="form-label mb-1" style="font-size:.68rem">Status</label><select name="status" class="form-select form-select-sm"><option value="">Semua</option><?php foreach (['pending' => 'Menunggu', 'verified' => 'Terverifikasi', 'rejected' => 'Ditolak'] as $k => $v): ?><option value="<?= $k ?>" <?= selected($status, $k) ?>><?= $v ?></option><?php endforeach; ?></select></div>
      <div><label class="form-label mb-1" style="font-size:.68rem">Program</label><select name="type" class="form-select form-select-sm"><option value="">Semua</option><?php foreach (['infak', 'sedekah', 'zakat', 'wakaf', 'pembangunan', 'kurban', 'lainnya'] as $t): ?><option value="<?= $t ?>" <?= selected($type, $t) ?>><?= e(donation_type_label($t)) ?></option><?php endforeach; ?></select></div>
      <div><label class="form-label mb-1" style="font-size:.68rem">Bulan</label><input type="month" name="bulan" value="<?= e($bulan) ?>" class="form-control form-control-sm"></div>
      <div><label class="form-label mb-1" style="font-size:.68rem">Cari</label><input type="search" name="q" value="<?= e($search) ?>" class="form-control form-control-sm" placeholder="Nama / no. konfirmasi"></div>
      <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-funnel me-1"></i>Filter</button>
      <a href="<?= base_url('admin/donasi.php') ?>" class="btn btn-soft btn-sm">Reset</a>
    </form>
  </div>

  <div class="card-amin">
    <div class="card-header-amin"><div><h2 class="h6 mb-1">Daftar Donasi</h2><div class="text-muted" style="font-size:.74rem"><?= e((string) count($donations)) ?> data ditampilkan</div></div><?php if ($pendingCount > 0): ?><a href="<?= base_url('admin/donasi.php?status=pending') ?>" class="badge badge-soft-warning text-decoration-none p-2"><?= $pendingCount ?> menunggu</a><?php endif; ?></div>
    <div class="table-responsive">
      <table class="table table-amin">
        <thead><tr><th>Tanggal</th><th>Donatur</th><th>Program</th><th>Bank</th><th class="text-end">Nominal</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
        <tbody>
          <?php if ($donations): foreach ($donations as $d): ?>
            <tr>
              <td class="text-muted"><?= e(tanggal_id($d['transfer_date'])) ?><div class="sub"><?= e(date('H:i', strtotime($d['created_at']))) ?></div></td>
              <td class="strong"><?= e($d['donor_name']) ?><?php if ($d['is_anonymous']): ?><span class="badge badge-soft-secondary ms-1">Anonim</span><?php endif; ?><div class="sub"><?= e($d['receipt_no']) ?></div></td>
              <td><span class="badge badge-soft-gold"><?= e(donation_type_label($d['donation_type'])) ?></span></td>
              <td class="small"><?= e($d['bank_name'] ?: '-') ?></td>
              <td class="text-end fw-800"><?= e(rupiah($d['amount'])) ?></td>
              <td><span class="badge badge-soft-<?= $d['status'] === 'verified' ? 'success' : ($d['status'] === 'rejected' ? 'danger' : 'warning') ?>"><?= e(ucfirst($d['status'])) ?></span></td>
              <td class="text-end"><div class="actions justify-content-end"><a href="<?= base_url('admin/donasi.php?view=' . $d['id']) ?>" class="btn btn-soft">Detail</a><?php if ($d['status'] === 'pending' && $canManage): ?><form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="donation_id" value="<?= (int) $d['id'] ?>"><input type="hidden" name="action" value="verify"><button type="submit" class="btn btn-primary" onclick="return confirm('Verifikasi donasi ini?')">Verifikasi</button></form><?php endif; ?></div></td>
            </tr>
          <?php endforeach; else: ?><tr><td colspan="7"><div class="empty-state"><i class="bi bi-inbox"></i><p>Tidak ada donasi pada filter ini.</p></div></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/layout_admin_footer.php'; ?>
