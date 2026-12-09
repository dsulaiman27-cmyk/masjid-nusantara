<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();

$role = auth_user()['role'] ?? '';
$canVerify = is_admin_role() || $role === 'bendahara';
$canDistribute = is_admin_role() || in_array($role, ['takmir', 'sekretaris', 'bendahara'], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) post('action');
    $participantId = (int) post('participant_id');
    $participantStmt = db()->prepare('SELECT * FROM qurban_participants WHERE id = ? LIMIT 1');
    $participantStmt->execute([$participantId]);
    $participant = $participantStmt->fetch();

    if (!$participant) {
        flash('danger', 'Data peserta tidak ditemukan.');
        redirect('admin/kurban.php');
    }

    if (in_array($action, ['verify', 'reject'], true)) {
        if (!$canVerify) {
            flash('danger', 'Verifikasi pembayaran kurban hanya dapat dilakukan administrator atau bendahara.');
            redirect('admin/kurban.php');
        }
        if ($action === 'verify') {
            try {
                if (verify_qurban_payment($participantId, (int) auth_user()['id'])) {
                    log_activity('qurban_verify', 'qurban', 'Verifikasi pembayaran kurban ' . $participant['name']);
                    flash('success', 'Pembayaran kurban ' . $participant['name'] . ' diverifikasi.');
                } else {
                    flash('info', 'Pembayaran sudah diverifikasi sebelumnya.');
                }
            } catch (Throwable $e) {
                flash('danger', 'Verifikasi gagal: ' . $e->getMessage());
            }
        } else {
            $stmt = db()->prepare("UPDATE qurban_participants SET payment_status = 'rejected', verified_by = ?, verified_at = NOW() WHERE id = ? AND payment_status = 'pending'");
            $stmt->execute([(int) auth_user()['id'], $participantId]);
            log_activity('qurban_reject', 'qurban', 'Menolak pembayaran kurban ' . $participant['name']);
            flash('success', 'Pembayaran kurban ditolak.');
        }
        redirect('admin/kurban.php?season=' . (int) get('season', 0));
    }

    if ($action === 'toggle_distribution') {
        if (!$canDistribute) {
            flash('danger', 'Anda tidak memiliki akses mengubah status distribusi.');
            redirect('admin/kurban.php');
        }
        $newStatus = $participant['distribution_status'] === 'sudah' ? 'belum' : 'sudah';
        $stmt = db()->prepare('UPDATE qurban_participants SET distribution_status = ? WHERE id = ?');
        $stmt->execute([$newStatus, $participantId]);
        log_activity('qurban_distribution', 'qurban', 'Status distribusi kurban ' . $participant['name'] . ': ' . $newStatus);
        flash('success', 'Status distribusi diperbarui menjadi ' . $newStatus . '.');
        redirect('admin/kurban.php?season=' . (int) get('season', 0));
    }
}

$seasons = db()->query('SELECT * FROM qurban_seasons ORDER BY year DESC, id DESC')->fetchAll();
$activeSeason = null;
foreach ($seasons as $s) {
    if ((int) $s['is_active'] === 1) { $activeSeason = $s; break; }
}
$seasonId = (int) get('season', $activeSeason['id'] ?? ($seasons[0]['id'] ?? 0));
$season = null;
foreach ($seasons as $s) {
    if ((int) $s['id'] === $seasonId) { $season = $s; break; }
}
if (!$season && $seasons) { $season = $seasons[0]; $seasonId = (int) $season['id']; }

$statusFilter = (string) get('status', '');
if (!in_array($statusFilter, ['', 'pending', 'verified', 'rejected'], true)) $statusFilter = '';

