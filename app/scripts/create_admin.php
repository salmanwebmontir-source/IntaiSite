<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

echo "====================================\n";
echo "     INTAISITE - CREATE ADMIN\n";
echo "====================================\n\n";

$name = 'Administrator';
$username = 'admin';


// Periksa apakah username sudah digunakan.
$check = $pdo->prepare(
    "SELECT id FROM users WHERE username = :username LIMIT 1"
);

$check->execute([
    'username' => $username
]);

if ($check->fetch()) {
    exit("Username admin sudah tersedia. Tidak ada perubahan.\n");
}

// Input password.
echo "Masukkan password Administrator: ";

// Sembunyikan karakter password di terminal Linux.
if (function_exists('shell_exec')) {
    shell_exec('stty -echo 2>/dev/null');
}

$password = trim((string) fgets(STDIN));

if (function_exists('shell_exec')) {
    shell_exec('stty echo 2>/dev/null');
}

echo "\n";

// Validasi password.
if (strlen($password) < 8) {
    exit("Password minimal 8 karakter.\n");
}

if (!preg_match('/[A-Z]/', $password)) {
    exit("Password harus memiliki huruf kapital.\n");
}

if (!preg_match('/[a-z]/', $password)) {
    exit("Password harus memiliki huruf kecil.\n");
}

if (!preg_match('/[0-9]/', $password)) {
    exit("Password harus memiliki angka.\n");
}

// Hash password.
$passwordHash = password_hash(
    'Dilarangmasuk1',
    PASSWORD_DEFAULT
);

// Simpan akun Administrator.
$sql = "
    INSERT INTO users (
        name,
        username,
        password,
        role,
        is_active
    ) VALUES (
        :name,
        :username,
        :password,
        'administrator',
        1
    )
";

$stmt = $pdo->prepare($sql);

$stmt->execute([
    'name' => $name,
    'username' => $username,
    'password' => $passwordHash
]);

echo "\n====================================\n";
echo "AKUN ADMINISTRATOR BERHASIL DIBUAT\n";
echo "====================================\n";
echo "Nama     : Administrator\n";
echo "Username : admin\n";
echo "Role     : administrator\n";
echo "Password : Tersimpan dalam bentuk hash\n";
echo "====================================\n";
