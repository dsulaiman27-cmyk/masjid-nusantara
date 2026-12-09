<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();

$role = auth_user()['role'] ?? '';
$canManage = is_admin_role() || in_array($role, ['takmir', 'sekretaris'], true);
$errors = [];
$editId = (int) get('edit', 0);
$showForm = $canManage && (get('action') === 'new' || $editId > 0);
$editData = null;

if ($editId > 0) {
    $stmt = db()->prepare('SELECT * FROM jamaah WHERE id = ? LIMIT 1');
    $stmt->execute([$editId]);
    $editData = $stmt->fetch() ?: null;
    if (!$editData) {
        flash('warning', 'Data jamaah tidak ditemukan.');
        redirect('admin/jamaah.php');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canManage) {
        flash('danger', 'Pengelolaan data jamaah hanya untuk administrator dan takmir.');
        redirect('admin/jamaah.php');
    }
    $action = (string) post('action');
    $id = (int) post('id');

    if ($action === 'save') {
        $fullName = trim((string) post('full_name'));
        $nik = trim((string) post('nik'));
        $gender = (string) post('gender');
        $birthDate = (string) post('birth_date');
        $phone = trim((string) post('phone'));
        $email = trim((string) post('email'));
        $address = trim((string) post('address'));
        $rt = trim((string) post('rt'));
        $rw = trim((string) post('rw'));
        $kelurahan = trim((string) post('kelurahan'));
        $kecamatan = trim((string) post('kecamatan'));
        $city = trim((string) post('city'));
        $province = trim((string) post('province'));
        $occupation = trim((string) post('occupation'));
        $marital = (string) post('marital_status');
        $familyCount = (int) post('family_count', 1);
        $memberStatus = (string) post('member_status');
        $skills = trim((string) post('skills'));
        $notes = trim((string) post('notes'));
        $isActive = post('is_active') === '1' ? 1 : 0;
        $joinedAt = (string) post('joined_at');

        if (mb_strlen($fullName) < 3) $errors[] = 'Nama lengkap minimal 3 karakter.';
        if ($nik !== '' && !preg_match('/^\d{8,20}$/', $nik)) $errors[] = 'NIK harus 8–20 digit angka.';
        if (!in_array($gender, ['', 'L', 'P'], true)) $errors[] = 'Jenis kelamin tidak valid.';
        if ($birthDate !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthDate) || $birthDate > date('Y-m-d'))) $errors[] = 'Tanggal lahir tidak valid.';
        if ($phone !== '' && !preg_match('/^[0-9+\-\s]{8,25}$/', $phone)) $errors[] = 'Nomor telepon tidak valid.';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Format email tidak valid.';
        if (!in_array($marital, ['', 'belum_menikah', 'menikah', 'janda', 'duda'], true)) $errors[] = 'Status pernikahan tidak valid.';
        if ($familyCount < 1 || $familyCount > 50) $errors[] = 'Jumlah anggota keluarga harus 1–50.';
        if (!in_array($memberStatus, ['jamaah', 'relawan', 'pengurus'], true)) $errors[] = 'Status keanggotaan tidak valid.';
        if ($joinedAt !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $joinedAt)) $errors[] = 'Tanggal bergabung tidak valid.';
        if (mb_strlen($notes) > 1000) $errors[] = 'Catatan maksimal 1.000 karakter.';

        if (!$errors) {
            $params = [
                $fullName, $nik ?: null, $gender ?: null, $birthDate ?: null, $phone ?: null, $email ?: null,
                $address ?: null, $rt ?: null, $rw ?: null, $kelurahan ?: null, $kecamatan ?: null, $city ?: null,
                $province ?: null, $occupation ?: null, $marital ?: null, $familyCount, $memberStatus, $skills ?: null,
                $notes ?: null, $isActive, $joinedAt ?: null,
            ];
            if ($id > 0) {
                $params[] = $id;
                $stmt = db()->prepare('UPDATE jamaah SET full_name=?, nik=?, gender=?, birth_date=?, phone=?, email=?, address=?, rt=?, rw=?, kelurahan=?, kecamatan=?, city=?, province=?, occupation=?, marital_status=?, family_count=?, member_status=?, skills=?, notes=?, is_active=?, joined_at=? WHERE id=?');
                $stmt->execute($params);
                log_activity('update', 'jamaah', 'Memperbarui data jamaah #' . $id);
                flash('success', 'Data jamaah berhasil diperbarui.');
            } else {
                $stmt = db()->prepare('INSERT INTO jamaah (full_name, nik, gender, birth_date, phone, email, address, rt, rw, kelurahan, kecamatan, city, province, occupation, marital_status, family_count, member_status, skills, notes, is_active, joined_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                $stmt->execute($params);
                $newId = (int) db()->lastInsertId();
                log_activity('create', 'jamaah', 'Menambah jamaah #' . $newId);
                flash('success', 'Jamaah baru berhasil ditambahkan.');
            }
            redirect('admin/jamaah.php');
        }
    }

    if ($action === 'toggle_active') {
        $stmt = db()->prepare('UPDATE jamaah SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?');
        $stmt->execute([$id]);
        log_activity('update', 'jamaah', 'Mengubah status aktif jamaah #' . $id);
        flash('success', 'Status aktif jamaah diperbarui.');
        redirect('admin/jamaah.php');
    }
}

