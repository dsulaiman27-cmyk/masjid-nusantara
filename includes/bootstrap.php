<?php

require_once __DIR__ . '/config.php';

if (APP_DEBUG) {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
}

date_default_timezone_set(APP_TIMEZONE);
mb_internal_encoding('UTF-8');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

$appRoot = str_replace('\\', '/', realpath(__DIR__ . '/..'));
$docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
$basePath = '/';
if ($docRoot && strpos($appRoot, $docRoot) === 0) {
    $basePath = substr($appRoot, strlen($docRoot));
    $basePath = '/' . trim($basePath, '/') . '/';
    if ($basePath === '//') {
        $basePath = '/';
    }
}
define('BASE_PATH', $basePath);
define('APP_ROOT_PATH', $appRoot);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';

$SETTINGS = [];
try {
    if (db_installed()) {
        foreach (db()->query('SELECT setting_key, setting_value FROM settings') as $row) {
            $SETTINGS[$row['setting_key']] = $row['setting_value'];
        }
    }
} catch (Throwable $e) {
    $SETTINGS = [];
}

$defaults = settings_defaults();
foreach ($defaults as $key => $value) {
    if (!isset($SETTINGS[$key]) || $SETTINGS[$key] === '') {
        $SETTINGS[$key] = $value;
    }
}

ensure_schema_updates();

verify_csrf();

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
