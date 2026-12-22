<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| INTAISITE - SESSION CONFIGURATION
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_NONE) {

    // Mencegah session ID digunakan kembali.
    ini_set('session.use_strict_mode', '1');

    // Session hanya dapat diakses melalui HTTP.
    ini_set('session.use_only_cookies', '1');

    // Konfigurasi cookie session.
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => !empty($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}
