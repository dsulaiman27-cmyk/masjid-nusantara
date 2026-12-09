<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();

$canManage = is_admin_role() || in_array((auth_user()['role'] ?? ''), ['takmir', 'sekretaris'], true);
$errors = [];
$editId = (int) get('edit', 0);
$maintenanceId = (int) get('maintenance', 0);
$showForm = $canManage && (get('action') === 'new' || $editId > 0);
$editData = null;
$maintenanceAsset = null;

if ($editId > 0) {
    $stmt = db()->prepare('SELECT * FROM assets WHERE id = ? LIMIT 1');
    $stmt->execute([$editId]);
    $editData = $stmt->fetch() ?: null;
    if (!$editData) { flash('warning', 'Aset tidak ditemukan.'); redirect('admin/aset.php'); }
}
if ($maintenanceId > 0) {
    $stmt = db()->prepare('SELECT * FROM assets WHERE id = ? LIMIT 1');
    $stmt->execute([$maintenanceId]);
    $maintenanceAsset = $stmt->fetch() ?: null;
    if (!$maintenanceAsset) { flash('warning', 'Aset tidak ditemukan.'); redirect('admin/aset.php'); }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canManage) {
        flash('danger', 'Pengelolaan aset hanya untuk administrator dan takmir.');
        redirect('admin/aset.php');
    }
    $action = (string) post('action');
    $id = (int) post('id');

    if ($action === 'save') {
        $category = trim((string) post('category'));
        $code = strtoupper(trim((string) post('code')));
        $name = trim((string) post('name'));
        $quantity = (int) post('quantity', 1);
        $unit = trim((string) post('unit'));
        $condition = (string) post('item_condition');
        $location = trim((string) post('location'));
        $acquiredDate = (string) post('acquired_date');
        $valueAmount = (float) preg_replace('/[^0-9]/', '', (string) post('value'));
        $notes = trim((string) post('notes'));

        if ($category === '' || mb_strlen($category) > 80) $errors[] = 'Kategori wajib diisi (maks. 80 karakter).';
        if (!preg_match('/^[A-Z0-9\-]{3,40}$/', $code)) $errors[] = 'Kode aset 3–40 karakter (huruf, angka, tanda hubung).';
        if (mb_strlen($name) < 3) $errors[] = 'Nama aset minimal 3 karakter.';
        if ($quantity < 1 || $quantity > 100000) $errors[] = 'Jumlah tidak valid.';
        if ($unit === '') $errors[] = 'Satuan wajib diisi.';
        if (!in_array($condition, ['baik', 'rusak_ringan', 'rusak_berat'], true)) $errors[] = 'Kondisi tidak valid.';
        if ($acquiredDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $acquiredDate)) $errors[] = 'Tanggal perolehan tidak valid.';
        if ($valueAmount < 0) $errors[] = 'Nilai aset tidak valid.';
        if (mb_strlen($notes) > 1000) $errors[] = 'Catatan maksimal 1.000 karakter.';

        $dup = db()->prepare('SELECT id FROM assets WHERE code = ? AND id <> ? LIMIT 1');
        $dup->execute([$code, $id]);
        if ($dup->fetchColumn()) $errors[] = 'Kode aset sudah digunakan.';

        if (!$errors) {
            try {
                $photo = upload_file('photo', 'assets', ['jpg', 'jpeg', 'png', 'webp'], 3145728);
                if ($id > 0) {
                    $oldStmt = db()->prepare('SELECT photo FROM assets WHERE id = ?');
                    $oldStmt->execute([$id]);
                    $oldPhoto = $oldStmt->fetchColumn();
                    $photo = $photo ?: $oldPhoto;
                    $stmt = db()->prepare('UPDATE assets SET category=?, code=?, name=?, quantity=?, unit=?, item_condition=?, location=?, acquired_date=?, value=?, photo=?, notes=? WHERE id=?');
                    $stmt->execute([$category, $code, $name, $quantity, $unit, $condition, $location ?: null, $acquiredDate ?: null, $valueAmount, $photo ?: null, $notes ?: null, $id]);
                    log_activity('update', 'assets', 'Memperbarui aset ' . $code);
                    flash('success', 'Data aset berhasil diperbarui.');
                } else {
                    $stmt = db()->prepare('INSERT INTO assets (category, code, name, quantity, unit, item_condition, location, acquired_date, value, photo, notes) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
                    $stmt->execute([$category, $code, $name, $quantity, $unit, $condition, $location ?: null, $acquiredDate ?: null, $valueAmount, $photo ?: null, $notes ?: null]);
                    log_activity('create', 'assets', 'Menambah aset ' . $code);
                    flash('success', 'Aset baru berhasil ditambahkan.');
                }
                redirect('admin/aset.php');
            } catch (Throwable $e) {
                $errors[] = 'Gagal menyimpan aset: ' . $e->getMessage();
            }
        }
    }

    if ($action === 'add_maintenance') {
        $assetId = (int) post('asset_id');
        $date = (string) post('maintenance_date');
        $description = trim((string) post('description'));
        $cost = (float) preg_replace('/[^0-9]/', '', (string) post('cost'));
        $performedBy = trim((string) post('performed_by'));
        if (mb_strlen($description) < 3) $errors[] = 'Deskripsi pemeliharaan minimal 3 karakter.';
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > date('Y-m-d')) $errors[] = 'Tanggal pemeliharaan tidak valid.';
        if ($cost < 0) $errors[] = 'Biaya tidak valid.';
        if (!$errors) {
            $stmt = db()->prepare('INSERT INTO asset_maintenance (asset_id, maintenance_date, description, cost, performed_by) VALUES (?,?,?,?,?)');
            $stmt->execute([$assetId, $date, $description, $cost, $performedBy ?: null]);
            log_activity('maintenance', 'assets', 'Mencatat pemeliharaan aset #' . $assetId);
            flash('success', 'Catatan pemeliharaan berhasil disimpan.');
            redirect('admin/aset.php');
        }
        $maintenanceId = $assetId;
    }

    if ($action === 'delete') {
        if (!is_admin_role()) {
            flash('danger', 'Hapus aset hanya dapat dilakukan administrator.');
            redirect('admin/aset.php');
        }
        $stmt = db()->prepare('DELETE FROM assets WHERE id = ?');
        $stmt->execute([$id]);
        log_activity('delete', 'assets', 'Menghapus aset #' . $id);
        flash('success', 'Aset berhasil dihapus.');
        redirect('admin/aset.php');
    }
}

