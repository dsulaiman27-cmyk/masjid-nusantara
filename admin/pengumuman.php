<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();

$canManage = is_admin_role() || in_array((auth_user()['role'] ?? ''), ['takmir', 'sekretaris', 'bendahara'], true);
$errors = [];
$editId = (int) get('edit', 0);
$showForm = $canManage && (get('action') === 'new' || $editId > 0);
$editData = null;
if ($editId > 0) {
    $stmt = db()->prepare('SELECT * FROM announcements WHERE id = ? LIMIT 1');
    $stmt->execute([$editId]);
    $editData = $stmt->fetch() ?: null;
    if (!$editData) { flash('warning', 'Pengumuman tidak ditemukan.'); redirect('admin/pengumuman.php'); }
}

function unique_announcement_slug(string $title, int $ignoreId = 0): string
{
    $base = slugify($title);
    $slug = $base;
    $i = 2;
    $stmt = db()->prepare('SELECT id FROM announcements WHERE slug = ? AND id <> ? LIMIT 1');
    while (true) {
        $stmt->execute([$slug, $ignoreId]);
        if (!$stmt->fetchColumn()) return $slug;
        $slug = $base . '-' . $i++;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canManage) {
        flash('danger', 'Pengelolaan pengumuman hanya untuk pengurus masjid.');
        redirect('admin/pengumuman.php');
    }
    $action = (string) post('action');
    $id = (int) post('id');

    if ($action === 'save') {
        $title = trim((string) post('title'));
        $category = (string) post('category');
        $excerpt = trim((string) post('excerpt'));
        $content = trim((string) post('content'));
        $published = post('is_published') === '1' ? 1 : 0;
        $pinned = post('is_pinned') === '1' ? 1 : 0;
        $publishedAtInput = trim((string) post('published_at'));

        if (mb_strlen($title) < 4) $errors[] = 'Judul pengumuman minimal 4 karakter.';
        if (!in_array($category, ['umum', 'duka', 'sosial', 'laporan_kas'], true)) $errors[] = 'Kategori tidak valid.';
        if (mb_strlen($excerpt) > 300) $errors[] = 'Ringkasan maksimal 300 karakter.';
        if (mb_strlen($content) < 10) $errors[] = 'Isi pengumuman minimal 10 karakter.';
        if (mb_strlen($content) > 20000) $errors[] = 'Isi pengumuman terlalu panjang.';
        if ($publishedAtInput !== '' && strtotime($publishedAtInput) === false) $errors[] = 'Waktu publikasi tidak valid.';

        if (!$errors) {
            try {
                $image = upload_file('image', 'announcements', ['jpg', 'jpeg', 'png', 'webp'], 3145728);
                if ($id > 0) {
                    $oldStmt = db()->prepare('SELECT image, published_at FROM announcements WHERE id = ?');
                    $oldStmt->execute([$id]);
                    $old = $oldStmt->fetch();
                    $image = $image ?: ($old['image'] ?? null);
                    $publishedAt = $publishedAtInput ? date('Y-m-d H:i:s', strtotime($publishedAtInput)) : ($old['published_at'] ?? null);
                    if ($published && !$publishedAt) $publishedAt = date('Y-m-d H:i:s');
                    $slug = unique_announcement_slug($title, $id);
                    $stmt = db()->prepare('UPDATE announcements SET title=?, slug=?, category=?, excerpt=?, content=?, image=?, is_pinned=?, is_published=?, published_at=? WHERE id=?');
                    $stmt->execute([$title, $slug, $category, $excerpt ?: null, $content, $image ?: null, $pinned, $published, $publishedAt, $id]);
                    log_activity('update', 'announcements', 'Memperbarui pengumuman: ' . $title);
                    flash('success', 'Pengumuman berhasil diperbarui.');
                } else {
                    $publishedAt = $publishedAtInput ? date('Y-m-d H:i:s', strtotime($publishedAtInput)) : ($published ? date('Y-m-d H:i:s') : null);
                    $slug = unique_announcement_slug($title);
                    $stmt = db()->prepare('INSERT INTO announcements (title, slug, category, excerpt, content, image, is_pinned, is_published, published_at, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)');
                    $stmt->execute([$title, $slug, $category, $excerpt ?: null, $content, $image ?: null, $pinned, $published, $publishedAt, (int) auth_user()['id']]);
                    log_activity('create', 'announcements', 'Menambah pengumuman: ' . $title);
                    flash('success', 'Pengumuman baru berhasil ditambahkan.');
                }
                redirect('admin/pengumuman.php');
            } catch (Throwable $e) {
                $errors[] = 'Gagal menyimpan pengumuman: ' . $e->getMessage();
            }
        }
    }

    if ($action === 'toggle_publish') {
        $stmt = db()->prepare("UPDATE announcements SET is_published = IF(is_published = 1, 0, 1), published_at = COALESCE(published_at, NOW()) WHERE id = ?");
        $stmt->execute([$id]);
        log_activity('update', 'announcements', 'Mengubah status publikasi pengumuman #' . $id);
        flash('success', 'Status publikasi pengumuman diperbarui.');
        redirect('admin/pengumuman.php');
    }

    if ($action === 'toggle_pin') {
        $stmt = db()->prepare('UPDATE announcements SET is_pinned = IF(is_pinned = 1, 0, 1) WHERE id = ?');
        $stmt->execute([$id]);
        log_activity('update', 'announcements', 'Mengubah status pin pengumuman #' . $id);
        flash('success', 'Status pin pengumuman diperbarui.');
        redirect('admin/pengumuman.php');
    }

    if ($action === 'delete') {
        if (!is_admin_role()) {
            flash('danger', 'Hapus pengumuman hanya dapat dilakukan administrator.');
            redirect('admin/pengumuman.php');
        }
        $stmt = db()->prepare('DELETE FROM announcements WHERE id = ?');
        $stmt->execute([$id]);
        log_activity('delete', 'announcements', 'Menghapus pengumuman #' . $id);
        flash('success', 'Pengumuman berhasil dihapus.');
        redirect('admin/pengumuman.php');
    }
}

