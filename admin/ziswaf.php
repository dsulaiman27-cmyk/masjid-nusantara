<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();

$canManage = is_admin_role() || (auth_user()['role'] ?? '') === 'bendahara';
$errors = [];
$activeTab = get('tab') === 'salur' ? 'salur' : 'terima';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canManage) {
        flash('danger', 'Pengelolaan ZISWAF hanya dapat dilakukan administrator atau bendahara.');
        redirect('admin/ziswaf.php');
    }
    $action = (string) post('action');
    $activeTab = $action === 'add_distribution' ? 'salur' : 'terima';

    if ($action === 'add_record') {
        $type = (string) post('type');
        $muzakki = trim((string) post('muzakki'));
        $phone = trim((string) post('phone'));
        $amount = (float) preg_replace('/[^0-9]/', '', (string) post('amount'));
        $date = (string) post('received_date');
        $notes = trim((string) post('notes'));

        if (!in_array($type, ['zakat', 'infak', 'sedekah', 'wakaf'], true)) $errors[] = 'Jenis penerimaan tidak valid.';
        if (mb_strlen($muzakki) < 3) $errors[] = 'Nama muzakki minimal 3 karakter.';
        if ($amount < 1000) $errors[] = 'Nominal minimal Rp 1.000.';
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > date('Y-m-d')) $errors[] = 'Tanggal penerimaan tidak valid.';
        if (mb_strlen($notes) > 500) $errors[] = 'Catatan maksimal 500 karakter.';

        if (!$errors) {
            try {
                record_ziswaf([
                    'type' => $type,
                    'muzakki' => $muzakki,
                    'phone' => $phone ?: null,
                    'amount' => $amount,
                    'received_date' => $date,
                    'notes' => $notes ?: null,
                ], (int) auth_user()['id']);
                log_activity('ziswaf_receive', 'ziswaf', 'Penerimaan ' . $type . ' dari ' . $muzakki . ' sebesar ' . rupiah($amount, false));
                flash('success', 'Penerimaan ZISWAF berhasil dicatat dan jurnal dibuat.');
                redirect('admin/ziswaf.php');
            } catch (Throwable $e) {
                $errors[] = 'Penerimaan gagal dicatat: ' . $e->getMessage();
            }
        }
    }

    if ($action === 'add_distribution') {
        $type = (string) post('type');
        $recipient = trim((string) post('recipient'));
        $amount = (float) preg_replace('/[^0-9]/', '', (string) post('amount'));
        $date = (string) post('distribution_date');
        $description = trim((string) post('description'));

        if (!in_array($type, ['zakat', 'infak', 'sedekah', 'wakaf'], true)) $errors[] = 'Jenis penyaluran tidak valid.';
        if (mb_strlen($recipient) < 3) $errors[] = 'Nama penerima manfaat minimal 3 karakter.';
        if ($amount < 1000) $errors[] = 'Nominal minimal Rp 1.000.';
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > date('Y-m-d')) $errors[] = 'Tanggal penyaluran tidak valid.';
        if (mb_strlen($description) > 1000) $errors[] = 'Keterangan maksimal 1.000 karakter.';
        if (in_array($type, ['zakat', 'wakaf'], true) && $amount > restricted_fund_balance('2002')) {
            $errors[] = 'Nominal melebihi saldo dana ZISWAF yang tersedia (' . rupiah(restricted_fund_balance('2002')) . ').';
        }

        if (!$errors) {
            try {
                record_ziswaf_distribution([
                    'type' => $type,
                    'recipient' => $recipient,
                    'amount' => $amount,
                    'distribution_date' => $date,
                    'description' => $description ?: null,
                ], (int) auth_user()['id']);
                log_activity('ziswaf_distribute', 'ziswaf', 'Penyaluran ' . $type . ' kepada ' . $recipient . ' sebesar ' . rupiah($amount, false));
                flash('success', 'Penyaluran ZISWAF berhasil dicatat dan jurnal dibuat.');
                redirect('admin/ziswaf.php?tab=salur');
            } catch (Throwable $e) {
                $errors[] = 'Penyaluran gagal dicatat: ' . $e->getMessage();
            }
        }
    }
}

$records = db()->query('SELECT z.*, u.name creator_name FROM ziswaf_records z LEFT JOIN users u ON u.id = z.created_by ORDER BY z.received_date DESC, z.id DESC LIMIT 150')->fetchAll();
$distributions = db()->query('SELECT d.*, u.name creator_name FROM ziswaf_distributions d LEFT JOIN users u ON u.id = d.created_by ORDER BY d.distribution_date DESC, d.id DESC LIMIT 150')->fetchAll();
$totalReceived = (float) db()->query('SELECT COALESCE(SUM(amount),0) FROM ziswaf_records')->fetchColumn();
$totalDistributed = (float) db()->query('SELECT COALESCE(SUM(amount),0) FROM ziswaf_distributions')->fetchColumn();
$fundBalance = restricted_fund_balance('2002');
$typeTotals = [];
foreach (db()->query('SELECT type, SUM(amount) total FROM ziswaf_records GROUP BY type')->fetchAll() as $row) $typeTotals[$row['type']] = (float) $row['total'];