$search = trim((string) get('q', ''));
$categoryFilter = trim((string) get('category', ''));
$conditionFilter = (string) get('condition', '');
if (!in_array($conditionFilter, ['', 'baik', 'rusak_ringan', 'rusak_berat'], true)) $conditionFilter = '';

$where = [];
$params = [];
if ($search !== '') { $where[] = '(name LIKE ? OR code LIKE ? OR location LIKE ?)'; $like = '%' . $search . '%'; array_push($params, $like, $like, $like); }
if ($categoryFilter !== '') { $where[] = 'category = ?'; $params[] = $categoryFilter; }
if ($conditionFilter !== '') { $where[] = 'item_condition = ?'; $params[] = $conditionFilter; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = db()->prepare('SELECT * FROM assets ' . $whereSql . ' ORDER BY category ASC, name ASC');
$stmt->execute($params);
$assets = $stmt->fetchAll();
$categories = db()->query('SELECT DISTINCT category FROM assets ORDER BY category')->fetchAll(PDO::FETCH_COLUMN);

$totalValue = (float) db()->query('SELECT COALESCE(SUM(value * quantity),0) FROM assets')->fetchColumn();
$totalItems = (int) db()->query('SELECT COALESCE(SUM(quantity),0) FROM assets')->fetchColumn();
$damaged = (int) db()->query("SELECT COUNT(*) FROM assets WHERE item_condition <> 'baik'")->fetchColumn();
$maintenanceCost = (float) db()->query('SELECT COALESCE(SUM(cost),0) FROM asset_maintenance')->fetchColumn();
$recentMaintenance = db()->query('SELECT m.*, a.name asset_name, a.code asset_code FROM asset_maintenance m JOIN assets a ON a.id = m.asset_id ORDER BY m.maintenance_date DESC, m.id DESC LIMIT 15')->fetchAll();

$form = $editData ?: [];
$value = function (string $key, $default = '') use ($form) { return post($key, $form[$key] ?? $default); };

$pageTitle = 'Aset & Inventaris';
$pageSubtitle = 'Pencatatan aset dan pemeliharaan';
$activeNav = 'assets';
include __DIR__ . '/../includes/layout_admin_header.php';
?>
<div class="page-heading">
  <div><h1>Aset & Inventaris</h1><p>Catat aset masjid, kondisi, nilai, dan riwayat pemeliharaannya.</p></div>
  <?php if ($canManage): ?><div class="d-flex gap-2"><a href="<?= base_url('admin/aset.php?action=new') ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Tambah Aset</a></div><?php endif; ?>
</div>

<?php if ($errors): ?><div class="alert alert-danger"><div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle me-2"></i>Periksa kembali data</div><ul class="mb-0 ps-3" style="font-size:.82rem"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<?php if ($showForm): ?>
  <div class="card-amin mb-3">
    <div class="card-header-amin"><div><h2 class="h6 mb-1"><?= $editId ? 'Edit Aset' : 'Tambah Aset Baru' ?></h2><div class="text-muted" style="font-size:.74rem">Gunakan kode unik untuk memudahkan inventarisasi.</div></div><a href="<?= base_url('admin/aset.php') ?>" class="btn btn-soft btn-sm"><i class="bi bi-x-lg me-1"></i>Tutup</a></div>
    <div class="p-4">
      <form method="post" action="<?= base_url('admin/aset.php') ?>" enctype="multipart/form-data">
        <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $editId ?>">
        <div class="row g-3">
          <div class="col-md-4"><label class="form-label">Kode Aset <span class="text-danger">*</span></label><input type="text" name="code" class="form-control" value="<?= e($value('code', 'AST-' . str_pad((string) (count($assets) + 1), 3, '0', STR_PAD_LEFT))) ?>" placeholder="AST-001" required></div>
          <div class="col-md-4"><label class="form-label">Kategori <span class="text-danger">*</span></label><input type="text" name="category" class="form-control" list="categoryList" value="<?= e($value('category', 'Umum')) ?>" required><datalist id="categoryList"><?php foreach ($categories as $cat): ?><option value="<?= e($cat) ?>"><?php endforeach; ?></datalist></div>
          <div class="col-md-4"><label class="form-label">Nama Aset <span class="text-danger">*</span></label><input type="text" name="name" class="form-control" value="<?= e($value('name')) ?>" required></div>
          <div class="col-6 col-md-2"><label class="form-label">Jumlah</label><input type="number" name="quantity" class="form-control" value="<?= e((string) $value('quantity', 1)) ?>" min="1" required></div>
          <div class="col-6 col-md-2"><label class="form-label">Satuan</label><input type="text" name="unit" class="form-control" value="<?= e($value('unit', 'unit')) ?>" required></div>
          <div class="col-md-4"><label class="form-label">Kondisi</label><select name="item_condition" class="form-select"><?php foreach (['baik' => 'Baik', 'rusak_ringan' => 'Rusak Ringan', 'rusak_berat' => 'Rusak Berat'] as $k => $v): ?><option value="<?= $k ?>" <?= $value('item_condition', 'baik') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
          <div class="col-md-4"><label class="form-label">Lokasi</label><input type="text" name="location" class="form-control" value="<?= e($value('location')) ?>" placeholder="Ruang Utama / Gudang"></div>
          <div class="col-md-3"><label class="form-label">Tanggal Perolehan</label><input type="date" name="acquired_date" class="form-control" value="<?= e($value('acquired_date')) ?>" max="<?= e(date('Y-m-d')) ?>"></div>
          <div class="col-md-3"><label class="form-label">Nilai Per Unit</label><div class="input-group"><span class="input-group-text">Rp</span><input type="text" name="value" class="form-control" value="<?= e($value('value')) ?>" inputmode="numeric" placeholder="0"></div></div>
          <div class="col-md-6"><label class="form-label">Foto Aset</label><input type="file" name="photo" class="form-control" accept="image/jpeg,image/png,image/webp"><div class="form-text">JPG, PNG, WEBP maks. 3 MB.<?= !empty($editData['photo']) ? ' Kosongkan jika tidak ingin mengganti foto.' : '' ?></div></div>
          <div class="col-md-6"><label class="form-label">Catatan</label><input type="text" name="notes" class="form-control" value="<?= e($value('notes')) ?>" placeholder="Informasi tambahan"></div>
        </div>
        <div class="d-flex gap-2 mt-4"><button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Simpan Aset</button><a href="<?= base_url('admin/aset.php') ?>" class="btn btn-soft">Batal</a></div>
      </form>
    </div>
  </div>
<?php endif; ?>

<?php if ($maintenanceAsset && $canManage): ?>
  <div class="card-amin mb-3">
    <div class="card-header-amin"><div><h2 class="h6 mb-1">Pemeliharaan: <?= e($maintenanceAsset['name']) ?></h2><div class="text-muted" style="font-size:.74rem"><?= e($maintenanceAsset['code']) ?> · <?= e($maintenanceAsset['location'] ?: 'Tanpa lokasi') ?></div></div><a href="<?= base_url('admin/aset.php') ?>" class="btn btn-soft btn-sm"><i class="bi bi-x-lg me-1"></i>Tutup</a></div>
    <div class="p-4">
      <form method="post" action="<?= base_url('admin/aset.php') ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="add_maintenance"><input type="hidden" name="asset_id" value="<?= (int) $maintenanceAsset['id'] ?>">
        <div class="row g-3">
          <div class="col-md-3"><label class="form-label">Tanggal</label><input type="date" name="maintenance_date" class="form-control" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required></div>
          <div class="col-md-5"><label class="form-label">Deskripsi</label><input type="text" name="description" class="form-control" placeholder="Mis. penggantian lampu proyektor" required></div>
          <div class="col-md-4"><label class="form-label">Biaya</label><div class="input-group"><span class="input-group-text">Rp</span><input type="text" name="cost" class="form-control" value="0" inputmode="numeric"></div></div>
          <div class="col-md-4"><label class="form-label">Dikerjakan Oleh</label><input type="text" name="performed_by" class="form-control" placeholder="Teknisi / petugas"></div>
          <div class="col-md-8 d-flex align-items-end"><button type="submit" class="btn btn-primary"><i class="bi bi-tools me-1"></i>Simpan Pemeliharaan</button></div>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f6ee;color:#178349"><i class="bi bi-box-seam"></i></div><div class="label">Jenis Aset</div><div class="value"><?= e((string) count($assets)) ?></div><div class="meta"><?= e((string) $totalItems) ?> unit total</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#faf3dd;color:#9b7a12"><i class="bi bi-cash-stack"></i></div><div class="label">Nilai Inventaris</div><div class="value" style="font-size:1.1rem"><?= e(rupiah($totalValue)) ?></div><div class="meta">Akumulasi nilai aset</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#fbe9e7;color:#b4443a"><i class="bi bi-exclamation-triangle"></i></div><div class="label">Perlu Perhatian</div><div class="value"><?= e((string) $damaged) ?></div><div class="meta">Rusak ringan / berat</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f3f7;color:#1a6d80"><i class="bi bi-tools"></i></div><div class="label">Biaya Pemeliharaan</div><div class="value" style="font-size:1.1rem"><?= e(rupiah($maintenanceCost)) ?></div><div class="meta">Seluruh riwayat</div></div></div>
</div>

<div class="filter-bar">
  <form method="get" class="row g-2 align-items-end">
    <div class="col-md-4"><label class="form-label mb-1" style="font-size:.68rem">Cari</label><input type="search" name="q" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="Nama, kode, lokasi"></div>
    <div class="col-6 col-md-3"><label class="form-label mb-1" style="font-size:.68rem">Kategori</label><select name="category" class="form-select form-select-sm"><option value="">Semua kategori</option><?php foreach ($categories as $cat): ?><option value="<?= e($cat) ?>" <?= $categoryFilter === $cat ? 'selected' : '' ?>><?= e($cat) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-3"><label class="form-label mb-1" style="font-size:.68rem">Kondisi</label><select name="condition" class="form-select form-select-sm"><option value="">Semua kondisi</option><?php foreach (['baik' => 'Baik', 'rusak_ringan' => 'Rusak Ringan', 'rusak_berat' => 'Rusak Berat'] as $k => $v): ?><option value="<?= $k ?>" <?= $conditionFilter === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><button class="btn btn-primary btn-sm w-100" type="submit"><i class="bi bi-funnel me-1"></i>Filter</button></div>
  </form>
</div>

<div class="card-amin">
  <div class="card-header-amin"><div><h2 class="h6 mb-1">Daftar Aset</h2><div class="text-muted" style="font-size:.74rem"><?= e((string) count($assets)) ?> jenis aset</div></div></div>
  <div class="table-responsive">
    <table class="table table-amin">
      <thead><tr><th>Aset</th><th>Kategori</th><th class="text-center">Jumlah</th><th>Kondisi</th><th>Lokasi</th><th class="text-end">Nilai</th><th class="text-end">Aksi</th></tr></thead>
      <tbody>
        <?php if ($assets): foreach ($assets as $a): ?>
          <tr>
            <td><div class="d-flex align-items-center gap-2"><?php if ($a['photo']): ?><img src="<?= upload_url($a['photo']) ?>" alt="" style="width:42px;height:42px;border-radius:8px;object-fit:cover"><?php else: ?><div class="icon-sm" style="background:#f1f5f2;color:#7a8b83"><i class="bi bi-box-seam"></i></div><?php endif; ?><div><div class="strong"><?= e($a['name']) ?></div><div class="sub"><?= e($a['code']) ?><?= $a['acquired_date'] ? ' · ' . e(tanggal_id($a['acquired_date'])) : '' ?></div></div></div></td>
            <td><span class="badge badge-soft-muted"><?= e($a['category']) ?></span></td>
            <td class="text-center"><?= (int) $a['quantity'] ?> <?= e($a['unit']) ?></td>
            <td><span class="badge badge-soft-<?= $a['item_condition'] === 'baik' ? 'success' : ($a['item_condition'] === 'rusak_ringan' ? 'gold' : 'danger') ?>"><?= e(ucwords(str_replace('_', ' ', $a['item_condition']))) ?></span></td>
            <td class="text-muted small"><?= e($a['location'] ?: '-') ?></td>
            <td class="text-end fw-semibold"><?= e(rupiah((float) $a['value'] * (int) $a['quantity'])) ?><div class="sub">@ <?= e(rupiah($a['value'])) ?></div></td>
            <td class="text-end"><div class="d-flex justify-content-end gap-1">
              <?php if ($canManage): ?><a href="<?= base_url('admin/aset.php?maintenance=' . (int) $a['id']) ?>" class="btn btn-soft btn-sm py-0 px-2" title="Pemeliharaan"><i class="bi bi-tools"></i></a><a href="<?= base_url('admin/aset.php?edit=' . (int) $a['id']) ?>" class="btn btn-soft btn-sm py-0 px-2" title="Edit"><i class="bi bi-pencil"></i></a><?php endif; ?>
              <?php if (is_admin_role()): ?><form method="post" action="<?= base_url('admin/aset.php') ?>" onsubmit="return confirm('Hapus aset <?= e($a['name']) ?>? Riwayat pemeliharaan ikut terhapus.')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="btn btn-outline-danger btn-sm py-0 px-2" title="Hapus"><i class="bi bi-trash"></i></button></form><?php endif; ?>
            </div></td>
          </tr>
        <?php endforeach; else: ?><tr><td colspan="7"><div class="empty-state"><i class="bi bi-box-seam"></i><p>Tidak ada aset sesuai filter.</p></div></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card-amin mt-3">
  <div class="card-header-amin"><h2 class="h6 mb-0">Riwayat Pemeliharaan Terbaru</h2></div>
  <div class="table-responsive">
    <table class="table table-amin"><thead><tr><th>Tanggal</th><th>Aset</th><th>Pekerjaan</th><th>Petugas</th><th class="text-end">Biaya</th></tr></thead><tbody>
      <?php if ($recentMaintenance): foreach ($recentMaintenance as $m): ?><tr><td class="text-muted small"><?= e(tanggal_id($m['maintenance_date'])) ?></td><td class="strong"><?= e($m['asset_name']) ?><div class="sub"><?= e($m['asset_code']) ?></div></td><td><?= e($m['description']) ?></td><td class="text-muted small"><?= e($m['performed_by'] ?: '-') ?></td><td class="text-end fw-semibold"><?= e(rupiah($m['cost'])) ?></td></tr><?php endforeach; else: ?><tr><td colspan="5"><div class="empty-state py-4"><p>Belum ada catatan pemeliharaan.</p></div></td></tr><?php endif; ?>
    </tbody></table>
  </div>
</div>
<?php include __DIR__ . '/../includes/layout_admin_footer.php'; ?>
