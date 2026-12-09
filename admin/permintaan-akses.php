<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();

$errors = [];
$viewId = (int) get('view', 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) post('action');
    $id = (int) post('id');

    $stmt = db()->prepare('SELECT * FROM access_requests WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $request = $stmt->fetch();

    if (!$request) {
        flash('warning', 'Permintaan tidak ditemukan.');
        redirect('admin/permintaan-akses.php');
    }

    if ($action === 'set_status') {
        $status = (string) post('status');
        if (!in_array($status, ['baru', 'diproses', 'selesai'], true)) {
            flash('danger', 'Status permintaan tidak valid.');
            redirect('admin/permintaan-akses.php?view=' . $id);
        } else {
            $handledBy = $status === 'baru' ? null : (int) auth_user()['id'];
            $handledAt = $status === 'baru' ? null : date('Y-m-d H:i:s');
            db()->prepare('UPDATE access_requests SET status = ?, handled_by = ?, handled_at = ? WHERE id = ?')
                ->execute([$status, $handledBy, $handledAt, $id]);
            log_activity('update', 'access_requests', 'Memperbarui status ' . $request['ticket_no'] . ' menjadi ' . $status);
            flash('success', 'Status ' . $request['ticket_no'] . ' diperbarui menjadi ' . $status . '.');
            redirect('admin/permintaan-akses.php?view=' . $id);
        }
    }

    if ($action === 'reset_password') {
        $fail = '';
        if (!is_admin_role()) {
            $fail = 'Reset password hanya dapat dilakukan administrator.';
        } elseif (!$request['user_id']) {
            $fail = 'Permintaan ini belum tertaut ke akun pengguna. Buatkan akun terlebih dahulu.';
        } else {
            $newPassword = (string) post('new_password');
            $confirmPassword = (string) post('confirm_password');
            if (mb_strlen($newPassword) < 8) {
                $fail = 'Password baru minimal 8 karakter.';
            } elseif ($newPassword !== $confirmPassword) {
                $fail = 'Konfirmasi password tidak sama.';
            } else {
                db()->prepare('UPDATE users SET password = ?, is_active = 1 WHERE id = ?')
                    ->execute([password_hash($newPassword, PASSWORD_DEFAULT), (int) $request['user_id']]);
                db()->prepare('UPDATE access_requests SET status = ?, handled_by = ?, handled_at = ? WHERE id = ?')
                    ->execute(['selesai', (int) auth_user()['id'], date('Y-m-d H:i:s'), $id]);
                log_activity('update', 'access_requests', 'Meriset password untuk permintaan ' . $request['ticket_no']);
                flash('success', 'Password akun terkait berhasil direset dan permintaan ditandai selesai. Sampaikan password baru secara aman kepada pemohon.');
                redirect('admin/permintaan-akses.php?view=' . $id);
            }
        }
        flash('danger', $fail);
        redirect('admin/permintaan-akses.php?view=' . $id);
    }
}

$search = trim((string) get('q', ''));
$statusFilter = (string) get('status', '');
if (!in_array($statusFilter, ['', 'baru', 'diproses', 'selesai'], true)) {
    $statusFilter = '';
}

