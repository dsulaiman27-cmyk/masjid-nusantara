<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();

$errors = [];
$viewId = (int) get('id', 0);
$viewRequest = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int) post('id');
    $status = (string) post('status');
    $adminNote = trim((string) post('admin_note'));
    if (!in_array($status, ['baru', 'diproses', 'selesai', 'ditolak'], true)) $errors[] = 'Status layanan tidak valid.';
    if (mb_strlen($adminNote) > 2000) $errors[] = 'Catatan maksimal 2.000 karakter.';

    if (!$errors) {
        $stmt = db()->prepare('UPDATE service_requests SET status = ?, admin_note = ?, handled_by = ?, handled_at = NOW() WHERE id = ?');
        $stmt->execute([$status, $adminNote ?: null, (int) auth_user()['id'], $id]);
        log_activity('service_update', 'layanan', 'Memperbarui layanan #' . $id . ' menjadi ' . $status);
        flash('success', 'Status layanan berhasil diperbarui.');
        redirect('admin/layanan.php?id=' . $id);
    }
}

if ($viewId > 0) {
    $stmt = db()->prepare('SELECT s.*, u.name handler_name FROM service_requests s LEFT JOIN users u ON u.id = s.handled_by WHERE s.id = ? LIMIT 1');
    $stmt->execute([$viewId]);
    $viewRequest = $stmt->fetch() ?: null;
    if (!$viewRequest) { flash('warning', 'Permintaan layanan tidak ditemukan.'); redirect('admin/layanan.php'); }
}

$search = trim((string) get('q', ''));
$statusFilter = (string) get('status', '');
$typeFilter = (string) get('type', '');
if (!in_array($statusFilter, ['', 'baru', 'diproses', 'selesai', 'ditolak'], true)) $statusFilter = '';
if (!in_array($typeFilter, ['', 'jenazah', 'konsultasi', 'kurban', 'lainnya'], true)) $typeFilter = '';