$pageTitle = 'ZISWAF';
$pageSubtitle = 'Pengelolaan zakat, infak, sedekah, dan wakaf';
$activeNav = 'ziswaf';
include __DIR__ . '/../includes/layout_admin_header.php';
?>
<div class="page-heading">
  <div><h1>ZISWAF</h1><p>Catat penerimaan dan penyaluran dana amanah zakat, infak, sedekah, dan wakaf.</p></div>
  <a href="<?= base_url('ziswaf.php') ?>" target="_blank" class="btn btn-soft btn-sm"><i class="bi bi-box-arrow-up-right me-1"></i>Halaman Publik</a>
</div>

<?php if ($errors): ?><div class="alert alert-danger"><div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle me-2"></i>Periksa kembali data</div><ul class="mb-0 ps-3" style="font-size:.82rem"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f6ee;color:#178349"><i class="bi bi-arrow-down-left"></i></div><div class="label">Total Penerimaan</div><div class="value" style="font-size:1.1rem"><?= e(rupiah($totalReceived)) ?></div><div class="meta"><?= e((string) count($records)) ?> catatan</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#faf3dd;color:#9b7a12"><i class="bi bi-arrow-up-right"></i></div><div class="label">Total Penyaluran</div><div class="value" style="font-size:1.1rem"><?= e(rupiah($totalDistributed)) ?></div><div class="meta"><?= e((string) count($distributions)) ?> penyaluran</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#e7f3f7;color:#1a6d80"><i class="bi bi-piggy-bank"></i></div><div class="label">Saldo Dana Amanah</div><div class="value" style="font-size:1.1rem"><?= e(rupiah($fundBalance)) ?></div><div class="meta">Akun 2002</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card-admin"><div class="icon" style="background:#f1edfa;color:#6b51a8"><i class="bi bi-wallet2"></i></div><div class="label">Zakat & Wakaf</div><div class="value" style="font-size:1.1rem"><?= e(rupiah(($typeTotals['zakat'] ?? 0) + ($typeTotals['wakaf'] ?? 0))) ?></div><div class="meta">Dana terikat</div></div></div>
</div>

