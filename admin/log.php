<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin_only();

$search = trim((string) get('q', ''));
$moduleFilter = trim((string) get('module', ''));
$actionFilter = trim((string) get('action', ''));
$userFilter = (int) get('user', 0);
$dateFrom = (string) get('from', '');
$dateTo = (string) get('to', '');
if ($dateFrom !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) $dateFrom = '';
if ($dateTo !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) $dateTo = '';

$where = [];
$params = [];
if ($search !== '') { $where[] = '(l.description LIKE ? OR l.ip_address LIKE ?)'; $like = '%' . $search . '%'; array_push($params, $like, $like); }
if ($moduleFilter !== '') { $where[] = 'l.module = ?'; $params[] = $moduleFilter; }
if ($actionFilter !== '') { $where[] = 'l.action = ?'; $params[] = $actionFilter; }
if ($userFilter > 0) { $where[] = 'l.user_id = ?'; $params[] = $userFilter; }
if ($dateFrom !== '') { $where[] = 'DATE(l.created_at) >= ?'; $params[] = $dateFrom; }
if ($dateTo !== '') { $where[] = 'DATE(l.created_at) <= ?'; $params[] = $dateTo; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$page = max(1, (int) get('page', 1));
$perPage = 50;

$countStmt = db()->prepare('SELECT COUNT(*) FROM activity_log l ' . $whereSql);
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$stmt = db()->prepare('SELECT l.*, u.name user_name, u.role user_role FROM activity_log l LEFT JOIN users u ON u.id = l.user_id ' . $whereSql . ' ORDER BY l.created_at DESC, l.id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$modules = db()->query('SELECT DISTINCT module FROM activity_log ORDER BY module')->fetchAll(PDO::FETCH_COLUMN);
$actions = db()->query('SELECT DISTINCT action FROM activity_log ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);
$users = db()->query('SELECT id, name FROM users ORDER BY name')->fetchAll();
$todayCount = (int) db()->query('SELECT COUNT(*) FROM activity_log WHERE DATE(created_at) = CURDATE()')->fetchColumn();
$weekCount = (int) db()->query('SELECT COUNT(*) FROM activity_log WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)')->fetchColumn();

if (get('format') === 'csv') {
    $exportStmt = db()->prepare('SELECT l.*, u.name user_name FROM activity_log l LEFT JOIN users u ON u.id = l.user_id ' . $whereSql . ' ORDER BY l.created_at DESC');
    $exportStmt->execute($params);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="log-aktivitas-' . date('Ymd') . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Waktu', 'Pengguna', 'Aksi', 'Modul', 'Deskripsi', 'IP']);
    foreach ($exportStmt->fetchAll() as $row) fputcsv($out, [$row['created_at'], $row['user_name'] ?: 'Sistem', $row['action'], $row['module'], $row['description'], $row['ip_address']]);
    fclose($out);
    exit;
}

$actionBadges = ['create' => 'success', 'update' => 'info', 'delete' => 'danger', 'login' => 'green', 'logout' => 'muted', 'register' => 'gold', 'settings' => 'gold', 'verify' => 'success', 'reject' => 'danger'];
$moduleLabels = ['auth' => 'Autentikasi', 'users' => 'Pengguna', 'settings' => 'Pengaturan', 'jamaah' => 'Jamaah', 'finance' => 'Keuangan', 'donations' => 'Donasi', 'ziswaf' => 'ZISWAF', 'qurban' => 'Kurban', 'assets' => 'Aset', 'events' => 'Kegiatan', 'announcements' => 'Pengumuman', 'layanan' => 'Layanan'];

$pageTitle = 'Log Aktivitas';
$pageSubtitle = 'Jejak audit perubahan sistem';
$activeNav = 'log';
include __DIR__ . '/../includes/layout_admin_header.php';
?>
<div class="page-heading">
  <div><h1>Log Aktivitas</h1><p>Jejak audit tindakan pengguna pada sistem.</p></div>
  <a href="<?= base_url('admin/log.php?' . http_build_query(array_filter(['q' => $search, 'module' => $moduleFilter, 'action' => $actionFilter, 'user' => $userFilter ?: '', 'from' => $dateFrom, 'to' => $dateTo, 'format' => 'csv']))) ?>" class="btn btn-soft btn-sm"><i class="bi bi-download me-1"></i>CSV</a>
</div>

<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f6ee;color:#178349"><i class="bi bi-clock-history"></i></div><div class="label">Total Log</div><div class="value"><?= e((string) $total) ?></div><div class="meta">Sesuai filter</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#faf3dd;color:#9b7a12"><i class="bi bi-calendar-day"></i></div><div class="label">Hari Ini</div><div class="value"><?= e((string) $todayCount) ?></div><div class="meta">Aktivitas tercatat</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f3f7;color:#1a6d80"><i class="bi bi-calendar-week"></i></div><div class="label">7 Hari Terakhir</div><div class="value"><?= e((string) $weekCount) ?></div><div class="meta">Aktivitas sistem</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#f1edfa;color:#6b51a8"><i class="bi bi-collection"></i></div><div class="label">Halaman</div><div class="value"><?= e((string) $page) ?><span style="font-size:.85rem;color:#8a9590">/<?= e((string) $totalPages) ?></span></div><div class="meta"><?= e((string) count($logs)) ?> baris tampil</div></div></div>
</div>

<div class="filter-bar">
  <form method="get" class="row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label mb-1" style="font-size:.68rem">Cari</label><input type="search" name="q" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="Deskripsi / IP"></div>
    <div class="col-6 col-md-2"><label class="form-label mb-1" style="font-size:.68rem">Modul</label><select name="module" class="form-select form-select-sm"><option value="">Semua</option><?php foreach ($modules as $m): ?><option value="<?= e($m) ?>" <?= $moduleFilter === $m ? 'selected' : '' ?>><?= e($moduleLabels[$m] ?? ucfirst($m)) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><label class="form-label mb-1" style="font-size:.68rem">Aksi</label><select name="action" class="form-select form-select-sm"><option value="">Semua</option><?php foreach ($actions as $a): ?><option value="<?= e($a) ?>" <?= $actionFilter === $a ? 'selected' : '' ?>><?= e(ucfirst($a)) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><label class="form-label mb-1" style="font-size:.68rem">Pengguna</label><select name="user" class="form-select form-select-sm"><option value="">Semua</option><?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>" <?= $userFilter === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-1"><label class="form-label mb-1" style="font-size:.68rem">Dari</label><input type="date" name="from" class="form-control form-control-sm" value="<?= e($dateFrom) ?>"></div>
    <div class="col-6 col-md-1"><label class="form-label mb-1" style="font-size:.68rem">Sampai</label><input type="date" name="to" class="form-control form-control-sm" value="<?= e($dateTo) ?>"></div>
    <div class="col-md-1"><button class="btn btn-primary btn-sm w-100" type="submit"><i class="bi bi-funnel"></i></button></div>
  </form>
</div>

<div class="card-amin">
  <div class="card-header-amin"><div><h2 class="h6 mb-1">Riwayat Aktivitas</h2><div class="text-muted" style="font-size:.74rem"><?= e((string) $total) ?> aktivitas ditemukan</div></div></div>
  <div class="table-responsive">
    <table class="table table-amin">
      <thead><tr><th>Waktu</th><th>Pengguna</th><th>Aksi</th><th>Modul</th><th>Deskripsi</th><th>IP</th></tr></thead>
      <tbody>
        <?php if ($logs): foreach ($logs as $l): ?>
          <tr>
            <td class="text-muted small" style="white-space:nowrap"><?= e(tanggal_id($l['created_at'])) ?><div class="sub"><?= e(date('H:i:s', strtotime($l['created_at']))) ?></div></td>
            <td class="small"><?= e($l['user_name'] ?: 'Sistem') ?><?php if ($l['user_role']): ?><div class="sub"><?= e(ucfirst($l['user_role'])) ?></div><?php endif; ?></td>
            <td><span class="badge badge-soft-<?= $actionBadges[$l['action']] ?? 'muted' ?>"><?= e(ucfirst(str_replace('_', ' ', $l['action']))) ?></span></td>
            <td class="small"><?= e($moduleLabels[$l['module']] ?? ucfirst($l['module'])) ?></td>
            <td class="small"><?= e($l['description'] ?: '-') ?></td>
            <td class="text-muted small" style="font-family:monospace"><?= e($l['ip_address'] ?: '-') ?></td>
          </tr>
        <?php endforeach; else: ?><tr><td colspan="6"><div class="empty-state"><i class="bi bi-clock-history"></i><p>Tidak ada log sesuai filter.</p></div></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($totalPages > 1): $qs = ['q' => $search, 'module' => $moduleFilter, 'action' => $actionFilter, 'user' => $userFilter ?: '', 'from' => $dateFrom, 'to' => $dateTo]; ?>
    <div class="p-3 border-top"><nav><ul class="pagination pagination-sm mb-0 justify-content-center">
      <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?><li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="<?= base_url('admin/log.php?' . http_build_query(array_merge($qs, ['page' => $i]))) ?>"><?= $i ?></a></li><?php endfor; ?>
    </ul></nav></div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/../includes/layout_admin_footer.php'; ?>
