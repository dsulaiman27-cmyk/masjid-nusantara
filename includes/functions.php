<?php

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function base_url(string $path = ''): string
{
    $base = defined('BASE_PATH') ? BASE_PATH : '/';
    $encoded = implode('/', array_map('rawurlencode', explode('/', $base)));
    return rtrim($encoded, '/') . '/' . ltrim($path, '/');
}

function asset_url(string $path): string
{
    $path = ltrim($path, '/');
    $url = base_url('assets/' . $path);
    $root = defined('APP_ROOT_PATH') ? APP_ROOT_PATH : dirname(__DIR__);
    $file = $root . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    if (is_file($file)) {
        $url .= '?v=' . filemtime($file);
    }
    return $url;
}

function upload_url(?string $path): string
{
    return $path ? base_url($path) : '';
}

/**
 * Merender potongan tampilan dari file HTML statis di includes/parts/.
 * File bersih tanpa tag PHP; nilai dinamis disuntik lewat token {{NAMA}}.
 * Nilai yang dikirim sudah berupa HTML aman (escape dulu dengan e() bila perlu).
 */
function render_part(string $name, array $vars = []): string
{
    $name = preg_replace('/[^a-z0-9\-_]/i', '', $name);
    if ($name === '') {
        return '';
    }
    $file = __DIR__ . '/parts/' . $name . '.html';
    if (!is_file($file)) {
        if (function_exists('log_activity')) {
            log_activity('warning', 'parts', 'Bagian tampilan tidak ditemukan: ' . $name);
        }
        return '';
    }
    $html = file_get_contents($file);
    if ($vars === []) {
        return $html;
    }
    $search = [];
    $replace = [];
    foreach ($vars as $key => $value) {
        $search[] = '{{' . $key . '}}';
        $replace[] = (string) $value;
    }
    return strtr($html, array_combine($search, $replace));
}

function redirect(string $path): void
{
    $target = preg_match('~^https?://~i', $path) ? $path : base_url($path);
    header('Location: ' . $target);
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function post(string $key, $default = '')
{
    return $_POST[$key] ?? $default;
}

function get(string $key, $default = '')
{
    return $_GET[$key] ?? $default;
}

function old(string $key, $default = '')
{
    return $_SESSION['old'][$key] ?? $default;
}

function clear_old(): void
{
    unset($_SESSION['old']);
}

function keep_old(array $data): void
{
    $_SESSION['old'] = $data;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function flashes(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $items;
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    if (!is_post()) {
        return;
    }
    $token = $_POST['_token'] ?? '';
    if (empty($_SESSION['_csrf']) || !hash_equals($_SESSION['_csrf'], $token)) {
        flash('danger', 'Sesi formulir telah berakhir. Silakan coba lagi.');
        $back = $_SERVER['HTTP_REFERER'] ?? base_url('admin');
        header('Location: ' . $back);
        exit;
    }
}

function setting(string $key, $default = '')
{
    global $SETTINGS;
    if (isset($SETTINGS[$key]) && $SETTINGS[$key] !== '') {
        return $SETTINGS[$key];
    }
    return $default;
}

function settings_defaults(): array
{
    return [
        'masjid_name' => 'Masjid Jami\' Nusantara',
        'tagline' => 'Masjid Makmur, Jamaah Sejahtera',
        'address' => 'Jl. Masjid Raya No. 17, Kel. Taba Pingin, Kec. Lubuklinggau Timur',
        'city' => 'Megang Sakti',
        'province' => 'Musi Rawas',
        'postal_code' => '31626',
        'phone' => '(0733) 451-217',
        'whatsapp' => '6281234567890',
        'email' => 'sekretariat@masjidnusantara.id',
        'latitude' => '-3.037900',
        'longitude' => '103.025400',
        'timezone' => 'Asia/Jakarta',
        'prayer_method' => '20',
        'prayer_offsets' => '{"subuh":0,"dzuhur":0,"ashar":0,"maghrib":0,"isya":0}',
        'hero_text' => 'Rumah ibadah, pusat dakwah, dan keluarga bagi seluruh jamaah.',
        'about' => 'Masjid Jami\' Nusantara berdiri sebagai rumah bersama umat. Kami mengelola ibadah, dakwah, pendidikan, sosial, dan pemberdayaan jamaah dengan amanah dan transparan.',
        'vision' => 'Menjadi masjid percontohan yang makmur, mandiri, dan bermanfaat bagi masyarakat.',
        'mission' => 'Menyelenggarakan ibadah dengan nyaman, membina ilmu dan akhlak, menguatkan kepedulian sosial, serta mengelola amanah umat secara profesional.',
        'simas_id' => '',
        'simas_status' => 'Belum terhubung',
        'public_finance' => '1',
        'public_donation' => '1',
        'public_qurban' => '1',
        'admin_whatsapp' => '6281234567890',
        'instagram' => 'masjidnusantara',
        'facebook' => 'masjidnusantara',
        'youtube' => '@masjidnusantara',
        'founded_year' => '1987',
        'capacity' => '450',
        'land_area' => '1.250 m²',
        'logo_path' => '',
        'masjid_image_path' => '',
        'letter_code' => 'MJN',
        'last_backup_at' => '',
        'last_restore_at' => '',
        'last_reset_at' => '',
    ];
}

function has_custom_logo(): bool
{
    return trim((string) setting('logo_path')) !== '';
}

function has_custom_masjid_image(): bool
{
    return trim((string) setting('masjid_image_path')) !== '';
}

function masjid_logo_url(): string
{
    $custom = trim((string) setting('logo_path'));
    return $custom !== '' ? upload_url($custom) : asset_url('img/logo.svg');
}

function masjid_image_url(): string
{
    $custom = trim((string) setting('masjid_image_path'));
    return $custom !== '' ? upload_url($custom) : asset_url('img/masjid-illustration.svg');
}

function rupiah($amount, bool $withPrefix = true): string
{
    $formatted = number_format((float) $amount, 0, ',', '.');
    return ($withPrefix ? 'Rp ' : '') . $formatted;
}

function rupiah_input($amount): string
{
    return (string) (float) preg_replace('/[^0-9.]/', '', (string) $amount);
}

function tanggal_id(?string $date, bool $withDay = false): string
{
    if (!$date) {
        return '-';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return '-';
    }
    $months = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $days = ['Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'];
    $text = ($withDay ? $days[date('l', $ts)] . ', ' : '') . date('j', $ts) . ' ' . $months[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    return $text;
}

function tanggal_short(?string $date): string
{
    if (!$date) {
        return '-';
    }
    $ts = strtotime($date);
    $months = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return date('j', $ts) . ' ' . $months[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

function bulan_id(int $month): string
{
    $months = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    return $months[$month] ?? '';
}

function jam_id(?string $time): string
{
    return $time ? substr($time, 0, 5) : '-';
}

function slugify(string $text): string
{
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    $text = trim($text, '-');
    return $text ?: 'item-' . substr(uniqid(), -6);
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    $out = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        $out .= mb_strtoupper(mb_substr($part, 0, 1));
    }
    return $out ?: 'A';
}

function log_activity(string $action, string $module, string $description = ''): void
{
    try {
        $stmt = db()->prepare('INSERT INTO activity_log (user_id, action, module, description, ip_address) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([
            $_SESSION['user_id'] ?? null,
            $action,
            $module,
            mb_substr($description, 0, 255),
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable $e) {
        // logging harus tidak mengganggu aplikasi
    }
}

function upload_file(string $field, string $folder, array $allowed = ['jpg', 'jpeg', 'png', 'webp'], int $maxBytes = 3145728): ?string
{
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload gagal. Kode error: ' . $file['error']);
    }
    if ($file['size'] > $maxBytes) {
        throw new RuntimeException('Ukuran file maksimal ' . round($maxBytes / 1048576, 1) . ' MB.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $mimeMap = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];
    $ext = $mimeMap[$mime] ?? strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed, true)) {
        throw new RuntimeException('Tipe file tidak diizinkan.');
    }
    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) && @getimagesize($file['tmp_name']) === false) {
        throw new RuntimeException('File gambar tidak valid.');
    }

    $folder = trim($folder, '/\\');
    $relativeDir = 'uploads/' . $folder;
    $absoluteDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeDir);
    if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0775, true) && !is_dir($absoluteDir)) {
        throw new RuntimeException('Folder upload tidak dapat dibuat.');
    }

    $filename = date('YmdHis') . '-' . bin2hex(random_bytes(5)) . '.' . $ext;
    $absolute = $absoluteDir . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($file['tmp_name'], $absolute)) {
        throw new RuntimeException('File tidak dapat disimpan.');
    }

    return $relativeDir . '/' . $filename;
}

