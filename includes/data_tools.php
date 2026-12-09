<?php
/**
 * Utilitas pemeliharaan data: dump SQL, backup ZIP (SQL + uploads),
 * restore, dan reset data operasional.
 */

function data_operational_tables(): array
{
    return [
        'jamaah', 'donations', 'journal_lines', 'journals', 'ziswaf_records', 'ziswaf_distributions',
        'qurban_participants', 'qurban_animals', 'qurban_seasons', 'assets', 'asset_maintenance',
        'events', 'announcements', 'service_requests', 'prayer_cache', 'activity_log',
        'letters', 'access_requests',
    ];
}

function data_preserved_tables(): array
{
    return ['settings', 'accounts', 'bank_accounts', 'users'];
}

function data_all_tables(): array
{
    try {
        $stmt = db()->query('SHOW TABLES');
        return $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
    } catch (Throwable $e) {
        return [];
    }
}

function data_stats(): array
{
    $stats = ['tables' => 0, 'rows' => 0, 'size' => 0, 'preserved' => [], 'operational' => [], 'missing' => []];

    foreach (data_all_tables() as $table) {
        $stats['tables']++;
        try {
            $count = (int) db()->query('SELECT COUNT(*) FROM `' . str_replace('`', '', $table) . '`')->fetchColumn();
        } catch (Throwable $e) {
            $count = 0;
        }
        $stats['rows'] += $count;
        if (in_array($table, data_preserved_tables(), true)) {
            $stats['preserved'][$table] = $count;
        } elseif (in_array($table, data_operational_tables(), true)) {
            $stats['operational'][$table] = $count;
        }
    }

    foreach (data_all_tables() as $table) {
        if (!isset($stats['preserved'][$table]) && !isset($stats['operational'][$table])) {
            $stats['missing'][$table] = true;
        }
    }

    $uploadsRoot = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
    $stats['upload_files'] = 0;
    $stats['upload_bytes'] = 0;
    if (is_dir($uploadsRoot)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($uploadsRoot, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->isFile()) {
                $stats['upload_files']++;
                $stats['upload_bytes'] += $file->getSize();
            }
        }
    }

    return $stats;
}

function data_sql_value($value): string
{
    if ($value === null) {
        return 'NULL';
    }
    if (is_int($value) || is_float($value)) {
        return (string) $value;
    }
    return db()->quote((string) $value);
}

/**
 * Membuat dump SQL lengkap seluruh tabel di database.
 */
function data_dump_sql(): string
{
    $tables = data_all_tables();
    $out = [];
    $out[] = '-- ' . APP_NAME . ' (v' . APP_VERSION . ')';
    $out[] = '-- Pencadangan: ' . date('Y-m-d H:i:s');
    $out[] = '';
    $out[] = 'SET FOREIGN_KEY_CHECKS=0;';
    $out[] = 'SET SQL_MODE=\'NO_AUTO_VALUE_ON_ZERO\';';
    $out[] = '';

    foreach ($tables as $table) {
        $createStmt = (string) db()->query('SHOW CREATE TABLE `' . str_replace('`', '', $table) . '`')->fetchColumn(1);
        $out[] = 'DROP TABLE IF EXISTS `' . $table . '`;';
        // SHOW CREATE TABLE sudah memuat kalimat "CREATE TABLE ...".
        $out[] = rtrim($createStmt, "; \t\n\r") . ';';
        $out[] = '';

        $rows = db()->query('SELECT * FROM `' . $table . '`');
        if ($rows) {
            $buffer = [];
            $columnCount = 0;
            foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if ($columnCount === 0) {
                    $columnCount = count($row);
                }
                $buffer[] = '(' . implode(', ', array_map('data_sql_value', array_values($row))) . ')';
                if (count($buffer) >= 100) {
                    $out[] = 'INSERT INTO `' . $table . '` VALUES ' . implode(', ', $buffer) . ';';
                    $buffer = [];
                }
            }
            if ($buffer) {
                $out[] = 'INSERT INTO `' . $table . '` VALUES ' . implode(', ', $buffer) . ';';
            }
            $out[] = '';
        }
    }

    $out[] = 'SET FOREIGN_KEY_CHECKS=1;';
    $out[] = '';

    return implode("\n", $out);
}

/**
 * Memecah string SQL menjadi pernyataan individual dengan aman
 * (menghormati kutip, backtick, dan komentar) — bukan sekadar explode(';').
 */
