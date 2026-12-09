<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();

$canManage = is_admin_role() || in_array((auth_user()['role'] ?? ''), ['takmir', 'sekretaris', 'bendahara'], true);
$errors = [];
$editId = (int) get('edit', 0);
$showForm = $canManage && (get('action') === 'new' || $editId > 0);
$editData = null;
if ($editId > 0) {
    $stmt = db()->prepare('SELECT * FROM events WHERE id = ? LIMIT 1');
    $stmt->execute([$editId]);
    $editData = $stmt->fetch() ?: null;
    if (!$editData) { flash('warning', 'Kegiatan tidak ditemukan.'); redirect('admin/kegiatan.php'); }
}

function unique_event_slug(string $title, int $ignoreId = 0): string
{
    $base = slugify($title);
    $slug = $base;
    $i = 2;
    $stmt = db()->prepare('SELECT id FROM events WHERE slug = ? AND id <> ? LIMIT 1');
    while (true) {
        $stmt->execute([$slug, $ignoreId]);
        if (!$stmt->fetchColumn()) return $slug;
        $slug = $base . '-' . $i++;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canManage) {
        flash('danger', 'Pengelolaan kegiatan hanya untuk pengurus masjid.');
        redirect('admin/kegiatan.php');
    }
    $action = (string) post('action');
    $id = (int) post('id');

    if ($action === 'save') {
        $title = trim((string) post('title'));
        $category = (string) post('category');
        $speaker = trim((string) post('speaker'));
        $date = (string) post('event_date');
        $startTime = (string) post('start_time');
        $endTime = (string) post('end_time');
        $location = trim((string) post('location'));
        $description = trim((string) post('description'));
        $published = post('is_published') === '1' ? 1 : 0;

        if (mb_strlen($title) < 4) $errors[] = 'Judul kegiatan minimal 4 karakter.';
        if (!in_array($category, ['kajian', 'ramadan', 'hari_besar', 'sosial', 'lainnya'], true)) $errors[] = 'Kategori tidak valid.';
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $errors[] = 'Tanggal kegiatan tidak valid.';
        if ($startTime !== '' && !preg_match('/^\d{2}:\d{2}$/', $startTime)) $errors[] = 'Waktu mulai tidak valid.';
        if ($endTime !== '' && !preg_match('/^\d{2}:\d{2}$/', $endTime)) $errors[] = 'Waktu selesai tidak valid.';
        if ($startTime !== '' && $endTime !== '' && $endTime <= $startTime) $errors[] = 'Waktu selesai harus setelah waktu mulai.';
        if (mb_strlen($location) > 180) $errors[] = 'Lokasi maksimal 180 karakter.';
        if (mb_strlen($description) > 5000) $errors[] = 'Deskripsi maksimal 5.000 karakter.';

        if (!$errors) {
            try {
                $poster = upload_file('poster', 'events', ['jpg', 'jpeg', 'png', 'webp'], 3145728);
                $slug = unique_event_slug($title, $id);
                if ($id > 0) {
                    $oldStmt = db()->prepare('SELECT poster FROM events WHERE id = ?');
                    $oldStmt->execute([$id]);
                    $poster = $poster ?: $oldStmt->fetchColumn();
                    $stmt = db()->prepare('UPDATE events SET title=?, slug=?, category=?, speaker=?, event_date=?, start_time=?, end_time=?, location=?, description=?, poster=?, is_published=? WHERE id=?');
                    $stmt->execute([$title, $slug, $category, $speaker ?: null, $date, $startTime ?: null, $endTime ?: null, $location ?: null, $description ?: null, $poster ?: null, $published, $id]);
                    log_activity('update', 'events', 'Memperbarui kegiatan: ' . $title);
                    flash('success', 'Kegiatan berhasil diperbarui.');
                } else {
                    $stmt = db()->prepare('INSERT INTO events (title, slug, category, speaker, event_date, start_time, end_time, location, description, poster, is_published, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
                    $stmt->execute([$title, $slug, $category, $speaker ?: null, $date, $startTime ?: null, $endTime ?: null, $location ?: null, $description ?: null, $poster ?: null, $published, (int) auth_user()['id']]);
                    log_activity('create', 'events', 'Menambah kegiatan: ' . $title);
                    flash('success', 'Kegiatan baru berhasil ditambahkan.');
                }
                redirect('admin/kegiatan.php');
            } catch (Throwable $e) {
                $errors[] = 'Gagal menyimpan kegiatan: ' . $e->getMessage();
            }
        }
    }

    if ($action === 'toggle_publish') {
        $stmt = db()->prepare('UPDATE events SET is_published = IF(is_published = 1, 0, 1) WHERE id = ?');
        $stmt->execute([$id]);
        log_activity('update', 'events', 'Mengubah status publikasi kegiatan #' . $id);
        flash('success', 'Status publikasi kegiatan diperbarui.');
        redirect('admin/kegiatan.php');
    }

    if ($action === 'delete') {
        if (!is_admin_role()) {
            flash('danger', 'Hapus kegiatan hanya dapat dilakukan administrator.');
            redirect('admin/kegiatan.php');
        }
        $stmt = db()->prepare('DELETE FROM events WHERE id = ?');
        $stmt->execute([$id]);
        log_activity('delete', 'events', 'Menghapus kegiatan #' . $id);
        flash('success', 'Kegiatan berhasil dihapus.');
        redirect('admin/kegiatan.php');
    }
}

$search = trim((string) get('q', ''));
$categoryFilter = (string) get('category', '');
$statusFilter = (string) get('status', '');
if (!in_array($categoryFilter, ['', 'kajian', 'ramadan', 'hari_besar', 'sosial', 'lainnya'], true)) $categoryFilter = '';
if (!in_array($statusFilter, ['', 'upcoming', 'archive', 'draft'], true)) $statusFilter = '';

$where = [];
$params = [];
if ($search !== '') { $where[] = '(title LIKE ? OR speaker LIKE ? OR location LIKE ?)'; $like = '%' . $search . '%'; array_push($params, $like, $like, $like); }
if ($categoryFilter !== '') { $where[] = 'category = ?'; $params[] = $categoryFilter; }
if ($statusFilter === 'upcoming') $where[] = 'event_date >= CURDATE()';
if ($statusFilter === 'archive') $where[] = 'event_date < CURDATE()';
if ($statusFilter === 'draft') $where[] = 'is_published = 0';
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$stmt = db()->prepare('SELECT * FROM events ' . $whereSql . ' ORDER BY event_date DESC, start_time DESC LIMIT 150');
$stmt->execute($params);
$events = $stmt->fetchAll();

$upcomingCount = (int) db()->query('SELECT COUNT(*) FROM events WHERE event_date >= CURDATE() AND is_published = 1')->fetchColumn();
$thisMonth = (int) db()->query('SELECT COUNT(*) FROM events WHERE YEAR(event_date) = YEAR(CURDATE()) AND MONTH(event_date) = MONTH(CURDATE())')->fetchColumn();
$publishedCount = (int) db()->query('SELECT COUNT(*) FROM events WHERE is_published = 1')->fetchColumn();

$form = $editData ?: [];
$value = function (string $key, $default = '') use ($form) { return post($key, $form[$key] ?? $default); };

$pageTitle = 'Kegiatan & Kajian';
$pageSubtitle = 'Agenda masjid dan publikasi jadwal';
$activeNav = 'events';
include __DIR__ . '/../includes/layout_admin_header.php';
?>
<div class="page-heading">
  <div><h1>Kegiatan & Kajian</h1><p>Kelola agenda kajian, kegiatan sosial, dan hari besar Islam.</p></div>
  <?php if ($canManage): ?><a href="<?= base_url('admin/kegiatan.php?action=new') ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Tambah Kegiatan</a><?php endif; ?>
</div>

<?php if ($errors): ?><div class="alert alert-danger"><div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle me-2"></i>Periksa kembali data</div><ul class="mb-0 ps-3" style="font-size:.82rem"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<?php if ($showForm): ?>
  <div class="card-amin mb-3">
    <div class="card-header-amin"><div><h2 class="h6 mb-1"><?= $editId ? 'Edit Kegiatan' : 'Tambah Kegiatan' ?></h2><div class="text-muted" style="font-size:.74rem">Agenda akan tampil di halaman Kajian setelah dipublikasikan.</div></div><a href="<?= base_url('admin/kegiatan.php') ?>" class="btn btn-soft btn-sm"><i class="bi bi-x-lg me-1"></i>Tutup</a></div>
    <div class="p-4">
      <form method="post" action="<?= base_url('admin/kegiatan.php') ?>" enctype="multipart/form-data">
        <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $editId ?>">
        <div class="row g-3">
          <div class="col-md-8"><label class="form-label">Judul Kegiatan <span class="text-danger">*</span></label><input type="text" name="title" class="form-control" value="<?= e($value('title')) ?>" required></div>
          <div class="col-md-4"><label class="form-label">Kategori</label><select name="category" class="form-select"><?php foreach (['kajian' => 'Kajian', 'ramadan' => 'Ramadan', 'hari_besar' => 'Hari Besar Islam', 'sosial' => 'Kegiatan Sosial', 'lainnya' => 'Lainnya'] as $k => $v): ?><option value="<?= $k ?>" <?= $value('category', 'kajian') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
          <div class="col-md-4"><label class="form-label">Pemateri / Penanggung Jawab</label><input type="text" name="speaker" class="form-control" value="<?= e($value('speaker')) ?>" placeholder="Ust. / panitia"></div>
          <div class="col-md-3"><label class="form-label">Tanggal <span class="text-danger">*</span></label><input type="date" name="event_date" class="form-control" value="<?= e($value('event_date', date('Y-m-d'))) ?>" required></div>
          <div class="col-md-2"><label class="form-label">Mulai</label><input type="time" name="start_time" class="form-control" value="<?= e($value('start_time')) ?>"></div>
          <div class="col-md-2"><label class="form-label">Selesai</label><input type="time" name="end_time" class="form-control" value="<?= e($value('end_time')) ?>"></div>
          <div class="col-md-1"><label class="form-label">Publikasi</label><select name="is_published" class="form-select"><option value="1" <?= (string) $value('is_published', '1') === '1' ? 'selected' : '' ?>>Ya</option><option value="0" <?= (string) $value('is_published') === '0' ? 'selected' : '' ?>>Draft</option></select></div>
          <div class="col-12"><label class="form-label">Lokasi</label><input type="text" name="location" class="form-control" value="<?= e($value('location', 'Masjid Jami\' Nusantara')) ?>"></div>
          <div class="col-md-7"><label class="form-label">Deskripsi</label><textarea name="description" class="form-control" rows="5" placeholder="Tema kajian, rangkaian acara, informasi peserta..."><?= e($value('description')) ?></textarea></div>
          <div class="col-md-5"><label class="form-label">Poster</label><input type="file" name="poster" class="form-control" accept="image/jpeg,image/png,image/webp"><div class="form-text">JPG, PNG, WEBP maks. 3 MB.</div><?php if (!empty($editData['poster'])): ?><img src="<?= upload_url($editData['poster']) ?>" alt="Poster" class="mt-2 rounded" style="max-height:120px;max-width:100%"><?php endif; ?></div>
        </div>
        <div class="d-flex gap-2 mt-4"><button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Simpan Kegiatan</button><a href="<?= base_url('admin/kegiatan.php') ?>" class="btn btn-soft">Batal</a></div>
      </form>
    </div>
  </div>
<?php endif; ?>

<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f6ee;color:#178349"><i class="bi bi-calendar-event"></i></div><div class="label">Agenda Mendatang</div><div class="value"><?= e((string) $upcomingCount) ?></div><div class="meta">Sudah dipublikasikan</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#faf3dd;color:#9b7a12"><i class="bi bi-calendar3"></i></div><div class="label">Bulan Ini</div><div class="value"><?= e((string) $thisMonth) ?></div><div class="meta"><?= e(bulan_id((int) date('n'))) ?> <?= e(date('Y')) ?></div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f3f7;color:#1a6d80"><i class="bi bi-broadcast"></i></div><div class="label">Terpublikasi</div><div class="value"><?= e((string) $publishedCount) ?></div><div class="meta">Tampil di halaman publik</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#f1edfa;color:#6b51a8"><i class="bi bi-funnel"></i></div><div class="label">Hasil Filter</div><div class="value"><?= e((string) count($events)) ?></div><div class="meta">Agenda ditemukan</div></div></div>
</div>

<div class="filter-bar">
  <form method="get" class="row g-2 align-items-end">
    <div class="col-md-4"><label class="form-label mb-1" style="font-size:.68rem">Cari</label><input type="search" name="q" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="Judul, pemateri, lokasi"></div>
    <div class="col-6 col-md-3"><label class="form-label mb-1" style="font-size:.68rem">Kategori</label><select name="category" class="form-select form-select-sm"><option value="">Semua kategori</option><?php foreach (['kajian' => 'Kajian', 'ramadan' => 'Ramadan', 'hari_besar' => 'Hari Besar Islam', 'sosial' => 'Kegiatan Sosial', 'lainnya' => 'Lainnya'] as $k => $v): ?><option value="<?= $k ?>" <?= $categoryFilter === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-3"><label class="form-label mb-1" style="font-size:.68rem">Waktu</label><select name="status" class="form-select form-select-sm"><option value="">Semua</option><option value="upcoming" <?= $statusFilter === 'upcoming' ? 'selected' : '' ?>>Mendatang</option><option value="archive" <?= $statusFilter === 'archive' ? 'selected' : '' ?>>Arsip</option><option value="draft" <?= $statusFilter === 'draft' ? 'selected' : '' ?>>Draft</option></select></div>
    <div class="col-md-2"><button class="btn btn-primary btn-sm w-100" type="submit"><i class="bi bi-funnel me-1"></i>Filter</button></div>
  </form>
</div>

<div class="card-amin">
  <div class="card-header-amin"><div><h2 class="h6 mb-1">Daftar Kegiatan</h2><div class="text-muted" style="font-size:.74rem"><?= e((string) count($events)) ?> agenda terdaftar</div></div></div>
  <div class="table-responsive">
    <table class="table table-amin">
      <thead><tr><th>Kegiatan</th><th>Kategori</th><th>Jadwal</th><th>Lokasi</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
      <tbody>
        <?php if ($events): foreach ($events as $ev): ?>
          <tr>
            <td><div class="d-flex align-items-center gap-2"><?php if ($ev['poster']): ?><img src="<?= upload_url($ev['poster']) ?>" alt="" style="width:48px;height:48px;border-radius:9px;object-fit:cover"><?php else: ?><div class="icon-tile" style="width:48px;height:48px;font-size:.9rem"><i class="bi bi-calendar-event"></i></div><?php endif; ?><div><div class="strong"><?= e($ev['title']) ?></div><div class="sub"><?= e($ev['speaker'] ?: 'Tanpa pemateri') ?></div></div></div></td>
            <td><span class="badge badge-soft-<?= $ev['category'] === 'kajian' ? 'green' : ($ev['category'] === 'ramadan' ? 'gold' : 'info') ?>"><?= e(event_category_label($ev['category'])) ?></span></td>
            <td class="small"><?= e(tanggal_id($ev['event_date'])) ?><div class="sub"><?= e(jam_id($ev['start_time'])) ?>–<?= e(jam_id($ev['end_time'])) ?> WIB</div></td>
            <td class="text-muted small"><?= e($ev['location'] ?: '-') ?></td>
            <td><span class="badge badge-soft-<?= (int) $ev['is_published'] ? 'success' : 'muted' ?>"><?= (int) $ev['is_published'] ? 'Publik' : 'Draft' ?></span><?php if ($ev['event_date'] < date('Y-m-d')): ?><div class="sub">Selesai</div><?php endif; ?></td>
            <td class="text-end"><div class="d-flex justify-content-end gap-1">
              <a href="<?= base_url('kajian.php?id=' . (int) $ev['id']) ?>" target="_blank" class="btn btn-soft btn-sm py-0 px-2" title="Lihat"><i class="bi bi-eye"></i></a>
              <?php if ($canManage): ?><a href="<?= base_url('admin/kegiatan.php?edit=' . (int) $ev['id']) ?>" class="btn btn-soft btn-sm py-0 px-2" title="Edit"><i class="bi bi-pencil"></i></a>
                <form method="post" action="<?= base_url('admin/kegiatan.php') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_publish"><input type="hidden" name="id" value="<?= (int) $ev['id'] ?>"><button class="btn btn-soft btn-sm py-0 px-2" title="Publikasi"><i class="bi bi-broadcast"></i></button></form>
              <?php endif; ?>
              <?php if (is_admin_role()): ?><form method="post" action="<?= base_url('admin/kegiatan.php') ?>" onsubmit="return confirm('Hapus kegiatan ini?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $ev['id'] ?>"><button class="btn btn-outline-danger btn-sm py-0 px-2" title="Hapus"><i class="bi bi-trash"></i></button></form><?php endif; ?>
            </div></td>
          </tr>
        <?php endforeach; else: ?><tr><td colspan="6"><div class="empty-state"><i class="bi bi-calendar-x"></i><p>Belum ada kegiatan sesuai filter.</p></div></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php include __DIR__ . '/../includes/layout_admin_footer.php'; ?>
