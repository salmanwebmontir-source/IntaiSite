<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| INTAISITE - LOGOUT
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../app/auth/auth.php';

// Hapus seluruh data session pengguna.
logout_user();

// Mencegah browser menggunakan halaman yang masih tersimpan.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// Kembali ke halaman login.
header('Location: login.php');
exit;