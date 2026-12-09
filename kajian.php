<?php
require_once __DIR__ . '/includes/bootstrap.php';

$id = (int) get('id', 0);
$category = (string) get('kategori', '');
$archive = get('arsip') === '1';

if ($id > 0) {
    $stmt = db()->prepare('SELECT * FROM events WHERE id = ? AND is_published = 1 LIMIT 1');
    $stmt->execute([$id]);
    $event = $stmt->fetch();
    if (!$event) {
        flash('warning', 'Agenda tidak ditemukan.');
        redirect('kajian.php');
    }
    $related = db()->prepare('SELECT * FROM events WHERE is_published = 1 AND id <> ? AND event_date >= CURDATE() ORDER BY event_date ASC LIMIT 2');
    $related->execute([$id]);
    $related = $related->fetchAll();
    $startTs = strtotime($event['event_date'] . ' ' . ($event['start_time'] ?: '00:00'));
    $endTs = strtotime($event['event_date'] . ' ' . ($event['end_time'] ?: ($event['start_time'] ?: '23:59')));
    $gcal = 'https://calendar.google.com/calendar/render?action=TEMPLATE&text=' . rawurlencode($event['title'])
        . '&dates=' . date('Ymd\THis', $startTs) . '/' . date('Ymd\THis', $endTs)
        . '&details=' . rawurlencode(truncate_text($event['description'], 300))
        . '&location=' . rawurlencode($event['location'] ?? '')
        . '&ctz=Asia/Jakarta';

    $pageTitle = $event['title'] . ' - ' . setting('masjid_name');
    $metaDescription = truncate_text($event['description'], 170);
    $activeNav = 'events';
    include __DIR__ . '/includes/layout_public_header.php';
?>
<section class="hero-small">
  <div class="container">
    <div class="breadcrumb-amin"><a href="<?= base_url() ?>">Beranda</a><span class="sep">/</span><a href="<?= base_url('kajian.php') ?>">Kajian & Agenda</a><span class="sep">/</span>Detail</div>
    <span class="badge badge-soft-gold mb-2"><?= e(event_category_label($event['category'])) ?></span>
    <h1><?= e($event['title']) ?></h1>
    <p><i class="bi bi-calendar3 me-2"></i><?= e(tanggal_id($event['event_date'], true)) ?> · <?= e(jam_id($event['start_time'])) ?>–<?= e(jam_id($event['end_time'])) ?> WIB</p>
  </div>
</section>
<section class="section-sm">
  <div class="container">
    <div class="row g-4">
      <div class="col-lg-8">
        <div class="page-card overflow-hidden mb-4">
          <?php if ($event['poster']): ?><img src="<?= upload_url($event['poster']) ?>" alt="<?= e($event['title']) ?>" class="w-100" style="max-height:390px;object-fit:cover"><?php else: ?><div class="poster-placeholder" style="height:260px"><i class="bi bi-mosque"></i></div><?php endif; ?>
          <div class="inner">
            <div class="row g-3 mb-4">
              <div class="col-sm-4"><div class="info-item"><div class="label">Pemateri</div><div class="value"><?= e($event['speaker'] ?: 'Panitia Masjid') ?></div></div></div>
              <div class="col-sm-4"><div class="info-item"><div class="label">Lokasi</div><div class="value"><?= e($event['location']) ?></div></div></div>
              <div class="col-sm-4"><div class="info-item"><div class="label">Waktu</div><div class="value"><?= e(jam_id($event['start_time'])) ?> – <?= e(jam_id($event['end_time'])) ?> WIB</div></div></div>
            </div>
            <div class="article-content"><?= nl2br(e($event['description'])) ?></div>
            <div class="d-flex flex-wrap gap-2 mt-4 pt-3 border-top">
              <a href="<?= e($gcal) ?>" target="_blank" rel="noopener" class="btn btn-primary"><i class="bi bi-calendar-plus me-2"></i>Simpan ke Kalender</a>
              <a href="<?= e(wa_link(setting('whatsapp'), 'Assalamualaikum, saya ingin bertanya tentang agenda ' . $event['title'])) ?>" target="_blank" rel="noopener" class="btn btn-soft"><i class="bi bi-whatsapp me-2"></i>Hubungi Panitia</a>
              <a href="<?= base_url('kajian.php') ?>" class="btn btn-outline-secondary ms-auto"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
            </div>
          </div>
        </div>
      </div>
      <div class="col-lg-4">
        <div class="card-amin p-4 mb-4">
          <h2 class="h6 mb-3">Informasi Agenda</h2>
          <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted small">Kategori</span><span class="fw-bold small"><?= e(event_category_label($event['category'])) ?></span></div>
          <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted small">Tanggal</span><span class="fw-bold small"><?= e(tanggal_id($event['event_date'])) ?></span></div>
          <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted small">Mulai</span><span class="fw-bold small"><?= e(jam_id($event['start_time'])) ?> WIB</span></div>
          <div class="d-flex justify-content-between py-2"><span class="text-muted small">Selesai</span><span class="fw-bold small"><?= e(jam_id($event['end_time'])) ?> WIB</span></div>
        </div>
        <?php if ($related): ?>
          <div class="card-amin p-4">
            <h2 class="h6 mb-3">Agenda Lainnya</h2>
            <?php foreach ($related as $r): ?>
              <a href="<?= base_url('kajian.php?id=' . $r['id']) ?>" class="d-flex gap-3 py-2 border-bottom text-decoration-none">
                <div class="text-center" style="min-width:44px">
                  <div class="fw-800 text-green" style="font-size:1.15rem;line-height:1"><?= e(date('d', strtotime($r['event_date']))) ?></div>
                  <div class="text-muted" style="font-size:.62rem;text-transform:uppercase;font-weight:700"><?= e(date('M', strtotime($r['event_date']))) ?></div>
                </div>
                <div><div class="fw-bold small" style="color:var(--amin-ink)"><?= e($r['title']) ?></div><div class="text-muted" style="font-size:.72rem"><?= e(jam_id($r['start_time'])) ?> · <?= e($r['location']) ?></div></div>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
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
if ($archive) {
    $where[] = 'event_date < CURDATE()';
} else {
    $where[] = 'event_date >= CURDATE()';
}
if (in_array($category, ['kajian', 'ramadan', 'hari_besar', 'sosial', 'lainnya'], true)) {
    $where[] = 'category = ?';
    $params[] = $category;
}
$stmt = db()->prepare('SELECT * FROM events WHERE ' . implode(' AND ', $where) . ' ORDER BY event_date ' . ($archive ? 'DESC' : 'ASC') . ' LIMIT 60');
$stmt->execute($params);
$events = $stmt->fetchAll();

$pageTitle = 'Kajian & Agenda - ' . setting('masjid_name');
$metaDescription = 'Jadwal kajian, tabligh akbar, dan kegiatan ' . setting('masjid_name') . '.';
$activeNav = 'events';
include __DIR__ . '/includes/layout_public_header.php';
?>
<section class="hero-small">
  <div class="container">
    <div class="breadcrumb-amin"><a href="<?= base_url() ?>">Beranda</a><span class="sep">/</span>Kajian & Agenda</div>
    <h1>Kajian & Agenda Masjid</h1>
    <p>Hadirilah kajian rutin, tabligh akbar, dan kegiatan sosial di <?= e(setting('masjid_name')) ?>. Mari menambah ilmu dan mempererat ukhuwah.</p>
  </div>
</section>
<section class="section-sm">
  <div class="container">
    <div class="filter-bar d-flex flex-wrap align-items-center gap-2">
      <a href="<?= base_url('kajian.php') ?>" class="btn btn-sm <?= !$archive ? 'btn-primary' : 'btn-soft' ?>">Agenda Mendatang</a>
      <a href="<?= base_url('kajian.php?arsip=1') ?>" class="btn btn-sm <?= $archive ? 'btn-primary' : 'btn-soft' ?>">Arsip Kegiatan</a>
      <form method="get" class="d-flex gap-2 ms-auto">
        <?php if ($archive): ?><input type="hidden" name="arsip" value="1"><?php endif; ?>
        <select name="kategori" class="form-select form-select-sm" style="width:auto" onchange="this.form.submit()">
          <option value="">Semua kategori</option>
          <?php foreach (['kajian', 'ramadan', 'hari_besar', 'sosial', 'lainnya'] as $cat): ?><option value="<?= $cat ?>" <?= selected($category, $cat) ?>><?= e(event_category_label($cat)) ?></option><?php endforeach; ?>
        </select>
      </form>
    </div>
    <div class="row g-4">
      <?php if ($events): foreach ($events as $ev): ?>
        <div class="col-md-6 col-lg-4">
          <article class="card-amin event-card hover-lift">
            <a href="<?= base_url('kajian.php?id=' . $ev['id']) ?>" class="position-relative d-block">
              <?php if ($ev['poster']): ?><img src="<?= upload_url($ev['poster']) ?>" class="event-poster" alt="<?= e($ev['title']) ?>"><?php else: ?><div class="poster-placeholder"><i class="bi bi-mosque"></i></div><?php endif; ?>
              <div class="event-date-badge"><span class="d"><?= e(date('d', strtotime($ev['event_date']))) ?></span><span class="m"><?= e(date('M', strtotime($ev['event_date']))) ?></span></div>
            </a>
            <div class="event-card-body">
              <span class="badge badge-soft-gold mb-2"><?= e(event_category_label($ev['category'])) ?></span>
              <h2 class="event-title"><a href="<?= base_url('kajian.php?id=' . $ev['id']) ?>"><?= e($ev['title']) ?></a></h2>
              <div class="event-meta">
                <span><i class="bi bi-person"></i><?= e($ev['speaker'] ?: 'Panitia Masjid') ?></span>
                <span><i class="bi bi-clock"></i><?= e(jam_id($ev['start_time'])) ?> WIB</span>
                <span><i class="bi bi-geo-alt"></i><?= e($ev['location']) ?></span>
              </div>
            </div>
          </article>
        </div>
      <?php endforeach; else: ?>
        <div class="col-12"><div class="card-amin empty-state"><i class="bi bi-calendar-x"></i><p>Belum ada agenda pada kategori ini.</p></div></div>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/layout_public_footer.php'; ?>
