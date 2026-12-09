<?php

function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

function auth_user(): ?array
{
    static $user = false;
    if (!is_logged_in()) {
        return null;
    }
    if ($user !== false) {
        return $user;
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $row = $stmt->fetch();
    if (!$row || !(int) $row['is_active']) {
        unset($_SESSION['user_id']);
        $user = null;
        return null;
    }
    $user = $row;
    return $user;
}

function is_staff(): bool
{
    $user = auth_user();
    return $user && in_array($user['role'], ['admin', 'takmir', 'sekretaris', 'bendahara'], true);
}

function is_admin_role(): bool
{
    $user = auth_user();
    return $user && $user['role'] === 'admin';
}

function require_login(): void
{
    if (!is_logged_in()) {
        flash('warning', 'Silakan masuk terlebih dahulu.');
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? base_url('admin');
        redirect('login.php');
    }
}

function require_staff(): void
{
    require_login();
    if (!is_staff()) {
        flash('danger', 'Halaman tersebut hanya untuk pengurus masjid.');
        redirect('login.php');
    }
}

function require_admin_only(): void
{
    require_staff();
    if (!is_admin_role()) {
        flash('danger', 'Akses khusus administrator.');
        redirect('admin/index.php');
    }
}

function auth_attempt(string $email, string $password): array
{
    if (!empty($_SESSION['login_lock_until']) && $_SESSION['login_lock_until'] > time()) {
        $wait = $_SESSION['login_lock_until'] - time();
        return [false, 'Terlalu banyak percobaan. Coba lagi dalam ' . $wait . ' detik.'];
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([strtolower(trim($email))]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password'])) {
        $_SESSION['login_attempts'] = ($_SESSION['login_attempts'] ?? 0) + 1;
        if ($_SESSION['login_attempts'] >= 5) {
            $_SESSION['login_lock_until'] = time() + 60;
            $_SESSION['login_attempts'] = 0;
        }
        return [false, 'Email atau password tidak sesuai.'];
    }

    if (!(int) $user['is_active']) {
        return [false, 'Akun Anda dinonaktifkan. Hubungi pengurus masjid.'];
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    unset($_SESSION['login_attempts'], $_SESSION['login_lock_until']);

    $update = db()->prepare('UPDATE users SET last_login = NOW() WHERE id = ?');
    $update->execute([(int) $user['id']]);

    log_activity('login', 'auth', 'Masuk ke aplikasi sebagai ' . $user['role']);
    return [true, $user];
}

function auth_logout(): void
{
    log_activity('logout', 'auth', 'Keluar dari aplikasi');
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

function user_role_label(string $role): string
{
    return [
        'admin' => 'Administrator',
        'takmir' => 'Takmir',
        'sekretaris' => 'Sekretaris',
        'bendahara' => 'Bendahara',
    ][$role] ?? ucfirst($role);
}
