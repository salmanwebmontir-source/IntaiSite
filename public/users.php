<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| INTAISITE - USER MANAGEMENT
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../app/auth/auth.php';
require_once __DIR__ . '/../app/config/database.php';

require_administrator();

$currentUser = current_user();
$currentUserId = (int) $currentUser['id'];

$userName = $currentUser['name'] ?? 'Administrator';
$userInitial = strtoupper(substr($userName, 0, 1));


/*
|--------------------------------------------------------------------------
| CSRF TOKEN
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}


/*
|--------------------------------------------------------------------------
| PAGINATION CONFIGURATION
|--------------------------------------------------------------------------
*/

$perPage = 10;

$currentPage = filter_input(
    INPUT_GET,
    'page',
    FILTER_VALIDATE_INT
);

$currentPage = $currentPage && $currentPage > 0
    ? $currentPage
    : 1;

$search = trim($_GET['search'] ?? '');


/*
|--------------------------------------------------------------------------
| FORM STATE
|--------------------------------------------------------------------------
*/

$errors = [];
$success = '';

$modalType = '';

$editUserId = 0;
$deleteUserId = 0;

$createData = [
    'name' => '',
    'username' => '',
    'role' => 'user'
];

$editData = [
    'name' => '',
    'username' => '',
    'role' => 'user',
    'is_active' => '1'
];

$targetUser = null;