$where = [];
$params = [];
if ($search !== '') { $where[] = '(name LIKE ? OR phone LIKE ? OR subject LIKE ? OR details LIKE ?)'; $like = '%' . $search . '%'; array_push($params, $like, $like, $like, $like); }
if ($statusFilter !== '') { $where[] = 'status = ?'; $params[] = $statusFilter; }
if ($typeFilter !== '') { $where[] = 'type = ?'; $params[] = $typeFilter; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$stmt = db()->prepare('SELECT s.*, u.name handler_name FROM service_requests s LEFT JOIN users u ON u.id = s.handled_by ' . $whereSql . ' ORDER BY FIELD(s.status, "baru", "diproses", "selesai", "ditolak"), s.created_at DESC LIMIT 120');
$stmt->execute($params);
$requests = $stmt->fetchAll();

$counts = ['baru' => 0, 'diproses' => 0, 'selesai' => 0, 'ditolak' => 0];
foreach (db()->query('SELECT status, COUNT(*) n FROM service_requests GROUP BY status')->fetchAll() as $row) $counts[$row['status']] = (int) $row['n'];
$total = array_sum($counts);
$typeLabels = ['jenazah' => 'Layanan Jenazah', 'konsultasi' => 'Konsultasi', 'kurban' => 'Kurban', 'lainnya' => 'Lainnya'];

$pageTitle = 'Layanan Jamaah';
$pageSubtitle = 'Permintaan dan tindak lanjut layanan';
$activeNav = 'services';
include __DIR__ . '/../includes/layout_admin_header.php';
?>
<div class="page-heading">
  <div><h1>Layanan Jamaah</h1><p>Tindak lanjuti permintaan jenazah, konsultasi, kurban, dan layanan lainnya.</p></div>
  <a href="<?= base_url('layanan.php') ?>" target="_blank" class="btn btn-soft btn-sm"><i class="bi bi-box-arrow-up-right me-1"></i>Form Publik</a>
</div>

<?php if ($errors): ?><div class="alert alert-danger"><ul class="mb-0 ps-3" style="font-size:.82rem"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<?php if ($viewRequest): ?>
  <div class="card-amin mb-3">
    <div class="card-header-amin"><div><h2 class="h6 mb-1"><?= e($viewRequest['subject'] ?: $typeLabels[$viewRequest['type']]) ?></h2><div class="text-muted" style="font-size:.74rem">Permintaan #<?= (int) $viewRequest['id'] ?> · <?= e(tanggal_id($viewRequest['created_at'], true)) ?></div></div><a href="<?= base_url('admin/layanan.php') ?>" class="btn btn-soft btn-sm"><i class="bi bi-x-lg me-1"></i>Tutup</a></div>
    <div class="p-4">
      <div class="row g-4">
        <div class="col-lg-7">
          <div class="d-flex flex-wrap gap-2 mb-3"><span class="badge badge-soft-info"><?= e($typeLabels[$viewRequest['type']]) ?></span><span class="badge badge-soft-<?= $viewRequest['status'] === 'baru' ? 'gold' : ($viewRequest['status'] === 'selesai' ? 'success' : ($viewRequest['status'] === 'ditolak' ? 'danger' : 'info')) ?>"><?= e(status_label($viewRequest['status'])) ?></span></div>
          <div class="row g-3 mb-3">
            <div class="col-sm-6"><div class="info-item"><div class="label">Nama Pemohon</div><div class="value"><?= e($viewRequest['name']) ?></div></div></div>
            <div class="col-sm-6"><div class="info-item"><div class="label">Telepon</div><div class="value"><?= e($viewRequest['phone']) ?></div></div></div>
            <div class="col-sm-6"><div class="info-item"><div class="label">Alamat</div><div class="value"><?= e($viewRequest['address'] ?: '-') ?></div></div></div>
            <div class="col-sm-6"><div class="info-item"><div class="label">Topik</div><div class="value"><?= e($viewRequest['subject'] ?: '-') ?></div></div></div>
          </div>
          <div class="p-3 rounded-3" style="background:#f8faf8;border:1px solid var(--amin-border)"><div class="text-muted mb-1" style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em">Detail Permintaan</div><div style="font-size:.88rem;line-height:1.8"><?= nl2br(e($viewRequest['details'])) ?></div></div>
          <?php if ($viewRequest['admin_note']): ?><div class="alert alert-warning mt-3 mb-0"><div class="fw-bold small mb-1">Catatan petugas</div><div style="font-size:.82rem"><?= nl2br(e($viewRequest['admin_note'])) ?></div></div><?php endif; ?>
          <?php if ($viewRequest['handler_name']): ?><div class="text-muted mt-3" style="font-size:.74rem">Ditangani oleh <?= e($viewRequest['handler_name']) ?> · <?= e($viewRequest['handled_at'] ? tanggal_id($viewRequest['handled_at'], true) : '-') ?></div><?php endif; ?>
        </div>
        <div class="col-lg-5">
          <div class="card-amin p-3">
            <h3 class="h6 mb-3">Tindak Lanjut</h3>
            <form method="post" action="<?= base_url('admin/layanan.php?id=' . (int) $viewRequest['id']) ?>">
              <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $viewRequest['id'] ?>">
              <div class="mb-3"><label class="form-label">Status</label><select name="status" class="form-select"><?php foreach (['baru' => 'Baru', 'diproses' => 'Diproses', 'selesai' => 'Selesai', 'ditolak' => 'Ditolak'] as $k => $v): ?><option value="<?= $k ?>" <?= $viewRequest['status'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
              <div class="mb-3"><label class="form-label">Catatan Petugas</label><textarea name="admin_note" class="form-control" rows="5" placeholder="Hasil tindak lanjut, jadwal kunjungan, atau alasan penolakan..."><?= e($viewRequest['admin_note'] ?? '') ?></textarea></div>
              <button type="submit" class="btn btn-primary w-100"><i class="bi bi-check-lg me-1"></i>Simpan Tindak Lanjut</button>
            </form>
            <a href="https://wa.me/<?= e(preg_replace('/[^0-9]/', '', $viewRequest['phone'])) ?>" target="_blank" class="btn btn-soft w-100 mt-2"><i class="bi bi-whatsapp me-1"></i>Hubungi via WhatsApp</a>
          </div>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#faf3dd;color:#9b7a12"><i class="bi bi-inbox"></i></div><div class="label">Permintaan Baru</div><div class="value"><?= e((string) $counts['baru']) ?></div><div class="meta">Perlu ditindaklanjuti</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f3f7;color:#1a6d80"><i class="bi bi-hourglass-split"></i></div><div class="label">Diproses</div><div class="value"><?= e((string) $counts['diproses']) ?></div><div class="meta">Sedang ditangani</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f6ee;color:#178349"><i class="bi bi-check2-circle"></i></div><div class="label">Selesai</div><div class="value"><?= e((string) $counts['selesai']) ?></div><div class="meta">Layanan tuntas</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#f1edfa;color:#6b51a8"><i class="bi bi-collection"></i></div><div class="label">Total Permintaan</div><div class="value"><?= e((string) $total) ?></div><div class="meta">Semua status</div></div></div>
</div>

<div class="filter-bar">
  <form method="get" class="row g-2 align-items-end">
    <div class="col-md-4"><label class="form-label mb-1" style="font-size:.68rem">Cari</label><input type="search" name="q" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="Nama, telepon, topik"></div>
    <div class="col-6 col-md-3"><label class="form-label mb-1" style="font-size:.68rem">Jenis Layanan</label><select name="type" class="form-select form-select-sm"><option value="">Semua jenis</option><?php foreach ($typeLabels as $k => $v): ?><option value="<?= $k ?>" <?= $typeFilter === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-3"><label class="form-label mb-1" style="font-size:.68rem">Status</label><select name="status" class="form-select form-select-sm"><option value="">Semua status</option><?php foreach (['baru' => 'Baru', 'diproses' => 'Diproses', 'selesai' => 'Selesai', 'ditolak' => 'Ditolak'] as $k => $v): ?><option value="<?= $k ?>" <?= $statusFilter === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><button class="btn btn-primary btn-sm w-100" type="submit"><i class="bi bi-funnel me-1"></i>Filter</button></div>
  </form>
</div>

<div class="card-amin">
  <div class="card-header-amin"><div><h2 class="h6 mb-1">Daftar Permintaan</h2><div class="text-muted" style="font-size:.74rem"><?= e((string) count($requests)) ?> permintaan ditemukan</div></div></div>
  <div class="table-responsive">
    <table class="table table-amin">
      <thead><tr><th>Pemohon</th><th>Layanan</th><th>Detail</th><th>Waktu</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
      <tbody>
        <?php if ($requests): foreach ($requests as $r): ?>
          <tr>
            <td class="strong"><?= e($r['name']) ?><div class="sub"><?= e($r['phone']) ?></div></td>
            <td><span class="badge badge-soft-info"><?= e($typeLabels[$r['type']]) ?></span></td>
            <td><div class="small"><?= e($r['subject'] ?: '-') ?></div><div class="sub"><?= e(truncate_text($r['details'], 70)) ?></div></td>
            <td class="text-muted small"><?= e(tanggal_id($r['created_at'])) ?><div class="sub"><?= e(date('H:i', strtotime($r['created_at']))) ?> WIB</div></td>
            <td><span class="badge badge-soft-<?= $r['status'] === 'baru' ? 'gold' : ($r['status'] === 'selesai' ? 'success' : ($r['status'] === 'ditolak' ? 'danger' : 'info')) ?>"><?= e(status_label($r['status'])) ?></span><?php if ($r['handler_name']): ?><div class="sub"><?= e($r['handler_name']) ?></div><?php endif; ?></td>
            <td class="text-end"><a href="<?= base_url('admin/layanan.php?' . http_build_query(array_filter(['id' => $r['id'], 'q' => $search, 'status' => $statusFilter, 'type' => $typeFilter]))) ?>" class="btn btn-soft btn-sm py-0 px-2"><i class="bi bi-arrow-right"></i> Buka</a></td>
          </tr>
        <?php endforeach; else: ?><tr><td colspan="6"><div class="empty-state"><i class="bi bi-headset"></i><p>Belum ada permintaan layanan sesuai filter.</p></div></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php include __DIR__ . '/../includes/layout_admin_footer.php'; ?>
