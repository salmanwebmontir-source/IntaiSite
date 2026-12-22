<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| INTAISITE - WEBSITES MANAGEMENT
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../app/auth/auth.php';
require_once __DIR__ . '/../app/config/database.php';

$currentUser = current_user();

if (!$currentUser) {
    header('Location: login.php');
    exit;
}

$currentUserId = (int) $currentUser['id'];
$currentRole = $currentUser['role'];

if (!in_array($currentRole, ['administrator', 'user'], true)) {
    http_response_code(403);
    exit('Access denied.');
}

$isAdministrator = $currentRole === 'administrator';

$userName = $currentUser['name'] ?? 'User';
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
| CONFIGURATION
|--------------------------------------------------------------------------
*/

$perPage = 10;

$allowedIntervals = [1, 5, 10, 15, 30, 60];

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

$editWebsiteId = 0;

$createData = [
    'name' => '',
    'url' => '',
    'check_interval' => '5'
];

$editData = [
    'name' => '',
    'url' => '',
    'check_interval' => '5'
];

$targetWebsite = null;


/*
|--------------------------------------------------------------------------
| HELPER: ESCAPE HTML
|--------------------------------------------------------------------------
*/

function e(mixed $value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}


/*
|--------------------------------------------------------------------------
| HELPER: WEBSITE URL VALIDATION
|--------------------------------------------------------------------------
*/

function validateWebsiteUrl(string $url): bool
{
    if (
        strlen($url) > 255 ||
        !filter_var($url, FILTER_VALIDATE_URL)
    ) {
        return false;
    }

    $parts = parse_url($url);

    if (!$parts || empty($parts['host'])) {
        return false;
    }

    $scheme = strtolower($parts['scheme'] ?? '');

    if (!in_array($scheme, ['http', 'https'], true)) {
        return false;
    }

    return true;
}


/*
|--------------------------------------------------------------------------
| HELPER: WEBSITE OWNERSHIP
|--------------------------------------------------------------------------
*/