/*
|--------------------------------------------------------------------------
| PROCESS FORM
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfToken) ||
        !hash_equals($_SESSION['csrf_token'], $csrfToken)
    ) {

        $errors[] = 'Permintaan tidak valid. Silakan coba kembali.';

    } elseif ($action === 'create') {

        /*
        |--------------------------------------------------------------------------
        | CREATE USER
        |--------------------------------------------------------------------------
        */

        $modalType = 'create';

        $createData['name'] = trim($_POST['name'] ?? '');
        $createData['username'] = trim($_POST['username'] ?? '');
        $createData['role'] = $_POST['role'] ?? 'user';

        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';


        // Validasi nama.
        if ($createData['name'] === '') {

            $errors[] = 'Nama pengguna wajib diisi.';

        } elseif (mb_strlen($createData['name']) > 100) {

            $errors[] = 'Nama pengguna maksimal 100 karakter.';

        }


        // Validasi username.
        if ($createData['username'] === '') {

            $errors[] = 'Username wajib diisi.';

        } elseif (
            strlen($createData['username']) < 3 ||
            strlen($createData['username']) > 50
        ) {

            $errors[] = 'Username harus terdiri dari 3 sampai 50 karakter.';

        } elseif (!preg_match('/^[a-zA-Z0-9]+$/', $createData['username'])) {

            $errors[] = 'Username hanya boleh menggunakan huruf dan angka.';

        }


        // Validasi password.
        if ($password === '') {

            $errors[] = 'Password wajib diisi.';

        } else {

            if (strlen($password) < 8) {
                $errors[] = 'Password minimal 8 karakter.';
            }

            if (!preg_match('/[A-Z]/', $password)) {
                $errors[] = 'Password harus memiliki huruf kapital.';
            }

            if (!preg_match('/[a-z]/', $password)) {
                $errors[] = 'Password harus memiliki huruf kecil.';
            }

            if (!preg_match('/[0-9]/', $password)) {
                $errors[] = 'Password harus memiliki angka.';
            }

        }


        if ($password !== $confirmPassword) {
            $errors[] = 'Konfirmasi password tidak sama.';
        }


        // Validasi role.
        if (!in_array(
            $createData['role'],
            ['administrator', 'user'],
            true
        )) {

            $errors[] = 'Role yang dipilih tidak valid.';

        }


        // Periksa username unik.
        if (empty($errors)) {

            $check = $pdo->prepare("
                SELECT id
                FROM users
                WHERE username = :username
                LIMIT 1
            ");

            $check->execute([
                'username' => $createData['username']
            ]);

            if ($check->fetch()) {
                $errors[] = 'Username sudah digunakan.';
            }

        }


        // Simpan pengguna.
        if (empty($errors)) {

            try {

                $passwordHash = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $stmt = $pdo->prepare("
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
                        :role,
                        1
                    )
                ");

                $stmt->execute([
                    'name' => $createData['name'],
                    'username' => $createData['username'],
                    'password' => $passwordHash,
                    'role' => $createData['role']
                ]);

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                $_SESSION['user_success'] =
                    'Pengguna berhasil ditambahkan.';

                header('Location: users.php');
                exit;

            } catch (PDOException $exception) {

                error_log('Create user error: ' . $exception->getMessage());

                $errors[] = 'Terjadi kesalahan saat menyimpan pengguna.';

            }

        }


    } elseif ($action === 'edit') {

        /*
        |--------------------------------------------------------------------------
        | EDIT USER
        |--------------------------------------------------------------------------
        */

        $modalType = 'edit';

        $editUserId = filter_var(
            $_POST['user_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $editData['name'] = trim($_POST['name'] ?? '');
        $editData['role'] = $_POST['role'] ?? '';
        $editData['is_active'] = $_POST['is_active'] ?? '';

        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';


        // Ambil data pengguna.
        if (!$editUserId || $editUserId < 1) {

            $errors[] = 'ID pengguna tidak valid.';

        } else {

            $findUser = $pdo->prepare("
                SELECT id, name, username, role, is_active
                FROM users
                WHERE id = :id
                LIMIT 1
            ");

            $findUser->execute([
                'id' => $editUserId
            ]);

            $targetUser = $findUser->fetch();

            if (!$targetUser) {
                $errors[] = 'Pengguna tidak ditemukan.';
            }

        }


        // Validasi nama.
        if ($editData['name'] === '') {

            $errors[] = 'Nama pengguna wajib diisi.';

        } elseif (mb_strlen($editData['name']) > 100) {

            $errors[] = 'Nama pengguna maksimal 100 karakter.';

        }


        // Validasi role.
        if (!in_array(
            $editData['role'],
            ['administrator', 'user'],
            true
        )) {

            $errors[] = 'Role yang dipilih tidak valid.';

        }


        // Validasi status.
        if (!in_array($editData['is_active'], ['0', '1'], true)) {

            $errors[] = 'Status akun tidak valid.';

        }


        // Administrator harus selalu Active.
        if (
            $targetUser &&
            $targetUser['role'] === 'administrator' &&
            $editData['is_active'] !== '1'
        ) {

            $errors[] = 'Akun Administrator tidak dapat dinonaktifkan.';

        }


        // Akun yang akan menjadi Administrator harus Active.
        if (
            $editData['role'] === 'administrator' &&
            $editData['is_active'] !== '1'
        ) {

            $errors[] = 'Akun dengan role Administrator harus berstatus Active.';

        }


        // Akun sendiri tidak boleh diturunkan atau dinonaktifkan.
        if ($targetUser && $currentUserId === (int) $editUserId) {

            if ($editData['role'] !== 'administrator') {

                $errors[] =
                    'Anda tidak dapat mengubah role akun sendiri menjadi User.';

            }

            if ($editData['is_active'] !== '1') {

                $errors[] =
                    'Anda tidak dapat menonaktifkan akun sendiri.';

            }

        }


        // Validasi password jika diisi.
        if ($password !== '') {

            if (strlen($password) < 8) {
                $errors[] = 'Password minimal 8 karakter.';
            }

            if (!preg_match('/[A-Z]/', $password)) {
                $errors[] = 'Password harus memiliki huruf kapital.';
            }

            if (!preg_match('/[a-z]/', $password)) {
                $errors[] = 'Password harus memiliki huruf kecil.';
            }

            if (!preg_match('/[0-9]/', $password)) {
                $errors[] = 'Password harus memiliki angka.';
            }

            if ($password !== $confirmPassword) {
                $errors[] = 'Konfirmasi password tidak sama.';
            }

        }


        /*
        |--------------------------------------------------------------------------
        | SAVE EDIT
        |--------------------------------------------------------------------------
        |
        | Username tidak dimasukkan ke query UPDATE.
        | Username bersifat permanen.
        |
        */

        if (empty($errors)) {

            try {

                if ($password !== '') {

                    $passwordHash = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    $stmt = $pdo->prepare("
                        UPDATE users
                        SET
                            name = :name,
                            role = :role,
                            is_active = :is_active,
                            password = :password
                        WHERE id = :id
                    ");

                    $stmt->execute([
                        'name' => $editData['name'],
                        'role' => $editData['role'],
                        'is_active' => (int) $editData['is_active'],
                        'password' => $passwordHash,
                        'id' => $editUserId
                    ]);

                } else {

                    $stmt = $pdo->prepare("
                        UPDATE users
                        SET
                            name = :name,
                            role = :role,
                            is_active = :is_active
                        WHERE id = :id
                    ");

                    $stmt->execute([
                        'name' => $editData['name'],
                        'role' => $editData['role'],
                        'is_active' => (int) $editData['is_active'],
                        'id' => $editUserId
                    ]);

                }


                // Perbarui session jika akun sendiri diedit.
                if ($currentUserId === (int) $editUserId) {

                    $_SESSION['user']['name'] = $editData['name'];

                }


                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                $_SESSION['user_success'] =
                    'Data pengguna berhasil diperbarui.';

                header('Location: users.php');
                exit;

            } catch (PDOException $exception) {

                error_log('Update user error: ' . $exception->getMessage());

                $errors[] = 'Terjadi kesalahan saat memperbarui pengguna.';

            }

        }


        // Username hanya untuk ditampilkan kembali jika validasi gagal.
        if ($targetUser) {
            $editData['username'] = $targetUser['username'];
        }


    } elseif ($action === 'delete') {

        /*
        |--------------------------------------------------------------------------
        | DELETE USER
        |--------------------------------------------------------------------------
        */

        $modalType = 'delete';

        $deleteUserId = filter_var(
            $_POST['user_id'] ?? null,
            FILTER_VALIDATE_INT
        );


        if (!$deleteUserId || $deleteUserId < 1) {

            $errors[] = 'ID pengguna tidak valid.';

        } elseif ($currentUserId === (int) $deleteUserId) {

            $errors[] = 'Anda tidak dapat menghapus akun sendiri.';

        } else {

            try {

                $pdo->beginTransaction();

                $checkUser = $pdo->prepare("
                    SELECT id
                    FROM users
                    WHERE id = :id
                    LIMIT 1
                    FOR UPDATE
                ");

                $checkUser->execute([
                    'id' => $deleteUserId
                ]);

                $targetUser = $checkUser->fetch();


                if (!$targetUser) {

                    $pdo->rollBack();

                    $errors[] = 'Pengguna tidak ditemukan.';

                } else {

                    $checkWebsites = $pdo->prepare("
                        SELECT COUNT(*)
                        FROM websites
                        WHERE user_id = :user_id
                    ");

                    $checkWebsites->execute([
                        'user_id' => $deleteUserId
                    ]);

                    $websiteCount = (int) $checkWebsites->fetchColumn();


                    if ($websiteCount > 0) {

                        $pdo->rollBack();

                        $errors[] =
                            'Pengguna tidak dapat dihapus karena masih memiliki ' .
                            $websiteCount .
                            ' website terdaftar.';

                    } else {

                        $delete = $pdo->prepare("
                            DELETE FROM users
                            WHERE id = :id
                        ");

                        $delete->execute([
                            'id' => $deleteUserId
                        ]);

                        $pdo->commit();

                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                        $_SESSION['user_success'] =
                            'Pengguna berhasil dihapus.';

                        header('Location: users.php');
                        exit;

                    }

                }

            } catch (PDOException $exception) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log('Delete user error: ' . $exception->getMessage());

                $errors[] = 'Terjadi kesalahan saat menghapus pengguna.';

            }

        }

    } else {

        $errors[] = 'Jenis permintaan tidak dikenal.';

    }

}


/*
|--------------------------------------------------------------------------
| SUCCESS MESSAGE
|--------------------------------------------------------------------------
*/

if (isset($_SESSION['user_success'])) {

    $success = $_SESSION['user_success'];

    unset($_SESSION['user_success']);

}


/*
|--------------------------------------------------------------------------
| GET USERS WITH SEARCH AND PAGINATION
|--------------------------------------------------------------------------
*/

try {

    $whereSql = '';
    $searchValue = '%' . $search . '%';

    if ($search !== '') {

        $whereSql = "
            WHERE name LIKE :search_name
               OR username LIKE :search_username
        ";

    }


    /*
    |--------------------------------------------------------------------------
    | COUNT FILTERED USERS
    |--------------------------------------------------------------------------
    */

    $countSql = "
        SELECT COUNT(*)
        FROM users
        {$whereSql}
    ";

    $countStmt = $pdo->prepare($countSql);

    if ($search !== '') {

        $countStmt->bindValue(
            ':search_name',
            $searchValue,
            PDO::PARAM_STR
        );

        $countStmt->bindValue(
            ':search_username',
            $searchValue,
            PDO::PARAM_STR
        );

    }

    $countStmt->execute();

    $totalFiltered = (int) $countStmt->fetchColumn();


    /*
    |--------------------------------------------------------------------------
    | PAGINATION CALCULATION
    |--------------------------------------------------------------------------
    */

    $totalPages = max(
        1,
        (int) ceil($totalFiltered / $perPage)
    );

    if ($currentPage > $totalPages) {
        $currentPage = $totalPages;
    }

    $offset = ($currentPage - 1) * $perPage;


    /*
    |--------------------------------------------------------------------------
    | GET PAGINATED USERS
    |--------------------------------------------------------------------------
    */

    $sql = "
        SELECT
            id,
            name,
            username,
            role,
            is_active,
            created_at
        FROM users
        {$whereSql}
        ORDER BY id DESC
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    if ($search !== '') {

        $stmt->bindValue(
            ':search_name',
            $searchValue,
            PDO::PARAM_STR
        );

        $stmt->bindValue(
            ':search_username',
            $searchValue,
            PDO::PARAM_STR
        );

    }

    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

    $stmt->execute();

    $users = $stmt->fetchAll();


    /*
    |--------------------------------------------------------------------------
    | TOTAL ALL USERS
    |--------------------------------------------------------------------------
    */

    $totalUsers = (int) $pdo
        ->query("SELECT COUNT(*) FROM users")
        ->fetchColumn();

    // Statistik akun aktif dan nonaktif untuk seluruh pengguna.
    // Perhitungan ini tidak dipengaruhi oleh pencarian maupun pagination.
    $activeUsers = (int) $pdo
        ->query("SELECT COUNT(*) FROM users WHERE is_active = 1")
        ->fetchColumn();

    $inactiveUsers = (int) $pdo
        ->query("SELECT COUNT(*) FROM users WHERE is_active = 0")
        ->fetchColumn();


} catch (PDOException $exception) {

    error_log('User list error: ' . $exception->getMessage());

    http_response_code(500);

    exit('Terjadi kesalahan ketika mengambil data pengguna.');

}


/*
|--------------------------------------------------------------------------
| PAGINATION HELPER
|--------------------------------------------------------------------------
*/

function paginationUrl(int $page, string $search): string
{
    $params = [
        'page' => $page
    ];

    if ($search !== '') {
        $params['search'] = $search;
    }

    return 'users.php?' . http_build_query($params);
}


$startRecord = $totalFiltered > 0
    ? $offset + 1
    : 0;

$endRecord = min(
    $offset + $perPage,
    $totalFiltered
);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Users Management | Intaisite</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        rel="stylesheet"
    >

    <link href="assets/css/style.css" rel="stylesheet">


    <style>

        .modal-content {
            background: #161f30;
            color: #e5e7eb;
            border: 1px solid #29364b;
            border-radius: 12px;
        }

        .modal-header,
        .modal-footer {
            border-color: #29364b;
        }

        .modal-header .btn-close {
            filter: invert(1);
        }

        .modal .form-control,
        .modal .form-select {
            background-color: #0b1220;
            border-color: #334155;
            color: #f1f5f9;
        }

        .modal .form-control::placeholder {
            color: #64748b;
        }

        .modal .form-control:focus,
        .modal .form-select:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, .12);
        }

        .modal .form-text {
            color: #94a3b8;
        }

        .modal .form-select option {
            background: #161f30;
            color: #fff;
        }

        .username-readonly {
            background-color: #111827 !important;
            color: #94a3b8 !important;
            cursor: not-allowed;
        }

        .pagination {
            margin-bottom: 0;
            gap: 4px;
        }

        .pagination .page-link {
            background: #161f30;
            border-color: #29364b;
            color: #cbd5e1;
            border-radius: 6px;
            min-width: 36px;
            text-align: center;
        }

        .pagination .page-item.active .page-link {
            background: #3b82f6;
            border-color: #3b82f6;
            color: #fff;
        }

        .pagination .page-item.disabled .page-link {
            background: #111827;
            color: #64748b;
            border-color: #29364b;
        }

        .pagination .page-link:hover:not(.active) {
            background: #25334a;
            color: #fff;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .status-badge.active {
            background: rgba(34, 197, 94, .12);
            color: #4ade80;
        }

        .status-badge.inactive {
            background: rgba(239, 68, 68, .12);
            color: #f87171;
        }

        .status-badge .status-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
        }

        .status-badge.active .status-dot {
            background: #4ade80;
        }

        .status-badge.inactive .status-dot {
            background: #f87171;
        }

        .table > :not(caption) > * > * {
            vertical-align: middle;
        }

    </style>

</head>

<body>


    <!-- SIDEBAR -->

    <aside class="sidebar">

        <div class="brand">
            <i class="bi bi-activity text-primary"></i>
            Intai<span>site</span>
        </div>

        <div class="menu-label">MAIN MENU</div>

        <a href="./" class="menu-link">
            <i class="bi bi-grid-1x2"></i>
            <span class="menu-text">Dashboard</span>
        </a>

        <a href="websites.php" class="menu-link">
            <i class="bi bi-globe2"></i>
            <span class="menu-text">Websites</span>
        </a>

        <a href="monitoring-history.php" class="menu-link">
            <i class="bi bi-clock-history"></i>
            <span class="menu-text">Monitoring History</span>
        </a>

        <div class="menu-label mt-4">SYSTEM</div>

        <a href="users.php" class="menu-link active">
            <i class="bi bi-people"></i>
            <span class="menu-text">Users Management</span>
        </a>

        


        <div class="sidebar-bottom">

            <div class="d-flex align-items-center gap-2">

                <div class="user-avatar">
                    <?= htmlspecialchars($userInitial, ENT_QUOTES, 'UTF-8') ?>
                </div>

                <div>

                    <div class="small fw-bold">
                        <?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>
                    </div>

                    <div class="website-url">
                        Administrator
                    </div>

                </div>

            </div>

            <a
                href="logout.php"
                class="btn btn-sm btn-outline-danger w-100 mt-3"
            >
                <i class="bi bi-box-arrow-right me-1"></i>
                Logout
            </a>

        </div>

    </aside>


    <!-- MAIN CONTENT -->

    <main class="main">


        <!-- TOPBAR -->

        <header class="topbar">

            <div>

                <h1 class="page-title">
                    Users Management
                </h1>

                <div class="subtitle">
                    Manage administrator and user accounts.
                </div>

            </div>

            <div class="top-actions">

                <div class="user-info text-end">

                    <div class="small fw-bold">
                        <?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>
                    </div>

                    <div class="website-url">
                        Administrator
                    </div>

                </div>

                <div class="user-avatar">
                    <?= htmlspecialchars($userInitial, ENT_QUOTES, 'UTF-8') ?>
                </div>

            </div>

        </header>


        <!-- USER STATISTICS CARDS -->

        <div class="row g-3 mb-4">

            <!-- TOTAL USERS -->
            <div class="col-xl-3 col-md-6">

                <div class="stat-card">

                    <div class="stat-top">
                        <div class="stat-icon blue">
                            <i class="bi bi-people"></i>
                        </div>
                    </div>

                    <div class="stat-value">
                        <?= number_format($totalUsers) ?>
                    </div>

                    <div class="stat-title">
                        Total Users
                    </div>

                    <div class="website-url mt-2">
                        Registered accounts
                    </div>

                </div>

            </div>

            <!-- ACTIVE USERS -->
            <div class="col-xl-3 col-md-6">

                <div class="stat-card">

                    <div class="stat-top">
                        <div class="stat-icon green">
                            <i class="bi bi-person-check"></i>
                        </div>
                    </div>

                    <div class="stat-value">
                        <?= number_format($activeUsers) ?>
                    </div>

                    <div class="stat-title">
                        Active Users
                    </div>

                    <div class="website-url mt-2">
                        Active accounts
                    </div>

                </div>

            </div>

            <!-- INACTIVE USERS -->
            <div class="col-xl-3 col-md-6">

                <div class="stat-card">

                    <div class="stat-top">
                        <div class="stat-icon red">
                            <i class="bi bi-person-x"></i>
                        </div>
                    </div>

                    <div class="stat-value">
                        <?= number_format($inactiveUsers) ?>
                    </div>

                    <div class="stat-title">
                        Inactive Users
                    </div>

                    <div class="website-url mt-2">
                        Deactivated accounts
                    </div>

                </div>

            </div>

        </div>


        <!-- USER ACCOUNTS -->

        <div class="panel">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

                <div>

                    <div class="panel-title">
                        User Accounts
                    </div>

                    <div class="panel-subtitle">
                        List of all registered users
                    </div>

                </div>

                <button
                    type="button"
                    class="btn btn-primary"
                    data-bs-toggle="modal"
                    data-bs-target="#modalCreateUser"
                >
                    <i class="bi bi-plus-lg me-1"></i>
                    Add User
                </button>

            </div>


            <!-- SUCCESS MESSAGE -->

            <?php if ($success !== ''): ?>

                <div class="alert alert-success alert-dismissible fade show">

                    <i class="bi bi-check-circle me-2"></i>

                    <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="alert"
                    ></button>

                </div>

            <?php endif; ?>


            <!-- ERROR MESSAGE -->

            <?php if (!empty($errors)): ?>

                <div class="alert alert-danger alert-dismissible fade show">

                    <div class="fw-bold mb-2">
                        <i class="bi bi-exclamation-circle me-2"></i>
                        Please check the following:
                    </div>

                    <ul class="mb-0">

                        <?php foreach ($errors as $error): ?>

                            <li>
                                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                            </li>

                        <?php endforeach; ?>

                    </ul>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="alert"
                    ></button>

                </div>

            <?php endif; ?>


            <!-- SEARCH -->

            <form method="GET" action="users.php" class="mb-4">

                <div class="row g-2">

                    <div class="col-md-5">

                        <div class="input-group">

                            <span class="input-group-text">
                                <i class="bi bi-search"></i>
                            </span>

                            <input
                                type="text"
                                name="search"
                                class="form-control"
                                placeholder="Search name or username..."
                                value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>"
                            >

                        </div>

                    </div>

                    <div class="col-auto">

                        <button type="submit" class="btn btn-primary">
                            Search
                        </button>

                       

                    </div>

                </div>

            </form>


            <!-- USER TABLE -->

            <div class="table-responsive">

                <table class="table align-middle">

                    <thead>

                        <tr>

                            <th>ID</th>
                            <th>Name</th>
                            <th>Username</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Registered</th>
                            <th>Actions</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php if (empty($users)): ?>

                            <tr>

                                <td colspan="7" class="text-center py-4">

                                    <i class="bi bi-inbox fs-3 text-secondary"></i>

                                    <div class="mt-2">
                                        No users found.
                                    </div>

                                </td>

                            </tr>

                        <?php else: ?>

                            <?php foreach ($users as $item): ?>

                                <tr>

                                    <td>
                                        #<?= (int) $item['id'] ?>
                                    </td>

                                    <td>

                                        <div class="website-name">
                                            <?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?>
                                        </div>

                                    </td>

                                    <td>
                                        <?= htmlspecialchars($item['username'], ENT_QUOTES, 'UTF-8') ?>
                                    </td>

                                    <td>

                                        <?php if ($item['role'] === 'administrator'): ?>

                                            <span class="badge bg-primary">
                                                Administrator
                                            </span>

                                        <?php else: ?>

                                            <span class="badge bg-secondary">
                                                User
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <td>

                                        <?php if ((int) $item['is_active'] === 1): ?>

                                            <span class="status-badge active">
                                                <span class="status-dot"></span>
                                                Active
                                            </span>

                                        <?php else: ?>

                                            <span class="status-badge inactive">
                                                <span class="status-dot"></span>
                                                Inactive
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <td class="website-url">

                                        <?= htmlspecialchars(
                                            date('d/m/Y H:i', strtotime($item['created_at'])),
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>

                                    </td>

                                    <td>

                                        <div class="d-flex gap-2">

                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-primary"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalEditUser"
                                                data-id="<?= (int) $item['id'] ?>"
                                                data-name="<?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-username="<?= htmlspecialchars($item['username'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-role="<?= htmlspecialchars($item['role'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-status="<?= (int) $item['is_active'] ?>"
                                            >
                                                <i class="bi bi-pencil-square"></i>
                                                Edit
                                            </button>


                                            <?php if ((int) $item['id'] !== $currentUserId): ?>

                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-outline-danger"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modalDeleteUser"
                                                    data-id="<?= (int) $item['id'] ?>"
                                                    data-name="<?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?>"
                                                >
                                                    <i class="bi bi-trash"></i>
                                                    Delete
                                                </button>

                                            <?php endif; ?>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>


            <!-- PAGINATION -->

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mt-4">

                <div class="website-url">

                    Showing
                    <strong><?= $startRecord ?></strong>
                    to
                    <strong><?= $endRecord ?></strong>
                    of
                    <strong><?= $totalFiltered ?></strong>
                    users

                </div>


                <?php if ($totalPages > 1): ?>

                    <nav aria-label="User pagination">

                        <ul class="pagination">


                            <!-- PREVIOUS -->

                            <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">

                                <a
                                    class="page-link"
                                    href="<?= $currentPage > 1
                                        ? htmlspecialchars(paginationUrl($currentPage - 1, $search), ENT_QUOTES, 'UTF-8')
                                        : '#' ?>"
                                >
                                    <i class="bi bi-chevron-left"></i>
                                </a>

                            </li>


                            <?php

                            $startPage = max(1, $currentPage - 2);

                            $endPage = min(
                                $totalPages,
                                $currentPage + 2
                            );

                            ?>


                            <?php if ($startPage > 1): ?>

                                <li class="page-item">

                                    <a
                                        class="page-link"
                                        href="<?= htmlspecialchars(paginationUrl(1, $search), ENT_QUOTES, 'UTF-8') ?>"
                                    >
                                        1
                                    </a>

                                </li>

                                <?php if ($startPage > 2): ?>

                                    <li class="page-item disabled">
                                        <span class="page-link">...</span>
                                    </li>

                                <?php endif; ?>

                            <?php endif; ?>


                            <?php for ($pageNumber = $startPage; $pageNumber <= $endPage; $pageNumber++): ?>

                                <li class="page-item <?= $pageNumber === $currentPage ? 'active' : '' ?>">

                                    <a
                                        class="page-link"
                                        href="<?= htmlspecialchars(paginationUrl($pageNumber, $search), ENT_QUOTES, 'UTF-8') ?>"
                                    >
                                        <?= $pageNumber ?>
                                    </a>

                                </li>

                            <?php endfor; ?>


                            <?php if ($endPage < $totalPages): ?>

                                <?php if ($endPage < $totalPages - 1): ?>

                                    <li class="page-item disabled">
                                        <span class="page-link">...</span>
                                    </li>

                                <?php endif; ?>

                                <li class="page-item">

                                    <a
                                        class="page-link"
                                        href="<?= htmlspecialchars(paginationUrl($totalPages, $search), ENT_QUOTES, 'UTF-8') ?>"
                                    >
                                        <?= $totalPages ?>
                                    </a>

                                </li>

                            <?php endif; ?>


                            <!-- NEXT -->

                            <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">

                                <a
                                    class="page-link"
                                    href="<?= $currentPage < $totalPages
                                        ? htmlspecialchars(paginationUrl($currentPage + 1, $search), ENT_QUOTES, 'UTF-8')
                                        : '#' ?>"
                                >
                                    <i class="bi bi-chevron-right"></i>
                                </a>

                            </li>

                        </ul>

                    </nav>

                <?php endif; ?>

            </div>

        </div>


        <!-- FOOTER -->

        <footer class="text-center mt-4 py-3">

            <div class="website-url">
                &copy; <?= date('Y') ?> Intaisite. Website Monitoring System.
            </div>

        </footer>

    </main>


    <!-- =====================================
         MODAL ADD USER
    ====================================== -->

    <div
        class="modal fade"
        id="modalCreateUser"
        tabindex="-1"
        aria-hidden="true"
    >

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content">

                <form method="POST" action="users.php">

                    <div class="modal-header">

                        <div>

                            <h5 class="modal-title fw-bold">
                                Add New User
                            </h5>

                            <div class="text-secondary small">
                                Create a new Intaisite account.
                            </div>

                        </div>

                        <button
                            type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                        ></button>

                    </div>


                    <div class="modal-body">

                        <input type="hidden" name="action" value="create">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                        >


                        <div class="mb-3">

                            <label class="form-label">
                                Name <span class="text-danger">*</span>
                            </label>

                            <input
                                type="text"
                                name="name"
                                class="form-control"
                                placeholder="Enter full name"
                                value="<?= htmlspecialchars($createData['name'], ENT_QUOTES, 'UTF-8') ?>"
                                maxlength="100"
                                required
                            >

                        </div>


                        <div class="mb-3">

                            <label class="form-label">
                                Username <span class="text-danger">*</span>
                            </label>

                            <input
                                type="text"
                                name="username"
                                class="form-control"
                                placeholder="Enter username"
                                value="<?= htmlspecialchars($createData['username'], ENT_QUOTES, 'UTF-8') ?>"
                                minlength="3"
                                maxlength="50"
                                autocomplete="off"
                                required
                            >

                            <div class="form-text">
                                Only letters and numbers. Cannot be changed after creation.
                            </div>

                        </div>


                        <div class="mb-3">

                            <label class="form-label">
                                Password <span class="text-danger">*</span>
                            </label>

                            <input
                                type="password"
                                name="password"
                                class="form-control"
                                placeholder="Enter password"
                                autocomplete="new-password"
                                required
                            >

                            <div class="form-text">
                                Minimum 8 characters, uppercase, lowercase, and number.
                            </div>

                        </div>


                        <div class="mb-3">

                            <label class="form-label">
                                Confirm Password <span class="text-danger">*</span>
                            </label>

                            <input
                                type="password"
                                name="confirm_password"
                                class="form-control"
                                placeholder="Confirm password"
                                autocomplete="new-password"
                                required
                            >

                        </div>


                        <div class="mb-3">

                            <label class="form-label">
                                Role <span class="text-danger">*</span>
                            </label>

                            <select name="role" class="form-select" required>

                                <option
                                    value="user"
                                    <?= $createData['role'] === 'user' ? 'selected' : '' ?>
                                >
                                    User
                                </option>

                                <option
                                    value="administrator"
                                    <?= $createData['role'] === 'administrator' ? 'selected' : '' ?>
                                >
                                    Administrator
                                </option>

                            </select>

                        </div>

                        <div class="small text-success">
                            <i class="bi bi-check-circle me-1"></i>
                            New accounts are automatically set to Active.
                        </div>

                    </div>


                    <div class="modal-footer">

                        <button
                            type="button"
                            class="btn btn-outline-secondary"
                            data-bs-dismiss="modal"
                        >
                            Cancel
                        </button>

                        <button type="submit" class="btn btn-primary">

                            <i class="bi bi-plus-lg me-1"></i>
                            Create User

                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>


    <!-- =====================================
         MODAL EDIT USER
    ====================================== -->

    <div
        class="modal fade"
        id="modalEditUser"
        tabindex="-1"
        aria-hidden="true"
    >

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content">

                <form method="POST" action="users.php">

                    <div class="modal-header">

                        <div>

                            <h5 class="modal-title fw-bold">
                                Edit User
                            </h5>

                            <div class="text-secondary small">
                                Update user account information.
                            </div>

                        </div>

                        <button
                            type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                        ></button>

                    </div>


                    <div class="modal-body">

                        <input type="hidden" name="action" value="edit">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                        >

                        <input
                            type="hidden"
                            name="user_id"
                            id="editUserId"
                            value="<?= $modalType === 'edit' ? (int) $editUserId : '' ?>"
                        >


                        <div class="mb-3">

                            <label class="form-label">
                                Name <span class="text-danger">*</span>
                            </label>

                            <input
                                type="text"
                                name="name"
                                id="editName"
                                class="form-control"
                                value="<?= $modalType === 'edit' ? htmlspecialchars($editData['name'], ENT_QUOTES, 'UTF-8') : '' ?>"
                                maxlength="100"
                                required
                            >

                        </div>


                        <div class="mb-3">

                            <label class="form-label">
                                Username
                            </label>

                            <input
                                type="text"
                                id="editUsername"
                                class="form-control username-readonly"
                                value="<?= htmlspecialchars($editData['username'], ENT_QUOTES, 'UTF-8') ?>"
                                readonly
                                disabled
                            >

                            <div class="form-text">
                                <i class="bi bi-lock-fill me-1"></i>
                                Username is permanent and cannot be changed.
                            </div>

                        </div>


                        <div class="mb-3">

                            <label class="form-label">
                                New Password
                            </label>

                            <input
                                type="password"
                                name="password"
                                class="form-control"
                                placeholder="Leave blank to keep current password"
                                autocomplete="new-password"
                            >

                            <div class="form-text">
                                Minimum 8 characters, uppercase, lowercase, and number.
                            </div>

                        </div>


                        <div class="mb-3">

                            <label class="form-label">
                                Confirm New Password
                            </label>

                            <input
                                type="password"
                                name="confirm_password"
                                class="form-control"
                                placeholder="Confirm new password"
                                autocomplete="new-password"
                            >

                        </div>


                        <div class="mb-3">

                            <label class="form-label">
                                Role <span class="text-danger">*</span>
                            </label>

                            <select
                                name="role"
                                id="editRole"
                                class="form-select"
                                required
                            >

                                <option value="user">User</option>

                                <option value="administrator">
                                    Administrator
                                </option>

                            </select>

                        </div>


                        <!-- ACCOUNT STATUS -->

                        <div class="mb-3">

                            <label class="form-label">
                                Account Status <span class="text-danger">*</span>
                            </label>

                            <select
                                id="editStatus"
                                class="form-select"
                                required
                            >

                                <option value="1">Active</option>
                                <option value="0">Inactive</option>

                            </select>

                            <input
                                type="hidden"
                                name="is_active"
                                id="editStatusHidden"
                                value="1"
                            >

                            <div class="form-text" id="statusHelp">
                                User accounts can be activated or deactivated.
                            </div>

                        </div>

                    </div>


                    <div class="modal-footer">

                        <button
                            type="button"
                            class="btn btn-outline-secondary"
                            data-bs-dismiss="modal"
                        >
                            Cancel
                        </button>

                        <button type="submit" class="btn btn-primary">

                            <i class="bi bi-check-lg me-1"></i>
                            Save Changes

                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>


    <!-- =====================================
         MODAL DELETE USER
    ====================================== -->

    <div
        class="modal fade"
        id="modalDeleteUser"
        tabindex="-1"
        aria-hidden="true"
    >

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content">

                <form method="POST" action="users.php">

                    <div class="modal-header">

                        <h5 class="modal-title fw-bold">
                            Delete User
                        </h5>

                        <button
                            type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                        ></button>

                    </div>


                    <div class="modal-body">

                        <input type="hidden" name="action" value="delete">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                        >

                        <input
                            type="hidden"
                            name="user_id"
                            id="deleteUserId"
                        >


                        <div class="text-center py-3">

                            <i
                                class="bi bi-exclamation-triangle text-danger"
                                style="font-size: 48px;"
                            ></i>

                            <h5 class="mt-3">
                                Are you sure?
                            </h5>

                            <p class="text-secondary">
                                You are about to delete
                                <strong id="deleteUserName"></strong>.
                            </p>

                            <p class="text-danger small mb-0">
                                This action cannot be undone.
                            </p>

                        </div>

                    </div>


                    <div class="modal-footer">

                        <button
                            type="button"
                            class="btn btn-outline-secondary"
                            data-bs-dismiss="modal"
                        >
                            Cancel
                        </button>

                        <button type="submit" class="btn btn-danger">

                            <i class="bi bi-trash me-1"></i>
                            Delete User

                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>


    <!-- BOOTSTRAP JAVASCRIPT -->

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>


    <!-- EDIT MODAL DATA -->

    <script>

        const editModal = document.getElementById('modalEditUser');

        const editStatus = document.getElementById('editStatus');

        const editStatusHidden = document.getElementById('editStatusHidden');

        const statusHelp = document.getElementById('statusHelp');


        editModal.addEventListener('show.bs.modal', function (event) {

            const button = event.relatedTarget;

            if (!button) {
                return;
            }

            const userId = button.getAttribute('data-id');

            const userName = button.getAttribute('data-name');

            const username = button.getAttribute('data-username');

            const userRole = button.getAttribute('data-role');

            const userStatus = button.getAttribute('data-status');


            document.getElementById('editUserId').value = userId;

            document.getElementById('editName').value = userName;

            document.getElementById('editUsername').value = username;

            document.getElementById('editRole').value = userRole;


            // Administrator selalu Active.
            if (userRole === 'administrator') {

                editStatus.value = '1';

                editStatus.disabled = true;

                editStatusHidden.value = '1';

                statusHelp.textContent =
                    'Administrator accounts are always Active and cannot be deactivated.';

            } else {

                editStatus.disabled = false;

                editStatus.value = userStatus;

                editStatusHidden.value = userStatus;

                statusHelp.textContent =
                    'User accounts can be activated or deactivated.';

            }

        });


        // Sinkronisasi status ke hidden input.
        editStatus.addEventListener('change', function () {

            editStatusHidden.value = this.value;

        });


        // DELETE MODAL

        const deleteModal = document.getElementById('modalDeleteUser');

        deleteModal.addEventListener('show.bs.modal', function (event) {

            const button = event.relatedTarget;

            if (!button) {
                return;
            }

            document.getElementById('deleteUserId').value =
                button.getAttribute('data-id');

            document.getElementById('deleteUserName').textContent =
                button.getAttribute('data-name');

        });

    </script>


    <!-- REOPEN MODAL WHEN VALIDATION FAILS -->

    <?php if (!empty($errors) && $modalType === 'create'): ?>

        <script>

            document.addEventListener('DOMContentLoaded', function () {

                bootstrap.Modal
                    .getOrCreateInstance(
                        document.getElementById('modalCreateUser')
                    )
                    .show();

            });

        </script>

    <?php elseif (!empty($errors) && $modalType === 'edit'): ?>

        <script>

            document.addEventListener('DOMContentLoaded', function () {

                bootstrap.Modal
                    .getOrCreateInstance(
                        document.getElementById('modalEditUser')
                    )
                    .show();

                const targetRole = <?= json_encode($targetUser['role'] ?? '') ?>;

                const targetStatus = <?= json_encode($editData['is_active']) ?>;

                const statusSelect = document.getElementById('editStatus');

                const statusHidden = document.getElementById('editStatusHidden');

                const statusHelp = document.getElementById('statusHelp');

                if (targetRole === 'administrator') {

                    statusSelect.value = '1';
                    statusSelect.disabled = true;
                    statusHidden.value = '1';

                    statusHelp.textContent =
                        'Administrator accounts are always Active and cannot be deactivated.';

                } else {

                    statusSelect.disabled = false;
                    statusSelect.value = targetStatus;
                    statusHidden.value = targetStatus;

                }

            });

        </script>

    <?php endif; ?>

</body>

</html>