$where = [];
$params = [];
if ($search !== '') {
    $where[] = '(ticket_no LIKE ? OR name LIKE ? OR email LIKE ? OR phone LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($statusFilter !== '') {
    $where[] = 'status = ?';
    $params[] = $statusFilter;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$listStmt = db()->prepare('SELECT * FROM access_requests ' . $whereSql . ' ORDER BY FIELD(status,"baru","diproses","selesai"), created_at DESC LIMIT 200');
$listStmt->execute($params);
$requests = $listStmt->fetchAll();

$countNew = (int) db()->query("SELECT COUNT(*) FROM access_requests WHERE status = 'baru'")->fetchColumn();
$countProcess = (int) db()->query("SELECT COUNT(*) FROM access_requests WHERE status = 'diproses'")->fetchColumn();
$countDone = (int) db()->query("SELECT COUNT(*) FROM access_requests WHERE status = 'selesai'")->fetchColumn();

$view = null;
$viewUser = null;
if ($viewId > 0) {
    $stmt = db()->prepare('SELECT * FROM access_requests WHERE id = ? LIMIT 1');
    $stmt->execute([$viewId]);
    $view = $stmt->fetch() ?: null;
    if (!$view) {
        flash('warning', 'Permintaan tidak ditemukan.');
        redirect('admin/permintaan-akses.php');
    }
    if ($view['user_id']) {
        $u = db()->prepare('SELECT id, name, email, role, is_active, phone FROM users WHERE id = ? LIMIT 1');
        $u->execute([(int) $view['user_id']]);
        $viewUser = $u->fetch() ?: null;
    }
    if (!$viewUser && $view['email']) {
        $u = db()->prepare('SELECT id, name, email, role, is_active, phone FROM users WHERE email = ? LIMIT 1');
        $u->execute([$view['email']]);
        $viewUser = $u->fetch() ?: null;
    }
}

$statusLabel = ['baru' => 'Baru', 'diproses' => 'Diproses', 'selesai' => 'Selesai'];
$statusBadge = ['baru' => 'info', 'diproses' => 'gold', 'selesai' => 'success'];

$pageTitle = 'Permintaan Akses';
$pageSubtitle = 'Permintaan lupa password / lupa akun dari jamaah';
$activeNav = 'access';
include __DIR__ . '/../includes/layout_admin_header.php';
?>
<div class="page-heading">
  <div><h1>Permintaan Akses</h1><p>Tinjau permintaan pemulihan password dan pembuatan akun dari jamaah.</p></div>
  <a href="<?= base_url('lupa-akses.php') ?>" target="_blank" class="btn btn-soft btn-sm"><i class="bi bi-box-arrow-up-right me-1"></i>Lihat Halaman Jamaah</a>
</div>

<?php if ($errors): ?><div class="alert alert-danger"><div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle me-2"></i>Periksa kembali</div><ul class="mb-0 ps-3" style="font-size:.82rem"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f3f7;color:#1a6d80"><i class="bi bi-inbox"></i></div><div class="label">Baru</div><div class="value"><?= e((string) $countNew) ?></div><div class="meta">Belum diproses</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#faf3dd;color:#9b7a12"><i class="bi bi-hourglass-split"></i></div><div class="label">Diproses</div><div class="value"><?= e((string) $countProcess) ?></div><div class="meta">Sedang ditangani</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f6ee;color:#178349"><i class="bi bi-check2-all"></i></div><div class="label">Selesai</div><div class="value"><?= e((string) $countDone) ?></div><div class="meta">Sudah ditangani</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#f1edfa;color:#6b51a8"><i class="bi bi-funnel"></i></div><div class="label">Hasil Filter</div><div class="value"><?= e((string) count($requests)) ?></div><div class="meta">Permintaan ditemukan</div></div></div>
</div>

<?php if ($view): ?>
  <div class="card-amin mb-3">
    <div class="card-header-amin">
      <div>
        <h2 class="h6 mb-1"><i class="bi bi-ticket-detailed me-1 text-green"></i><?= e($view['ticket_no']) ?></h2>
        <div class="text-muted" style="font-size:.74rem">Diajukan <?= e(tanggal_id($view['created_at'], true)) ?></div>
      </div>
      <div class="d-flex gap-2 align-items-center">
        <span class="badge badge-soft-<?= e($statusBadge[$view['status']] ?? 'muted') ?>"><?= e($statusLabel[$view['status']] ?? $view['status']) ?></span>
        <a href="<?= base_url('admin/permintaan-akses.php') ?>" class="btn btn-soft btn-sm"><i class="bi bi-x-lg me-1"></i>Tutup</a>
      </div>
    </div>
    <div class="p-4">
      <div class="row g-4">
        <div class="col-lg-6">
          <div class="detail-list">
            <div class="detail-row"><span>Jenis permintaan</span><strong><?= $view['request_type'] === 'account' ? 'Lupa akun / belum punya akun' : 'Lupa password' ?></strong></div>
            <div class="detail-row"><span>Nama pemohon</span><strong><?= e($view['name'] ?: '-') ?></strong></div>
            <div class="detail-row"><span>Email</span><strong><?= e($view['email'] ?: '-') ?></strong></div>
            <div class="detail-row"><span>No. WhatsApp</span><strong><?= $view['phone'] ? e($view['phone']) : '-' ?></strong></div>
            <div class="detail-row"><span>Status</span><strong><?= e($statusLabel[$view['status']] ?? $view['status']) ?></strong></div>
            <div class="detail-row"><span>Diproses oleh</span><strong><?= $view['handled_by'] ? e((string) db()->query('SELECT name FROM users WHERE id = ' . (int) $view['handled_by'])->fetchColumn()) : 'belum diproses' ?><?= $view['handled_at'] ? ' · ' . e(tanggal_id($view['handled_at'], true)) : '' ?></strong></div>
          </div>
          <?php if ($view['message']): ?>
            <div class="mt-3 p-3 rounded-3" style="background:#f7faf8;border:1px solid var(--amin-border)">
              <div class="small fw-bold mb-1">Keterangan pemohon</div>
              <div class="small" style="white-space:pre-wrap"><?= e($view['message']) ?></div>
            </div>
          <?php endif; ?>
          <div class="d-flex flex-wrap gap-2 mt-3">
            <?php if ($view['phone']): ?>
              <?php $wa = preg_replace('/\D/', '', $view['phone']); if (strpos($wa, '0') === 0) $wa = '62' . substr($wa, 1); ?>
              <a class="btn btn-success btn-sm" target="_blank" rel="noopener" href="https://wa.me/<?= e($wa) ?>?text=<?= rawurlencode('Assalamualaikum, kami dari ' . setting('masjid_name') . ' menindaklanjuti permintaan akses Anda dengan tiket ' . $view['ticket_no'] . '.') ?>"><i class="bi bi-whatsapp me-1"></i>Hubungi via WhatsApp</a>
            <?php endif; ?>
            <a class="btn btn-soft btn-sm" href="<?= base_url('admin/permintaan-akses.php') ?>"><i class="bi bi-arrow-left me-1"></i>Daftar permintaan</a>
          </div>
        </div>

        <div class="col-lg-6">
          <div class="mb-3">
            <div class="small fw-bold mb-2">Terkait dengan akun</div>
            <?php if ($viewUser): ?>
              <div class="detail-list">
                <div class="detail-row"><span>Nama</span><strong><?= e($viewUser['name']) ?></strong></div>
                <div class="detail-row"><span>Email</span><strong><?= e($viewUser['email']) ?></strong></div>
                <div class="detail-row"><span>Peran</span><strong><?= e(user_role_label($viewUser['role'])) ?></strong></div>
                <div class="detail-row"><span>Status</span><strong><?= (int) $viewUser['is_active'] ? 'Aktif' : 'Nonaktif' ?></strong></div>
              </div>
            <?php else: ?>
              <div class="alert alert-warning mb-0 py-2" style="font-size:.78rem"><i class="bi bi-person-x me-1"></i>Email belum terdaftar sebagai akun pengguna.
                <?php if (is_admin_role()): ?><a href="<?= base_url('admin/pengguna.php?action=new') ?>" class="fw-bold">Buat akun baru</a><?php endif; ?>
              </div>
            <?php endif; ?>
          </div>

          <div class="mb-3">
            <div class="small fw-bold mb-2">Ubah status permintaan</div>
            <form method="post" action="<?= base_url('admin/permintaan-akses.php') ?>" class="d-flex gap-2">
              <?= csrf_field() ?><input type="hidden" name="action" value="set_status"><input type="hidden" name="id" value="<?= (int) $view['id'] ?>">
              <select name="status" class="form-select form-select-sm">
                <?php foreach ($statusLabel as $k => $v): ?><option value="<?= $k ?>" <?= $view['status'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
              </select>
              <button class="btn btn-soft btn-sm"><i class="bi bi-check-lg me-1"></i>Terapkan</button>
            </form>
          </div>

          <?php if ($viewUser && is_admin_role()): ?>
            <div class="reset-panel">
              <div class="small fw-bold mb-1"><i class="bi bi-shield-lock me-1"></i>Reset password akun</div>
              <div class="text-muted mb-2" style="font-size:.74rem">Password lama langsung tidak berlaku. Sampaikan password baru secara langsung kepada pemohon, jangan melalui grup publik.</div>
              <form method="post" action="<?= base_url('admin/permintaan-akses.php') ?>" onsubmit="return confirm('Reset password akun <?= e($viewUser['name']) ?>?')">
                <?= csrf_field() ?><input type="hidden" name="action" value="reset_password"><input type="hidden" name="id" value="<?= (int) $view['id'] ?>">
                <div class="row g-2">
                  <div class="col-sm-5"><input type="password" class="form-control form-control-sm" name="new_password" placeholder="Password baru" minlength="8" required></div>
                  <div class="col-sm-5"><input type="password" class="form-control form-control-sm" name="confirm_password" placeholder="Ulangi password" minlength="8" required></div>
                  <div class="col-sm-2"><button class="btn btn-danger btn-sm w-100"><i class="bi bi-key me-1"></i>Reset</button></div>
                </div>
              </form>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="filter-bar">
  <form method="get" class="row g-2 align-items-end">
    <?php if ($viewId): ?><input type="hidden" name="view" value="<?= (int) $viewId ?>"><?php endif; ?>
    <div class="col-md-5"><label class="form-label mb-1" style="font-size:.68rem">Cari</label><input type="search" name="q" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="Nomor tiket, nama, email, telepon"></div>
    <div class="col-6 col-md-4"><label class="form-label mb-1" style="font-size:.68rem">Status</label><select name="status" class="form-select form-select-sm"><option value="">Semua status</option><?php foreach ($statusLabel as $k => $v): ?><option value="<?= $k ?>" <?= $statusFilter === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><button class="btn btn-primary btn-sm w-100" type="submit"><i class="bi bi-funnel me-1"></i>Filter</button></div>
  </form>
</div>

<div class="card-amin">
  <div class="card-header-amin"><div><h2 class="h6 mb-1">Daftar Permintaan</h2><div class="text-muted" style="font-size:.74rem"><?= e((string) count($requests)) ?> permintaan ditemukan</div></div></div>
  <div class="table-responsive">
    <table class="table table-amin">
      <thead><tr><th>Tiket</th><th>Pemohon</th><th>Jenis</th><th>Status</th><th>Diajukan</th><th class="text-end">Aksi</th></tr></thead>
      <tbody>
        <?php if ($requests): foreach ($requests as $r): ?>
          <tr>
            <td class="font-monospace small"><?= e($r['ticket_no']) ?></td>
            <td><div class="strong"><?= e($r['name'] ?: '-') ?></div><div class="sub"><?= e($r['email'] ?: '-') ?><?php if ($r['phone']): ?> · <?= e($r['phone']) ?><?php endif; ?></div></td>
            <td class="small"><?= $r['request_type'] === 'account' ? 'Lupa akun' : 'Lupa password' ?></td>
            <td><span class="badge badge-soft-<?= e($statusBadge[$r['status']] ?? 'muted') ?>"><?= e($statusLabel[$r['status']] ?? $r['status']) ?></span></td>
            <td class="text-muted small"><?= e(tanggal_id($r['created_at'], true)) ?></td>
            <td class="text-end"><div class="d-flex justify-content-end gap-1">
              <a href="<?= base_url('admin/permintaan-akses.php?view=' . (int) $r['id']) ?>" class="btn btn-soft btn-sm py-0 px-2" title="Lihat & proses"><i class="bi bi-eye"></i></a>
              <?php if ($r['status'] !== 'selesai'): ?>
                <form method="post" action="<?= base_url('admin/permintaan-akses.php') ?>" title="Tandai selesai"><?= csrf_field() ?><input type="hidden" name="action" value="set_status"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="status" value="selesai"><button class="btn btn-soft btn-sm py-0 px-2"><i class="bi bi-check2"></i></button></form>
              <?php endif; ?>
            </div></td>
          </tr>
        <?php endforeach; else: ?>
          <tr><td colspan="6"><div class="empty-state"><i class="bi bi-inbox"></i><p>Belum ada permintaan akses sesuai filter.</p></div></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php include __DIR__ . '/../includes/layout_admin_footer.php'; ?>