function getWebsiteById(
    PDO $pdo,
    int $websiteId,
    bool $isAdministrator,
    int $currentUserId
): ?array {

    $sql = "
        SELECT *
        FROM websites
        WHERE id = :id
    ";

    if (!$isAdministrator) {
        $sql .= " AND user_id = :user_id";
    }

    $sql .= " LIMIT 1";

    $stmt = $pdo->prepare($sql);

    $stmt->bindValue(':id', $websiteId, PDO::PARAM_INT);

    if (!$isAdministrator) {
        $stmt->bindValue(':user_id', $currentUserId, PDO::PARAM_INT);
    }

    $stmt->execute();

    $result = $stmt->fetch();

    return $result ?: null;
}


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
        | CREATE WEBSITE
        |--------------------------------------------------------------------------
        */

        $modalType = 'create';

        $createData['name'] = trim($_POST['name'] ?? '');
        $createData['url'] = trim($_POST['url'] ?? '');
        $createData['check_interval'] = $_POST['check_interval'] ?? '5';

        $interval = filter_var(
            $createData['check_interval'],
            FILTER_VALIDATE_INT
        );


        if ($createData['name'] === '') {

            $errors[] = 'Website name wajib diisi.';

        } elseif (mb_strlen($createData['name']) > 100) {

            $errors[] = 'Website name maksimal 100 karakter.';

        }


        if ($createData['url'] === '') {

            $errors[] = 'Website URL wajib diisi.';

        } elseif (!validateWebsiteUrl($createData['url'])) {

            $errors[] = 'URL tidak valid. Gunakan alamat HTTP atau HTTPS.';

        }


        if (
            !$interval ||
            !in_array($interval, $allowedIntervals, true)
        ) {

            $errors[] = 'Check interval tidak valid.';

        }


        if (empty($errors)) {

            try {

                $stmt = $pdo->prepare("
                    INSERT INTO websites (
                        user_id,
                        name,
                        url,
                        check_interval
                    ) VALUES (
                        :user_id,
                        :name,
                        :url,
                        :check_interval
                    )
                ");

                $stmt->execute([
                    'user_id' => $currentUserId,
                    'name' => $createData['name'],
                    'url' => $createData['url'],
                    'check_interval' => $interval
                ]);

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                $_SESSION['website_success'] =
                    'Website berhasil ditambahkan.';

                header('Location: websites.php');
                exit;

            } catch (PDOException $exception) {

                error_log(
                    'Create website error: ' . $exception->getMessage()
                );

                $errors[] = 'Terjadi kesalahan saat menyimpan website.';

            }

        }


    } elseif ($action === 'edit') {

        /*
        |--------------------------------------------------------------------------
        | EDIT WEBSITE
        |--------------------------------------------------------------------------
        */

        $modalType = 'edit';

        $editWebsiteId = filter_var(
            $_POST['website_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $editData['name'] = trim($_POST['name'] ?? '');
        $editData['url'] = trim($_POST['url'] ?? '');
        $editData['check_interval'] = $_POST['check_interval'] ?? '';

        $interval = filter_var(
            $editData['check_interval'],
            FILTER_VALIDATE_INT
        );


        if (!$editWebsiteId || $editWebsiteId < 1) {

            $errors[] = 'ID website tidak valid.';

        } else {

            $targetWebsite = getWebsiteById(
                $pdo,
                $editWebsiteId,
                $isAdministrator,
                $currentUserId
            );

            if (!$targetWebsite) {
                $errors[] = 'Website tidak ditemukan atau Anda tidak memiliki akses.';
            }

        }


        if ($editData['name'] === '') {

            $errors[] = 'Website name wajib diisi.';

        } elseif (mb_strlen($editData['name']) > 100) {

            $errors[] = 'Website name maksimal 100 karakter.';

        }


        if ($editData['url'] === '') {

            $errors[] = 'Website URL wajib diisi.';

        } elseif (!validateWebsiteUrl($editData['url'])) {

            $errors[] = 'URL tidak valid. Gunakan alamat HTTP atau HTTPS.';

        }


        if (
            !$interval ||
            !in_array($interval, $allowedIntervals, true)
        ) {

            $errors[] = 'Check interval tidak valid.';

        }


        if (empty($errors)) {

            try {

                // Ambil data lama untuk mengetahui apakah alamat URL berubah.
                $existingWebsite = getWebsiteById(
                    $pdo,
                    $editWebsiteId,
                    $isAdministrator,
                    $currentUserId
                );

                if (!$existingWebsite) {
                    throw new RuntimeException('Website tidak ditemukan atau Anda tidak memiliki akses.');
                }

                $urlChanged = rtrim((string) $existingWebsite['url'], '/') !==
                    rtrim($editData['url'], '/');

                $pdo->beginTransaction();

                // Jika URL berubah, hasil monitoring lama tidak lagi mewakili
                // alamat baru. Hapus log lama dan jadwalkan pemeriksaan segera.
                if ($urlChanged) {
                    $deleteOldLogs = $pdo->prepare("
                        DELETE FROM monitoring_logs
                        WHERE website_id = :website_id
                    ");
                    $deleteOldLogs->execute([
                        'website_id' => $editWebsiteId
                    ]);

                    $sql = "
                        UPDATE websites
                        SET
                            name = :name,
                            url = :url,
                            check_interval = :check_interval,
                            current_status = 'unknown',
                            last_checked_at = NULL
                        WHERE id = :id
                    ";
                } else {
                    $sql = "
                        UPDATE websites
                        SET
                            name = :name,
                            url = :url,
                            check_interval = :check_interval
                        WHERE id = :id
                    ";
                }

                if (!$isAdministrator) {
                    $sql .= " AND user_id = :user_id";
                }

                $stmt = $pdo->prepare($sql);
                $stmt->bindValue(':name', $editData['name']);
                $stmt->bindValue(':url', $editData['url']);
                $stmt->bindValue(':check_interval', $interval, PDO::PARAM_INT);
                $stmt->bindValue(':id', $editWebsiteId, PDO::PARAM_INT);

                if (!$isAdministrator) {
                    $stmt->bindValue(':user_id', $currentUserId, PDO::PARAM_INT);
                }

                $stmt->execute();

                if ($stmt->rowCount() === 0) {
                    $check = getWebsiteById(
                        $pdo,
                        $editWebsiteId,
                        $isAdministrator,
                        $currentUserId
                    );

                    if (!$check) {
                        throw new RuntimeException('Website tidak ditemukan.');
                    }
                }

                $pdo->commit();

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                $_SESSION['website_success'] = $urlChanged
                    ? 'Website berhasil diperbarui. Alamat baru akan segera diperiksa oleh Monitoring Engine.'
                    : 'Website berhasil diperbarui.';

                header('Location: websites.php');
                exit;

            } catch (Throwable $exception) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log(
                    'Update website error: ' . $exception->getMessage()
                );

                $errors[] = 'Terjadi kesalahan saat memperbarui website.';

            }

        }


    } elseif ($action === 'delete') {

        /*
        |--------------------------------------------------------------------------
        | DELETE WEBSITE
        |--------------------------------------------------------------------------
        */

        $websiteId = filter_var(
            $_POST['website_id'] ?? null,
            FILTER_VALIDATE_INT
        );


        if (!$websiteId || $websiteId < 1) {

            $errors[] = 'ID website tidak valid.';

        } else {

            try {

                $pdo->beginTransaction();

                $targetWebsite = getWebsiteById(
                    $pdo,
                    $websiteId,
                    $isAdministrator,
                    $currentUserId
                );


                if (!$targetWebsite) {

                    $pdo->rollBack();

                    $errors[] =
                        'Website tidak ditemukan atau Anda tidak memiliki akses.';

                } else {

                    // Hapus riwayat monitoring website.
                    $deleteLogs = $pdo->prepare("
                        DELETE FROM monitoring_logs
                        WHERE website_id = :website_id
                    ");

                    $deleteLogs->execute([
                        'website_id' => $websiteId
                    ]);


                    // Hapus website sesuai kepemilikan.
                    $sql = "
                        DELETE FROM websites
                        WHERE id = :id
                    ";

                    if (!$isAdministrator) {
                        $sql .= " AND user_id = :user_id";
                    }

                    $deleteWebsite = $pdo->prepare($sql);

                    $deleteWebsite->bindValue(
                        ':id',
                        $websiteId,
                        PDO::PARAM_INT
                    );

                    if (!$isAdministrator) {
                        $deleteWebsite->bindValue(
                            ':user_id',
                            $currentUserId,
                            PDO::PARAM_INT
                        );
                    }

                    $deleteWebsite->execute();

                    if ($deleteWebsite->rowCount() !== 1) {
                        throw new RuntimeException('Gagal menghapus website.');
                    }

                    $pdo->commit();

                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    $_SESSION['website_success'] =
                        'Website berhasil dihapus.';

                    header('Location: websites.php');
                    exit;

                }

            } catch (Throwable $exception) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log(
                    'Delete website error: ' . $exception->getMessage()
                );

                $errors[] = 'Terjadi kesalahan saat menghapus website.';

            }

        }

        $modalType = 'delete';

    } else {

        $errors[] = 'Jenis permintaan tidak dikenal.';

    }

}


/*
|--------------------------------------------------------------------------
| SUCCESS MESSAGE
|--------------------------------------------------------------------------
*/

if (isset($_SESSION['website_success'])) {

    $success = $_SESSION['website_success'];

    unset($_SESSION['website_success']);

}


/*
|--------------------------------------------------------------------------
| BASE QUERY FILTER
|--------------------------------------------------------------------------
*/

$whereConditions = [];
$params = [];

if (!$isAdministrator) {

    $whereConditions[] = 'w.user_id = :user_id';

    $params['user_id'] = $currentUserId;

}

if ($search !== '') {

    $whereConditions[] = '(
        w.name LIKE :search_name
        OR w.url LIKE :search_url
    )';

    $params['search_name'] = '%' . $search . '%';
    $params['search_url'] = '%' . $search . '%';

}