$search = trim((string) get('q', ''));
$statusFilter = (string) get('status', '');
$activeFilter = (string) get('active', '');
if (!in_array($statusFilter, ['', 'jamaah', 'relawan', 'pengurus'], true)) $statusFilter = '';
if (!in_array($activeFilter, ['', '1', '0'], true)) $activeFilter = '';
$page = max(1, (int) get('page', 1));
$perPage = 20;

$where = [];
$params = [];
if ($search !== '') {
    $where[] = '(full_name LIKE ? OR nik LIKE ? OR phone LIKE ? OR email LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($statusFilter !== '') { $where[] = 'member_status = ?'; $params[] = $statusFilter; }
if ($activeFilter !== '') { $where[] = 'is_active = ?'; $params[] = (int) $activeFilter; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt = db()->prepare('SELECT COUNT(*) FROM jamaah ' . $whereSql);
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$listStmt = db()->prepare('SELECT * FROM jamaah ' . $whereSql . ' ORDER BY is_active DESC, full_name ASC LIMIT ' . $perPage . ' OFFSET ' . $offset);
$listStmt->execute($params);
$jamaahList = $listStmt->fetchAll();

if (get('format') === 'csv') {
    $exportStmt = db()->prepare('SELECT * FROM jamaah ' . $whereSql . ' ORDER BY full_name ASC');
    $exportStmt->execute($params);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="data-jamaah-' . date('Ymd') . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Nama', 'NIK', 'L/P', 'Tanggal Lahir', 'Telepon', 'Email', 'Alamat', 'RT', 'RW', 'Kelurahan', 'Kecamatan', 'Kota', 'Provinsi', 'Pekerjaan', 'Status Pernikahan', 'Anggota Keluarga', 'Status', 'Aktif', 'Bergabung']);
    foreach ($exportStmt->fetchAll() as $row) {
        fputcsv($out, [$row['full_name'], $row['nik'], $row['gender'], $row['birth_date'], $row['phone'], $row['email'], $row['address'], $row['rt'], $row['rw'], $row['kelurahan'], $row['kecamatan'], $row['city'], $row['province'], $row['occupation'], $row['marital_status'], $row['family_count'], $row['member_status'], (int) $row['is_active'] ? 'Ya' : 'Tidak', $row['joined_at']]);
    }
    fclose($out);
    exit;
}

$totalActive = (int) db()->query('SELECT COUNT(*) FROM jamaah WHERE is_active = 1')->fetchColumn();
$totalFamily = (int) db()->query('SELECT COALESCE(SUM(family_count),0) FROM jamaah WHERE is_active = 1')->fetchColumn();
$totalRelawan = (int) db()->query("SELECT COUNT(*) FROM jamaah WHERE is_active = 1 AND member_status = 'relawan'")->fetchColumn();

$form = $editData ?: [];
$value = function (string $key, $default = '') use ($form) {
    return post($key, $form[$key] ?? $default);
};

$pageTitle = 'Data Jamaah';
$pageSubtitle = 'Database jamaah dan anggota keluarga';
$activeNav = 'jamaah';
include __DIR__ . '/../includes/layout_admin_header.php';
?>
<div class="page-heading">
  <div><h1>Data Jamaah</h1><p>Kelola data jamaah, relawan, dan pengurus masjid.</p></div>
  <div class="d-flex gap-2">
    <a href="<?= base_url('admin/jamaah.php?' . http_build_query(array_filter(['q' => $search, 'status' => $statusFilter, 'active' => $activeFilter, 'format' => 'csv']))) ?>" class="btn btn-soft btn-sm"><i class="bi bi-download me-1"></i>CSV</a>
    <?php if ($canManage): ?><a href="<?= base_url('admin/jamaah.php?action=new') ?>" class="btn btn-primary btn-sm"><i class="bi bi-person-plus me-1"></i>Tambah Jamaah</a><?php endif; ?>
  </div>
</div>

<?php if ($errors): ?><div class="alert alert-danger"><div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle me-2"></i>Periksa kembali data</div><ul class="mb-0 ps-3" style="font-size:.82rem"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<?php if ($showForm): ?>
  <div class="card-amin mb-3">
    <div class="card-header-amin"><div><h2 class="h6 mb-1"><?= $editId ? 'Edit Data Jamaah' : 'Tambah Jamaah Baru' ?></h2><div class="text-muted" style="font-size:.74rem">Lengkapi data identitas dan domisili jamaah.</div></div><a href="<?= base_url('admin/jamaah.php') ?>" class="btn btn-soft btn-sm"><i class="bi bi-x-lg me-1"></i>Tutup</a></div>
    <div class="p-4">
      <form method="post" action="<?= base_url('admin/jamaah.php') ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $editId ?>">
        <h3 class="h6 text-green mb-3">Identitas</h3>
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label">Nama Lengkap <span class="text-danger">*</span></label><input type="text" name="full_name" class="form-control" value="<?= e($value('full_name')) ?>" required></div>
          <div class="col-md-3"><label class="form-label">NIK</label><input type="text" name="nik" class="form-control" value="<?= e($value('nik')) ?>" inputmode="numeric" maxlength="20"></div>
          <div class="col-md-3"><label class="form-label">Jenis Kelamin</label><select name="gender" class="form-select"><option value="">Pilih</option><option value="L" <?= $value('gender') === 'L' ? 'selected' : '' ?>>Laki-laki</option><option value="P" <?= $value('gender') === 'P' ? 'selected' : '' ?>>Perempuan</option></select></div>
          <div class="col-md-3"><label class="form-label">Tanggal Lahir</label><input type="date" name="birth_date" class="form-control" value="<?= e($value('birth_date')) ?>" max="<?= e(date('Y-m-d')) ?>"></div>
          <div class="col-md-3"><label class="form-label">Telepon</label><input type="tel" name="phone" class="form-control" value="<?= e($value('phone')) ?>" placeholder="08xxx"></div>
          <div class="col-md-6"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="<?= e($value('email')) ?>" placeholder="nama@email.com"></div>
        </div>
        <h3 class="h6 text-green mb-3 mt-4">Domisili</h3>
        <div class="row g-3">
          <div class="col-6 col-md-2"><label class="form-label">RT</label><input type="text" name="rt" class="form-control" value="<?= e($value('rt')) ?>"></div>
          <div class="col-6 col-md-2"><label class="form-label">RW</label><input type="text" name="rw" class="form-control" value="<?= e($value('rw')) ?>"></div>
          <div class="col-md-4"><label class="form-label">Kelurahan</label><input type="text" name="kelurahan" class="form-control" value="<?= e($value('kelurahan')) ?>"></div>
          <div class="col-md-4"><label class="form-label">Kecamatan</label><input type="text" name="kecamatan" class="form-control" value="<?= e($value('kecamatan')) ?>"></div>
          <div class="col-md-6"><label class="form-label">Kota / Kabupaten</label><input type="text" name="city" class="form-control" value="<?= e($value('city', setting('city'))) ?>"></div>
          <div class="col-md-6"><label class="form-label">Provinsi</label><input type="text" name="province" class="form-control" value="<?= e($value('province', setting('province'))) ?>"></div>
          <div class="col-12"><label class="form-label">Alamat Lengkap</label><textarea name="address" class="form-control" rows="2"><?= e($value('address')) ?></textarea></div>
        </div>
        <h3 class="h6 text-green mb-3 mt-4">Data Sosial</h3>
        <div class="row g-3">
          <div class="col-md-4"><label class="form-label">Pekerjaan</label><input type="text" name="occupation" class="form-control" value="<?= e($value('occupation')) ?>"></div>
          <div class="col-md-4"><label class="form-label">Status Pernikahan</label><select name="marital_status" class="form-select"><option value="">Pilih</option><?php foreach (['belum_menikah' => 'Belum Menikah', 'menikah' => 'Menikah', 'janda' => 'Janda', 'duda' => 'Duda'] as $k => $v): ?><option value="<?= $k ?>" <?= $value('marital_status') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
          <div class="col-md-4"><label class="form-label">Jumlah Anggota Keluarga</label><input type="number" name="family_count" class="form-control" value="<?= e((string) $value('family_count', 1)) ?>" min="1" max="50"></div>
          <div class="col-md-4"><label class="form-label">Status Keanggotaan</label><select name="member_status" class="form-select"><?php foreach (['jamaah' => 'Jamaah', 'relawan' => 'Relawan', 'pengurus' => 'Pengurus'] as $k => $v): ?><option value="<?= $k ?>" <?= $value('member_status', 'jamaah') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
          <div class="col-md-4"><label class="form-label">Tanggal Bergabung</label><input type="date" name="joined_at" class="form-control" value="<?= e($value('joined_at', date('Y-m-d'))) ?>"></div>
          <div class="col-md-4"><label class="form-label">Status Aktif</label><select name="is_active" class="form-select"><option value="1" <?= (string) $value('is_active', '1') === '1' ? 'selected' : '' ?>>Aktif</option><option value="0" <?= (string) $value('is_active') === '0' ? 'selected' : '' ?>>Tidak aktif</option></select></div>
          <div class="col-md-6"><label class="form-label">Keahlian / Potensi</label><input type="text" name="skills" class="form-control" value="<?= e($value('skills')) ?>" placeholder="Mis. desain, kesehatan, mengajar"></div>
          <div class="col-md-6"><label class="form-label">Catatan</label><input type="text" name="notes" class="form-control" value="<?= e($value('notes')) ?>" placeholder="Catatan internal"></div>
        </div>
        <div class="d-flex gap-2 mt-4"><button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Simpan Data</button><a href="<?= base_url('admin/jamaah.php') ?>" class="btn btn-soft">Batal</a></div>
      </form>
    </div>
  </div>
<?php endif; ?>

<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f6ee;color:#178349"><i class="bi bi-people"></i></div><div class="label">Jamaah Aktif</div><div class="value"><?= e((string) $totalActive) ?></div><div class="meta">Terdaftar di database</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f3f7;color:#1a6d80"><i class="bi bi-house-heart"></i></div><div class="label">Total Anggota Keluarga</div><div class="value"><?= e((string) $totalFamily) ?></div><div class="meta">Dari jamaah aktif</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#faf3dd;color:#9b7a12"><i class="bi bi-hand-thumbs-up"></i></div><div class="label">Relawan</div><div class="value"><?= e((string) $totalRelawan) ?></div><div class="meta">Siap membantu kegiatan</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#f1edfa;color:#6b51a8"><i class="bi bi-person-badge"></i></div><div class="label">Hasil Filter</div><div class="value"><?= e((string) $total) ?></div><div class="meta">Data sesuai pencarian</div></div></div>
</div>

<div class="filter-bar">
  <form method="get" class="row g-2 align-items-end">
    <div class="col-md-4"><label class="form-label mb-1" style="font-size:.68rem">Cari</label><input type="search" name="q" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="Nama, NIK, telepon, email"></div>
    <div class="col-6 col-md-3"><label class="form-label mb-1" style="font-size:.68rem">Keanggotaan</label><select name="status" class="form-select form-select-sm"><option value="">Semua</option><?php foreach (['jamaah' => 'Jamaah', 'relawan' => 'Relawan', 'pengurus' => 'Pengurus'] as $k => $v): ?><option value="<?= $k ?>" <?= $statusFilter === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-3"><label class="form-label mb-1" style="font-size:.68rem">Status</label><select name="active" class="form-select form-select-sm"><option value="">Semua</option><option value="1" <?= $activeFilter === '1' ? 'selected' : '' ?>>Aktif</option><option value="0" <?= $activeFilter === '0' ? 'selected' : '' ?>>Tidak aktif</option></select></div>
    <div class="col-md-2"><button class="btn btn-primary btn-sm w-100" type="submit"><i class="bi bi-search me-1"></i>Cari</button></div>
  </form>
</div>

<div class="card-amin">
  <div class="card-header-amin"><div><h2 class="h6 mb-1">Daftar Jamaah</h2><div class="text-muted" style="font-size:.74rem"><?= e((string) $total) ?> data ditemukan</div></div><span class="badge badge-soft-green">Halaman <?= e((string) $page) ?>/<?= e((string) $totalPages) ?></span></div>
  <div class="table-responsive">
    <table class="table table-amin">
      <thead><tr><th>Nama</th><th>Kontak</th><th>Domisili</th><th>Keluarga</th><th>Status</th><th>Bergabung</th><th class="text-end">Aksi</th></tr></thead>
      <tbody>
        <?php if ($jamaahList): foreach ($jamaahList as $j): ?>
          <tr>
            <td><div class="d-flex align-items-center gap-2"><div class="avatar" style="width:36px;height:36px;font-size:.75rem"><?= e(initials($j['full_name'])) ?></div><div><div class="strong"><?= e($j['full_name']) ?><?= (int) $j['is_active'] ? '' : ' <span class="badge badge-soft-muted">Nonaktif</span>' ?></div><div class="sub"><?= e($j['nik'] ? 'NIK ' . $j['nik'] : ($j['gender'] === 'L' ? 'Laki-laki' : ($j['gender'] === 'P' ? 'Perempuan' : '-')) ) ?></div></div></div></td>
            <td class="small"><?= e($j['phone'] ?: '-') ?><div class="sub"><?= e($j['email'] ?: '') ?></div></td>
            <td class="small"><?= e(trim(($j['kelurahan'] ? 'Kel. ' . $j['kelurahan'] : '') . ($j['rt'] ? ' RT ' . $j['rt'] : '') . ($j['rw'] ? '/RW ' . $j['rw'] : '')) ?: '-') ?><div class="sub"><?= e($j['city'] ?: '') ?></div></td>
            <td class="text-center"><?= (int) $j['family_count'] ?></td>
            <td><span class="badge badge-soft-<?= $j['member_status'] === 'pengurus' ? 'info' : ($j['member_status'] === 'relawan' ? 'gold' : 'success') ?>"><?= e(ucfirst($j['member_status'])) ?></span><?php if ($j['user_id']): ?><div class="sub"><i class="bi bi-person-check"></i> Punya akun</div><?php endif; ?></td>
            <td class="text-muted small"><?= e($j['joined_at'] ? tanggal_id($j['joined_at']) : '-') ?></td>
            <td class="text-end"><div class="d-flex justify-content-end gap-1">
              <?php if ($canManage): ?><a href="<?= base_url('admin/jamaah.php?edit=' . (int) $j['id']) ?>" class="btn btn-soft btn-sm py-0 px-2" title="Edit"><i class="bi bi-pencil"></i></a>
                <form method="post" action="<?= base_url('admin/jamaah.php') ?>" onsubmit="return confirm('Ubah status aktif jamaah ini?')"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_active"><input type="hidden" name="id" value="<?= (int) $j['id'] ?>"><button class="btn btn-soft btn-sm py-0 px-2" title="Aktif/nonaktif"><i class="bi bi-power"></i></button></form>
              <?php endif; ?>
            </div></td>
          </tr>
        <?php endforeach; else: ?><tr><td colspan="7"><div class="empty-state"><i class="bi bi-people"></i><p>Tidak ada data jamaah sesuai filter.</p></div></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($totalPages > 1): $qs = ['q' => $search, 'status' => $statusFilter, 'active' => $activeFilter]; ?>
    <div class="p-3 border-top"><nav><ul class="pagination pagination-sm mb-0 justify-content-center">
      <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?><li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="<?= base_url('admin/jamaah.php?' . http_build_query(array_merge($qs, ['page' => $i]))) ?>"><?= $i ?></a></li><?php endfor; ?>
    </ul></nav></div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/../includes/layout_admin_footer.php'; ?>
