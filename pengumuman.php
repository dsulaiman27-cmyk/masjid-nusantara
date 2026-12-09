<?php
require_once __DIR__ . '/includes/bootstrap.php';

$id = (int) get('id', 0);
$category = (string) get('kategori', '');
$search = trim((string) get('q', ''));

if ($id > 0) {
    $stmt = db()->prepare('SELECT * FROM announcements WHERE id = ? AND is_published = 1 LIMIT 1');
    $stmt->execute([$id]);
    $announcement = $stmt->fetch();
    if (!$announcement) {
        flash('warning', 'Pengumuman tidak ditemukan.');
        redirect('pengumuman.php');
    }
    $othersStmt = db()->prepare('SELECT * FROM announcements WHERE is_published = 1 AND id <> ? ORDER BY is_pinned DESC, published_at DESC LIMIT 5');
    $othersStmt->execute([$id]);
    $others = $othersStmt->fetchAll();

    $pageTitle = $announcement['title'] . ' - ' . setting('masjid_name');
    $metaDescription = truncate_text($announcement['excerpt'] ?: $announcement['content'], 170);
    $activeNav = 'announcements';
    include __DIR__ . '/includes/layout_public_header.php';
?>
<section class="hero-small">
  <div class="container">
    <div class="breadcrumb-amin"><a href="<?= base_url() ?>">Beranda</a><span class="sep">/</span><a href="<?= base_url('pengumuman.php') ?>">Pengumuman</a><span class="sep">/</span>Detail</div>
    <span class="badge badge-soft-gold mb-2"><?= e(announcement_category_label($announcement['category'])) ?></span>
    <h1><?= e($announcement['title']) ?></h1>
    <p><i class="bi bi-calendar3 me-2"></i><?= e(tanggal_id($announcement['published_at'], true)) ?></p>
  </div>
</section>
<section class="section-sm">
  <div class="container">
    <div class="row g-4">
      <div class="col-lg-8">
        <div class="page-card">
          <div class="inner">
            <?php if ($announcement['image']): ?><img src="<?= upload_url($announcement['image']) ?>" class="w-100 mb-4" style="border-radius:14px;max-height:380px;object-fit:cover" alt="<?= e($announcement['title']) ?>"><?php endif; ?>
            <?php if ($announcement['excerpt']): ?><div class="p-3 mb-4 rounded-3" style="background:#faf7ec;border-left:3px solid var(--amin-gold);font-size:.9rem;color:#5c5337"><?= e($announcement['excerpt']) ?></div><?php endif; ?>
            <div class="article-content"><?= nl2br(e($announcement['content'])) ?></div>
            <div class="d-flex flex-wrap gap-2 mt-4 pt-3 border-top">
              <a href="<?= e(wa_link(setting('whatsapp'), 'Assalamualaikum, saya membaca pengumuman: ' . $announcement['title'])) ?>" class="btn btn-soft" target="_blank" rel="noopener"><i class="bi bi-whatsapp me-2"></i>Tanya Pengurus</a>
              <a href="<?= base_url('pengumuman.php') ?>" class="btn btn-outline-secondary ms-auto"><i class="bi bi-arrow-left me-1"></i>Semua Pengumuman</a>
            </div>
          </div>
        </div>
      </div>
      <div class="col-lg-4">
        <div class="card-amin p-4">
          <h2 class="h6 mb-2">Pengumuman Lainnya</h2>
          <?php foreach ($others as $other): ?>
            <div class="announce-item">
              <div class="announce-icon <?= e($other['category']) ?>"><i class="bi <?= $other['category'] === 'duka' ? 'bi-flower1' : ($other['category'] === 'laporan_kas' ? 'bi-file-earmark-bar-graph' : ($other['category'] === 'sosial' ? 'bi-people' : 'bi-info-circle')) ?>"></i></div>
              <div>
                <div class="announce-title"><a href="<?= base_url('pengumuman.php?id=' . $other['id']) ?>"><?= e($other['title']) ?></a></div>
                <div class="announce-meta"><?= e(tanggal_id($other['published_at'])) ?></div>
              </div>
            </div>
          <?php endforeach; ?>
          <?php if (!$others): ?><p class="text-muted small mb-0">Belum ada pengumuman lain.</p><?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</section>
<?php
    include __DIR__ . '/includes/layout_public_footer.php';
    exit;
}