$whereSql = '';

if (!empty($whereConditions)) {
    $whereSql = 'WHERE ' . implode(' AND ', $whereConditions);
}


/*
|--------------------------------------------------------------------------
| GET WEBSITE DATA
|--------------------------------------------------------------------------
*/

try {

    /*
    |--------------------------------------------------------------------------
    | TOTAL WEBSITES
    |--------------------------------------------------------------------------
    */

    $countSql = "
        SELECT COUNT(*)
        FROM websites w
        {$whereSql}
    ";

    $countStmt = $pdo->prepare($countSql);

    foreach ($params as $key => $value) {

        $countStmt->bindValue(
            ':' . $key,
            $value,
            is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR
        );

    }

    $countStmt->execute();

    $totalFiltered = (int) $countStmt->fetchColumn();


    /*
    |--------------------------------------------------------------------------
    | TOTAL PAGES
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
    | FETCH WEBSITES
    |--------------------------------------------------------------------------
    */

    $sql = "
        SELECT
            w.id,
            w.user_id,
            w.name,
            w.url,
            w.check_interval,
            w.current_status,
            w.last_checked_at,
            w.created_at,
            u.name AS owner_name,
            (
                SELECT ml.response_time_ms
                FROM monitoring_logs ml
                WHERE ml.website_id = w.id
                ORDER BY ml.checked_at DESC
                LIMIT 1
            ) AS latest_response_time,
            COALESCE(stats.total_checks, 0) AS total_checks_24h,
            COALESCE(stats.successful_checks, 0) AS successful_checks_24h
        FROM websites w
        INNER JOIN users u ON u.id = w.user_id
        LEFT JOIN (
            SELECT
                website_id,
                COUNT(*) AS total_checks,
                SUM(CASE WHEN status = 'up' THEN 1 ELSE 0 END) AS successful_checks
            FROM monitoring_logs
            WHERE checked_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            GROUP BY website_id
        ) stats ON stats.website_id = w.id
        {$whereSql}
        ORDER BY w.id DESC
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {

        $stmt->bindValue(
            ':' . $key,
            $value,
            is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR
        );

    }

    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

    $stmt->execute();

    $websites = $stmt->fetchAll();


    /*
    |--------------------------------------------------------------------------
    | SUMMARY
    |--------------------------------------------------------------------------
    */

    $summarySql = "
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN w.current_status = 'up' THEN 1 ELSE 0 END) AS online,
            SUM(CASE WHEN w.current_status = 'down' THEN 1 ELSE 0 END) AS offline
        FROM websites w
    ";

    if (!$isAdministrator) {

        $summarySql .= " WHERE w.user_id = :user_id";

    }

    $summaryStmt = $pdo->prepare($summarySql);

    if (!$isAdministrator) {

        $summaryStmt->bindValue(
            ':user_id',
            $currentUserId,
            PDO::PARAM_INT
        );

    }

    $summaryStmt->execute();

    $summary = $summaryStmt->fetch();


    $totalWebsites = (int) ($summary['total'] ?? 0);
    $onlineWebsites = (int) ($summary['online'] ?? 0);
    $offlineWebsites = (int) ($summary['offline'] ?? 0);


} catch (PDOException $exception) {

    error_log(
        'Website list error: ' . $exception->getMessage()
    );

    http_response_code(500);

    exit('Terjadi kesalahan ketika mengambil data website.');

}