$search = trim((string) get('q', ''));
$categoryFilter = (string) get('category', '');
$statusFilter = (string) get('status', '');
if (!in_array($categoryFilter, ['', 'umum', 'duka', 'sosial', 'laporan_kas'], true)) $categoryFilter = '';
if (!in_array($statusFilter, ['', 'published', 'draft', 'pinned'], true)) $statusFilter = '';

$where = [];
$params = [];
if ($search !== '') { $where[] = '(title LIKE ? OR content LIKE ?)'; $like = '%' . $search . '%'; array_push($params, $like, $like); }
if ($categoryFilter !== '') { $where[] = 'category = ?'; $params[] = $categoryFilter; }
if ($statusFilter === 'published') $where[] = 'is_published = 1';
if ($statusFilter === 'draft') $where[] = 'is_published = 0';
if ($statusFilter === 'pinned') $where[] = 'is_pinned = 1';
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$stmt = db()->prepare('SELECT * FROM announcements ' . $whereSql . ' ORDER BY is_pinned DESC, published_at DESC, id DESC LIMIT 150');
$stmt->execute($params);
$announcements = $stmt->fetchAll();

$publishedCount = (int) db()->query('SELECT COUNT(*) FROM announcements WHERE is_published = 1')->fetchColumn();
$pinnedCount = (int) db()->query('SELECT COUNT(*) FROM announcements WHERE is_pinned = 1')->fetchColumn();
$thisMonthCount = (int) db()->query('SELECT COUNT(*) FROM announcements WHERE YEAR(published_at) = YEAR(CURDATE()) AND MONTH(published_at) = MONTH(CURDATE())')->fetchColumn();

$form = $editData ?: [];
$value = function (string $key, $default = '') use ($form) { return post($key, $form[$key] ?? $default); };
$publishedAtDisplay = (string) $value('published_at', date('Y-m-d H:i:s'));
$publishedAtDisplay = strtotime($publishedAtDisplay) ? date('Y-m-d\TH:i', strtotime($publishedAtDisplay)) : date('Y-m-d\TH:i');

$pageTitle = 'Pengumuman';
$pageSubtitle = 'Informasi resmi masjid untuk jamaah';
$activeNav = 'announcements';
include __DIR__ . '/../includes/layout_admin_header.php';
?>
<div class="page-heading">
  <div><h1>Pengumuman</h1><p>Kelola informasi resmi, berita duka, kegiatan sosial, dan laporan kas.</p></div>
  <?php if ($canManage): ?><a href="<?= base_url('admin/pengumuman.php?action=new') ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Tambah Pengumuman</a><?php endif; ?>
</div>

