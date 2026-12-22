<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/auth/auth.php';
require_once __DIR__ . '/../app/config/database.php';

/*
|--------------------------------------------------------------------------
| INTAISITE - LOGIN
|--------------------------------------------------------------------------
*/

// Jika sudah login, arahkan ke dashboard.
if (is_logged_in()) {
    header('Location: ./');
    exit;
}

$error = '';

// Membuat CSRF token.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Proses login.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfToken) ||
        !hash_equals($_SESSION['csrf_token'], $csrfToken)
    ) {
        $error = 'Permintaan tidak valid. Silakan coba kembali.';

    } else {

        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username === '' || $password === '') {

            $error = 'Username dan password wajib diisi.';

        } else {

            try {

                $stmt = $pdo->prepare("
                    SELECT
                        id,
                        name,
                        username,
                        password,
                        role,
                        is_active
                    FROM users
                    WHERE username = :username
                    LIMIT 1
                ");

                $stmt->execute([
                    'username' => $username
                ]);

                $user = $stmt->fetch();

                if (
                    $user &&
                    (int) $user['is_active'] === 1 &&
                    password_verify($password, $user['password'])
                ) {

                    // Regenerasi session ID setelah login.
                    session_regenerate_id(true);

                    // Simpan informasi pengguna ke session.
                    $_SESSION['user'] = [
                        'id' => (int) $user['id'],
                        'name' => $user['name'],
                        'username' => $user['username'],
                        'role' => $user['role']
                    ];

                    // Buat CSRF token baru.
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    header('Location: ./');
                    exit;

                } else {

                    $error = 'Username atau password tidak valid.';

                }

            } catch (PDOException $exception) {

                error_log('Login database error: ' . $exception->getMessage());

                $error = 'Terjadi kesalahan sistem. Silakan coba kembali.';
            }
        }
    }
}

?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="robots" content="noindex, nofollow">

    <title>Login | Intaisite</title>
	
    <link rel="stylesheet" href="assets/css/login.css">
</head>

<body>

    <div class="login-container">

        <div class="login-card">

            <div class="brand">

                <div class="brand-icon">
                    <svg
                        width="30"
                        height="30"
                        viewBox="0 0 24 24"
                        fill="none"
                        xmlns="http://www.w3.org/2000/svg"
                    >
                        <path
                            d="M3 12H6L9 5L14 19L17 12H21"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        />
                    </svg>
                </div>

                <h1>Intai<span>site</span></h1>

            </div>

            <div class="login-heading">

                <h2>Welcome Back</h2>

                <p>
                    Sign in to continue to your monitoring dashboard.
                </p>

            </div>

            <?php if ($error !== ''): ?>

                <div class="alert-error">
                    <span class="alert-icon">!</span>

                    <span>
                        <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                    </span>
                </div>

            <?php endif; ?>

            <form method="POST" action="login.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                >

                <div class="form-group">

                    <label for="username">Username</label>

                    <div class="input-wrapper">

                        <span class="input-icon">
                            <svg
                                width="19"
                                height="19"
                                viewBox="0 0 24 24"
                                fill="none"
                            >
                                <circle
                                    cx="12"
                                    cy="8"
                                    r="4"
                                    stroke="currentColor"
                                    stroke-width="1.7"
                                />

                                <path
                                    d="M5 21C5 17.13 8.13 14 12 14C15.87 14 19 17.13 19 21"
                                    stroke="currentColor"
                                    stroke-width="1.7"
                                    stroke-linecap="round"
                                />
                            </svg>
                        </span>

                        <input
                            type="text"
                            id="username"
                            name="username"
                            placeholder="Enter your username"
                            value="<?= htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            autocomplete="username"
                            required
                            autofocus
                        >

                    </div>

                </div>

                <div class="form-group">

                    <label for="password">Password</label>

                    <div class="input-wrapper">

                        <span class="input-icon">
                            <svg
                                width="19"
                                height="19"
                                viewBox="0 0 24 24"
                                fill="none"
                            >
                                <rect
                                    x="4"
                                    y="10"
                                    width="16"
                                    height="11"
                                    rx="2"
                                    stroke="currentColor"
                                    stroke-width="1.7"
                                />

                                <path
                                    d="M8 10V7C8 4.79 9.79 3 12 3C14.21 3 16 4.79 16 7V10"
                                    stroke="currentColor"
                                    stroke-width="1.7"
                                    stroke-linecap="round"
                                />
                            </svg>
                        </span>

                        <input
                            type="password"
                            id="password"
                            name="password"
                            placeholder="Enter your password"
                            autocomplete="current-password"
                            required
                        >

                        <button
                            type="button"
                            class="toggle-password"
                            id="togglePassword"
                            aria-label="Show password"
                        >
                            Show
                        </button>

                    </div>

                </div>

                <button type="submit" class="login-button">

                    <span>Sign In</span>

                    <svg
                        width="19"
                        height="19"
                        viewBox="0 0 24 24"
                        fill="none"
                    >
                        <path
                            d="M5 12H19M12 5L19 12L12 19"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        />
                    </svg>

                </button>

            </form>

            <div class="login-footer">

                <span class="footer-status"></span>

                Secure Website Monitoring System

            </div>

        </div>

        <div class="copyright">
            © <?= date('Y') ?> Intaisite. All rights reserved.
        </div>

    </div>

    <script>
        const togglePassword = document.getElementById('togglePassword');
        const passwordInput = document.getElementById('password');

        togglePassword.addEventListener('click', function () {

            const isPassword = passwordInput.type === 'password';

            passwordInput.type = isPassword ? 'text' : 'password';

            this.textContent = isPassword ? 'Hide' : 'Show';

            this.setAttribute(
                'aria-label',
                isPassword ? 'Hide password' : 'Show password'
            );

        });
    </script>

</body>
</html>