/*
|--------------------------------------------------------------------------
| PAGINATION HELPER
|--------------------------------------------------------------------------
*/

function websitePaginationUrl(int $page, string $search): string
{
    $params = [
        'page' => $page
    ];

    if ($search !== '') {
        $params['search'] = $search;
    }

    return 'websites.php?' . http_build_query($params);
}


$startRecord = $totalFiltered > 0
    ? $offset + 1
    : 0;

$endRecord = min(
    $offset + $perPage,
    $totalFiltered
);


/*
|--------------------------------------------------------------------------
| STATUS LABEL
|--------------------------------------------------------------------------
*/

function websiteStatus(string|null $status): array
{
    $status = strtolower(trim($status ?? ''));

    // Nilai status dari Monitoring Engine:
    // unknown = belum pernah diperiksa, up = online, down = offline.
    if ($status === 'up') {
        return ['Online', 'online'];
    }

    if ($status === 'down') {
        return ['Offline', 'offline'];
    }

    return ['Pending', 'pending'];
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Websites Management | Intaisite</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        rel="stylesheet"
    >

    <link href="assets/css/style.css" rel="stylesheet">

    <link href="assets/css/websites.css" rel="stylesheet">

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

        <a href="websites.php" class="menu-link active">
            <i class="bi bi-globe2"></i>
            <span class="menu-text">Websites</span>
        </a>

        <a href="monitoring-history.php" class="menu-link">
            <i class="bi bi-clock-history"></i>
            <span class="menu-text">Monitoring History</span>
        </a>

        <?php if ($isAdministrator): ?>

            <div class="menu-label mt-4">SYSTEM</div>

            <a href="users.php" class="menu-link">
                <i class="bi bi-people"></i>
                <span class="menu-text">Users Management</span>
            </a>

           
        <?php endif; ?>


        <div class="sidebar-bottom">

            <div class="d-flex align-items-center gap-2">

                <div class="user-avatar">
                    <?= e($userInitial) ?>
                </div>

                <div>

                    <div class="small fw-bold">
                        <?= e($userName) ?>
                    </div>

                    <div class="website-url">
                        <?= $isAdministrator ? 'Administrator' : 'User' ?>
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
                    Websites
                </h1>

                <div class="subtitle">
                    Manage and monitor your registered websites.
                </div>

            </div>

            <div class="top-actions">

                <div class="user-info text-end">

                    <div class="small fw-bold">
                        <?= e($userName) ?>
                    </div>

                    <div class="website-url">
                        <?= $isAdministrator ? 'Administrator' : 'User' ?>
                    </div>

                </div>

                <div class="user-avatar">
                    <?= e($userInitial) ?>
                </div>

            </div>

        </header>


        <!-- SUMMARY CARDS -->

        <div class="row g-3 mb-4">

            <div class="col-xl-4 col-md-6">

                <div class="stat-card">

                    <div class="stat-top">
                        <div class="stat-icon blue">
                            <i class="bi bi-globe2"></i>
                        </div>
                    </div>

                    <div class="stat-value">
                        <?= number_format($totalWebsites) ?>
                    </div>

                    <div class="stat-title">
                        Total Websites
                    </div>

                </div>

            </div>


            <div class="col-xl-4 col-md-6">

                <div class="stat-card">

                    <div class="stat-top">
                        <div class="stat-icon green">
                            <i class="bi bi-check-circle"></i>
                        </div>
                    </div>

                    <div class="stat-value">
                        <?= number_format($onlineWebsites) ?>
                    </div>

                    <div class="stat-title">
                        Online Websites
                    </div>

                </div>

            </div>


            <div class="col-xl-4 col-md-6">

                <div class="stat-card">

                    <div class="stat-top">
                        <div class="stat-icon red">
                            <i class="bi bi-x-circle"></i>
                        </div>
                    </div>

                    <div class="stat-value">
                        <?= number_format($offlineWebsites) ?>
                    </div>

                    <div class="stat-title">
                        Offline Websites
                    </div>

                </div>

            </div>

        </div>


        <!-- WEBSITE MANAGEMENT -->

        <div class="panel">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

                <div>

                    <div class="panel-title">
                        Website Management
                    </div>

                    <div class="panel-subtitle">
                        Manage your website monitoring targets.
                    </div>

                </div>

                <button
                    type="button"
                    class="btn btn-primary"
                    data-bs-toggle="modal"
                    data-bs-target="#modalCreateWebsite"
                >
                    <i class="bi bi-plus-lg me-1"></i>
                    Add Website
                </button>

            </div>


            <!-- SUCCESS -->

            <?php if ($success !== ''): ?>

                <div class="alert alert-success alert-dismissible fade show">

                    <i class="bi bi-check-circle me-2"></i>

                    <?= e($success) ?>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="alert"
                    ></button>

                </div>

            <?php endif; ?>


            <!-- ERRORS -->

            <?php if (!empty($errors)): ?>

                <div class="alert alert-danger alert-dismissible fade show">

                    <div class="fw-bold mb-2">
                        <i class="bi bi-exclamation-circle me-2"></i>
                        Please check the following:
                    </div>

                    <ul class="mb-0">

                        <?php foreach ($errors as $error): ?>

                            <li><?= e($error) ?></li>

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

            <form method="GET" action="websites.php" class="mb-4">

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
                                placeholder="Search website name or URL..."
                                value="<?= e($search) ?>"
                            >

                        </div>

                    </div>

                    <div class="col-auto">

                        <button type="submit" class="btn btn-primary">
                            Search
                        </button>

                        <a href="websites.php" class="btn btn-outline-secondary">
                            Reset
                        </a>

                    </div>

                </div>

            </form>


            <!-- WEBSITE TABLE -->

            <div class="table-responsive">

                <table class="table align-middle">

                    <thead>

                        <tr>

                            <th>ID</th>
                            <th>Website</th>

                            <?php if ($isAdministrator): ?>
                                <th>Owner</th>
                            <?php endif; ?>

                            <th>Check Interval</th>
                            <th>Status</th>
                            <th>Response</th>
                            <th>Uptime (24h)</th>
                            <th>Last Checked</th>
                            <th>Actions</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php if (empty($websites)): ?>

                            <tr>

                                <td
                                    colspan="<?= $isAdministrator ? 9 : 8 ?>"
                                    class="text-center py-5"
                                >

                                    <i class="bi bi-globe fs-2 text-secondary"></i>

                                    <div class="mt-2">
                                        No websites found.
                                    </div>

                                    <div class="website-url mt-1">
                                        Add a website to start monitoring.
                                    </div>

                                </td>

                            </tr>

                        <?php else: ?>

                            <?php foreach ($websites as $website): ?>

                                <?php
                                    [$statusLabel, $statusClass] =
                                        websiteStatus($website['current_status']);
                                ?>

                                <tr>

                                    <td>
                                        #<?= (int) $website['id'] ?>
                                    </td>

                                    <td>

                                        <div class="website-name">
                                            <?= e($website['name']) ?>
                                        </div>

                                        <a
                                            href="<?= e($website['url']) ?>"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="website-url"
                                        >
                                            <?= e($website['url']) ?>
                                            <i class="bi bi-box-arrow-up-right ms-1"></i>
                                        </a>

                                    </td>


                                    <?php if ($isAdministrator): ?>

                                        <td>
                                            <?= e($website['owner_name']) ?>
                                        </td>

                                    <?php endif; ?>


                                    <td>

                                        <span class="interval-badge">
                                            <i class="bi bi-clock"></i>
                                            <?= (int) $website['check_interval'] ?> min
                                        </span>

                                    </td>


                                    <td>

                                        <span class="status <?= e($statusClass) ?>">

                                            <span class="status-dot"></span>

                                            <?= e($statusLabel) ?>

                                        </span>

                                    </td>


                                    <td>
                                        <?php if ($website['latest_response_time'] !== null): ?>
                                            <span class="fw-semibold">
                                                <?= number_format((float) $website['latest_response_time'], 0) ?> ms
                                            </span>
                                        <?php else: ?>
                                            <span class="text-secondary">-</span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?php
                                            $totalChecks24h = (int) $website['total_checks_24h'];
                                            $successfulChecks24h = (int) $website['successful_checks_24h'];
                                            $uptime24h = $totalChecks24h > 0
                                                ? ($successfulChecks24h / $totalChecks24h) * 100
                                                : null;
                                        ?>

                                        <?php if ($website['current_status'] === 'up' && $uptime24h !== null): ?>
                                            <span class="fw-semibold <?= $uptime24h >= 99 ? 'text-success' : ($uptime24h >= 95 ? 'text-warning' : 'text-danger') ?>">
                                                <?= number_format($uptime24h, 2) ?>%
                                            </span>
                                            <div class="website-url small">
                                                <?= $successfulChecks24h ?> / <?= $totalChecks24h ?> checks
                                            </div>
                                        <?php else: ?>
                                            <span class="text-secondary">-</span>
                                        <?php endif; ?>
                                    </td>

                                    <td class="website-url">

                                        <?php if ($website['last_checked_at']): ?>

                                            <?= e(date(
                                                'd/m/Y H:i:s',
                                                strtotime($website['last_checked_at'])
                                            )) ?>

                                        <?php else: ?>

                                            Never checked

                                        <?php endif; ?>

                                    </td>


                                    <td>

                                        <div class="d-flex gap-2">

                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-primary"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalEditWebsite"
                                                data-id="<?= (int) $website['id'] ?>"
                                                data-name="<?= e($website['name']) ?>"
                                                data-url="<?= e($website['url']) ?>"
                                                data-interval="<?= (int) $website['check_interval'] ?>"
                                            >
                                                <i class="bi bi-pencil-square"></i>
                                                Edit
                                            </button>


                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-danger"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalDeleteWebsite"
                                                data-id="<?= (int) $website['id'] ?>"
                                                data-name="<?= e($website['name']) ?>"
                                            >
                                                <i class="bi bi-trash"></i>
                                                Delete
                                            </button>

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
                    websites

                </div>


                <?php if ($totalPages > 1): ?>

                    <nav aria-label="Website pagination">

                        <ul class="pagination">

                            <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">

                                <a
                                    class="page-link"
                                    href="<?= $currentPage > 1
                                        ? e(websitePaginationUrl($currentPage - 1, $search))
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
                                        href="<?= e(websitePaginationUrl(1, $search)) ?>"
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


                            <?php for ($page = $startPage; $page <= $endPage; $page++): ?>

                                <li class="page-item <?= $page === $currentPage ? 'active' : '' ?>">

                                    <a
                                        class="page-link"
                                        href="<?= e(websitePaginationUrl($page, $search)) ?>"
                                    >
                                        <?= $page ?>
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
                                        href="<?= e(websitePaginationUrl($totalPages, $search)) ?>"
                                    >
                                        <?= $totalPages ?>
                                    </a>

                                </li>

                            <?php endif; ?>


                            <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">

                                <a
                                    class="page-link"
                                    href="<?= $currentPage < $totalPages
                                        ? e(websitePaginationUrl($currentPage + 1, $search))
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
         MODAL ADD WEBSITE
    ====================================== -->

    <div
        class="modal fade"
        id="modalCreateWebsite"
        tabindex="-1"
        aria-hidden="true"
    >

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content">

                <form method="POST" action="websites.php">

                    <div class="modal-header">

                        <div>

                            <h5 class="modal-title fw-bold">
                                Add Website
                            </h5>

                            <div class="text-secondary small">
                                Register a new website to monitor.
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
                            value="<?= e($_SESSION['csrf_token']) ?>"
                        >


                        <div class="mb-3">

                            <label class="form-label">
                                Website Name <span class="text-danger">*</span>
                            </label>

                            <input
                                type="text"
                                name="name"
                                class="form-control"
                                placeholder="Example: My Company Website"
                                maxlength="100"
                                value="<?= e($createData['name']) ?>"
                                required
                            >

                        </div>


                        <div class="mb-3">

                            <label class="form-label">
                                Website URL <span class="text-danger">*</span>
                            </label>

                            <input
                                type="url"
                                name="url"
                                class="form-control"
                                placeholder="https://example.com"
                                maxlength="255"
                                value="<?= e($createData['url']) ?>"
                                required
                            >

                            <div class="form-text">
                                Enter a valid HTTP or HTTPS address.
                            </div>

                        </div>


                        <div class="mb-3">

                            <label class="form-label">
                                Check Interval <span class="text-danger">*</span>
                            </label>

                            <select
                                name="check_interval"
                                class="form-select"
                                required
                            >

                                <?php foreach ($allowedIntervals as $interval): ?>

                                    <option
                                        value="<?= $interval ?>"
                                        <?= (string) $interval === $createData['check_interval'] ? 'selected' : '' ?>
                                    >
                                        Every <?= $interval ?> minute<?= $interval > 1 ? 's' : '' ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                            <div class="form-text">
                                How often the monitoring system should check this website.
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

                            <i class="bi bi-plus-lg me-1"></i>
                            Add Website

                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>


    <!-- =====================================
         MODAL EDIT WEBSITE
    ====================================== -->

    <div
        class="modal fade"
        id="modalEditWebsite"
        tabindex="-1"
        aria-hidden="true"
    >

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content">

                <form method="POST" action="websites.php">

                    <div class="modal-header">

                        <div>

                            <h5 class="modal-title fw-bold">
                                Edit Website
                            </h5>

                            <div class="text-secondary small">
                                Update website information.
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
                            value="<?= e($_SESSION['csrf_token']) ?>"
                        >

                        <input
                            type="hidden"
                            name="website_id"
                            id="editWebsiteId"
                            value="<?= $modalType === 'edit' ? (int) $editWebsiteId : '' ?>"
                        >


                        <div class="mb-3">

                            <label class="form-label">
                                Website Name <span class="text-danger">*</span>
                            </label>

                            <input
                                type="text"
                                name="name"
                                id="editWebsiteName"
                                class="form-control"
                                maxlength="100"
                                value="<?= $modalType === 'edit' ? e($editData['name']) : '' ?>"
                                required
                            >

                        </div>


                        <div class="mb-3">

                            <label class="form-label">
                                Website URL <span class="text-danger">*</span>
                            </label>

                            <input
                                type="url"
                                name="url"
                                id="editWebsiteUrl"
                                class="form-control"
                                maxlength="255"
                                value="<?= $modalType === 'edit' ? e($editData['url']) : '' ?>"
                                required
                            >

                        </div>


                        <div class="mb-3">

                            <label class="form-label">
                                Check Interval <span class="text-danger">*</span>
                            </label>

                            <select
                                name="check_interval"
                                id="editWebsiteInterval"
                                class="form-select"
                                required
                            >

                                <?php foreach ($allowedIntervals as $interval): ?>

                                    <option
                                        value="<?= $interval ?>"
                                        <?= $modalType === 'edit' && $editData['check_interval'] === (string) $interval ? 'selected' : '' ?>
                                    >
                                        Every <?= $interval ?> minute<?= $interval > 1 ? 's' : '' ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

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
         MODAL DELETE WEBSITE
    ====================================== -->

    <div
        class="modal fade"
        id="modalDeleteWebsite"
        tabindex="-1"
        aria-hidden="true"
    >

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content">

                <form method="POST" action="websites.php">

                    <div class="modal-header">

                        <h5 class="modal-title fw-bold">
                            Delete Website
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
                            value="<?= e($_SESSION['csrf_token']) ?>"
                        >

                        <input
                            type="hidden"
                            name="website_id"
                            id="deleteWebsiteId"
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
                                <strong id="deleteWebsiteName"></strong>.
                            </p>

                            <p class="text-danger small mb-0">
                                The website and its monitoring history will be deleted permanently.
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
                            Delete Website

                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>


    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <script src="assets/js/website.js"></script>


    <!-- REOPEN MODAL AFTER VALIDATION ERROR -->

    <?php if (!empty($errors) && $modalType === 'create'): ?>

        <script>
            document.addEventListener('DOMContentLoaded', function () {

                bootstrap.Modal
                    .getOrCreateInstance(
                        document.getElementById('modalCreateWebsite')
                    )
                    .show();

            });
        </script>

    <?php elseif (!empty($errors) && $modalType === 'edit'): ?>

        <script>
            document.addEventListener('DOMContentLoaded', function () {

                bootstrap.Modal
                    .getOrCreateInstance(
                        document.getElementById('modalEditWebsite')
                    )
                    .show();

            });
        </script>

    <?php endif; ?>

</body>

</html>
