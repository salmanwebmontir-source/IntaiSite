<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| INTAISITE - MONITORING HISTORY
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
$currentRole = $currentUser['role'] ?? '';

if (!in_array($currentRole, ['administrator', 'user'], true)) {
    http_response_code(403);
    exit('Access denied.');
}

$isAdministrator = $currentRole === 'administrator';
$userName = $currentUser['name'] ?? 'User';
$userInitial = strtoupper(substr($userName, 0, 1));

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function historyEscape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function historyUrl(array $params): string
{
    return 'monitoring-history.php?' . http_build_query($params);
}

function historyStatus(string $status): array
{
    return $status === 'up'
        ? ['Online', 'online']
        : ['Offline', 'offline'];
}

$perPage = 20;
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$page = ($page && $page > 0) ? $page : 1;

$search = trim((string) ($_GET['search'] ?? ''));
$statusFilter = strtolower(trim((string) ($_GET['status'] ?? '')));
$websiteFilter = filter_var($_GET['website_id'] ?? '', FILTER_VALIDATE_INT);
$websiteFilter = ($websiteFilter && $websiteFilter > 0) ? $websiteFilter : null;
$dateFrom = trim((string) ($_GET['date_from'] ?? ''));
$dateTo = trim((string) ($_GET['date_to'] ?? ''));

if (!in_array($statusFilter, ['', 'up', 'down'], true)) {
    $statusFilter = '';
}

$datePattern = '/^\d{4}-\d{2}-\d{2}$/';
if ($dateFrom !== '' && (!preg_match($datePattern, $dateFrom) || !strtotime($dateFrom))) {
    $dateFrom = '';
}
if ($dateTo !== '' && (!preg_match($datePattern, $dateTo) || !strtotime($dateTo))) {
    $dateTo = '';
}
if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
}

$errors = [];
$websites = [];
$logs = [];
$totalRecords = 0;
$totalPages = 1;
$onlineCount = 0;
$offlineCount = 0;