<div class="row g-3">
  <div class="col-xl-7">
    <div class="card-amin">
      <div class="card-header-amin"><div><h2 class="h6 mb-1">Riwayat Penerimaan</h2><div class="text-muted" style="font-size:.74rem">Zakat, infak, sedekah, dan wakaf</div></div><span class="badge badge-soft-green"><?= e((string) count($records)) ?> data</span></div>
      <div class="table-responsive" style="max-height:620px">
        <table class="table table-amin">
          <thead><tr><th>Tanggal</th><th>Muzakki</th><th>Jenis</th><th class="text-end">Nominal</th><th>Referensi</th></tr></thead>
          <tbody>
            <?php if ($records): foreach ($records as $r): ?>
              <tr><td class="text-muted"><?= e(date('d/m/Y', strtotime($r['received_date']))) ?></td><td class="strong"><?= e($r['muzakki']) ?><div class="sub"><?= e($r['phone'] ?: 'Tanpa telepon') ?></div></td><td><span class="badge badge-soft-<?= $r['type'] === 'zakat' ? 'green' : ($r['type'] === 'wakaf' ? 'info' : 'gold') ?>"><?= e(ucfirst($r['type'])) ?></span></td><td class="text-end fw-bold"><?= e(rupiah($r['amount'])) ?></td><td class="text-muted small"><?= e($r['receipt_no']) ?><div class="sub"><?= e($r['creator_name'] ?: '-') ?></div></td></tr>
            <?php endforeach; else: ?><tr><td colspan="5"><div class="empty-state py-4"><p>Belum ada penerimaan ZISWAF.</p></div></td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <div class="col-xl-5">
    <?php if ($canManage): ?>
      <div class="card-amin mb-3">
        <div class="card-header-amin"><h2 class="h6 mb-0">Catat Penerimaan</h2></div>
        <div class="p-3">
          <form method="post" action="<?= base_url('admin/ziswaf.php?tab=terima') ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="add_record">
            <div class="row g-2">
              <div class="col-6"><label class="form-label small">Jenis</label><select name="type" class="form-select form-select-sm" required><?php foreach (['zakat', 'infak', 'sedekah', 'wakaf'] as $t): ?><option value="<?= $t ?>" <?= selected(post('type'), $t) ?>><?= e(ucfirst($t)) ?></option><?php endforeach; ?></select></div>
              <div class="col-6"><label class="form-label small">Tanggal</label><input type="date" name="received_date" class="form-control form-control-sm" value="<?= e(post('received_date', date('Y-m-d'))) ?>" max="<?= e(date('Y-m-d')) ?>" required></div>
              <div class="col-12"><label class="form-label small">Nama Muzakki</label><input type="text" name="muzakki" class="form-control form-control-sm" value="<?= e(post('muzakki')) ?>" placeholder="Nama pemberi zakat" required></div>
              <div class="col-6"><label class="form-label small">Telepon</label><input type="tel" name="phone" class="form-control form-control-sm" value="<?= e(post('phone')) ?>" placeholder="08xxx"></div>
              <div class="col-6"><label class="form-label small">Nominal</label><div class="input-group input-group-sm"><span class="input-group-text">Rp</span><input type="text" name="amount" class="form-control" value="<?= e(post('amount')) ?>" placeholder="0" inputmode="numeric" required></div></div>
              <div class="col-12"><label class="form-label small">Catatan</label><textarea name="notes" class="form-control form-control-sm" rows="2" placeholder="Opsional"><?= e(post('notes')) ?></textarea></div>
              <div class="col-12"><button type="submit" class="btn btn-primary btn-sm w-100"><i class="bi bi-plus-lg me-1"></i>Simpan Penerimaan</button></div>
            </div>
          </form>
        </div>
      </div>
      <div class="card-amin">
        <div class="card-header-amin"><h2 class="h6 mb-0">Catat Penyaluran</h2></div>
        <div class="p-3">
          <form method="post" action="<?= base_url('admin/ziswaf.php?tab=salur') ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="add_distribution">
            <div class="row g-2">
              <div class="col-6"><label class="form-label small">Jenis</label><select name="type" class="form-select form-select-sm" required><?php foreach (['zakat', 'infak', 'sedekah', 'wakaf'] as $t): ?><option value="<?= $t ?>"><?= e(ucfirst($t)) ?></option><?php endforeach; ?></select></div>
              <div class="col-6"><label class="form-label small">Tanggal</label><input type="date" name="distribution_date" class="form-control form-control-sm" value="<?= e(post('distribution_date', date('Y-m-d'))) ?>" max="<?= e(date('Y-m-d')) ?>" required></div>
              <div class="col-12"><label class="form-label small">Penerima Manfaat</label><input type="text" name="recipient" class="form-control form-control-sm" value="<?= e(post('recipient')) ?>" placeholder="Nama penerima / kelompok" required></div>
              <div class="col-12"><label class="form-label small">Nominal</label><div class="input-group input-group-sm"><span class="input-group-text">Rp</span><input type="text" name="amount" class="form-control" value="<?= e(post('amount')) ?>" placeholder="0" inputmode="numeric" required></div></div>
              <div class="col-12"><label class="form-label small">Keterangan</label><textarea name="description" class="form-control form-control-sm" rows="2" placeholder="Bentuk bantuan dan tujuan"><?= e(post('description')) ?></textarea></div>
              <div class="col-12"><button type="submit" class="btn btn-gold btn-sm w-100"><i class="bi bi-send me-1"></i>Simpan Penyaluran</button></div>
            </div>
          </form>
        </div>
      </div>
    <?php else: ?>
      <div class="alert alert-info"><i class="bi bi-info-circle me-2"></i>Hanya administrator dan bendahara yang dapat mencatat transaksi ZISWAF.</div>
    <?php endif; ?>
  </div>
</div>

<div class="card-amin mt-3">
  <div class="card-header-amin"><div><h2 class="h6 mb-1">Riwayat Penyaluran</h2><div class="text-muted" style="font-size:.74rem">Dana ZISWAF kepada mustahik dan penerima manfaat</div></div><span class="badge badge-soft-gold"><?= e((string) count($distributions)) ?> data</span></div>
  <div class="table-responsive">
    <table class="table table-amin">
      <thead><tr><th>Tanggal</th><th>Penerima</th><th>Jenis</th><th>Keterangan</th><th>Referensi</th><th class="text-end">Nominal</th></tr></thead>
      <tbody>
        <?php if ($distributions): foreach ($distributions as $d): ?>
          <tr><td class="text-muted"><?= e(date('d/m/Y', strtotime($d['distribution_date']))) ?></td><td class="strong"><?= e($d['recipient']) ?></td><td><span class="badge badge-soft-<?= $d['type'] === 'zakat' ? 'green' : ($d['type'] === 'wakaf' ? 'info' : 'gold') ?>"><?= e(ucfirst($d['type'])) ?></span></td><td class="text-muted small"><?= e(truncate_text($d['description'] ?? '', 70)) ?></td><td class="text-muted small"><?= e($d['reference_no']) ?></td><td class="text-end fw-bold"><?= e(rupiah($d['amount'])) ?></td></tr>
        <?php endforeach; else: ?><tr><td colspan="6"><div class="empty-state py-4"><p>Belum ada penyaluran ZISWAF.</p></div></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="alert alert-info mt-3" style="font-size:.78rem"><i class="bi bi-info-circle me-2"></i>Penerimaan zakat dan wakaf dicatat sebagai dana amanah pada akun 2002, sedangkan infak dan sedekah dicatat sebagai pendapatan pada akun 4001. Setiap transaksi otomatis membentuk jurnal seimbang.</div>
<?php include __DIR__ . '/../includes/layout_admin_footer.php'; ?>