<?php if ($errors): ?><div class="alert alert-danger"><div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle me-2"></i>Periksa kembali data</div><ul class="mb-0 ps-3" style="font-size:.82rem"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<?php if ($showForm): ?>
  <div class="card-amin mb-3">
    <div class="card-header-amin"><div><h2 class="h6 mb-1"><?= $editId ? 'Edit Pengumuman' : 'Tambah Pengumuman' ?></h2><div class="text-muted" style="font-size:.74rem">Isi pengumuman ditampilkan sebagai teks dengan pemisah baris.</div></div><a href="<?= base_url('admin/pengumuman.php') ?>" class="btn btn-soft btn-sm"><i class="bi bi-x-lg me-1"></i>Tutup</a></div>
    <div class="p-4">
      <form method="post" action="<?= base_url('admin/pengumuman.php') ?>" enctype="multipart/form-data">
        <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $editId ?>">
        <div class="row g-3">
          <div class="col-md-8"><label class="form-label">Judul <span class="text-danger">*</span></label><input type="text" name="title" class="form-control" value="<?= e($value('title')) ?>" required></div>
          <div class="col-md-4"><label class="form-label">Kategori</label><select name="category" class="form-select"><?php foreach (['umum' => 'Pengumuman', 'duka' => 'Berita Duka', 'sosial' => 'Kegiatan Sosial', 'laporan_kas' => 'Laporan Kas'] as $k => $v): ?><option value="<?= $k ?>" <?= $value('category', 'umum') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
          <div class="col-12"><label class="form-label">Ringkasan</label><textarea name="excerpt" class="form-control" rows="2" maxlength="300" placeholder="Ringkasan singkat untuk kartu pengumuman"><?= e($value('excerpt')) ?></textarea></div>
          <div class="col-12"><label class="form-label">Isi Pengumuman <span class="text-danger">*</span></label><textarea name="content" class="form-control" rows="8" required placeholder="Tulis informasi lengkap di sini..."><?= e($value('content')) ?></textarea></div>
          <div class="col-md-5"><label class="form-label">Gambar</label><input type="file" name="image" class="form-control" accept="image/jpeg,image/png,image/webp"><div class="form-text">JPG, PNG, WEBP maks. 3 MB.</div><?php if (!empty($editData['image'])): ?><img src="<?= upload_url($editData['image']) ?>" class="mt-2 rounded" style="max-height:110px;max-width:100%"><?php endif; ?></div>
          <div class="col-md-3"><label class="form-label">Waktu Publikasi</label><input type="datetime-local" name="published_at" class="form-control" value="<?= e($publishedAtDisplay) ?>"></div>
          <div class="col-md-2"><label class="form-label">Status</label><select name="is_published" class="form-select"><option value="1" <?= (string) $value('is_published', '1') === '1' ? 'selected' : '' ?>>Publik</option><option value="0" <?= (string) $value('is_published') === '0' ? 'selected' : '' ?>>Draft</option></select></div>
          <div class="col-md-2"><label class="form-label">Sematkan</label><select name="is_pinned" class="form-select"><option value="0" <?= (string) $value('is_pinned', '0') === '0' ? 'selected' : '' ?>>Tidak</option><option value="1" <?= (string) $value('is_pinned') === '1' ? 'selected' : '' ?>>Ya</option></select></div>
        </div>
        <div class="d-flex gap-2 mt-4"><button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Simpan Pengumuman</button><a href="<?= base_url('admin/pengumuman.php') ?>" class="btn btn-soft">Batal</a></div>
      </form>
    </div>
  </div>
<?php endif; ?>

<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f6ee;color:#178349"><i class="bi bi-megaphone"></i></div><div class="label">Terpublikasi</div><div class="value"><?= e((string) $publishedCount) ?></div><div class="meta">Tampil untuk jamaah</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#faf3dd;color:#9b7a12"><i class="bi bi-pin-angle"></i></div><div class="label">Disematkan</div><div class="value"><?= e((string) $pinnedCount) ?></div><div class="meta">Paling atas halaman</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f3f7;color:#1a6d80"><i class="bi bi-calendar3"></i></div><div class="label">Bulan Ini</div><div class="value"><?= e((string) $thisMonthCount) ?></div><div class="meta"><?= e(bulan_id((int) date('n'))) ?> <?= e(date('Y')) ?></div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#f1edfa;color:#6b51a8"><i class="bi bi-funnel"></i></div><div class="label">Hasil Filter</div><div class="value"><?= e((string) count($announcements)) ?></div><div class="meta">Pengumuman ditemukan</div></div></div>
</div>

