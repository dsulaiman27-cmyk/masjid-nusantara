<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();


$errors = [];
$accounts = db()->query('SELECT * FROM accounts WHERE is_active = 1 ORDER BY code')->fetchAll();
$accountGroups = [];
foreach ($accounts as $account) {
    $accountGroups[$account['type']][] = $account;
}
$typeLabels = ['asset' => 'Aset', 'liability' => 'Kewajiban', 'equity' => 'Ekuitas', 'income' => 'Pendapatan', 'expense' => 'Beban'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) post('action');
    $postId = (int) post('id');

    if ($action === 'create' || $action === 'update') {
        $date = (string) post('journal_date');
        $description = trim((string) post('description'));
        $reference = trim((string) post('reference'));
        $lineAccounts = $_POST['line_account'] ?? [];
        $lineDebits = $_POST['line_debit'] ?? [];
        $lineCredits = $_POST['line_credit'] ?? [];
        $lineMemos = $_POST['line_memo'] ?? [];
        $lines = [];

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false || $date > date('Y-m-d')) {
            $errors[] = 'Tanggal jurnal tidak valid atau melebihi hari ini.';
        }
        if ($description === '' || mb_strlen($description) < 5) $errors[] = 'Keterangan minimal 5 karakter.';
        if (mb_strlen($reference) > 60) $errors[] = 'Nomor referensi maksimal 60 karakter.';

        foreach ($lineAccounts as $i => $accountId) {
            $debit = (float) preg_replace('/[^0-9]/', '', (string) ($lineDebits[$i] ?? '0'));
            $credit = (float) preg_replace('/[^0-9]/', '', (string) ($lineCredits[$i] ?? '0'));
            if ((int) $accountId <= 0) continue;
            if ($debit <= 0 && $credit <= 0) continue;
            if ($debit > 0 && $credit > 0) {
                $errors[] = 'Satu baris hanya boleh berisi debit atau kredit.';
                continue;
            }
            $lines[] = [
                'account_id' => (int) $accountId,
                'debit' => $debit,
                'credit' => $credit,
                'memo' => trim((string) ($lineMemos[$i] ?? '')),
            ];
        }
        if (count($lines) < 2) $errors[] = 'Minimal dua baris jurnal dengan akun dan nominal.';
        $totalDebit = array_sum(array_column($lines, 'debit'));
        $totalCredit = array_sum(array_column($lines, 'credit'));
        if (!$errors && round($totalDebit, 2) !== round($totalCredit, 2)) {
            $errors[] = 'Jurnal tidak seimbang. Total debit ' . rupiah($totalDebit) . ' dan kredit ' . rupiah($totalCredit) . '.';
        }

        if (!$errors) {
            try {
                if ($action === 'update') {
                    if ($postId <= 0) throw new RuntimeException('Jurnal tidak ditemukan.');
                    update_journal($postId, $date, $description, $lines, $reference ?: null);
                    log_activity('journal_update', 'keuangan', 'Mengubah jurnal #' . $postId . ': ' . $description);
                    flash('success', 'Jurnal berhasil diperbarui.');
                    redirect('admin/keuangan.php?view=' . $postId);
                }
                $journalId = create_journal($date, $description, $lines, 'manual', null, $reference ?: null, (int) auth_user()['id']);
                log_activity('journal_create', 'keuangan', 'Jurnal manual: ' . $description);
                flash('success', 'Jurnal berhasil dicatat.');
                redirect('admin/keuangan.php?view=' . $journalId);
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }
    }

    if ($action === 'delete') {
        if (!is_admin_role()) {
            flash('danger', 'Hapus transaksi hanya dapat dilakukan administrator.');
            redirect('admin/keuangan.php');
        }
        $stmt = db()->prepare('SELECT * FROM journals WHERE id = ? LIMIT 1');
        $stmt->execute([$postId]);
        $toDelete = $stmt->fetch();
        if (!$toDelete) {
            flash('warning', 'Transaksi tidak ditemukan.');
            redirect('admin/keuangan.php');
        }
        try {
            delete_journal($postId);
            log_activity('journal_delete', 'keuangan', 'Menghapus jurnal #' . $postId . ': ' . $toDelete['description']);
            flash('success', 'Transaksi "' . truncate_text($toDelete['description'], 60) . '" berhasil dihapus.');
        } catch (Throwable $e) {
            flash('danger', 'Gagal menghapus transaksi: ' . $e->getMessage());
        }
        redirect('admin/keuangan.php');
    }
}