try {
    // Website options are restricted by ownership for regular users.
    $websiteSql = "SELECT id, name, url FROM websites";
    if (!$isAdministrator) {
        $websiteSql .= " WHERE user_id = :user_id";
    }
    $websiteSql .= " ORDER BY name ASC";

    $websiteStmt = $pdo->prepare($websiteSql);
    if (!$isAdministrator) {
        $websiteStmt->bindValue(':user_id', $currentUserId, PDO::PARAM_INT);
    }
    $websiteStmt->execute();
    $websites = $websiteStmt->fetchAll();

    // Build one shared filter for summary and history queries.
    $conditions = [];
    $params = [];

    if (!$isAdministrator) {
        $conditions[] = 'w.user_id = :owner_id';
        $params['owner_id'] = $currentUserId;
    }

    if ($websiteFilter !== null) {
        $conditions[] = 'ml.website_id = :website_id';
        $params['website_id'] = $websiteFilter;
    }

    if ($statusFilter !== '') {
        $conditions[] = 'ml.status = :status';
        $params['status'] = $statusFilter;
    }

    if ($dateFrom !== '') {
        $conditions[] = 'ml.checked_at >= :date_from';
        $params['date_from'] = $dateFrom . ' 00:00:00';
    }

    if ($dateTo !== '') {
        $conditions[] = 'ml.checked_at <= :date_to';
        $params['date_to'] = $dateTo . ' 23:59:59';
    }

    if ($search !== '') {
        $conditions[] = '(w.name LIKE :search_name OR w.url LIKE :search_url OR ml.error_message LIKE :search_error)';
        $params['search_name'] = '%' . $search . '%';
        $params['search_url'] = '%' . $search . '%';
        $params['search_error'] = '%' . $search . '%';
    }

    $whereSql = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

    $summarySql = "
        SELECT
            COUNT(*) AS total,
            COALESCE(SUM(CASE WHEN ml.status = 'up' THEN 1 ELSE 0 END), 0) AS online_count,
            COALESCE(SUM(CASE WHEN ml.status = 'down' THEN 1 ELSE 0 END), 0) AS offline_count
        FROM monitoring_logs ml
        INNER JOIN websites w ON w.id = ml.website_id
        {$whereSql}
    ";
    $summaryStmt = $pdo->prepare($summarySql);
    foreach ($params as $key => $value) {
        $summaryStmt->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $summaryStmt->execute();
    $summary = $summaryStmt->fetch() ?: [];

    $totalRecords = (int) ($summary['total'] ?? 0);
    $onlineCount = (int) ($summary['online_count'] ?? 0);
    $offlineCount = (int) ($summary['offline_count'] ?? 0);

    $totalPages = max(1, (int) ceil($totalRecords / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $historySql = "
        SELECT
            ml.id,
            ml.website_id,
            ml.status,
            ml.http_status_code,
            ml.response_time_ms,
            ml.error_message,
            ml.checked_at,
            w.name AS website_name,
            w.url AS website_url
        FROM monitoring_logs ml
        INNER JOIN websites w ON w.id = ml.website_id
        {$whereSql}
        ORDER BY ml.checked_at DESC, ml.id DESC
        LIMIT :limit OFFSET :offset
    ";

    $historyStmt = $pdo->prepare($historySql);
    foreach ($params as $key => $value) {
        $historyStmt->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $historyStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $historyStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $historyStmt->execute();
    $logs = $historyStmt->fetchAll();

} catch (PDOException $exception) {
    error_log('Monitoring history error: ' . $exception->getMessage());
    http_response_code(500);
    exit('Terjadi kesalahan ketika mengambil riwayat monitoring.');
}

$startRecord = $totalRecords > 0 ? $offset + 1 : 0;
$endRecord = min($offset + $perPage, $totalRecords);

$queryParams = [
    'search' => $search,
    'status' => $statusFilter,
    'website_id' => $websiteFilter ?? '',
    'date_from' => $dateFrom,
    'date_to' => $dateTo
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitoring History | Intaisite</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <link href="assets/css/websites.css" rel="stylesheet">
</head>
<body>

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

    <a href="monitoring-history.php" class="menu-link active">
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
            <div class="user-avatar"><?= historyEscape($userInitial) ?></div>
            <div>
                <div class="small fw-bold"><?= historyEscape($userName) ?></div>
                <div class="website-url"><?= $isAdministrator ? 'Administrator' : 'User' ?></div>
            </div>
        </div>
        <a href="logout.php" class="btn btn-sm btn-outline-danger w-100 mt-3">
            <i class="bi bi-box-arrow-right me-1"></i> Logout
        </a>
    </div>
</aside>

<main class="main">
    <header class="topbar">
        <div>
            <h1 class="page-title">Monitoring History</h1>
            <div class="subtitle">Review website availability and response-time checks.</div>
        </div>
        <div class="top-actions">
            <div class="user-info text-end">
                <div class="small fw-bold"><?= historyEscape($userName) ?></div>
                <div class="website-url"><?= $isAdministrator ? 'Administrator' : 'User' ?></div>
            </div>
            <div class="user-avatar"><?= historyEscape($userInitial) ?></div>
        </div>
    </header>

    <div class="row g-3 mb-4">
        <div class="col-xl-4 col-md-6">
            <div class="stat-card">
                <div class="stat-top"><div class="stat-icon blue"><i class="bi bi-list-ul"></i></div></div>
                <div class="stat-value"><?= number_format($totalRecords) ?></div>
                <div class="stat-title">Total Checks</div>
            </div>
        </div>
        <div class="col-xl-4 col-md-6">
            <div class="stat-card">
                <div class="stat-top"><div class="stat-icon green"><i class="bi bi-check-circle"></i></div></div>
                <div class="stat-value"><?= number_format($onlineCount) ?></div>
                <div class="stat-title">Successful Checks</div>
            </div>
        </div>
        <div class="col-xl-4 col-md-6">
            <div class="stat-card">
                <div class="stat-top"><div class="stat-icon red"><i class="bi bi-x-circle"></i></div></div>
                <div class="stat-value"><?= number_format($offlineCount) ?></div>
                <div class="stat-title">Failed Checks</div>
            </div>
        </div>
    </div>

    <section class="panel">
        <div class="mb-4">
            <div class="panel-title">Monitoring Records</div>
            <div class="panel-subtitle">History is recorded automatically by the monitoring engine.</div>
        </div>

        <form method="GET" action="monitoring-history.php" class="mb-4">
            <div class="row g-3 align-items-end">
                <div class="col-xl-3 col-md-6">
                    <label class="form-label">Search</label>
                    <input type="search" name="search" class="form-control"
                           placeholder="Website, URL, or error..."
                           value="<?= historyEscape($search) ?>">
                </div>
                <div class="col-xl-2 col-md-6">
                    <label class="form-label">Website</label>
                    <select name="website_id" class="form-select">
                        <option value="">All websites</option>
                        <?php foreach ($websites as $website): ?>
                            <option value="<?= (int) $website['id'] ?>"
                                <?= $websiteFilter === (int) $website['id'] ? 'selected' : '' ?>>
                                <?= historyEscape($website['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-xl-2 col-md-6">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="">All statuses</option>
                        <option value="up" <?= $statusFilter === 'up' ? 'selected' : '' ?>>Online</option>
                        <option value="down" <?= $statusFilter === 'down' ? 'selected' : '' ?>>Offline</option>
                    </select>
                </div>
                <div class="col-xl-2 col-md-6">
                    <label class="form-label">From</label>
                    <input type="date" name="date_from" class="form-control" value="<?= historyEscape($dateFrom) ?>">
                </div>
                <div class="col-xl-2 col-md-6">
                    <label class="form-label">To</label>
                    <input type="date" name="date_to" class="form-control" value="<?= historyEscape($dateTo) ?>">
                </div>
                <div class="col-xl-1 col-md-6 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1" title="Filter">
                        <i class="bi bi-search"></i>
                    </button>
                </div>
                <div class="col-12">
                    <a href="monitoring-history.php" class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Filter
                    </a>
                </div>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                    <tr>
                        <th>Checked At</th>
                        <th>Website</th>
                        <th>Status</th>
                        <th>HTTP Code</th>
                        <th>Response</th>
                        <th>Error Message</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$logs): ?>
                    <tr>
                        <td colspan="6" class="text-center py-5">
                            <i class="bi bi-clock-history fs-2 text-secondary"></i>
                            <div class="mt-2">No monitoring records found.</div>
                            <div class="website-url mt-1">Records will appear after the monitoring engine checks a website.</div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <?php [$statusLabel, $statusClass] = historyStatus($log['status']); ?>
                        <tr>
                            <td class="website-url">
                                <?= historyEscape(date('d/m/Y H:i:s', strtotime($log['checked_at']))) ?>
                            </td>
                            <td>
                                <div class="website-name"><?= historyEscape($log['website_name']) ?></div>
                                <a class="website-url" href="<?= historyEscape($log['website_url']) ?>"
                                   target="_blank" rel="noopener noreferrer">
                                    <?= historyEscape($log['website_url']) ?>
                                    <i class="bi bi-box-arrow-up-right ms-1"></i>
                                </a>
                            </td>
                            <td>
                                <span class="website-status <?= historyEscape($statusClass) ?>">
                                    <span class="status-dot"></span><?= historyEscape($statusLabel) ?>
                                </span>
                            </td>
                            <td>
                                <?= $log['http_status_code'] !== null
                                    ? (int) $log['http_status_code']
                                    : '<span class="text-secondary">-</span>' ?>
                            </td>
                            <td>
                                <?= $log['response_time_ms'] !== null
                                    ? number_format((int) $log['response_time_ms']) . ' ms'
                                    : '<span class="text-secondary">-</span>' ?>
                            </td>
                            <td style="min-width:220px; max-width:360px; white-space:normal;">
                                <?php if (!empty($log['error_message'])): ?>
                                    <span class="text-danger small"><?= historyEscape($log['error_message']) ?></span>
                                <?php else: ?>
                                    <span class="text-secondary">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mt-4">
            <div class="website-url">
                Showing <strong><?= $startRecord ?></strong> to
                <strong><?= $endRecord ?></strong> of
                <strong><?= number_format($totalRecords) ?></strong> records
            </div>

            <?php if ($totalPages > 1): ?>
                <nav aria-label="Monitoring history pagination">
                    <ul class="pagination mb-0">
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link"
                               href="<?= $page > 1 ? historyEscape(historyUrl($queryParams + ['page' => $page - 1])) : '#' ?>">
                                <i class="bi bi-chevron-left"></i>
                            </a>
                        </li>
                        <?php
                        $firstPage = max(1, $page - 2);
                        $lastPage = min($totalPages, $page + 2);
                        ?>
                        <?php for ($pageNumber = $firstPage; $pageNumber <= $lastPage; $pageNumber++): ?>
                            <li class="page-item <?= $pageNumber === $page ? 'active' : '' ?>">
                                <a class="page-link"
                                   href="<?= historyEscape(historyUrl($queryParams + ['page' => $pageNumber])) ?>">
                                    <?= $pageNumber ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link"
                               href="<?= $page < $totalPages ? historyEscape(historyUrl($queryParams + ['page' => $page + 1])) : '#' ?>">
                                <i class="bi bi-chevron-right"></i>
                            </a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        </div>
    </section>

    <footer class="text-center mt-4 py-3">
        <div class="website-url">&copy; <?= date('Y') ?> Intaisite. Website Monitoring System.</div>
    </footer>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
