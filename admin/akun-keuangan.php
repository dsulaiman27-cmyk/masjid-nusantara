<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();

$canManage = is_admin_role();
$errors = [];
$editId = (int) get('edit', 0);
$showForm = $canManage && (get('action') === 'new' || $editId > 0);
$editData = null;
if ($editId > 0) {
    $stmt = db()->prepare('SELECT * FROM accounts WHERE id = ? LIMIT 1');
    $stmt->execute([$editId]);
    $editData = $stmt->fetch() ?: null;
    if (!$editData) { flash('warning', 'Akun tidak ditemukan.'); redirect('admin/akun-keuangan.php'); }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canManage) {
        flash('danger', 'Pengelolaan akun COA hanya untuk administrator.');
        redirect('admin/akun-keuangan.php');
    }
    $action = (string) post('action');
    $id = (int) post('id');

    if ($action === 'save') {
        $code = trim((string) post('code'));
        $name = trim((string) post('name'));
        $type = (string) post('type');
        $isCash = post('is_cash') === '1' ? 1 : 0;
        $description = trim((string) post('description'));

        if (!preg_match('/^[0-9A-Za-z\-]{2,20}$/', $code)) $errors[] = 'Kode akun 2–20 karakter (angka/huruf).';
        if (mb_strlen($name) < 3) $errors[] = 'Nama akun minimal 3 karakter.';
        if (!in_array($type, ['asset', 'liability', 'equity', 'income', 'expense'], true)) $errors[] = 'Tipe akun tidak valid.';
        if (mb_strlen($description) > 255) $errors[] = 'Deskripsi maksimal 255 karakter.';
        $dup = db()->prepare('SELECT id FROM accounts WHERE code = ? AND id <> ? LIMIT 1');
        $dup->execute([$code, $id]);
        if ($dup->fetchColumn()) $errors[] = 'Kode akun sudah digunakan.';

        if (!$errors) {
            if ($id > 0) {
                $stmt = db()->prepare('UPDATE accounts SET code=?, name=?, type=?, is_cash=?, description=? WHERE id=?');
                $stmt->execute([$code, $name, $type, $isCash, $description ?: null, $id]);
                log_activity('update', 'accounts', 'Memperbarui akun ' . $code . ' - ' . $name);
                flash('success', 'Akun berhasil diperbarui.');
            } else {
                $stmt = db()->prepare('INSERT INTO accounts (code, name, type, is_cash, description) VALUES (?,?,?,?,?)');
                $stmt->execute([$code, $name, $type, $isCash, $description ?: null]);
                log_activity('create', 'accounts', 'Menambah akun ' . $code . ' - ' . $name);
                flash('success', 'Akun baru berhasil ditambahkan.');
            }
            redirect('admin/akun-keuangan.php');
        }
    }

    if ($action === 'toggle_active') {
        $stmt = db()->prepare('SELECT * FROM accounts WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $account = $stmt->fetch();
        if ($account) {
            $balance = normal_balance($account);
            if ((int) $account['is_active'] === 1 && abs($balance) > 0.001) {
                flash('danger', 'Akun dengan saldo tidak nol tidak dapat dinonaktifkan.');
            } else {
                db()->prepare('UPDATE accounts SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?')->execute([$id]);
                log_activity('update', 'accounts', 'Mengubah status aktif akun ' . $account['code']);
                flash('success', 'Status akun diperbarui.');
            }
        }
        redirect('admin/akun-keuangan.php');
    }
}

$accounts = account_rows();
$grouped = ['asset' => [], 'liability' => [], 'equity' => [], 'income' => [], 'expense' => []];
$groupTotals = ['asset' => 0.0, 'liability' => 0.0, 'equity' => 0.0, 'income' => 0.0, 'expense' => 0.0];
foreach ($accounts as $account) {
    $balance = normal_balance($account);
    $account['balance'] = $balance;
    $grouped[$account['type']][] = $account;
    $groupTotals[$account['type']] += $balance;
}
$typeLabels = ['asset' => 'Aset', 'liability' => 'Kewajiban', 'equity' => 'Ekuitas', 'income' => 'Pendapatan', 'expense' => 'Beban'];
$typeBadges = ['asset' => 'success', 'liability' => 'gold', 'equity' => 'info', 'income' => 'green', 'expense' => 'danger'];

$form = $editData ?: [];
$value = function (string $key, $default = '') use ($form) { return post($key, $form[$key] ?? $default); };

$pageTitle = 'Akun COA';
$pageSubtitle = 'Bagan akun dan saldo';
$activeNav = 'accounts';
include __DIR__ . '/../includes/layout_admin_header.php';
?>
<div class="page-heading">
  <div><h1>Bagan Akun (COA)</h1><p>Struktur akun pembukuan double-entry masjid.</p></div>
  <?php if ($canManage): ?><a href="<?= base_url('admin/akun-keuangan.php?action=new') ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Tambah Akun</a><?php endif; ?>
</div>

