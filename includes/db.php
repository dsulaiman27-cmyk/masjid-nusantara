<?php
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        $message = APP_DEBUG ? $e->getMessage() : 'Koneksi database gagal.';
        echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Database Error</title>';
        echo '<style>body{font-family:system-ui,sans-serif;background:#f6f2e7;color:#152b24;display:grid;place-items:center;min-height:100vh;margin:0}.box{background:#fff;padding:40px;border-radius:20px;box-shadow:0 20px 60px rgba(7,59,45,.12);max-width:620px}.h{color:#0b5d46;font-weight:800;font-size:1.4rem;margin-bottom:10px}code{background:#f1f5f2;padding:2px 6px;border-radius:6px}.hint{margin-top:16px;color:#6b7a73;line-height:1.7;font-size:.92rem}</style></head><body>';
        echo '<div class="box"><div class="h">Database belum siap</div><p>' . htmlspecialchars($message) . '</p>';
        echo '<div class="hint">Pastikan MySQL XAMPP berjalan dan database <code>' . DB_NAME . '</code> sudah dibuat.<br>Jalankan <code>database/schema.sql</code> melalui phpMyAdmin atau gunakan installer.</div></div></body></html>';
        exit;
    }

    return $pdo;
}

function db_installed(): bool
{
    try {
        $stmt = db()->query("SHOW TABLES LIKE 'settings'");
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

define('APP_SCHEMA_VERSION', '1.4.0');

function table_exists(string $table): bool
{
    $table = str_replace(['`', "'"], '', $table);
    if ($table === '') {
        return false;
    }
    try {
        $stmt = db()->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
        $stmt->execute([$table]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function column_exists(string $table, string $column): bool
{
    $table = str_replace(['`', "'"], '', $table);
    $column = str_replace(['`', "'"], '', $column);
    if ($table === '' || $column === '') {
        return false;
    }
    try {
        $stmt = db()->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
        $stmt->execute([$table, $column]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Migrasi skema ringan. Berjalan sekali per versi skema,
 * sehingga instalasi lama otomatis mendapat tabel baru tanpa install ulang.
 */
function ensure_schema_updates(): void
{
    if (!db_installed()) {
        return;
    }

    try {
        $current = null;
        $stmt = db()->query("SELECT setting_value FROM settings WHERE setting_key = 'schema_version' LIMIT 1");
        if ($stmt) {
            $current = $stmt->fetchColumn();
        }
        if ($current === APP_SCHEMA_VERSION) {
            return;
        }

        if (!table_exists('letters')) {
            db()->exec("CREATE TABLE IF NOT EXISTS letters (
              id INT UNSIGNED NOT NULL AUTO_INCREMENT,
              letter_number VARCHAR(80) NOT NULL,
              letter_type VARCHAR(40) NOT NULL DEFAULT 'keterangan',
              subject VARCHAR(255) NOT NULL,
              lampiran VARCHAR(255) DEFAULT NULL,
              recipient VARCHAR(255) DEFAULT NULL,
              recipient_address TEXT DEFAULT NULL,
              letter_date DATE NOT NULL,
              body LONGTEXT NOT NULL,
              notes VARCHAR(255) DEFAULT NULL,
              signer_name VARCHAR(150) DEFAULT NULL,
              signer_position VARCHAR(150) DEFAULT NULL,
              created_by INT UNSIGNED DEFAULT NULL,
              created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (id),
              UNIQUE KEY uq_letters_number (letter_number),
              KEY idx_letters_type (letter_type),
              KEY idx_letters_date (letter_date),
              CONSTRAINT fk_letters_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } elseif (!column_exists('letters', 'lampiran')) {
            db()->exec("ALTER TABLE letters ADD COLUMN lampiran VARCHAR(255) DEFAULT NULL AFTER subject");
        }

        if (!table_exists('access_requests')) {
            db()->exec("CREATE TABLE IF NOT EXISTS access_requests (
              id INT UNSIGNED NOT NULL AUTO_INCREMENT,
              ticket_no VARCHAR(40) NOT NULL,
              request_type ENUM('password','account') NOT NULL DEFAULT 'password',
              name VARCHAR(150) DEFAULT NULL,
              email VARCHAR(160) DEFAULT NULL,
              phone VARCHAR(30) DEFAULT NULL,
              message TEXT DEFAULT NULL,
              status ENUM('baru','diproses','selesai') NOT NULL DEFAULT 'baru',
              user_id INT UNSIGNED DEFAULT NULL,
              handled_by INT UNSIGNED DEFAULT NULL,
              handled_at DATETIME DEFAULT NULL,
              created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (id),
              UNIQUE KEY uq_access_ticket (ticket_no),
              KEY idx_access_status (status),
              KEY idx_access_created (created_at),
              CONSTRAINT fk_access_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
              CONSTRAINT fk_access_handler FOREIGN KEY (handled_by) REFERENCES users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }

        // Role aplikasi: admin, takmir, sekretaris, bendahara.
        try {
            db()->exec("DELETE FROM users WHERE role = 'jamaah'");
            db()->exec("ALTER TABLE users MODIFY COLUMN role ENUM('admin','takmir','sekretaris','bendahara') NOT NULL DEFAULT 'takmir'");
        } catch (Throwable $e) {
        }

        // Pindahkan lokasi default lama (Lubuklinggau) ke Kec. Megang Sakti, Kab. Musi Rawas
        // hanya bila admin belum pernah mengubah nilainya sendiri.
        $locationMoves = [
            'latitude' => ['-3.296700', '-3.037900'],
            'longitude' => ['102.861200', '103.025400'],
            'city' => ['Lubuklinggau', 'Megang Sakti'],
            'province' => ['Sumatera Selatan', 'Musi Rawas'],
        ];
        $moveStmt = db()->prepare('UPDATE settings SET setting_value = ? WHERE setting_key = ? AND setting_value = ?');
        foreach ($locationMoves as $key => $pair) {
            $moveStmt->execute([$pair[1], $key, $pair[0]]);
        }
        // Sebagian instalasi menyimpan nama kabupaten pada kolom city.
        db()->exec("UPDATE settings SET setting_value = 'Megang Sakti' WHERE setting_key = 'city' AND setting_value = 'Musi Rawas'");

        // Cache jadwal sholat tidak menyimpan lokasi, kosongkan agar dihitung ulang.
        try {
            db()->exec('DELETE FROM prayer_cache');
        } catch (Throwable $e) {
        }

        db()->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)')
            ->execute(['schema_version', APP_SCHEMA_VERSION]);
    } catch (Throwable $e) {
        // migrasi tidak boleh menggagalkan permintaan halaman
    }
}
