<?php
/**
 * Installer Aplikasi Amin.
 * Membuat database, mengimpor schema.sql, lalu memuat data contoh.
 * Setelah instalasi selesai, hapus file ini dari server (atau biarkan
 * karena instalasi ulang selalu meminta konfirmasi penghapusan data).
 */
require __DIR__ . '/includes/config.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function installer_pdo(bool $withDb = false): ?PDO
{
    $dsn = $withDb
        ? sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET)
        : sprintf('mysql:host=%s;charset=%s', DB_HOST, DB_CHARSET);
    try {
        return new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    } catch (PDOException $e) {
        return null;
    }
}

$serverPdo = installer_pdo(false);
$dbExists = false;
$installed = false;
$dbPdo = $serverPdo ? installer_pdo(true) : null;

if ($serverPdo) {
    $dbExists = (bool) $serverPdo->query('SHOW DATABASES LIKE ' . $serverPdo->quote(DB_NAME))->fetchColumn();
}
if ($dbPdo) {
    $installed = (bool) $dbPdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
}

$errors = [];
$done = isset($_GET['done']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'install') {
    $token = (string) ($_POST['_token'] ?? '');
    if (empty($_SESSION['_csrf']) || !hash_equals($_SESSION['_csrf'], $token)) {
        $errors[] = 'Sesi instalasi tidak valid. Muat ulang halaman lalu coba lagi.';
    }

    if (!$errors && !$serverPdo) {
        $errors[] = 'Tidak dapat terhubung ke MySQL di ' . DB_HOST . '. Pastikan XAMPP/MySQL berjalan.';
    }

    if (!$errors && $installed && ($_POST['confirm_wipe'] ?? '') !== '1') {
        $errors[] = 'Aplikasi sudah terinstal. Centang konfirmasi jika ingin menimpa seluruh data dengan data contoh.';
    }

    if (!$errors) {
        $level = ob_get_level();
        try {
            if (!$dbExists) {
                $serverPdo->exec('CREATE DATABASE `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            }
            $pdo = installer_pdo(true);
            if (!$pdo) {
                throw new RuntimeException('Database ' . DB_NAME . ' gagal dibuat.');
            }

            $sql = file_get_contents(__DIR__ . '/database/schema.sql');
            if ($sql === false) {
                throw new RuntimeException('File database/schema.sql tidak dapat dibaca.');
            }
            $statements = preg_split('/;\s*(?:\r\n|\n|\r)/', rtrim($sql));
            foreach ($statements as $statement) {
                $statement = trim($statement);
                if ($statement === '' || preg_match('/^(--|#)/', $statement)) {
                    continue;
                }
                $pdo->exec($statement);
            }

            ob_start();
            require __DIR__ . '/database/seed.php';
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            log_activity('install', 'system', 'Instalasi / reset aplikasi melalui installer');

            flash('success', 'Instalasi selesai. Silakan masuk menggunakan akun contoh.');
            header('Location: install.php?done=1');
            exit;
        } catch (Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            $errors[] = 'Instalasi gagal: ' . $e->getMessage();
        }
    }
}

$csrf = null;
if (empty($_SESSION['_csrf'])) {
    $_SESSION['_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['_csrf'];
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Instalasi - <?= htmlspecialchars(APP_LONG_NAME) ?></title>
  <meta name="theme-color" content="#073b2d">
  <style>
    body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:linear-gradient(145deg,#073b2d,#0d5a43 60%,#0a4a38);color:#12332a;min-height:100vh;display:grid;place-items:center;padding:24px}
    .box{background:#fff;border-radius:20px;box-shadow:0 24px 70px rgba(3,30,22,.35);max-width:680px;width:100%;overflow:hidden}
    .head{background:#073b2d;color:#fff;padding:26px 32px}
    .head h1{margin:0;font-size:1.3rem;letter-spacing:-.02em}
    .head p{margin:6px 0 0;font-size:.82rem;color:rgba(255,255,255,.7)}
    .body{padding:28px 32px}
    .step{display:flex;gap:12px;padding:12px 0;border-bottom:1px solid #eef2ef;font-size:.85rem}
    .step:last-of-type{border-bottom:0}
    .n{width:26px;height:26px;flex:0 0 26px;border-radius:50%;background:#e7f6ee;color:#0b7a4a;font-weight:800;font-size:.75rem;display:grid;place-items:center}
    code{background:#f1f5f2;padding:2px 7px;border-radius:6px;font-size:.78rem}
    .pill{display:inline-block;padding:3px 10px;border-radius:999px;font-size:.72rem;font-weight:700}
    .ok{background:#e7f6ee;color:#0b7a4a}.bad{background:#fbe9e7;color:#b4443a}
    .alert{padding:12px 16px;border-radius:12px;font-size:.83rem;margin-bottom:16px}
    .alert.error{background:#fbe9e7;color:#8f352c;border:1px solid #f3cec9}
    .alert.success{background:#e7f6ee;color:#0b5d42;border:1px solid #c9e9d7}
    .btn{display:inline-block;width:100%;text-align:center;background:#0b7a4a;color:#fff;border:0;border-radius:12px;padding:14px;font-size:.95rem;font-weight:700;cursor:pointer;margin-top:18px;text-decoration:none}
    .btn:hover{background:#095f3b}
    .btn[disabled]{background:#9fb3ab;cursor:not-allowed}
    label.check{display:flex;gap:9px;align-items:flex-start;font-size:.8rem;margin-top:16px;color:#4a5a53;line-height:1.6}
    .creds{background:#faf7ec;border:1px solid #f0e7cb;border-radius:12px;padding:14px 16px;font-size:.8rem;line-height:1.9}
    .creds b{font-family:ui-monospace,monospace}
    .feats{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin:0 0 18px}
    .feat{display:flex;gap:8px;align-items:flex-start;background:#f7faf8;border:1px solid #eef2ef;border-radius:10px;padding:9px 11px;font-size:.76rem;line-height:1.45;color:#3c5149}
    .feat i{color:#0b7a4a;font-size:.9rem;margin-top:1px}
    .feat b{display:block;color:#12332a;font-size:.78rem}
    .feat-title{font-size:.72rem;letter-spacing:.09em;text-transform:uppercase;color:#7a8b83;font-weight:800;margin:0 0 9px}
    .foot{padding:14px 32px;background:#f7faf8;border-top:1px solid #eef2ef;font-size:.72rem;color:#7a8b83}
    @media (max-width:560px){.feats{grid-template-columns:1fr}}
  </style>
</head>
<body>
  <div class="box">
    <div class="head">
      <h1>Instalasi <?= htmlspecialchars(APP_LONG_NAME) ?></h1>
      <p>Versi <?= APP_VERSION ?> · MySQL <?= htmlspecialchars(DB_HOST) ?> · Database <?= htmlspecialchars(DB_NAME) ?></p>
    </div>
    <div class="body">
      <?php foreach ($errors as $error): ?><div class="alert error"><?= htmlspecialchars($error) ?></div><?php endforeach; ?>
      <?php if ($done): ?><div class="alert success"><b>Instalasi selesai.</b> Skema database dibuat dan data contoh dimuat. Silakan masuk menggunakan akun di bawah, lalu hapus file <code>install.php</code> dari server.</div><?php endif; ?>

      <p class="feat-title">Fitur Aplikasi</p>
      <div class="feats">
        <div class="feat"><i class="bi bi-file-earmark-richtext"></i><span><b>Surat &amp; Kop Surat</b>Penomoran otomatis, 8 template, cetak A4 berkop + unduh PDF.</span></div>
        <div class="feat"><i class="bi bi-brush"></i><span><b>Branding Masjid</b>Unggah logo &amp; foto; otomatis untuk favicon, navbar, dan kop surat.</span></div>
        <div class="feat"><i class="bi bi-database-gear"></i><span><b>Cadangan &amp; Pemulihan</b>Backup SQL/ZIP, restore, dan reset data operasional terlindungi.</span></div>
        <div class="feat"><i class="bi bi-key"></i><span><b>Lupa Password / Akun</b>Tiket permintaan berjenjang + tautan WhatsApp ke pengurus.</span></div>
        <div class="feat"><i class="bi bi-journal-check"></i><span><b>Pembukuan Double-Entry</b>Jurnal otomatis dari donasi, ZISWAF, dan kurban.</span></div>
        <div class="feat"><i class="bi bi-shield-lock"></i><span><b>Keamanan</b>CSRF, hash bcrypt, guard peran, dan input tervalidasi.</span></div>
      </div>

      <div class="step"><div class="n">1</div><div><b>Koneksi MySQL</b><br>
        <?php if ($serverPdo): ?><span class="pill ok">Terhubung</span><?php else: ?><span class="pill bad">Gagal</span> — pastikan layanan <i>MySQL</i> XAMPP aktif<?php endif; ?>
      </div></div>

      <div class="step"><div class="n">2</div><div><b>Database</b><br>
        <?php if (!$serverPdo): ?><span class="pill bad">Menunggu koneksi</span><?php elseif ($dbExists): ?><span class="pill ok">Sudah ada</span> <code><?= htmlspecialchars(DB_NAME) ?></code><?php else: ?><span class="pill bad">Belum ada</span> — akan dibuat otomatis<?php endif; ?>
      </div></div>

      <div class="step"><div class="n">3</div><div><b>Aplikasi</b><br>
        <?php if ($installed): ?><span class="pill ok">Terkinstal</span> data contoh sudah ada<?php else: ?><span class="pill bad">Belum terinstal</span> — jalankan instalasi di bawah<?php endif; ?>
      </div></div>

      <?php if ($installed && !$done): ?>
        <div class="alert error">Aplikasi sudah terinstal. Menjalankan instalasi ulang akan <b>menimpa seluruh data</b> dengan data contoh.</div>
      <?php endif; ?>

      <form method="post" action="install.php">
        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf) ?>">
        <input type="hidden" name="action" value="install">
        <?php if ($installed && !$done): ?>
          <label class="check"><input type="checkbox" name="confirm_wipe" value="1"> Saya mengerti bahwa seluruh data (jamaah, donasi, jurnal, kegiatan) akan ditimpa dengan data contoh.</label>
        <?php endif; ?>
        <div class="creds">
          Akun contoh setelah instalasi:<br>
          Admin&nbsp;&nbsp;&nbsp;: <b>admin@amin.id</b> / <b>admin123</b><br>
          Takmir&nbsp;&nbsp;: <b>takmir@amin.id</b> / <b>admin123</b><br>
          Bendahara: <b>bendahara@amin.id</b> / <b>admin123</b>
        </div>
        <button class="btn" type="submit" <?= $serverPdo ? '' : 'disabled' ?>><?= $installed ? 'Instal Ulang (timpa data)' : 'Instal Sekarang' ?></button>
      </form>
    </div>
    <div class="foot">Setelah berhasil, hapus <code>install.php</code>. Pemasangan manual: impor <code>database/schema.sql</code> lalu jalankan <code>php database/seed.php</code>.</div>
  </div>
</body>
</html>