function data_split_sql(string $sql): array
{
    $statements = [];
    $buffer = '';
    $len = strlen($sql);
    $inSingle = false;
    $inDouble = false;
    $inBacktick = false;
    $inLineComment = false;
    $inBlockComment = false;

    for ($i = 0; $i < $len; $i++) {
        $c = $sql[$i];
        $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

        if ($inLineComment) {
            $buffer .= $c;
            if ($c === "\n" || $c === "\r") {
                $inLineComment = false;
            }
            continue;
        }

        if ($inBlockComment) {
            $buffer .= $c;
            if ($c === '*' && $next === '/') {
                $buffer .= $next;
                $i++;
                $inBlockComment = false;
            }
            continue;
        }

        if ($inSingle) {
            $buffer .= $c;
            if ($c === '\\' && $i + 1 < $len) {
                $buffer .= $next;
                $i++;
                continue;
            }
            if ($c === "'") {
                if ($next === "'") {
                    $buffer .= $next;
                    $i++;
                } else {
                    $inSingle = false;
                }
            }
            continue;
        }

        if ($inDouble) {
            $buffer .= $c;
            if ($c === '\\' && $i + 1 < $len) {
                $buffer .= $next;
                $i++;
                continue;
            }
            if ($c === '"') {
                if ($next === '"') {
                    $buffer .= $next;
                    $i++;
                } else {
                    $inDouble = false;
                }
            }
            continue;
        }

        if ($inBacktick) {
            $buffer .= $c;
            if ($c === '`') {
                $inBacktick = false;
            }
            continue;
        }

        if (($c === '-' && $next === '-') || $c === '#') {
            $inLineComment = true;
            $buffer .= $c;
            continue;
        }

        if ($c === '/' && $next === '*') {
            $inBlockComment = true;
            $buffer .= $c . $next;
            $i++;
            continue;
        }

        if ($c === "'") {
            $inSingle = true;
            $buffer .= $c;
            continue;
        }

        if ($c === '"') {
            $inDouble = true;
            $buffer .= $c;
            continue;
        }

        if ($c === '`') {
            $inBacktick = true;
            $buffer .= $c;
            continue;
        }

        if ($c === ';') {
            $stmt = trim($buffer);
            if ($stmt !== '') {
                $statements[] = $stmt;
            }
            $buffer = '';
            continue;
        }

        $buffer .= $c;
    }

    $tail = trim($buffer);
    if ($tail !== '') {
        $statements[] = $tail;
    }

    return $statements;
}

function data_temp_dir(): string
{
    $dir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'amin_maintenance_' . getmypid() . '_' . uniqid();
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    return $dir;
}

function data_cleanup_dir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $file) {
        $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
    }
    @rmdir($dir);
}

function data_send_headers(string $filename, string $contentType): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: ' . $contentType);
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
}

/** Unduh dump SQL saja. */
function data_download_sql(): void
{
    $sql = data_dump_sql();
    data_send_headers(date('Ymd-His') . '-backup.sql', 'application/sql; charset=utf-8');
    echo $sql;
    exit;
}

/** Unduh ZIP berisi database.sql + seluruh isi uploads/. */
function data_download_zip(): void
{
    $tmpDir = data_temp_dir();
    $sqlPath = $tmpDir . DIRECTORY_SEPARATOR . 'database.sql';
    file_put_contents($sqlPath, data_dump_sql());

    $zipPath = $tmpDir . DIRECTORY_SEPARATOR . 'backup-' . date('Ymd-His') . '.zip';
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        data_cleanup_dir($tmpDir);
        throw new RuntimeException('Tidak dapat membuat berkas backup ZIP.');
    }

    $zip->addFile($sqlPath, 'database.sql');

    $uploadsRoot = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
    if (is_dir($uploadsRoot)) {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($uploadsRoot, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($uploadsRoot)));
            $zip->addFile($file->getPathname(), 'uploads' . $relative);
        }
    }

    $zip->close();

    $size = (int) filesize($zipPath);
    data_send_headers(basename($zipPath), 'application/zip');
    header('Content-Length: ' . $size);

    $handle = fopen($zipPath, 'rb');
    while (!feof($handle)) {
        echo fread($handle, 1024 * 512);
        flush();
    }
    fclose($handle);

    data_cleanup_dir($tmpDir);
    exit;
}

/**
 * Mengekstrak ZIP backup dengan proteksi zip-slip.
 * Mengembalikan path berkas SQL sementara (atau null bila input SQL biasa).
 */
