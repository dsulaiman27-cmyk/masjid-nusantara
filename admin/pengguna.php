<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin_only();

$errors = [];
$editId = (int) get('edit', 0);
$showForm = get('action') === 'new' || $editId > 0;
$editData = null;
if ($editId > 0) {
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$editId]);
    $editData = $stmt->fetch() ?: null;
    if (!$editData) { flash('warning', 'Pengguna tidak ditemukan.'); redirect('admin/pengguna.php'); }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) post('action');
    $id = (int) post('id');
    $currentId = (int) auth_user()['id'];

    if ($action === 'save') {
        $name = trim((string) post('name'));
        $email = strtolower(trim((string) post('email')));
        $phone = trim((string) post('phone'));
        $role = (string) post('role');
        $isActive = post('is_active') === '1' ? 1 : 0;
        $password = (string) post('password');

        if (mb_strlen($name) < 3) $errors[] = 'Nama minimal 3 karakter.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email tidak valid.';
        if (!in_array($role, ['admin', 'takmir', 'sekretaris', 'bendahara'], true)) $errors[] = 'Role tidak valid.';
        if ($password !== '' && mb_strlen($password) < 8) $errors[] = 'Password minimal 8 karakter.';
        if ($phone !== '' && !preg_match('/^[0-9+\-\s]{8,25}$/', $phone)) $errors[] = 'Nomor telepon tidak valid.';

        $dup = db()->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
        $dup->execute([$email, $id]);
        if ($dup->fetchColumn()) $errors[] = 'Email sudah digunakan pengguna lain.';

        if ($id > 0 && $id === $currentId && ($role !== 'admin' || !$isActive)) {
            $errors[] = 'Anda tidak dapat menonaktifkan atau menurunkan role akun sendiri.';
        }
        if ($id > 0 && $editData && $editData['role'] === 'admin' && ($role !== 'admin' || !$isActive)) {
            $adminCount = (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn();
            if ($adminCount <= 1) $errors[] = 'Minimal harus ada satu administrator aktif.';
        }

        if (!$errors) {
            if ($id > 0) {
                $params = [$name, $email, $phone ?: null, $role, $isActive];
                $sql = 'UPDATE users SET name=?, email=?, phone=?, role=?, is_active=?';
                if ($password !== '') { $sql .= ', password=?'; $params[] = password_hash($password, PASSWORD_BCRYPT); }
                $sql .= ' WHERE id=?';
                $params[] = $id;
                db()->prepare($sql)->execute($params);
                log_activity('update', 'users', 'Memperbarui pengguna #' . $id . ' (' . $email . ')');
                flash('success', 'Data pengguna berhasil diperbarui.');
            } else {
                $stmt = db()->prepare('INSERT INTO users (name, email, phone, password, role, is_active) VALUES (?,?,?,?,?,?)');
                $stmt->execute([$name, $email, $phone ?: null, password_hash($password ?: bin2hex(random_bytes(8)), PASSWORD_BCRYPT), $role, $isActive]);
                log_activity('create', 'users', 'Menambah pengguna ' . $email);
                flash('success', 'Pengguna baru berhasil ditambahkan.');
            }
            redirect('admin/pengguna.php');
        }
    }

    if ($action === 'toggle_active') {
        $stmt = db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $user = $stmt->fetch();
        if (!$user) { flash('warning', 'Pengguna tidak ditemukan.'); redirect('admin/pengguna.php'); }
        if ($id === $currentId) {
            flash('danger', 'Anda tidak dapat menonaktifkan akun sendiri.');
        } elseif ($user['role'] === 'admin' && (int) $user['is_active'] === 1) {
            $adminCount = (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn();
            if ($adminCount <= 1) flash('danger', 'Minimal harus ada satu administrator aktif.');
            else { db()->prepare('UPDATE users SET is_active = 0 WHERE id = ?')->execute([$id]); flash('success', 'Pengguna dinonaktifkan.'); }
        } else {
            db()->prepare('UPDATE users SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?')->execute([$id]);
            log_activity('update', 'users', 'Mengubah status pengguna #' . $id);
            flash('success', 'Status pengguna diperbarui.');
        }
        redirect('admin/pengguna.php');
    }

    if ($action === 'reset_password') {
        $newPassword = trim((string) post('new_password'));
        if (mb_strlen($newPassword) < 8) {
            flash('danger', 'Password baru minimal 8 karakter.');
        } else {
            db()->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([password_hash($newPassword, PASSWORD_BCRYPT), $id]);
            log_activity('reset_password', 'users', 'Mereset password pengguna #' . $id);
            flash('success', 'Password pengguna berhasil direset.');
        }
        redirect('admin/pengguna.php');
    }
}

$search = trim((string) get('q', ''));
$roleFilter = (string) get('role', '');
$activeFilter = (string) get('active', '');
if (!in_array($roleFilter, ['', 'admin', 'takmir', 'sekretaris', 'bendahara'], true)) $roleFilter = '';
if (!in_array($activeFilter, ['', '1', '0'], true)) $activeFilter = '';

$where = [];
$params = [];
if ($search !== '') { $where[] = '(name LIKE ? OR email LIKE ? OR phone LIKE ?)'; $like = '%' . $search . '%'; array_push($params, $like, $like, $like); }
if ($roleFilter !== '') { $where[] = 'role = ?'; $params[] = $roleFilter; }
if ($activeFilter !== '') { $where[] = 'is_active = ?'; $params[] = (int) $activeFilter; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$stmt = db()->prepare('SELECT * FROM users ' . $whereSql . ' ORDER BY is_active DESC, CASE role WHEN "admin" THEN 0 WHEN "takmir" THEN 1 WHEN "sekretaris" THEN 2 ELSE 3 END, name ASC LIMIT 200');
$stmt->execute($params);
$users = $stmt->fetchAll();

$roleCounts = ['admin' => 0, 'takmir' => 0, 'sekretaris' => 0, 'bendahara' => 0];
foreach (db()->query('SELECT role, COUNT(*) n FROM users GROUP BY role')->fetchAll() as $row) {
    if (isset($roleCounts[$row['role']])) $roleCounts[$row['role']] = (int) $row['n'];
}
$totalUsers = array_sum($roleCounts);
$activeUsers = (int) db()->query('SELECT COUNT(*) FROM users WHERE is_active = 1')->fetchColumn();
$inactiveUsers = max(0, $totalUsers - $activeUsers);
$roleLabels = ['admin' => 'Administrator', 'takmir' => 'Takmir', 'sekretaris' => 'Sekretaris', 'bendahara' => 'Bendahara'];
$roleBadges = ['admin' => 'danger', 'takmir' => 'green', 'sekretaris' => 'info', 'bendahara' => 'gold'];

$form = $editData ?: [];
$value = function (string $key, $default = '') use ($form) { return post($key, $form[$key] ?? $default); };

$pageTitle = 'Pengguna';
$pageSubtitle = 'Akun dan hak akses sistem';
$activeNav = 'users';
include __DIR__ . '/../includes/layout_admin_header.php';
?>
<div class="page-heading">
  <div><h1>Pengguna</h1><p>Kelola akun pengurus masjid beserta hak aksesnya.</p></div>
  <a href="<?= base_url('admin/pengguna.php?action=new') ?>" class="btn btn-primary btn-sm"><i class="bi bi-person-plus me-1"></i>Tambah Pengguna</a>
</div>

<?php if ($errors): ?><div class="alert alert-danger"><ul class="mb-0 ps-3" style="font-size:.82rem"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<?php if ($showForm): ?>
  <div class="card-amin mb-3">
    <div class="card-header-amin"><div><h2 class="h6 mb-1"><?= $editId ? 'Edit Pengguna' : 'Tambah Pengguna' ?></h2><div class="text-muted" style="font-size:.74rem">Password hanya perlu diisi jika ingin membuat atau mengganti password.</div></div><a href="<?= base_url('admin/pengguna.php') ?>" class="btn btn-soft btn-sm"><i class="bi bi-x-lg me-1"></i>Tutup</a></div>
    <div class="p-4">
      <form method="post" action="<?= base_url('admin/pengguna.php') ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $editId ?>">
        <div class="row g-3">
          <div class="col-md-5"><label class="form-label">Nama Lengkap</label><input type="text" name="name" class="form-control" value="<?= e($value('name')) ?>" required></div>
          <div class="col-md-4"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="<?= e($value('email')) ?>" required></div>
          <div class="col-md-3"><label class="form-label">Telepon</label><input type="tel" name="phone" class="form-control" value="<?= e($value('phone')) ?>" placeholder="08xxx"></div>
          <div class="col-md-3"><label class="form-label">Role</label><select name="role" class="form-select"><?php foreach ($roleLabels as $k => $v): ?><option value="<?= $k ?>" <?= $value('role', 'takmir') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
          <div class="col-md-3"><label class="form-label">Status Akun</label><select name="is_active" class="form-select"><option value="1" <?= (string) $value('is_active', '1') === '1' ? 'selected' : '' ?>>Aktif</option><option value="0" <?= (string) $value('is_active') === '0' ? 'selected' : '' ?>>Nonaktif</option></select></div>
          <div class="col-md-6"><label class="form-label">Password</label><input type="password" name="password" class="form-control" autocomplete="new-password" placeholder="<?= $editId ? 'Kosongkan jika tidak diubah' : 'Minimal 8 karakter' ?>" <?= $editId ? '' : 'required' ?>><div class="form-text">Gunakan minimal 8 karakter.</div></div>
        </div>
        <div class="d-flex gap-2 mt-4"><button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Simpan Pengguna</button><a href="<?= base_url('admin/pengguna.php') ?>" class="btn btn-soft">Batal</a></div>
      </form>
    </div>
  </div>
<?php endif; ?>

<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f6ee;color:#178349"><i class="bi bi-people"></i></div><div class="label">Total Pengguna</div><div class="value"><?= e((string) $totalUsers) ?></div><div class="meta"><?= e((string) $activeUsers) ?> aktif</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#fbe9e7;color:#b4443a"><i class="bi bi-shield-lock"></i></div><div class="label">Administrator</div><div class="value"><?= e((string) $roleCounts['admin']) ?></div><div class="meta">Akses penuh</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#faf3dd;color:#9b7a12"><i class="bi bi-briefcase"></i></div><div class="label">Pengurus Masjid</div><div class="value"><?= e((string) ($roleCounts['takmir'] + $roleCounts['sekretaris'] + $roleCounts['bendahara'])) ?></div><div class="meta">Takmir, sekretaris, bendahara</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f3f7;color:#1a6d80"><i class="bi bi-person-dash"></i></div><div class="label">Akun Nonaktif</div><div class="value"><?= e((string) $inactiveUsers) ?></div><div class="meta">Perlu ditinjau</div></div></div>
</div>

<div class="filter-bar">
  <form method="get" class="row g-2 align-items-end">
    <div class="col-md-5"><label class="form-label mb-1" style="font-size:.68rem">Cari</label><input type="search" name="q" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="Nama, email, telepon"></div>
    <div class="col-6 col-md-3"><label class="form-label mb-1" style="font-size:.68rem">Role</label><select name="role" class="form-select form-select-sm"><option value="">Semua role</option><?php foreach ($roleLabels as $k => $v): ?><option value="<?= $k ?>" <?= $roleFilter === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><label class="form-label mb-1" style="font-size:.68rem">Status</label><select name="active" class="form-select form-select-sm"><option value="">Semua</option><option value="1" <?= $activeFilter === '1' ? 'selected' : '' ?>>Aktif</option><option value="0" <?= $activeFilter === '0' ? 'selected' : '' ?>>Nonaktif</option></select></div>
    <div class="col-md-2"><button class="btn btn-primary btn-sm w-100" type="submit"><i class="bi bi-funnel me-1"></i>Filter</button></div>
  </form>
</div>

<div class="card-amin">
  <div class="card-header-amin"><div><h2 class="h6 mb-1">Daftar Pengguna</h2><div class="text-muted" style="font-size:.74rem"><?= e((string) count($users)) ?> pengguna ditemukan</div></div></div>
  <div class="table-responsive">
    <table class="table table-amin">
      <thead><tr><th>Pengguna</th><th>Kontak</th><th>Role</th><th>Login Terakhir</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
      <tbody>
        <?php if ($users): foreach ($users as $u): ?>
          <tr>
            <td><div class="d-flex align-items-center gap-2"><div class="avatar" style="width:38px;height:38px;font-size:.75rem"><?= e(initials($u['name'])) ?></div><div><div class="strong"><?= e($u['name']) ?><?= (int) $u['id'] === (int) auth_user()['id'] ? ' <span class="badge badge-soft-info">Anda</span>' : '' ?></div><div class="sub">Dibuat <?= e(tanggal_id($u['created_at'])) ?></div></div></div></td>
            <td class="small"><?= e($u['email']) ?><div class="sub"><?= e($u['phone'] ?: '-') ?></div></td>
            <td><span class="badge badge-soft-<?= $roleBadges[$u['role']] ?>"><?= e($roleLabels[$u['role']]) ?></span></td>
            <td class="text-muted small"><?= e($u['last_login'] ? tanggal_id($u['last_login'], true) : 'Belum pernah') ?></td>
            <td><span class="badge badge-soft-<?= (int) $u['is_active'] ? 'success' : 'muted' ?>"><?= (int) $u['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
            <td class="text-end"><div class="d-flex justify-content-end gap-1">
              <a href="<?= base_url('admin/pengguna.php?edit=' . (int) $u['id']) ?>" class="btn btn-soft btn-sm py-0 px-2" title="Edit"><i class="bi bi-pencil"></i></a>
              <button type="button" class="btn btn-soft btn-sm py-0 px-2" title="Reset password" data-bs-toggle="modal" data-bs-target="#resetModal<?= (int) $u['id'] ?>"><i class="bi bi-key"></i></button>
              <?php if ((int) $u['id'] !== (int) auth_user()['id']): ?><form method="post" action="<?= base_url('admin/pengguna.php') ?>" onsubmit="return confirm('Ubah status aktif pengguna ini?')"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_active"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><button class="btn btn-soft btn-sm py-0 px-2" title="Aktif/nonaktif"><i class="bi bi-power"></i></button></form><?php endif; ?>
            </div></td>
          </tr>
        <?php endforeach; else: ?><tr><td colspan="6"><div class="empty-state"><i class="bi bi-people"></i><p>Tidak ada pengguna sesuai filter.</p></div></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php foreach ($users as $u): ?>
  <div class="modal fade" id="resetModal<?= (int) $u['id'] ?>" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><form method="post" action="<?= base_url('admin/pengguna.php') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="reset_password"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><div class="modal-header"><h5 class="modal-title h6">Reset Password <?= e($u['name']) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><label class="form-label">Password Baru</label><input type="password" name="new_password" class="form-control" minlength="8" required><div class="form-text">Minimal 8 karakter. Sampaikan password baru secara aman kepada pengguna.</div></div><div class="modal-footer"><button type="button" class="btn btn-soft btn-sm" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-primary btn-sm">Simpan Password</button></div></form></div></div></div>
<?php endforeach; ?>
<?php include __DIR__ . '/../includes/layout_admin_footer.php'; ?>