$editId = (int) get('edit', 0);
$editJournal = null;
$editLines = [];
if ($editId > 0) {
    $stmt = db()->prepare('SELECT * FROM journals WHERE id = ? LIMIT 1');
    $stmt->execute([$editId]);
    $editJournal = $stmt->fetch() ?: null;
    if (!$editJournal) {
        flash('warning', 'Jurnal tidak ditemukan.');
        redirect('admin/keuangan.php');
    }
    $stmt = db()->prepare('SELECT * FROM journal_lines WHERE journal_id = ? ORDER BY id');
    $stmt->execute([$editId]);
    $editLines = $stmt->fetchAll();
}

$formLines = [];
if ($errors && isset($_POST['line_account']) && is_array($_POST['line_account'])) {
    foreach ($_POST['line_account'] as $i => $acc) {
        $formLines[] = [
            'account_id' => (int) $acc,
            'debit' => (string) ($_POST['line_debit'][$i] ?? ''),
            'credit' => (string) ($_POST['line_credit'][$i] ?? ''),
            'memo' => (string) ($_POST['line_memo'][$i] ?? ''),
        ];
    }
}
if (!$formLines && $editLines) {
    foreach ($editLines as $line) {
        $formLines[] = [
            'account_id' => (int) $line['account_id'],
            'debit' => (float) $line['debit'] > 0 ? rupiah_input($line['debit']) : '',
            'credit' => (float) $line['credit'] > 0 ? rupiah_input($line['credit']) : '',
            'memo' => (string) $line['memo'],
        ];
    }
}
while (count($formLines) < 2) {
    $formLines[] = ['account_id' => 0, 'debit' => '', 'credit' => '', 'memo' => ''];
}

$viewId = (int) get('view', 0);
$viewJournal = null;
$viewLines = [];
if ($viewId > 0) {
    $stmt = db()->prepare('SELECT j.*, u.name creator_name FROM journals j LEFT JOIN users u ON u.id = j.created_by WHERE j.id = ?');
    $stmt->execute([$viewId]);
    $viewJournal = $stmt->fetch();
    if ($viewJournal) {
        $stmt = db()->prepare('SELECT l.*, a.code, a.name account_name, a.type account_type FROM journal_lines l JOIN accounts a ON a.id = l.account_id WHERE l.journal_id = ? ORDER BY l.id');
        $stmt->execute([$viewId]);
        $viewLines = $stmt->fetchAll();
    }
}