<?php if (!$canManage): ?><div class="alert alert-info"><i class="bi bi-lock me-2"></i>Hanya administrator yang dapat mengubah bagan akun. Anda dapat melihat daftar dan saldo akun.</div><?php endif; ?>
<?php if ($errors): ?><div class="alert alert-danger"><ul class="mb-0 ps-3" style="font-size:.82rem"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<?php if ($showForm): ?>
  <div class="card-amin mb-3">
    <div class="card-header-amin"><div><h2 class="h6 mb-1"><?= $editId ? 'Edit Akun' : 'Tambah Akun Baru' ?></h2><div class="text-muted" style="font-size:.74rem">Kode akun harus unik dan mengikuti pola COA.</div></div><a href="<?= base_url('admin/akun-keuangan.php') ?>" class="btn btn-soft btn-sm"><i class="bi bi-x-lg me-1"></i>Tutup</a></div>
    <div class="p-4">
      <form method="post" action="<?= base_url('admin/akun-keuangan.php') ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $editId ?>">
        <div class="row g-3">
          <div class="col-md-2"><label class="form-label">Kode <span class="text-danger">*</span></label><input type="text" name="code" class="form-control" value="<?= e($value('code')) ?>" placeholder="1004" required></div>
          <div class="col-md-6"><label class="form-label">Nama Akun <span class="text-danger">*</span></label><input type="text" name="name" class="form-control" value="<?= e($value('name')) ?>" required></div>
          <div class="col-md-4"><label class="form-label">Tipe</label><select name="type" class="form-select"><?php foreach ($typeLabels as $k => $v): ?><option value="<?= $k ?>" <?= $value('type') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
          <div class="col-md-4"><label class="form-label">Akun Kas / Bank</label><select name="is_cash" class="form-select"><option value="0" <?= (string) $value('is_cash', '0') === '0' ? 'selected' : '' ?>>Bukan</option><option value="1" <?= (string) $value('is_cash') === '1' ? 'selected' : '' ?>>Ya</option></select></div>
          <div class="col-md-8"><label class="form-label">Deskripsi</label><input type="text" name="description" class="form-control" value="<?= e($value('description')) ?>" placeholder="Keterangan penggunaan akun"></div>
        </div>
        <div class="d-flex gap-2 mt-4"><button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Simpan Akun</button><a href="<?= base_url('admin/akun-keuangan.php') ?>" class="btn btn-soft">Batal</a></div>
      </form>
    </div>
  </div>
<?php endif; ?>

<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f6ee;color:#178349"><i class="bi bi-box-seam"></i></div><div class="label">Total Aset</div><div class="value" style="font-size:1.05rem"><?= e(rupiah($groupTotals['asset'])) ?></div><div class="meta"><?= count($grouped['asset']) ?> akun</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#faf3dd;color:#9b7a12"><i class="bi bi-credit-card"></i></div><div class="label">Kewajiban</div><div class="value" style="font-size:1.05rem"><?= e(rupiah($groupTotals['liability'])) ?></div><div class="meta"><?= count($grouped['liability']) ?> akun</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f3f7;color:#1a6d80"><i class="bi bi-wallet2"></i></div><div class="label">Ekuitas</div><div class="value" style="font-size:1.05rem"><?= e(rupiah($groupTotals['equity'])) ?></div><div class="meta"><?= count($grouped['equity']) ?> akun</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#f1edfa;color:#6b51a8"><i class="bi bi-diagram-3"></i></div><div class="label">Total Akun</div><div class="value"><?= e((string) count($accounts)) ?></div><div class="meta">Seluruh COA</div></div></div>
</div>

<?php foreach ($typeLabels as $type => $label): ?>
  <div class="card-amin mb-3">
    <div class="card-header-amin"><div class="d-flex align-items-center gap-2"><span class="badge badge-soft-<?= $typeBadges[$type] ?>"><?= e($label) ?></span><span class="text-muted" style="font-size:.74rem"><?= count($grouped[$type]) ?> akun</span></div><span class="fw-800" style="font-size:.85rem"><?= e(rupiah($groupTotals[$type])) ?></span></div>
    <div class="table-responsive">
      <table class="table table-amin">
        <thead><tr><th style="width:120px">Kode</th><th>Nama Akun</th><th>Keterangan</th><th class="text-center">Status</th><th class="text-end">Saldo</th><?php if ($canManage): ?><th class="text-end">Aksi</th><?php endif; ?></tr></thead>
        <tbody>
          <?php if ($grouped[$type]): foreach ($grouped[$type] as $account): ?>
            <tr>
              <td class="fw-bold" style="font-family:monospace"><?= e($account['code']) ?><?php if ((int) $account['is_cash']): ?><span class="badge badge-soft-info ms-1">Kas</span><?php endif; ?></td>
              <td class="strong"><?= e($account['name']) ?></td>
              <td class="text-muted small"><?= e($account['description'] ?: '-') ?></td>
              <td class="text-center"><span class="badge badge-soft-<?= (int) $account['is_active'] ? 'success' : 'muted' ?>"><?= (int) $account['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
              <td class="text-end fw-bold"><?= e(rupiah($account['balance'])) ?></td>
              <?php if ($canManage): ?><td class="text-end"><div class="d-flex justify-content-end gap-1"><a href="<?= base_url('admin/akun-keuangan.php?edit=' . (int) $account['id']) ?>" class="btn btn-soft btn-sm py-0 px-2" title="Edit"><i class="bi bi-pencil"></i></a><form method="post" action="<?= base_url('admin/akun-keuangan.php') ?>" onsubmit="return confirm('Ubah status aktif akun ini?')"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_active"><input type="hidden" name="id" value="<?= (int) $account['id'] ?>"><button class="btn btn-soft btn-sm py-0 px-2" title="Aktif/nonaktif"><i class="bi bi-power"></i></button></form></div></td><?php endif; ?>
            </tr>
          <?php endforeach; else: ?><tr><td colspan="<?= $canManage ? '6' : '5' ?>"><div class="empty-state py-3"><p>Belum ada akun pada kelompok ini.</p></div></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endforeach; ?>
<?php include __DIR__ . '/../includes/layout_admin_footer.php'; ?>