function delete_upload(?string $relative): void
{
    if (!$relative || strpos($relative, 'uploads/') !== 0) {
        return;
    }
    $absolute = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
    if (is_file($absolute)) {
        @unlink($absolute);
    }
}

function account_by_code(string $code): ?array
{
    $stmt = db()->prepare('SELECT * FROM accounts WHERE code = ? LIMIT 1');
    $stmt->execute([$code]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function create_journal(
    string $date,
    string $description,
    array $lines,
    string $sourceType = 'manual',
    ?int $sourceId = null,
    ?string $reference = null,
    ?int $userId = null
): int {
    $debit = 0.0;
    $credit = 0.0;
    foreach ($lines as $line) {
        $debit += (float) ($line['debit'] ?? 0);
        $credit += (float) ($line['credit'] ?? 0);
    }
    if (round($debit, 2) !== round($credit, 2) || $debit <= 0) {
        throw new RuntimeException('Jurnal tidak seimbang. Debit: ' . $debit . ', Kredit: ' . $credit);
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('INSERT INTO journals (journal_date, reference, description, source_type, source_id, created_by) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            $date,
            $reference,
            $description,
            $sourceType,
            $sourceId,
            $userId ?? ($_SESSION['user_id'] ?? null),
        ]);
        $journalId = (int) $pdo->lastInsertId();

        $lineStmt = $pdo->prepare('INSERT INTO journal_lines (journal_id, account_id, debit, credit, memo) VALUES (?, ?, ?, ?, ?)');
        foreach ($lines as $line) {
            $lineStmt->execute([
                $journalId,
                (int) $line['account_id'],
                round((float) ($line['debit'] ?? 0), 2),
                round((float) ($line['credit'] ?? 0), 2),
                $line['memo'] ?? null,
            ]);
        }
        $pdo->commit();
        return $journalId;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function update_journal(int $journalId, string $date, string $description, array $lines, ?string $reference = null): void
{
    $debit = 0.0;
    $credit = 0.0;
    foreach ($lines as $line) {
        $debit += (float) ($line['debit'] ?? 0);
        $credit += (float) ($line['credit'] ?? 0);
    }
    if (round($debit, 2) !== round($credit, 2) || $debit <= 0) {
        throw new RuntimeException('Jurnal tidak seimbang. Debit: ' . $debit . ', Kredit: ' . $credit);
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('UPDATE journals SET journal_date = ?, reference = ?, description = ? WHERE id = ?');
        $stmt->execute([$date, $reference, $description, $journalId]);

        $pdo->prepare('DELETE FROM journal_lines WHERE journal_id = ?')->execute([$journalId]);

        $lineStmt = $pdo->prepare('INSERT INTO journal_lines (journal_id, account_id, debit, credit, memo) VALUES (?, ?, ?, ?, ?)');
        foreach ($lines as $line) {
            $lineStmt->execute([
                $journalId,
                (int) $line['account_id'],
                round((float) ($line['debit'] ?? 0), 2),
                round((float) ($line['credit'] ?? 0), 2),
                $line['memo'] ?? null,
            ]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function delete_journal(int $journalId): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE donations SET journal_id = NULL WHERE journal_id = ?')->execute([$journalId]);
        $pdo->prepare('UPDATE ziswaf_records SET journal_id = NULL WHERE journal_id = ?')->execute([$journalId]);
        $pdo->prepare('UPDATE ziswaf_distributions SET journal_id = NULL WHERE journal_id = ?')->execute([$journalId]);
        $pdo->prepare('DELETE FROM journals WHERE id = ?')->execute([$journalId]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function next_reference(string $prefix, string $table, string $column): string
{
    $date = date('Ymd');
    $stmt = db()->prepare("SELECT COUNT(*) FROM {$table} WHERE {$column} LIKE ?");
    $stmt->execute([$prefix . '-' . $date . '-%']);
    $n = ((int) $stmt->fetchColumn()) + 1;
    return $prefix . '-' . $date . '-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
}

function donation_account_code(string $type): string
{
    $map = [
        'infak' => '4001',
        'sedekah' => '4001',
        'pembangunan' => '4002',
        'zakat' => '2002',
        'wakaf' => '2002',
        'kurban' => '2003',
        'lainnya' => '4003',
    ];
    return $map[$type] ?? '4003';
}

function verify_donation(int $donationId, int $adminId): bool
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT * FROM donations WHERE id = ? LIMIT 1');
    $stmt->execute([$donationId]);
    $donation = $stmt->fetch();
    if (!$donation || $donation['status'] === 'verified') {
        return false;
    }

    $bank = account_by_code('1002');
    $target = account_by_code(donation_account_code($donation['donation_type']));
    if (!$bank || !$target) {
        throw new RuntimeException('Akun keuangan belum lengkap.');
    }

    $journalId = create_journal(
        $donation['transfer_date'] ?: date('Y-m-d'),
        'Donasi ' . ucfirst($donation['donation_type']) . ' - ' . $donation['donor_name'],
        [
            ['account_id' => $bank['id'], 'debit' => $donation['amount'], 'credit' => 0, 'memo' => 'Transfer donasi'],
            ['account_id' => $target['id'], 'debit' => 0, 'credit' => $donation['amount'], 'memo' => 'Donasi ' . $donation['donation_type']],
        ],
        'donation',
        $donationId,
        $donation['receipt_no'],
        $adminId
    );

    $stmt = $pdo->prepare('UPDATE donations SET status = "verified", journal_id = ?, verified_by = ?, verified_at = NOW() WHERE id = ?');
    $stmt->execute([$journalId, $adminId, $donationId]);

    if (in_array($donation['donation_type'], ['zakat', 'infak', 'sedekah', 'wakaf'], true)) {
        $check = $pdo->prepare('SELECT id FROM ziswaf_records WHERE donation_id = ? LIMIT 1');
        $check->execute([$donationId]);
        if (!$check->fetchColumn()) {
            $insert = $pdo->prepare('INSERT INTO ziswaf_records (donation_id, receipt_no, type, muzakki, phone, amount, received_date, notes, journal_id, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $insert->execute([
                $donationId,
                $donation['receipt_no'],
                $donation['donation_type'],
                $donation['is_anonymous'] ? 'Hamba Allah' : $donation['donor_name'],
                $donation['donor_phone'],
                $donation['amount'],
                $donation['transfer_date'] ?: date('Y-m-d'),
                'Donasi online masjid',
                $journalId,
                $adminId,
            ]);
        }
    }

    return true;
}

function account_balance(int $accountId, ?string $start = null, ?string $end = null): float
{
    $sql = 'SELECT COALESCE(SUM(debit - credit), 0) FROM journal_lines WHERE account_id = ?';
    $params = [$accountId];
    if ($start) {
        $sql .= ' AND journal_id IN (SELECT id FROM journals WHERE journal_date >= ?)';
        $params[] = $start;
    }
    if ($end) {
        $sql .= ' AND journal_id IN (SELECT id FROM journals WHERE journal_date <= ?)';
        $params[] = $end;
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return (float) $stmt->fetchColumn();
}

function normal_balance(array $account, ?string $start = null, ?string $end = null): float
{
    $raw = account_balance((int) $account['id'], $start, $end);
    return in_array($account['type'], ['asset', 'expense'], true) ? $raw : -$raw;
}

function account_rows(): array
{
    return db()->query('SELECT * FROM accounts ORDER BY code')->fetchAll();
}

function finance_summary(?string $start = null, ?string $end = null): array
{
    $accounts = account_rows();
    $income = 0.0;
    $expense = 0.0;
    foreach ($accounts as $account) {
        $balance = normal_balance($account, $start, $end);
        if ($account['type'] === 'income') {
            $income += $balance;
        } elseif ($account['type'] === 'expense') {
            $expense += $balance;
        }
    }
    return [
        'income' => $income,
        'expense' => $expense,
        'surplus' => $income - $expense,
    ];
}

function cash_balance(?string $asOf = null): float
{
    $stmt = db()->query('SELECT * FROM accounts WHERE is_cash = 1 AND is_active = 1');
    $total = 0.0;
    foreach ($stmt->fetchAll() as $account) {
        $total += normal_balance($account, null, $asOf);
    }
    return $total;
}

function restricted_fund_balance(string $code = '2002', ?string $asOf = null): float
{
    $account = account_by_code($code);
    return $account ? normal_balance($account, null, $asOf) : 0.0;
}

function ziswaf_totals(): array
{
    $received = db()->query('SELECT type, COALESCE(SUM(amount),0) total FROM ziswaf_records GROUP BY type')->fetchAll();
    $distributed = db()->query('SELECT type, COALESCE(SUM(amount),0) total FROM ziswaf_distributions GROUP BY type')->fetchAll();
    $result = [];
    foreach (['zakat', 'infak', 'sedekah', 'wakaf'] as $type) {
        $result[$type] = ['received' => 0.0, 'distributed' => 0.0];
    }
    foreach ($received as $row) {
        $result[$row['type']]['received'] = (float) $row['total'];
    }
    foreach ($distributed as $row) {
        $result[$row['type']]['distributed'] = (float) $row['total'];
    }
    return $result;
}

/**
 * Baris jurnal lengkap (header + akun) untuk laporan.
 */
function journal_line_rows(?string $start = null, ?string $end = null, ?int $accountId = null, bool $cashOnly = false): array
{
    $sql = "SELECT j.id AS journal_id, j.journal_date, j.reference, j.description, j.source_type,
                   a.id AS account_id, a.code, a.name AS account_name, a.type AS account_type, a.is_cash,
                   l.id AS line_id, l.debit, l.credit, l.memo
            FROM journal_lines l
            JOIN journals j ON j.id = l.journal_id
            JOIN accounts a ON a.id = l.account_id
            WHERE 1 = 1";
    $params = [];
    if ($start !== null) {
        $sql .= ' AND j.journal_date >= ?';
        $params[] = $start;
    }
    if ($end !== null) {
        $sql .= ' AND j.journal_date <= ?';
        $params[] = $end;
    }
    if ($accountId !== null) {
        $sql .= ' AND l.account_id = ?';
        $params[] = $accountId;
    }
    if ($cashOnly) {
        $sql .= ' AND a.is_cash = 1';
    }
    $sql .= ' ORDER BY j.journal_date ASC, j.id ASC, l.id ASC';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Total debit/kredit per akun dalam rentang tanggal. Hasil: [account_id => ['debit'=>, 'credit'=>]].
 */
function account_totals(?string $start = null, ?string $end = null): array
{
    $sql = 'SELECT l.account_id, COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit
            FROM journal_lines l JOIN journals j ON j.id = l.journal_id WHERE 1 = 1';
    $params = [];
    if ($start !== null) {
        $sql .= ' AND j.journal_date >= ?';
        $params[] = $start;
    }
    if ($end !== null) {
        $sql .= ' AND j.journal_date <= ?';
        $params[] = $end;
    }
    $sql .= ' GROUP BY l.account_id';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $result = [];
    foreach ($stmt->fetchAll() as $row) {
        $result[(int) $row['account_id']] = ['debit' => (float) $row['debit'], 'credit' => (float) $row['credit']];
    }
    return $result;
}

/**
 * Neraca saldo (trial balance) sampai tanggal tertentu.
 */
function trial_balance(?string $asOf = null): array
{
    $totals = account_totals(null, $asOf);
    $rows = [];
    foreach (account_rows() as $account) {
        $t = $totals[(int) $account['id']] ?? ['debit' => 0.0, 'credit' => 0.0];
        $raw = $t['debit'] - $t['credit'];
        $normal = in_array($account['type'], ['asset', 'expense'], true) ? $raw : -$raw;
        $rows[] = $account + [
            'debit' => $t['debit'],
            'credit' => $t['credit'],
            'raw_balance' => $raw,
            'balance' => $normal,
        ];
    }
    return $rows;
}

/**
 * Laporan laba rugi periode.
 */
function income_statement(?string $start = null, ?string $end = null): array
{
    $totals = account_totals($start, $end);
    $incomeRows = [];
    $expenseRows = [];
    $totalIncome = 0.0;
    $totalExpense = 0.0;
    foreach (account_rows() as $account) {
        if (!in_array($account['type'], ['income', 'expense'], true)) {
            continue;
        }
        $t = $totals[(int) $account['id']] ?? ['debit' => 0.0, 'credit' => 0.0];
        $raw = $t['debit'] - $t['credit'];
        $normal = $account['type'] === 'income' ? -$raw : $raw;
        if (abs($normal) < 0.005) {
            continue;
        }
        $row = $account + ['total' => $normal];
        if ($account['type'] === 'income') {
            $incomeRows[] = $row;
            $totalIncome += $normal;
        } else {
            $expenseRows[] = $row;
            $totalExpense += $normal;
        }
    }
    return [
        'income_rows' => $incomeRows,
        'expense_rows' => $expenseRows,
        'income' => $totalIncome,
        'expense' => $totalExpense,
        'surplus' => $totalIncome - $totalExpense,
    ];
}

/**
 * Neraca (balance sheet) per tanggal: Aset = Kewajiban + Ekuitas + Surplus.
 */
function balance_sheet(?string $asOf = null): array
{
    $assets = [];
    $liabilities = [];
    $equity = [];
    $totalAssets = 0.0;
    $totalLiabilities = 0.0;
    $totalEquity = 0.0;
    $totalIncome = 0.0;
    $totalExpense = 0.0;

    foreach (trial_balance($asOf) as $row) {
        $balance = (float) $row['balance'];
        if ($row['type'] === 'income') {
            $totalIncome += $balance;
            continue;
        }
        if ($row['type'] === 'expense') {
            $totalExpense += $balance;
            continue;
        }
        if (abs($balance) < 0.005) {
            continue;
        }
        if ($row['type'] === 'asset') {
            $assets[] = $row;
            $totalAssets += $balance;
        } elseif ($row['type'] === 'liability') {
            $liabilities[] = $row;
            $totalLiabilities += $balance;
        } elseif ($row['type'] === 'equity') {
            $equity[] = $row;
            $totalEquity += $balance;
        }
    }

    $surplus = $totalIncome - $totalExpense;
    $totalEquityAll = $totalEquity + $surplus;
    $rightSide = $totalLiabilities + $totalEquityAll;

    return [
        'assets' => $assets,
        'liabilities' => $liabilities,
        'equity' => $equity,
        'total_assets' => $totalAssets,
        'total_liabilities' => $totalLiabilities,
        'total_equity' => $totalEquity,
        'surplus' => $surplus,
        'total_equity_all' => $totalEquityAll,
        'total_right' => $rightSide,
        'difference' => round($totalAssets - $rightSide, 2),
        'balanced' => abs($totalAssets - $rightSide) < 0.01,
    ];
}

/**
 * Neraca lajur (worksheet) 6 kolom sampai tanggal tertentu.
 */
function worksheet_rows(?string $asOf = null): array
{
    $rows = [];
    $totals = [
        'tb_debit' => 0.0, 'tb_credit' => 0.0,
        'pl_debit' => 0.0, 'pl_credit' => 0.0,
        'bs_debit' => 0.0, 'bs_credit' => 0.0,
    ];
    $income = 0.0;
    $expense = 0.0;

    foreach (trial_balance($asOf) as $account) {
        $balance = (float) $account['balance'];
        if (abs($balance) < 0.005) {
            continue;
        }
        $type = $account['type'];
        $isDebitNormal = in_array($type, ['asset', 'expense'], true);
        $tbDebit = $isDebitNormal ? $balance : 0.0;
        $tbCredit = $isDebitNormal ? 0.0 : $balance;
        $plDebit = $type === 'expense' ? $balance : 0.0;
        $plCredit = $type === 'income' ? $balance : 0.0;
        $bsDebit = $type === 'asset' ? $balance : 0.0;
        $bsCredit = in_array($type, ['liability', 'equity'], true) ? $balance : 0.0;

        if ($type === 'income') {
            $income += $balance;
        } elseif ($type === 'expense') {
            $expense += $balance;
        }

        $rows[] = [
            'code' => $account['code'],
            'name' => $account['name'],
            'type' => $type,
            'tb_debit' => $tbDebit,
            'tb_credit' => $tbCredit,
            'pl_debit' => $plDebit,
            'pl_credit' => $plCredit,
            'bs_debit' => $bsDebit,
            'bs_credit' => $bsCredit,
        ];
        $totals['tb_debit'] += $tbDebit;
        $totals['tb_credit'] += $tbCredit;
        $totals['pl_debit'] += $plDebit;
        $totals['pl_credit'] += $plCredit;
        $totals['bs_debit'] += $bsDebit;
        $totals['bs_credit'] += $bsCredit;
    }

    $surplus = $income - $expense;
    if (abs($surplus) >= 0.005) {
        $plDebit = $surplus > 0 ? $surplus : 0.0;
        $plCredit = $surplus < 0 ? -$surplus : 0.0;
        $bsDebit = $surplus < 0 ? -$surplus : 0.0;
        $bsCredit = $surplus > 0 ? $surplus : 0.0;
        $rows[] = [
            'code' => '',
            'name' => 'Surplus / Defisit Periode',
            'type' => 'surplus',
            'tb_debit' => 0.0,
            'tb_credit' => 0.0,
            'pl_debit' => $plDebit,
            'pl_credit' => $plCredit,
            'bs_debit' => $bsDebit,
            'bs_credit' => $bsCredit,
        ];
        $totals['pl_debit'] += $plDebit;
        $totals['pl_credit'] += $plCredit;
        $totals['bs_debit'] += $bsDebit;
        $totals['bs_credit'] += $bsCredit;
    }

    $totals['balanced'] = abs($totals['tb_debit'] - $totals['tb_credit']) < 0.01
        && abs($totals['pl_debit'] - $totals['pl_credit']) < 0.01
        && abs($totals['bs_debit'] - $totals['bs_credit']) < 0.01;

    return ['rows' => $rows, 'totals' => $totals];
}

function record_ziswaf(array $data, ?int $userId = null): int
{
    $pdo = db();
    $type = $data['type'];
    $bank = account_by_code('1002');
    $target = in_array($type, ['zakat', 'wakaf'], true) ? account_by_code('2002') : account_by_code('4001');
    if (!$bank || !$target) {
        throw new RuntimeException('Akun ZISWAF belum tersedia.');
    }
    $receipt = $data['receipt_no'] ?? next_reference('ZIS', 'ziswaf_records', 'receipt_no');
    $date = $data['received_date'] ?: date('Y-m-d');
    $journalId = create_journal(
        $date,
        'Penerimaan ' . ucfirst($type) . ' - ' . $data['muzakki'],
        [
            ['account_id' => $bank['id'], 'debit' => $data['amount'], 'credit' => 0, 'memo' => 'Penerimaan ZISWAF'],
            ['account_id' => $target['id'], 'debit' => 0, 'credit' => $data['amount'], 'memo' => 'Penerimaan ' . $type],
        ],
        'ziswaf',
        null,
        $receipt,
        $userId
    );

    $stmt = $pdo->prepare('INSERT INTO ziswaf_records (receipt_no, type, muzakki, phone, amount, received_date, notes, journal_id, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $receipt,
        $type,
        $data['muzakki'],
        $data['phone'] ?? null,
        $data['amount'],
        $date,
        $data['notes'] ?? null,
        $journalId,
        $userId,
    ]);
    return (int) $pdo->lastInsertId();
}

function record_ziswaf_distribution(array $data, ?int $userId = null): int
{
    $pdo = db();
    $type = $data['type'];
    $bank = account_by_code('1002');
    $source = in_array($type, ['zakat', 'wakaf'], true) ? account_by_code('2002') : account_by_code('5004');
    if (!$bank || !$source) {
        throw new RuntimeException('Akun penyaluran belum tersedia.');
    }
    $reference = next_reference('SAL', 'ziswaf_distributions', 'reference_no');
    $date = $data['distribution_date'] ?: date('Y-m-d');
    $journalId = create_journal(
        $date,
        'Penyaluran ' . ucfirst($type) . ' - ' . $data['recipient'],
        [
            ['account_id' => $source['id'], 'debit' => $data['amount'], 'credit' => 0, 'memo' => 'Penyaluran ' . $type],
            ['account_id' => $bank['id'], 'debit' => 0, 'credit' => $data['amount'], 'memo' => 'Penyaluran ZISWAF'],
        ],
        'ziswaf_distribution',
        null,
        $reference,
        $userId
    );

    $stmt = $pdo->prepare('INSERT INTO ziswaf_distributions (reference_no, type, recipient, amount, distribution_date, description, journal_id, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $reference,
        $type,
        $data['recipient'],
        $data['amount'],
        $date,
        $data['description'] ?? null,
        $journalId,
        $userId,
    ]);
    return (int) $pdo->lastInsertId();
}

function verify_qurban_payment(int $participantId, int $adminId): bool
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT * FROM qurban_participants WHERE id = ? LIMIT 1');
    $stmt->execute([$participantId]);
    $participant = $stmt->fetch();
    if (!$participant || $participant['payment_status'] === 'verified') {
        return false;
    }
    $bank = account_by_code('1002');
    $fund = account_by_code('2003');
    if (!$bank || !$fund) {
        throw new RuntimeException('Akun kurban belum tersedia.');
    }
    $journalId = create_journal(
        date('Y-m-d'),
        'Pembayaran kurban - ' . $participant['name'],
        [
            ['account_id' => $bank['id'], 'debit' => $participant['amount'], 'credit' => 0, 'memo' => 'Pembayaran kurban'],
            ['account_id' => $fund['id'], 'debit' => 0, 'credit' => $participant['amount'], 'memo' => 'Dana kurban'],
        ],
        'qurban',
        $participantId,
        'KBN-' . $participantId,
        $adminId
    );
    $update = $pdo->prepare('UPDATE qurban_participants SET payment_status = "verified", verified_by = ?, verified_at = NOW() WHERE id = ?');
    $update->execute([$adminId, $participantId]);
    return true;
}

function qibla_bearing(float $lat, float $lng): float
{
    $phi1 = deg2rad($lat);
    $phi2 = deg2rad(KAABA_LAT);
    $delta = deg2rad(KAABA_LNG - $lng);
    $y = sin($delta) * cos($phi2);
    $x = cos($phi1) * sin($phi2) - sin($phi1) * cos($phi2) * cos($delta);
    $bearing = rad2deg(atan2($y, $x));
    return fmod($bearing + 360, 360);
}

function http_json(string $url, int $timeout = 8): ?array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT => 'Amin-Masjid/1.0',
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($body !== false && $code >= 200 && $code < 300) {
            $data = json_decode($body, true);
            return is_array($data) ? $data : null;
        }
        return null;
    }

    $context = stream_context_create(['http' => ['timeout' => $timeout, 'user_agent' => 'Amin-Masjid/1.0']]);
    $body = @file_get_contents($url, false, $context);
    if ($body === false) {
        return null;
    }
    $data = json_decode($body, true);
    return is_array($data) ? $data : null;
}

function prayer_cache_get(string $key): ?array
{
    try {
        $stmt = db()->prepare('SELECT payload FROM prayer_cache WHERE cache_key = ? LIMIT 1');
        $stmt->execute([$key]);
        $payload = $stmt->fetchColumn();
        if ($payload) {
            $data = json_decode($payload, true);
            return is_array($data) ? $data : null;
        }
    } catch (Throwable $e) {
    }
    return null;
}

function prayer_cache_put(string $key, array $payload): void
{
    try {
        $stmt = db()->prepare('INSERT INTO prayer_cache (cache_key, payload) VALUES (?, ?) ON DUPLICATE KEY UPDATE payload = VALUES(payload), created_at = NOW()');
        $stmt->execute([$key, json_encode($payload, JSON_UNESCAPED_UNICODE)]);
    } catch (Throwable $e) {
    }
}

function prayer_cache_clear(): void
{
    try {
        db()->exec('DELETE FROM prayer_cache');
    } catch (Throwable $e) {
    }
}

function prayer_offsets(): array
{
    $raw = setting('prayer_offsets', '{}');
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function apply_prayer_offsets(array $timings): array
{
    $offsets = prayer_offsets();
    foreach ($timings as $key => $value) {
        if (isset($offsets[$key]) && $offsets[$key] != 0 && preg_match('/^\d{2}:\d{2}/', $value)) {
            $parts = explode(':', substr($value, 0, 5));
            $minutes = ((int) $parts[0]) * 60 + (int) $parts[1] + (int) $offsets[$key];
            $minutes = (($minutes % 1440) + 1440) % 1440;
            $timings[$key] = sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
        }
    }
    return $timings;
}

function clean_timings(array $timings): array
{
    $clean = [];
    foreach ($timings as $key => $value) {
        $clean[$key] = preg_replace('/\s*\(.*\)\s*$/', '', (string) $value);
    }
    return $clean;
}

function prayer_fallback(string $date): array
{
    $timings = [
        'Imsak' => '04:15',
        'Fajr' => '04:25',
        'Sunrise' => '05:40',
        'Dhuhr' => '11:55',
        'Asr' => '15:15',
        'Maghrib' => '18:02',
        'Isha' => '19:12',
    ];
    return [
        'date' => ['gregorian' => ['date' => date('d-m-Y', strtotime($date))], 'readable' => tanggal_id($date), 'hijri' => null],
        'timings' => $timings,
        'fallback' => true,
    ];
}

function prayer_today(?string $date = null): array
{
    $date = $date ?: date('Y-m-d');
    $key = 'timings-' . $date;
    $cached = prayer_cache_get($key);
    if ($cached) {
        return $cached;
    }

    $lat = setting('latitude', '-3.296700');
    $lng = setting('longitude', '102.861200');
    $method = setting('prayer_method', '20');
    $timezone = setting('timezone', APP_TIMEZONE);
    $url = 'https://api.aladhan.com/v1/timings/' . date('d-m-Y', strtotime($date))
        . '?latitude=' . urlencode($lat) . '&longitude=' . urlencode($lng)
        . '&method=' . urlencode($method) . '&timezonestring=' . urlencode($timezone);

    $response = http_json($url);
    if ($response && isset($response['data']['timings'])) {
        $payload = [
            'date' => $response['data']['date'] ?? [],
            'timings' => clean_timings($response['data']['timings']),
            'fallback' => false,
            'meta' => $response['data']['meta'] ?? [],
        ];
        $payload['timings'] = apply_prayer_offsets($payload['timings']);
        prayer_cache_put($key, $payload);
        return $payload;
    }

    return prayer_fallback($date);
}

function prayer_month(int $year, int $month): array
{
    $key = sprintf('calendar-%04d-%02d', $year, $month);
    $cached = prayer_cache_get($key);
    if ($cached && !empty($cached['days'])) {
        return $cached;
    }

    $lat = setting('latitude', '-3.296700');
    $lng = setting('longitude', '102.861200');
    $method = setting('prayer_method', '20');
    $timezone = setting('timezone', APP_TIMEZONE);
    $url = 'https://api.aladhan.com/v1/calendar/' . $year . '/' . $month
        . '?latitude=' . urlencode($lat) . '&longitude=' . urlencode($lng)
        . '&method=' . urlencode($method) . '&timezonestring=' . urlencode($timezone);

    $response = http_json($url);
    if ($response && !empty($response['data']) && is_array($response['data'])) {
        $days = [];
        foreach ($response['data'] as $day) {
            if (!isset($day['timings'], $day['date'])) {
                continue;
            }
            $days[] = [
                'date' => $day['date']['gregorian']['date'] ?? '',
                'readable' => $day['date']['readable'] ?? '',
                'hijri' => $day['date']['hijri'] ?? null,
                'timings' => apply_prayer_offsets(clean_timings($day['timings'])),
            ];
        }
        $payload = ['days' => $days, 'fallback' => false];
        prayer_cache_put($key, $payload);
        return $payload;
    }

    return ['days' => [], 'fallback' => true];
}

function hijri_label(?array $hijri): string
{
    if (!$hijri) {
        return '';
    }
    $months = [
        'Muharram' => 'Muharram', 'Safar' => 'Safar', 'Rabi\' al-awwal' => 'Rabiul Awal',
        'Rabi\' al-thani' => 'Rabiul Akhir', 'Jumada al-ula' => 'Jumadil Awal', 'Jumada al-akhirah' => 'Jumadil Akhir',
        'Rajab' => 'Rajab', 'Sha\'ban' => 'Sya\'ban', 'Ramadan' => 'Ramadhan',
        'Shawwal' => 'Syawal', 'Dhu al-Qi\'dah' => 'Dzulqa\'dah', 'Dhu al-Hijjah' => 'Dzulhijjah',
    ];
    $month = $hijri['month']['en'] ?? ($hijri['month']['number'] ?? '');
    $month = $months[$month] ?? $month;
    return trim(($hijri['day'] ?? '') . ' ' . $month . ' ' . ($hijri['year'] ?? ''));
}

function event_category_label(string $category): string
{
    return [
        'kajian' => 'Kajian',
        'ramadan' => 'Ramadan',
        'hari_besar' => 'Hari Besar Islam',
        'sosial' => 'Kegiatan Sosial',
        'lainnya' => 'Lainnya',
    ][$category] ?? ucfirst($category);
}

function announcement_category_label(string $category): string
{
    return [
        'umum' => 'Pengumuman',
        'duka' => 'Berita Duka',
        'sosial' => 'Kegiatan Sosial',
        'laporan_kas' => 'Laporan Kas',
    ][$category] ?? ucfirst($category);
}

function donation_type_label(string $type): string
{
    return [
        'infak' => 'Infak',
        'sedekah' => 'Sedekah',
        'zakat' => 'Zakat',
        'wakaf' => 'Wakaf',
        'pembangunan' => 'Pembangunan',
        'kurban' => 'Kurban',
        'lainnya' => 'Lainnya',
    ][$type] ?? ucfirst($type);
}

function status_label(string $status): string
{
    return [
        'pending' => 'Menunggu',
        'verified' => 'Terverifikasi',
        'rejected' => 'Ditolak',
        'baru' => 'Baru',
        'diproses' => 'Diproses',
        'selesai' => 'Selesai',
        'ditolak' => 'Ditolak',
        'belum' => 'Belum',
        'sudah' => 'Sudah',
        'tersedia' => 'Tersedia',
        'terbeli' => 'Terbeli',
        'disembelih' => 'Disembelih',
    ][$status] ?? ucfirst($status);
}

function badge_for(string $status): string
{
    $map = [
        'pending' => 'warning',
        'verified' => 'success',
        'rejected' => 'danger',
        'baru' => 'info',
        'diproses' => 'warning',
        'selesai' => 'success',
        'belum' => 'secondary',
        'sudah' => 'success',
        'tersedia' => 'info',
        'terbeli' => 'warning',
        'disembelih' => 'success',
    ];
    return $map[$status] ?? 'secondary';
}

function wa_link(?string $phone, string $message = ''): string
{
    $digits = preg_replace('/\D+/', '', (string) $phone);
    if (strpos($digits, '0') === 0) {
        $digits = '62' . substr($digits, 1);
    }
    return 'https://wa.me/' . $digits . ($message ? '?text=' . rawurlencode($message) : '');
}

function selected($a, $b): string
{
    return (string) $a === (string) $b ? 'selected' : '';
}

function checked($value): string
{
    return $value ? 'checked' : '';
}

function truncate_text(?string $text, int $length = 140): string
{
    $text = trim(strip_tags((string) $text));
    if (mb_strlen($text) <= $length) {
        return $text;
    }
    return mb_substr($text, 0, $length) . '…';
}

function pagination(int $total, int $perPage, int $page): array
{
    $pages = max(1, (int) ceil($total / $perPage));
    $page = max(1, min($page, $pages));
    return ['page' => $page, 'pages' => $pages, 'offset' => ($page - 1) * $perPage, 'total' => $total, 'per_page' => $perPage];
}

function pagination_links(array $p, string $baseUrl): string
{
    if ($p['pages'] <= 1) {
        return '';
    }
    $html = '<nav class="mt-3"><ul class="pagination pagination-sm mb-0 flex-wrap">';
    for ($i = 1; $i <= $p['pages']; $i++) {
        if ($p['pages'] > 9 && $i > 2 && $i < $p['pages'] - 1 && abs($i - $p['page']) > 1) {
            if ($i === 3 || $i === $p['pages'] - 2) {
                $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
            }
            continue;
        }
        $active = $i === $p['page'] ? ' active' : '';
        $sep = strpos($baseUrl, '?') === false ? '?' : '&';
        $html .= '<li class="page-item' . $active . '"><a class="page-link" href="' . e($baseUrl . $sep . 'page=' . $i) . '">' . $i . '</a></li>';
    }
    $html .= '</ul></nav>';
    return $html;
}

function table_count(string $table, string $where = '1=1', array $params = []): int
{
    $stmt = db()->prepare("SELECT COUNT(*) FROM {$table} WHERE {$where}");
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

function letter_type_label(string $type): string
{
    return [
        'keterangan' => 'Surat Keterangan',
        'domisili' => 'Surat Keterangan Domisili',
        'tidak_mampu' => 'Surat Keterangan Tidak Mampu',
        'pengantar' => 'Surat Pengantar',
        'undangan' => 'Surat Undangan',
        'tugas' => 'Surat Tugas',
        'rekomendasi' => 'Surat Rekomendasi',
        'lainnya' => 'Surat Lainnya',
    ][$type] ?? ucfirst($type);
}

function letter_types(): array
{
    return [
        'keterangan' => 'Surat Keterangan',
        'domisili' => 'Surat Keterangan Domisili',
        'tidak_mampu' => 'Surat Keterangan Tidak Mampu',
        'pengantar' => 'Surat Pengantar',
        'undangan' => 'Surat Undangan',
        'tugas' => 'Surat Tugas',
        'rekomendasi' => 'Surat Rekomendasi',
        'lainnya' => 'Surat Lainnya',
    ];
}

function roman_month(int $month): string
{
    return ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][$month - 1] ?? 'I';
}

/**
 * Template isi surat. Placeholder {{MASJID}}, {{ALAMAT}}, {{KOTA}}, {{TANGGAL}}
 * diisi dari pengaturan saat dipanggil.
 */
function letter_templates(): array
{
    $masjid = (string) setting('masjid_name');
    $alamat = trim(setting('address') . ', ' . setting('city') . ' ' . setting('postal_code'), ', ');
    $kota = (string) setting('city');
    $tanggal = tanggal_id(date('Y-m-d'), true);

    $templates = [
        'keterangan' => [
            'label' => 'Surat Keterangan',
            'subject' => 'Surat Keterangan',
            'body' => "Yang bertanda tangan di bawah ini, Ketua Takmir {{MASJID}}, dengan ini menerangkan bahwa:\n\nNama\t\t: [Nama Lengkap]\nNIK/No. KTP\t: [Nomor Identitas]\nAlamat\t\t: [Alamat Lengkap]\n\nAdalah benar merupakan warga / jamaah {{MASJID}} yang berdomisili di alamat tersebut di atas.\n\nDemikian surat keterangan ini dibuat dengan sebenarnya untuk dapat dipergunakan sebagaimana mestinya.",
        ],
        'pengantar' => [
            'label' => 'Surat Pengantar',
            'subject' => 'Surat Pengantar',
            'body' => "Sehubungan dengan permohonan yang diajukan oleh:\n\nNama\t\t: [Nama Lengkap]\nNIK/No. KTP\t: [Nomor Identitas]\nAlamat\t\t: [Alamat Lengkap]\n\nMaka kami dari pihak {{MASJID}} dengan ini menyampaikan surat pengantar kepada Bapak/Ibu [Tujuan Surat] untuk keperluan [Keperluan].\n\nBersama ini kami sampaikan terima kasih atas perhatian dan kerjasamanya. Demikian surat pengantar ini dibuat untuk dapat dipergunakan sebagaimana mestinya.",
        ],
        'undangan' => [
            'label' => 'Surat Undangan',
            'subject' => 'Undangan [Acara]',
            'body' => "Dengan hormat,\n\nSehubungan dengan akan dilaksanakannya [Nama Kegiatan], kami mengundang Bapak/Ibu/Saudara/i untuk menghadiri acara tersebut pada:\n\nHari/Tanggal\t: [Hari, Tanggal]\nWaktu\t\t: [Pukul.00 WIB s.d selesai]\nTempat\t\t: [Tempat Kegiatan]\nAcara\t\t: [Nama Acara]\n\nMengingat pentingnya acara tersebut, kami mengharapkan kehadiran Bapak/Ibu/Saudara/i tepat waktu. Atas perhatian dan kehadirannya, kami ucapkan terima kasih.\n\nHormat kami,\nKetua Panitia {{MASJID}}",
        ],
        'tugas' => [
            'label' => 'Surat Tugas',
            'subject' => 'Surat Tugas',
            'body' => "Dengan ini kami menugaskan kepada:\n\nNama\t\t: [Nama Lengkap]\nJabatan/NIK\t: [Jabatan / Nomor Identitas]\n\nUntuk melaksanakan tugas [Uraian Tugas] pada:\n\nHari/Tanggal\t: [Hari, Tanggal]\nWaktu\t\t: [Pukul]\nTempat\t\t: [Lokasi Tugas]\n\nDemikian surat tugas ini dibuat dengan penuh tanggung jawab untuk dilaksanakan sebagaimana mestinya.",
        ],
        'rekomendasi' => [
            'label' => 'Surat Rekomendasi',
            'subject' => 'Surat Rekomendasi',
            'body' => "Yang bertanda tangan di bawah ini, Ketua Takmir {{MASJID}}, menerangkan bahwa:\n\nNama\t\t: [Nama Lengkap]\nNIK/No. KTP\t: [Nomor Identitas]\nAlamat\t\t: [Alamat Lengkap]\n\nAdalah benar warga / jamaah {{MASJID}} yang dikenal memiliki akhlak baik, aktif dalam kegiatan keagamaan, dan berperilaku terpuji.\n\nBerdasarkan hal tersebut di atas, kami merekomendasikan yang bersangkutan untuk [Keperluan Rekomendasi]. Demikian surat rekomendasi ini dibuat untuk dapat dipergunakan sebagaimana mestinya.",
        ],
        'lainnya' => [
            'label' => 'Surat Lainnya',
            'subject' => 'Surat',
            'body' => "Dengan hormat,\n\n[Isi surat]\n\nDemikian surat ini dibuat untuk dapat dipergunakan sebagaimana mestinya.",
        ],
    ];

    foreach ($templates as $key => &$tpl) {
        $tpl['key'] = $key;
        $tpl['body'] = str_replace(
            ['{{MASJID}}', '{{ALAMAT}}', '{{KOTA}}', '{{TANGGAL}}'],
            [$masjid, $alamat, $kota, $tanggal],
            $tpl['body']
        );
    }
    unset($tpl);

    return $templates;
}

function next_letter_number(?string $date = null): string
{
    $date = $date ?: date('Y-m-d');
    $ts = strtotime($date);
    $year = (int) date('Y', $ts);
    $month = (int) date('n', $ts);

    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) setting('letter_code', 'MJN')) ?: 'MJN');
    $suffix = '/' . $code . '/' . roman_month($month) . '/' . $year;

    $max = 0;
    try {
        $stmt = db()->prepare('SELECT letter_number FROM letters WHERE letter_number LIKE ?');
        $stmt->execute(['%' . $suffix]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $num) {
            $first = explode('/', (string) $num)[0];
            if (ctype_digit($first)) {
                $max = max($max, (int) $first);
            }
        }
    } catch (Throwable $e) {
    }

    $n = $max + 1;
    $tries = 0;
    do {
        $number = str_pad((string) $n, 3, '0', STR_PAD_LEFT) . $suffix;
        $check = db()->prepare('SELECT id FROM letters WHERE letter_number = ? LIMIT 1');
        $check->execute([$number]);
        if (!$check->fetchColumn()) {
            return $number;
        }
        $n++;
        $tries++;
    } while ($tries < 500);

    return str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT) . $suffix . '-' . substr(uniqid(), -4);
}

function next_access_ticket(): string
{
    $prefix = 'AKS-' . date('Ymd');
    $max = 0;

    try {
        $stmt = db()->prepare('SELECT ticket_no FROM access_requests WHERE ticket_no LIKE ?');
        $stmt->execute([$prefix . '-%']);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $num) {
            $parts = explode('-', (string) $num);
            $last = (string) end($parts);
            if (ctype_digit($last)) {
                $max = max($max, (int) $last);
            }
        }
    } catch (Throwable $e) {
    }

    $n = $max + 1;
    $tries = 0;
    do {
        $ticket = $prefix . '-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
        $check = db()->prepare('SELECT id FROM access_requests WHERE ticket_no = ? LIMIT 1');
        $check->execute([$ticket]);
        if (!$check->fetchColumn()) {
            return $ticket;
        }
        $n++;
        $tries++;
    } while ($tries < 9000);

    return $prefix . '-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT) . substr(uniqid(), -3);
}