$bulan = (string) get('bulan', date('Y-m'));
$source = (string) get('source', '');
$search = trim((string) get('q', ''));
$where = [];
$params = [];
if ($bulan !== 'all' && preg_match('/^\d{4}-\d{2}$/', $bulan)) {
    $where[] = 'j.journal_date BETWEEN ? AND ?';
    $params[] = $bulan . '-01';
    $params[] = date('Y-m-t', strtotime($bulan . '-01'));
}
if ($source !== '') {
    $where[] = 'j.source_type = ?';
    $params[] = $source;
}
if ($search !== '') {
    $where[] = '(j.description LIKE ? OR j.reference LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
$sql = "SELECT j.*, u.name creator_name, COALESCE(SUM(l.debit), 0) total_debit
    FROM journals j LEFT JOIN journal_lines l ON l.journal_id = j.id LEFT JOIN users u ON u.id = j.created_by"
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
    . ' GROUP BY j.id ORDER BY j.journal_date DESC, j.id DESC LIMIT 150';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$journals = $stmt->fetchAll();

$sourceTypes = db()->query("SELECT DISTINCT source_type FROM journals ORDER BY source_type")->fetchAll(PDO::FETCH_COLUMN);
$summary = finance_summary($bulan !== 'all' && preg_match('/^\d{4}-\d{2}$/', $bulan) ? $bulan . '-01' : null, $bulan !== 'all' && preg_match('/^\d{4}-\d{2}$/', $bulan) ? date('Y-m-t', strtotime($bulan . '-01')) : null);

$pageTitle = $viewJournal ? 'Detail Jurnal' : ($editJournal ? 'Edit Jurnal' : 'Keuangan');
$pageSubtitle = $viewJournal ? $viewJournal['description'] : 'Jurnal umum, kas, dan bank masjid';
$showForm = get('action') === 'new' || $editJournal !== null;
$activeNav = 'finance';
include __DIR__ . '/../includes/layout_admin_header.php';
?>
<?php if ($viewJournal): ?>
  <div class="page-heading">
    <div><a href="<?= base_url('admin/keuangan.php') ?>" class="small text-muted text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Kembali ke daftar</a><h1 class="mt-1">Detail Jurnal</h1><p><?= e($viewJournal['description']) ?></p></div>
    <div class="d-flex gap-2">
      <a href="<?= base_url('admin/keuangan.php?edit=' . (int) $viewJournal['id']) ?>" class="btn btn-soft btn-sm"><i class="bi bi-pencil me-1"></i>Edit</a>
      <?php if (is_admin_role()): ?>
        <form method="post" action="<?= base_url('admin/keuangan.php') ?>" onsubmit="return confirm('Hapus transaksi ini secara permanen? Saldo dan laporan akan ikut menyesuaikan.')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $viewJournal['id'] ?>"><button class="btn btn-outline-danger btn-sm" type="submit"><i class="bi bi-trash me-1"></i>Hapus</button></form>
      <?php endif; ?>
      <button type="button" class="btn btn-soft btn-sm" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>
      <a href="<?= base_url('admin/keuangan.php?action=new') ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Jurnal Baru</a>
    </div>
  </div>
  <div class="row g-3">
    <div class="col-lg-8">
      <div class="card-amin">
        <div class="card-header-amin"><div><h2 class="h6 mb-1"><?= e($viewJournal['description']) ?></h2><div class="text-muted" style="font-size:.74rem"><?= e($viewJournal['reference'] ?: 'Tanpa referensi') ?></div></div><span class="badge badge-soft-green"><?= e(ucfirst(str_replace('_', ' ', $viewJournal['source_type']))) ?></span></div>
        <div class="table-responsive">
          <table class="table table-amin">
            <thead><tr><th>Kode</th><th>Akun</th><th>Memo</th><th class="text-end">Debit</th><th class="text-end">Kredit</th></tr></thead>
            <tbody>
              <?php $td = $tc = 0; foreach ($viewLines as $line): $td += (float) $line['debit']; $tc += (float) $line['credit']; ?>
                <tr><td class="text-muted"><?= e($line['code']) ?></td><td class="strong"><?= e($line['account_name']) ?></td><td class="text-muted small"><?= e($line['memo'] ?: '-') ?></td><td class="text-end"><?= (float) $line['debit'] > 0 ? e(rupiah($line['debit'])) : '-' ?></td><td class="text-end"><?= (float) $line['credit'] > 0 ? e(rupiah($line['credit'])) : '-' ?></td></tr>
              <?php endforeach; ?>
              <tr style="background:#faf7ec"><td colspan="3" class="fw-800">Total</td><td class="text-end fw-800"><?= e(rupiah($td)) ?></td><td class="text-end fw-800"><?= e(rupiah($tc)) ?></td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="card-amin p-4">
        <h2 class="h6 mb-3">Informasi Jurnal</h2>
        <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted small">Tanggal</span><span class="fw-bold small"><?= e(tanggal_id($viewJournal['journal_date'], true)) ?></span></div>
        <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted small">Referensi</span><span class="fw-bold small"><?= e($viewJournal['reference'] ?: '-') ?></span></div>
        <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted small">Sumber</span><span class="fw-bold small"><?= e(ucfirst(str_replace('_', ' ', $viewJournal['source_type']))) ?></span></div>
        <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted small">Dibuat oleh</span><span class="fw-bold small"><?= e($viewJournal['creator_name'] ?: 'Sistem') ?></span></div>
        <div class="d-flex justify-content-between py-2"><span class="text-muted small">Waktu</span><span class="fw-bold small"><?= e(tanggal_id($viewJournal['created_at'], true)) ?></span></div>
        <div class="alert alert-info mt-3 mb-0" style="font-size:.74rem"><i class="bi bi-shield-check me-1"></i>Setiap perubahan dan penghapusan jurnal tercatat pada Log Aktivitas. Pastikan jurnal tetap seimbang (debit = kredit).</div>
      </div>
    </div>
  </div>
<?php else: ?>
  <div class="page-heading">
    <div><h1>Keuangan</h1><p>Kelola jurnal umum pemasukan dan pengeluaran masjid.</p></div>
    <a href="<?= base_url('admin/keuangan.php?action=new') ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Catat Jurnal</a>
  </div>

  <?php if ($showForm): ?>
    <div class="row g-3">
      <div class="col-lg-8">
        <div class="card-amin p-4">
          <h2 class="h6 mb-3"><?= $editJournal ? 'Edit Jurnal' : 'Jurnal Baru' ?></h2>
          <?php if ($editJournal && $editJournal['source_type'] !== 'manual'): ?>
            <div class="alert alert-warning" style="font-size:.78rem"><i class="bi bi-exclamation-triangle me-1"></i>Jurnal ini berasal dari <strong><?= e(ucfirst(str_replace('_', ' ', $editJournal['source_type']))) ?></strong>. Perubahan di sini hanya mengubah catatan jurnal, bukan data sumbernya.</div>
          <?php endif; ?>
          <?php if ($errors): ?><div class="alert alert-danger"><ul class="mb-0 ps-3" style="font-size:.82rem"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
          <form method="post" action="<?= base_url($editJournal ? 'admin/keuangan.php?edit=' . (int) $editJournal['id'] : 'admin/keuangan.php?action=new') ?>" id="journalForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $editJournal ? 'update' : 'create' ?>">
            <input type="hidden" name="id" value="<?= (int) ($editJournal['id'] ?? 0) ?>">
            <div class="row g-3 mb-3">
              <div class="col-md-4"><label class="form-label">Tanggal</label><input type="date" name="journal_date" class="form-control" value="<?= e(post('journal_date', $editJournal['journal_date'] ?? date('Y-m-d'))) ?>" max="<?= e(date('Y-m-d')) ?>" required></div>
              <div class="col-md-4"><label class="form-label">Referensi</label><input type="text" name="reference" class="form-control" value="<?= e(post('reference', $editJournal['reference'] ?? '')) ?>" placeholder="Opsional"></div>
              <div class="col-md-4"><label class="form-label">Sumber</label><input type="text" class="form-control" value="<?= e($editJournal ? ucfirst(str_replace('_', ' ', $editJournal['source_type'])) : 'Jurnal manual') ?>" disabled></div>
              <div class="col-12"><label class="form-label">Keterangan</label><input type="text" name="description" class="form-control" value="<?= e(post('description', $editJournal['description'] ?? '')) ?>" placeholder="Contoh: Infaq Jumat dan kotak amal" required></div>
            </div>
            <div class="table-responsive">
              <table class="table table-amin align-middle" id="journalLines">
                <thead><tr><th>Akun</th><th style="width:145px">Debit</th><th style="width:145px">Kredit</th><th>Memo</th><th></th></tr></thead>
                <tbody>
                  <?php foreach ($formLines as $line): ?>
                    <tr>
                      <td>
                        <select name="line_account[]" class="form-select form-select-sm" required>
                          <option value="">Pilih akun</option>
                          <?php foreach ($accountGroups as $type => $group): ?>
                            <optgroup label="<?= e($typeLabels[$type] ?? ucfirst($type)) ?>">
                              <?php foreach ($group as $account): ?><option value="<?= (int) $account['id'] ?>" <?= (int) $line['account_id'] === (int) $account['id'] ? 'selected' : '' ?>><?= e($account['code'] . ' · ' . $account['name']) ?></option><?php endforeach; ?>
                            </optgroup>
                          <?php endforeach; ?>
                        </select>
                      </td>
                      <td><input type="text" name="line_debit[]" class="form-control form-control-sm amount-input" value="<?= e($line['debit']) ?>" placeholder="0"></td>
                      <td><input type="text" name="line_credit[]" class="form-control form-control-sm amount-input" value="<?= e($line['credit']) ?>" placeholder="0"></td>
                      <td><input type="text" name="line_memo[]" class="form-control form-control-sm" value="<?= e($line['memo']) ?>" placeholder="Memo"></td>
                      <td><button type="button" class="btn btn-soft btn-sm remove-line"><i class="bi bi-x"></i></button></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
                <tfoot><tr><td colspan="3"><button type="button" class="btn btn-soft btn-sm" id="addLine"><i class="bi bi-plus-lg me-1"></i>Tambah Baris</button></td><td colspan="2" class="text-end"><span class="text-muted small">Debit: <strong id="totalDebit">Rp 0</strong></span><br><span class="text-muted small">Kredit: <strong id="totalCredit">Rp 0</strong></span></td></tr></tfoot>
              </table>
            </div>
            <div class="d-flex gap-2 mt-3"><button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i><?= $editJournal ? 'Simpan Perubahan' : 'Simpan Jurnal' ?></button><a href="<?= base_url('admin/keuangan.php') ?>" class="btn btn-outline-secondary">Batal</a></div>
          </form>
        </div>
      </div>
      <div class="col-lg-4">
        <div class="card-amin p-4">
          <h2 class="h6 mb-3">Panduan Pencatatan</h2>
          <div class="small text-muted" style="line-height:1.8">
            <p><strong class="text-dark">Pemasukan</strong><br>Debit akun Kas/Bank, kredit akun Pendapatan.</p>
            <p><strong class="text-dark">Pengeluaran</strong><br>Debit akun Beban, kredit akun Kas/Bank.</p>
            <p class="mb-0"><strong class="text-dark">Dana ZISWAF</strong><br>Gunakan menu ZISWAF agar dana amanah tercatat pada akun terpisah.</p>
          </div>
        </div>
      </div>
    </div>
  <?php else: ?>
    <div class="row g-3 mb-3">
      <div class="col-md-4"><div class="stat-card-admin"><div class="icon" style="background:#e7f6ee;color:#178349"><i class="bi bi-arrow-down-left"></i></div><div class="label">Pemasukan</div><div class="value" style="font-size:1.15rem"><?= e(rupiah($summary['income'])) ?></div><div class="meta">Periode tampil</div></div></div>
      <div class="col-md-4"><div class="stat-card-admin"><div class="icon" style="background:#fbe9e7;color:#b4443a"><i class="bi bi-arrow-up-right"></i></div><div class="label">Pengeluaran</div><div class="value" style="font-size:1.15rem"><?= e(rupiah($summary['expense'])) ?></div><div class="meta">Periode tampil</div></div></div>
      <div class="col-md-4"><div class="stat-card-admin"><div class="icon" style="background:#faf3dd;color:#9b7a12"><i class="bi bi-wallet2"></i></div><div class="label">Saldo Kas & Bank</div><div class="value" style="font-size:1.15rem"><?= e(rupiah(cash_balance())) ?></div><div class="meta">Posisi hari ini</div></div></div>
    </div>

    <div class="filter-bar d-flex flex-wrap align-items-end gap-2">
      <form method="get" class="d-flex flex-wrap align-items-end gap-2">
        <div><label class="form-label mb-1" style="font-size:.68rem">Periode</label><input type="month" name="bulan" value="<?= e($bulan === 'all' ? date('Y-m') : $bulan) ?>" class="form-control form-control-sm"></div>
        <div><label class="form-label mb-1" style="font-size:.68rem">Sumber</label><select name="source" class="form-select form-select-sm"><option value="">Semua</option><?php foreach ($sourceTypes as $st): ?><option value="<?= e($st) ?>" <?= selected($source, $st) ?>><?= e(ucfirst(str_replace('_', ' ', $st))) ?></option><?php endforeach; ?></select></div>
        <div><label class="form-label mb-1" style="font-size:.68rem">Cari</label><input type="search" name="q" value="<?= e($search) ?>" class="form-control form-control-sm" placeholder="Keterangan / referensi"></div>
        <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-funnel me-1"></i>Filter</button>
        <a href="<?= base_url('admin/keuangan.php?bulan=all') ?>" class="btn btn-soft btn-sm">Semua</a>
      </form>
    </div>

    <div class="card-amin">
      <div class="card-header-amin"><div><h2 class="h6 mb-1">Daftar Jurnal</h2><div class="text-muted" style="font-size:.74rem"><?= e((string) count($journals)) ?> jurnal ditampilkan</div></div><span class="badge badge-soft-green"><?= e($bulan === 'all' ? 'Semua periode' : bulan_id((int) date('n', strtotime($bulan . '-01'))) . ' ' . date('Y', strtotime($bulan . '-01'))) ?></span></div>
      <div class="table-responsive">
        <table class="table table-amin">
          <thead><tr><th>Tanggal</th><th>Keterangan</th><th>Sumber</th><th>Referensi</th><th class="text-end">Nominal</th><th class="text-end">Aksi</th></tr></thead>
          <tbody>
            <?php if ($journals): foreach ($journals as $j): ?>
              <tr>
                <td class="text-muted"><?= e(date('d/m/Y', strtotime($j['journal_date']))) ?></td>
                <td class="strong"><?= e(truncate_text($j['description'], 65)) ?><div class="sub">oleh <?= e($j['creator_name'] ?: 'Sistem') ?></div></td>
                <td><span class="badge badge-soft-secondary"><?= e(ucfirst(str_replace('_', ' ', $j['source_type']))) ?></span></td>
                <td class="text-muted small"><?= e($j['reference'] ?: '-') ?></td>
                <td class="text-end fw-800"><?= e(rupiah($j['total_debit'])) ?></td>
                <td class="text-end"><div class="d-flex justify-content-end gap-1">
                  <a href="<?= base_url('admin/keuangan.php?view=' . $j['id']) ?>" class="btn btn-soft btn-sm py-0 px-2" title="Detail"><i class="bi bi-eye"></i></a>
                  <a href="<?= base_url('admin/keuangan.php?edit=' . $j['id']) ?>" class="btn btn-soft btn-sm py-0 px-2" title="Edit"><i class="bi bi-pencil"></i></a>
                  <?php if (is_admin_role()): ?>
                    <form method="post" action="<?= base_url('admin/keuangan.php') ?>" onsubmit="return confirm('Hapus transaksi ini secara permanen? Saldo dan laporan akan ikut menyesuaikan.')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $j['id'] ?>"><button class="btn btn-outline-danger btn-sm py-0 px-2" title="Hapus"><i class="bi bi-trash"></i></button></form>
                  <?php endif; ?>
                </div></td>
              </tr>
            <?php endforeach; else: ?><tr><td colspan="6"><div class="empty-state"><i class="bi bi-receipt"></i><p>Tidak ada jurnal pada filter ini.</p></div></td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
<?php endif; ?>
<?php
$inlineScript = <<<JS
(function(){
  var form = document.getElementById('journalForm');
  if (!form) return;
  function parseMoney(v){ return Number(String(v).replace(/[^0-9]/g,'')) || 0; }
  function money(n){ return 'Rp ' + n.toLocaleString('id-ID'); }
  function recalc(){
    var d = 0, c = 0;
    form.querySelectorAll('.amount-input').forEach(function(inp){
      if (inp.name.indexOf('debit') !== -1) d += parseMoney(inp.value); else c += parseMoney(inp.value);
    });
    var td = document.getElementById('totalDebit'), tc = document.getElementById('totalCredit');
    if (td) td.textContent = money(d);
    if (tc) tc.textContent = money(c);
  }
  var body = form.querySelector('#journalLines tbody');
  var add = document.getElementById('addLine');
  if (add) add.addEventListener('click', function(){
    var row = body.querySelector('tr').cloneNode(true);
    row.querySelectorAll('input').forEach(function(i){ i.value = ''; });
    row.querySelectorAll('select').forEach(function(s){ s.selectedIndex = 0; });
    body.appendChild(row);
  });
  body.addEventListener('click', function(e){
    var btn = e.target.closest('.remove-line');
    if (!btn) return;
    if (body.querySelectorAll('tr').length > 2) btn.closest('tr').remove();
  });
  form.addEventListener('input', function(e){ if (e.target.classList.contains('amount-input')) recalc(); });
  form.addEventListener('submit', function(e){
    var d = 0, c = 0;
    form.querySelectorAll('.amount-input').forEach(function(inp){ if (inp.name.indexOf('debit') !== -1) d += parseMoney(inp.value); else c += parseMoney(inp.value); });
    if (d !== c || d <= 0) { e.preventDefault(); alert('Jurnal belum seimbang. Pastikan total debit sama dengan total kredit.'); }
  });
  recalc();
})();
JS;
?>
<?php include __DIR__ . '/../includes/layout_admin_footer.php'; ?>