$where = ['is_published = 1'];
$params = [];
if (in_array($category, ['umum', 'duka', 'sosial', 'laporan_kas'], true)) {
    $where[] = 'category = ?';
    $params[] = $category;
}
if ($search !== '') {
    $where[] = '(title LIKE ? OR content LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
$stmt = db()->prepare('SELECT * FROM announcements WHERE ' . implode(' AND ', $where) . ' ORDER BY is_pinned DESC, published_at DESC LIMIT 50');
$stmt->execute($params);
$announcements = $stmt->fetchAll();

$pageTitle = 'Pengumuman - ' . setting('masjid_name');
$metaDescription = 'Papan pengumuman digital ' . setting('masjid_name') . ': laporan kas, berita duka, kegiatan sosial, dan informasi jamaah.';
$activeNav = 'announcements';
include __DIR__ . '/includes/layout_public_header.php';
?>
<section class="hero-small">
  <div class="container">
    <div class="breadcrumb-amin"><a href="<?= base_url() ?>">Beranda</a><span class="sep">/</span>Pengumuman</div>
    <h1>Papan Pengumuman</h1>
    <p>Informasi resmi, berita duka, kegiatan sosial, dan laporan kas terkini dari pengurus masjid.</p>
  </div>
</section>
<section class="section-sm">
  <div class="container">
    <div class="filter-bar d-flex flex-wrap align-items-center gap-2">
      <a href="<?= base_url('pengumuman.php') ?>" class="btn btn-sm <?= $category === '' && $search === '' ? 'btn-primary' : 'btn-soft' ?>">Semua</a>
      <?php foreach (['umum', 'duka', 'sosial', 'laporan_kas'] as $cat): ?>
        <a href="<?= base_url('pengumuman.php?kategori=' . $cat) ?>" class="btn btn-sm <?= $category === $cat ? 'btn-primary' : 'btn-soft' ?>"><?= e(announcement_category_label($cat)) ?></a>
      <?php endforeach; ?>
      <form method="get" class="d-flex gap-2 ms-auto">
        <?php if ($category): ?><input type="hidden" name="kategori" value="<?= e($category) ?>"><?php endif; ?>
        <input type="search" name="q" value="<?= e($search) ?>" class="form-control form-control-sm" placeholder="Cari pengumuman...">
        <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-search"></i></button>
      </form>
    </div>
    <div class="row g-3">
      <?php if ($announcements): foreach ($announcements as $item): ?>
        <div class="col-md-6">
          <a href="<?= base_url('pengumuman.php?id=' . $item['id']) ?>" class="card-amin hover-lift d-block h-100 p-4 text-decoration-none">
            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
              <span class="badge badge-soft-<?= $item['category'] === 'duka' ? 'secondary' : ($item['category'] === 'laporan_kas' ? 'info' : ($item['category'] === 'sosial' ? 'gold' : 'green')) ?>"><?= e(announcement_category_label($item['category'])) ?></span>
              <?php if ($item['is_pinned']): ?><span class="badge badge-soft-danger"><i class="bi bi-pin-angle me-1"></i>Penting</span><?php endif; ?>
            </div>
            <h2 class="h6 fw-800" style="color:var(--amin-ink);line-height:1.5"><?= e($item['title']) ?></h2>
            <p class="text-muted small mb-3" style="line-height:1.75"><?= e(truncate_text($item['excerpt'] ?: $item['content'], 170)) ?></p>
            <div class="d-flex justify-content-between align-items-center mt-auto">
              <span class="text-muted" style="font-size:.73rem"><i class="bi bi-calendar3 me-1"></i><?= e(tanggal_id($item['published_at'])) ?></span>
              <span class="text-green fw-bold" style="font-size:.76rem">Baca <i class="bi bi-arrow-right"></i></span>
            </div>
          </a>
        </div>
      <?php endforeach; else: ?>
        <div class="col-12"><div class="card-amin empty-state"><i class="bi bi-megaphone"></i><p>Tidak ada pengumuman yang sesuai.</p></div></div>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/layout_public_footer.php'; ?>