<div class="filter-bar">
  <form method="get" class="row g-2 align-items-end">
    <div class="col-md-4"><label class="form-label mb-1" style="font-size:.68rem">Cari</label><input type="search" name="q" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="Judul atau isi pengumuman"></div>
    <div class="col-6 col-md-3"><label class="form-label mb-1" style="font-size:.68rem">Kategori</label><select name="category" class="form-select form-select-sm"><option value="">Semua kategori</option><?php foreach (['umum' => 'Pengumuman', 'duka' => 'Berita Duka', 'sosial' => 'Kegiatan Sosial', 'laporan_kas' => 'Laporan Kas'] as $k => $v): ?><option value="<?= $k ?>" <?= $categoryFilter === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-3"><label class="form-label mb-1" style="font-size:.68rem">Status</label><select name="status" class="form-select form-select-sm"><option value="">Semua</option><option value="published" <?= $statusFilter === 'published' ? 'selected' : '' ?>>Publik</option><option value="draft" <?= $statusFilter === 'draft' ? 'selected' : '' ?>>Draft</option><option value="pinned" <?= $statusFilter === 'pinned' ? 'selected' : '' ?>>Disematkan</option></select></div>
    <div class="col-md-2"><button class="btn btn-primary btn-sm w-100" type="submit"><i class="bi bi-funnel me-1"></i>Filter</button></div>
  </form>
</div>

<div class="card-amin">
  <div class="card-header-amin"><div><h2 class="h6 mb-1">Daftar Pengumuman</h2><div class="text-muted" style="font-size:.74rem"><?= e((string) count($announcements)) ?> pengumuman</div></div></div>
  <div class="table-responsive">
    <table class="table table-amin">
      <thead><tr><th>Pengumuman</th><th>Kategori</th><th>Publikasi</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
      <tbody>
        <?php if ($announcements): foreach ($announcements as $a): ?>
          <tr>
            <td><div class="d-flex align-items-center gap-2"><div class="icon-tile" style="width:42px;height:42px;font-size:.9rem"><i class="bi bi-<?= $a['category'] === 'duka' ? 'flower1' : ($a['category'] === 'laporan_kas' ? 'cash-stack' : 'megaphone') ?>"></i></div><div><div class="strong"><?php if ((int) $a['is_pinned']): ?><i class="bi bi-pin-angle-fill text-gold me-1"></i><?php endif; ?><?= e($a['title']) ?></div><div class="sub"><?= e(truncate_text($a['excerpt'] ?: $a['content'], 70)) ?></div></div></div></td>
            <td><span class="badge badge-soft-<?= $a['category'] === 'duka' ? 'secondary' : ($a['category'] === 'laporan_kas' ? 'info' : ($a['category'] === 'sosial' ? 'gold' : 'green')) ?>"><?= e(announcement_category_label($a['category'])) ?></span></td>
            <td class="text-muted small"><?= e($a['published_at'] ? tanggal_id($a['published_at'], true) : 'Belum dipublikasikan') ?></td>
            <td><span class="badge badge-soft-<?= (int) $a['is_published'] ? 'success' : 'muted' ?>"><?= (int) $a['is_published'] ? 'Publik' : 'Draft' ?></span></td>
            <td class="text-end"><div class="d-flex justify-content-end gap-1">
              <a href="<?= base_url('pengumuman.php?id=' . (int) $a['id']) ?>" target="_blank" class="btn btn-soft btn-sm py-0 px-2" title="Lihat"><i class="bi bi-eye"></i></a>
              <?php if ($canManage): ?><a href="<?= base_url('admin/pengumuman.php?edit=' . (int) $a['id']) ?>" class="btn btn-soft btn-sm py-0 px-2" title="Edit"><i class="bi bi-pencil"></i></a>
                <form method="post" action="<?= base_url('admin/pengumuman.php') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_pin"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="btn btn-soft btn-sm py-0 px-2" title="Sematkan"><i class="bi bi-pin-angle"></i></button></form>
                <form method="post" action="<?= base_url('admin/pengumuman.php') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_publish"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="btn btn-soft btn-sm py-0 px-2" title="Publikasi"><i class="bi bi-broadcast"></i></button></form>
              <?php endif; ?>
              <?php if (is_admin_role()): ?><form method="post" action="<?= base_url('admin/pengumuman.php') ?>" onsubmit="return confirm('Hapus pengumuman ini?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="btn btn-outline-danger btn-sm py-0 px-2" title="Hapus"><i class="bi bi-trash"></i></button></form><?php endif; ?>
            </div></td>
          </tr>
        <?php endforeach; else: ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-megaphone"></i><p>Belum ada pengumuman sesuai filter.</p></div></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php include __DIR__ . '/../includes/layout_admin_footer.php'; ?>
