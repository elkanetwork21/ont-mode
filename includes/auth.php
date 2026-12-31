<?php
declare(strict_types=1);

function current_user(): ?array
{
    return $_SESSION['user_row'] ?? null;
}

function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

function require_login(): void
{
    if (!is_logged_in()) {
        redirect('login.php');
    }
}

function is_admin(): bool
{
    return (current_user()['role'] ?? '') === 'admin';
}

function require_admin(): void
{
    require_login();
    if (!is_admin()) {
        http_response_code(403);
        die('Akses ditolak. Halaman ini hanya untuk admin. <a href="index.php">Kembali</a>');
    }
}

function auth_login(string $username, string $password): bool
{
    $user = db_one('SELECT * FROM users WHERE username = ?', [trim($username)]);
    if (!$user || !password_verify($password, (string)$user['password_hash'])) {
        return false;
    }
    session_regenerate_id(true);
    $_SESSION['user_id']  = (int)$user['id'];
    $_SESSION['user_row'] = ['id' => (int)$user['id'], 'username' => $user['username'], 'role' => $user['role']];
    return true;
}

function auth_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'] ?? '/', $p['domain'] ?? '', (bool)($p['secure'] ?? false), (bool)($p['httponly'] ?? false));
    }
    session_destroy();
}