function data_extract_backup(string $sourcePath, string $restoreUploads): ?string
{
    $zip = new ZipArchive();
    if ($zip->open($sourcePath) === true) {
        $hasSql = $zip->locateName('database.sql') !== false;
        if (!$hasSql) {
            $zip->close();
            throw new RuntimeException('Backup ZIP tidak memuat database.sql.');
        }

        $tmpDir = data_temp_dir();
        $sqlTarget = $tmpDir . DIRECTORY_SEPARATOR . 'database.sql';

        $extractUploads = $restoreUploads === '1';
        $uploadsRoot = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads');
        if ($uploadsRoot === false) {
            $uploadsRoot = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
            if (!is_dir($uploadsRoot)) {
                mkdir($uploadsRoot, 0775, true);
            }
            $uploadsRoot = realpath($uploadsRoot);
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = str_replace('\\', '/', $stat['name']);
            if ($name === '' || substr($name, -1) === '/') {
                continue;
            }

            if ($name === 'database.sql') {
                $zip->extractTo($tmpDir, 'database.sql');
                continue;
            }

            if (!$extractUploads || strpos($name, 'uploads/') !== 0) {
                continue;
            }

            $relative = substr($name, strlen('uploads/'));
            if ($relative === '' || strpos($relative, '..') !== false) {
                continue;
            }

            $destReal = realpath($uploadsRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative));
            $destBase = $uploadsRoot;
            if ($destReal !== false && strpos($destReal, $destBase) !== 0) {
                continue;
            }

            $destDir = dirname($uploadsRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative));
            if (!is_dir($destDir)) {
                mkdir($destDir, 0775, true);
            }

            $stream = $zip->getStream($name);
            if ($stream === false) {
                continue;
            }
            $out = fopen($destDir . DIRECTORY_SEPARATOR . basename($relative), 'wb');
            if ($out) {
                stream_copy_to_stream($stream, $out);
                fclose($out);
            }
            fclose($stream);
        }

        $zip->close();

        if (!is_file($sqlTarget)) {
            data_cleanup_dir($tmpDir);
            throw new RuntimeException('Berkas database.sql tidak ditemukan di dalam backup.');
        }
        return $sqlTarget;
    }

    return $sourcePath;
}

/**
 * Menjalankan dump SQL ke database aktif.
 * Mengembalikan [sukses, pesan].
 */
function data_run_sql_file(string $sqlPath): array
{
    if (!is_file($sqlPath) || is_readable($sqlPath) === false) {
        return [false, 'Berkas SQL tidak dapat dibaca.'];
    }

    $sql = file_get_contents($sqlPath);
    if ($sql === false || trim($sql) === '') {
        return [false, 'Berkas SQL kosong atau gagal dibaca.'];
    }

    $statements = data_split_sql($sql);
    if (!$statements) {
        return [false, 'Tidak ada pernyataan SQL yang dapat dieksekusi.'];
    }

    $pdo = db();
    $executed = 0;
    $errors = [];

    try {
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($statements as $statement) {
            try {
                $pdo->exec($statement);
                $executed++;
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
                if (count($errors) >= 5) {
                    break;
                }
            }
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    } catch (Throwable $e) {
        $errors[] = $e->getMessage();
    }

    if ($errors) {
        return [false, 'Pemulihan terhenti karena galat: ' . implode(' | ', array_slice($errors, 0, 3))];
    }

    return [true, $executed . ' pernyataan SQL berhasil dijalankan.'];
}

/** Menjalankan restore dari unggahan (SQL atau ZIP). */
function data_restore_from_upload(array $file, string $restoreUploads): array
{
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return [false, 'Unggahan backup gagal. Kode error: ' . ($file['error'] ?? '-')];
    }

    $tmpDir = data_temp_dir();
    $moved = $tmpDir . DIRECTORY_SEPARATOR . 'upload-' . basename($file['name']);
    if (!move_uploaded_file($file['tmp_name'], $moved)) {
        data_cleanup_dir($tmpDir);
        return [false, 'Berkas backup tidak dapat diproses.'];
    }

    try {
        $sqlPath = data_extract_backup($moved, $restoreUploads);
        [$ok, $message] = data_run_sql_file($sqlPath);
        if ($sqlPath !== $moved && $sqlPath) {
            data_cleanup_dir(dirname($sqlPath));
        }
    } catch (Throwable $e) {
        $ok = false;
        $message = $e->getMessage();
    }

    data_cleanup_dir($tmpDir);
    return [$ok, $message];
}

/**
 * Menghapus seluruh data operasional, mempertahankan pengaturan,
 * COA (accounts), rekening bank, dan seluruh akun pengurus.
 */
function data_reset_operational(): array
{
    $pdo = db();
    $deleted = [];
    $errors = [];

    $tables = data_all_tables();
    $targets = array_values(array_intersect(data_operational_tables(), $tables));

    try {
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($targets as $table) {
            if (in_array($table, data_preserved_tables(), true)) {
                continue;
            }
            try {
                $pdo->exec('DELETE FROM `' . str_replace('`', '', $table) . '`');
                $deleted[$table] = true;
            } catch (Throwable $e) {
                $errors[$table] = $e->getMessage();
            }
        }

        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    } catch (Throwable $e) {
        $errors['_fatal'] = $e->getMessage();
    }

    return [$errors === [], $deleted, $errors];
}

function data_set_setting(string $key, string $value): void
{
    try {
        db()->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)')
            ->execute([$key, $value]);
    } catch (Throwable $e) {
    }
}

function data_bytes_label(int $bytes): string
{
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = 0;
    $value = (float) $bytes;
    while ($value >= 1024 && $i < count($units) - 1) {
        $value /= 1024;
        $i++;
    }
    return round($value, $i > 0 ? 1 : 0) . ' ' . $units[$i];
}