$animalStmt = db()->prepare('SELECT a.*, COALESCE(SUM(CASE WHEN p.payment_status = "verified" THEN p.amount ELSE 0 END), 0) collected,
    SUM(CASE WHEN p.payment_status IN ("pending","verified") THEN 1 ELSE 0 END) filled,
    SUM(CASE WHEN p.distribution_status = "sudah" AND p.payment_status = "verified" THEN 1 ELSE 0 END) distributed
    FROM qurban_animals a LEFT JOIN qurban_participants p ON p.animal_id = a.id
    WHERE a.season_id = ? GROUP BY a.id ORDER BY a.type DESC, a.id ASC');
$animalStmt->execute([$seasonId]);
$animals = $animalStmt->fetchAll();

$sql = 'SELECT p.*, a.name animal_name, a.type animal_type, a.share_capacity, a.price, u.name verifier_name
    FROM qurban_participants p JOIN qurban_animals a ON a.id = p.animal_id LEFT JOIN users u ON u.id = p.verified_by
    WHERE a.season_id = ?';
$params = [$seasonId];
if ($statusFilter !== '') { $sql .= ' AND p.payment_status = ?'; $params[] = $statusFilter; }
$sql .= ' ORDER BY a.type DESC, a.id ASC, p.share_number ASC, p.id ASC';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$participants = $stmt->fetchAll();

$capacity = array_sum(array_map(fn($a) => (int) $a['share_capacity'], $animals));
$filled = array_sum(array_map(fn($a) => (int) $a['filled'], $animals));
$verifiedCount = 0;
$pendingCount = 0;
$collected = 0.0;
foreach ($participants as $p) {
    if ($p['payment_status'] === 'verified') { $verifiedCount++; $collected += (float) $p['amount']; }
    if ($p['payment_status'] === 'pending') $pendingCount++;
}

$pageTitle = 'Kurban';
$pageSubtitle = 'Verifikasi pembayaran dan distribusi kurban';
$activeNav = 'qurban';
include __DIR__ . '/../includes/layout_admin_header.php';
?>
<div class="page-heading">
  <div><h1>Manajemen Kurban</h1><p>Verifikasi setoran peserta dan pantau keterisian share hewan kurban.</p></div>
  <a href="<?= base_url('kurban.php') ?>" target="_blank" class="btn btn-soft btn-sm"><i class="bi bi-box-arrow-up-right me-1"></i>Halaman Publik</a>
</div>

<div class="filter-bar d-flex flex-wrap align-items-end gap-2">
  <form method="get" class="d-flex align-items-end gap-2 flex-wrap">
    <div><label class="form-label mb-1" style="font-size:.68rem">Musim kurban</label><select name="season" class="form-select form-select-sm"><?php foreach ($seasons as $s): ?><option value="<?= (int) $s['id'] ?>" <?= $s['id'] == $seasonId ? 'selected' : '' ?>><?= e($s['title']) ?><?= (int) $s['is_active'] ? ' (aktif)' : '' ?></option><?php endforeach; ?></select></div>
    <div><label class="form-label mb-1" style="font-size:.68rem">Status bayar</label><select name="status" class="form-select form-select-sm"><option value="">Semua status</option><?php foreach (['pending' => 'Menunggu', 'verified' => 'Terverifikasi', 'rejected' => 'Ditolak'] as $k => $v): ?><option value="<?= $k ?>" <?= $statusFilter === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-funnel me-1"></i>Filter</button>
  </form>
  <?php if ($season): ?><span class="text-muted ms-auto" style="font-size:.74rem"><?= e($season['title']) ?> · <?= e((string) $filled) ?>/<?= e((string) $capacity) ?> share terisi</span><?php endif; ?>
</div>

<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f6ee;color:#178349"><i class="bi bi-people"></i></div><div class="label">Peserta Terverifikasi</div><div class="value" style="font-size:1.25rem"><?= e((string) $verifiedCount) ?></div><div class="meta">Dari <?= e((string) count($participants)) ?> peserta terfilter</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#faf3dd;color:#9b7a12"><i class="bi bi-hourglass-split"></i></div><div class="label">Menunggu Verifikasi</div><div class="value" style="font-size:1.25rem"><?= e((string) $pendingCount) ?></div><div class="meta">Perlu konfirmasi transfer</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f3f7;color:#1a6d80"><i class="bi bi-piggy-bank"></i></div><div class="label">Dana Terkumpul</div><div class="value" style="font-size:1.1rem"><?= e(rupiah($collected)) ?></div><div class="meta">Pembayaran terverifikasi</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#f1edfa;color:#6b51a8"><i class="bi bi-clipboard-check"></i></div><div class="label">Share Terisi</div><div class="value" style="font-size:1.25rem"><?= e((string) $filled) ?><span style="font-size:.9rem;color:#8a9590"> / <?= e((string) $capacity) ?></span></div><div class="meta">Semua hewan musim ini</div></div></div>
</div>

<div class="row g-3 mb-3">
  <?php foreach ($animals as $a): $percent = (int) $a['share_capacity'] > 0 ? min(100, round((int) $a['filled'] / (int) $a['share_capacity'] * 100)) : 0; ?>
    <div class="col-md-6 col-xl-3">
      <div class="card-amin p-3 h-100">
        <div class="d-flex justify-content-between align-items-start mb-2"><span class="badge badge-soft-<?= $a['type'] === 'sapi' ? 'green' : 'gold' ?>"><?= e(ucfirst($a['type'])) ?></span><span class="badge badge-soft-<?= $a['status'] === 'disembelih' ? 'dark' : ($a['status'] === 'terbeli' ? 'info' : 'muted') ?>"><?= e(ucfirst($a['status'])) ?></span></div>
        <div class="fw-800" style="font-size:.9rem"><?= e($a['name']) ?></div>
        <div class="text-muted" style="font-size:.72rem">Harga <?= e(rupiah($a['price'])) ?> / share</div>
        <div class="d-flex justify-content-between mt-3 mb-1" style="font-size:.7rem"><span><?= (int) $a['filled'] ?>/<?= (int) $a['share_capacity'] ?> share</span><span><?= $percent ?>%</span></div>
        <div class="progress" style="height:6px"><div class="progress-bar" style="width:<?= $percent ?>%;background:var(--amin-green)"></div></div>
        <div class="d-flex justify-content-between mt-3" style="font-size:.72rem"><span class="text-muted">Terkumpul</span><span class="fw-bold"><?= e(rupiah($a['collected'])) ?></span></div>
        <div class="d-flex justify-content-between mt-1" style="font-size:.72rem"><span class="text-muted">Distribusi</span><span class="fw-bold"><?= (int) $a['distributed'] ?>/<?= (int) $a['filled'] ?></span></div>
      </div>
    </div>
  <?php endforeach; ?>
  <?php if (!$animals): ?><div class="col-12"><div class="empty-state"><i class="bi bi-piggy-bank"></i><p>Belum ada hewan kurban untuk musim ini.</p></div></div><?php endif; ?>
</div>

<div class="card-amin">
  <div class="card-header-amin"><div><h2 class="h6 mb-1">Peserta Kurban</h2><div class="text-muted" style="font-size:.74rem"><?= e($season['title'] ?? '-') ?></div></div><span class="badge badge-soft-green"><?= e((string) count($participants)) ?> peserta</span></div>
  <div class="table-responsive">
    <table class="table table-amin">
      <thead><tr><th>Peserta</th><th>Hewan / Share</th><th class="text-end">Nominal</th><th>Bukti</th><th>Status Bayar</th><th>Distribusi</th><th class="text-end">Aksi</th></tr></thead>
      <tbody>
        <?php if ($participants): foreach ($participants as $p): ?>
          <tr>
            <td class="strong"><?= e($p['name']) ?><div class="sub"><?= e($p['phone'] ?: 'Tanpa telepon') ?></div></td>
            <td><?= e($p['animal_name']) ?><div class="sub">Share <?= (int) $p['share_number'] ?> / <?= (int) $p['share_capacity'] ?></div></td>
            <td class="text-end fw-bold"><?= e(rupiah($p['amount'])) ?></td>
            <td><?php if ($p['proof']): ?><a href="<?= upload_url($p['proof']) ?>" target="_blank" class="btn btn-soft btn-sm py-0 px-2" title="Lihat bukti"><i class="bi bi-receipt"></i></a><?php else: ?><span class="text-muted small">-</span><?php endif; ?></td>
            <td><span class="badge badge-soft-<?= $p['payment_status'] === 'verified' ? 'success' : ($p['payment_status'] === 'rejected' ? 'danger' : 'gold') ?>"><?= e(status_label($p['payment_status'])) ?></span><?php if ($p['verifier_name']): ?><div class="sub"><?= e($p['verifier_name']) ?></div><?php endif; ?></td>
            <td><span class="badge badge-soft-<?= $p['distribution_status'] === 'sudah' ? 'success' : 'muted' ?>"><?= e(ucfirst($p['distribution_status'])) ?></span></td>
            <td class="text-end">
              <div class="d-flex justify-content-end gap-1">
                <?php if ($canVerify && $p['payment_status'] !== 'verified'): ?>
                  <form method="post" action="<?= base_url('admin/kurban.php?season=' . $seasonId) ?>" onsubmit="return confirm('Verifikasi pembayaran <?= e($p['name']) ?>?')"><?= csrf_field() ?><input type="hidden" name="action" value="verify"><input type="hidden" name="participant_id" value="<?= (int) $p['id'] ?>"><button class="btn btn-success btn-sm py-0 px-2" title="Verifikasi"><i class="bi bi-check-lg"></i></button></form>
                <?php endif; ?>
                <?php if ($canVerify && $p['payment_status'] === 'pending'): ?>
                  <form method="post" action="<?= base_url('admin/kurban.php?season=' . $seasonId) ?>" onsubmit="return confirm('Tolak pembayaran <?= e($p['name']) ?>?')"><?= csrf_field() ?><input type="hidden" name="action" value="reject"><input type="hidden" name="participant_id" value="<?= (int) $p['id'] ?>"><button class="btn btn-outline-danger btn-sm py-0 px-2" title="Tolak"><i class="bi bi-x-lg"></i></button></form>
                <?php endif; ?>
                <?php if ($canDistribute && $p['payment_status'] === 'verified'): ?>
                  <form method="post" action="<?= base_url('admin/kurban.php?season=' . $seasonId) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_distribution"><input type="hidden" name="participant_id" value="<?= (int) $p['id'] ?>"><button class="btn btn-soft btn-sm py-0 px-2" title="Ubah status distribusi"><i class="bi bi-arrow-repeat"></i></button></form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; else: ?><tr><td colspan="7"><div class="empty-state"><i class="bi bi-people"></i><p>Belum ada peserta pada filter ini.</p></div></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php include __DIR__ . '/../includes/layout_admin_footer.php'; ?>
