<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| INTAISITE - AUTHENTICATION
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/session.php';


/*
|--------------------------------------------------------------------------
| Mendapatkan informasi pengguna yang sedang login
|--------------------------------------------------------------------------
*/

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}


/*
|--------------------------------------------------------------------------
| Memeriksa apakah pengguna sudah login
|--------------------------------------------------------------------------
*/

function is_logged_in(): bool
{
    return isset($_SESSION['user']['id']);
}


/*
|--------------------------------------------------------------------------
| Memastikan pengguna sudah login
|--------------------------------------------------------------------------
*/

function require_login(): void
{
    if (!is_logged_in()) {
        header('Location: login.php');
        exit;
    }
}


/*
|--------------------------------------------------------------------------
| Memeriksa role pengguna
|--------------------------------------------------------------------------
*/

function has_role(string $role): bool
{
    $user = current_user();

    return $user !== null
        && ($user['role'] ?? null) === $role;
}


/*
|--------------------------------------------------------------------------
| Memastikan pengguna memiliki role tertentu
|--------------------------------------------------------------------------
*/

function require_role(string $role): void
{
    require_login();

    if (!has_role($role)) {
        http_response_code(403);

        exit('403 - Akses ditolak. Anda tidak memiliki izin.');
    }
}


/*
|--------------------------------------------------------------------------
| Memastikan hanya Administrator yang dapat mengakses
|--------------------------------------------------------------------------
*/

function require_administrator(): void
{
    require_role('administrator');
}


/*
|--------------------------------------------------------------------------
| Logout pengguna
|--------------------------------------------------------------------------
*/

function logout_user(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {

        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite']
            ]
        );
    }

    session_destroy();
}
