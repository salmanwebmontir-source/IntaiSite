<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| INTAISITE - DASHBOARD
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

date_default_timezone_set('Asia/Jakarta');

function dashboardEscape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function dashboardTimeAgo(?string $datetime): string
{
    if (!$datetime) {
        return 'Never checked';
    }

    $timestamp = strtotime($datetime);

    if ($timestamp === false) {
        return 'Unknown';
    }

    $seconds = max(0, time() - $timestamp);

    if ($seconds < 60) {
        return 'Just now';
    }

    if ($seconds < 3600) {
        $minutes = (int) floor($seconds / 60);
        return $minutes . ' minute' . ($minutes > 1 ? 's' : '') . ' ago';
    }

    if ($seconds < 86400) {
        $hours = (int) floor($seconds / 3600);
        return $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
    }

    $days = (int) floor($seconds / 86400);
    return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
}

function dashboardStatus(?string $status): array
{
    return match ($status) {
        'up' => ['Online', 'online'],
        'down' => ['Offline', 'offline'],
        default => ['Pending', 'pending'],
    };
}

$websiteTotal = 0;
$onlineTotal = 0;
$offlineTotal = 0;
$pendingTotal = 0;
$averageResponse = null;
$websites = [];
$activities = [];
$topWebsiteRows = [];
$topWebsiteLabels = [];
$topWebsiteResponses = [];
$topWebsiteUrls = [];
$topWebsiteChartLabels = [];
$topWebsiteChartDatasets = [];
$databaseError = false;

try {
    $scopeCondition = $isAdministrator ? '' : ' WHERE user_id = :user_id';
    $scopeParams = $isAdministrator ? [] : [':user_id' => $currentUserId];

    // Website status summary.
    $summarySql = "
        SELECT
            COUNT(*) AS total,
            SUM(current_status = 'up') AS online,
            SUM(current_status = 'down') AS offline,
            SUM(current_status = 'unknown') AS pending
        FROM websites
        {$scopeCondition}
    ";

    $summaryStmt = $pdo->prepare($summarySql);
    foreach ($scopeParams as $key => $value) {
        $summaryStmt->bindValue($key, $value, PDO::PARAM_INT);
    }
    $summaryStmt->execute();
    $summary = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $websiteTotal = (int) ($summary['total'] ?? 0);
    $onlineTotal = (int) ($summary['online'] ?? 0);
    $offlineTotal = (int) ($summary['offline'] ?? 0);
    $pendingTotal = (int) ($summary['pending'] ?? 0);

    // Average successful response time over the last 24 hours.
    $averageSql = "
        SELECT ROUND(AVG(ml.response_time_ms)) AS average_response
        FROM monitoring_logs ml
        INNER JOIN websites w ON w.id = ml.website_id
        WHERE ml.status = 'up'
          AND ml.response_time_ms IS NOT NULL
          AND ml.checked_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
    ";

    if (!$isAdministrator) {
        $averageSql .= " AND w.user_id = :user_id";
    }

    $averageStmt = $pdo->prepare($averageSql);
    if (!$isAdministrator) {
        $averageStmt->bindValue(':user_id', $currentUserId, PDO::PARAM_INT);
    }
    $averageStmt->execute();
    $averageValue = $averageStmt->fetchColumn();
    $averageResponse = $averageValue !== false && $averageValue !== null
        ? (int) $averageValue
        : null;

    // Latest websites and their 24-hour uptime.
    $websiteSql = "
        SELECT
            w.id,
            w.name,
            w.url,
            w.current_status,
            w.last_checked_at,
            (
                SELECT ml.response_time_ms
                FROM monitoring_logs ml
                WHERE ml.website_id = w.id
                ORDER BY ml.checked_at DESC, ml.id DESC
                LIMIT 1
            ) AS latest_response,
            (
                SELECT
                    CASE
                        WHEN COUNT(*) = 0 THEN NULL
                        ELSE ROUND(
                            SUM(ml.status = 'up') / COUNT(*) * 100,
                            2
                        )
                    END
                FROM monitoring_logs ml
                WHERE ml.website_id = w.id
                  AND ml.checked_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            ) AS uptime_24h
        FROM websites w
    ";

    if (!$isAdministrator) {
        $websiteSql .= " WHERE w.user_id = :user_id";
    }

    $websiteSql .= "
        ORDER BY
            CASE w.current_status
                WHEN 'down' THEN 1
                WHEN 'unknown' THEN 2
                ELSE 3
            END,
            w.last_checked_at DESC
        LIMIT 6
    ";

    $websiteStmt = $pdo->prepare($websiteSql);
    if (!$isAdministrator) {
        $websiteStmt->bindValue(':user_id', $currentUserId, PDO::PARAM_INT);
    }
    $websiteStmt->execute();
    $websites = $websiteStmt->fetchAll(PDO::FETCH_ASSOC);

    // Top 5 fastest websites based on successful checks in the last 24 hours.
    // Each website is ranked by its own average response time.
    $topWebsiteSql = "
        SELECT
            w.id,
            w.name,
            w.url,
            ROUND(AVG(ml.response_time_ms)) AS average_response
        FROM websites w
        INNER JOIN monitoring_logs ml ON ml.website_id = w.id
        WHERE ml.status = 'up'
          AND ml.response_time_ms IS NOT NULL
          AND ml.checked_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
    ";

    if (!$isAdministrator) {
        $topWebsiteSql .= " AND w.user_id = :user_id";
    }

    $topWebsiteSql .= "
        GROUP BY w.id, w.name, w.url
        ORDER BY average_response ASC, w.name ASC
        LIMIT 5
    ";

    $topWebsiteStmt = $pdo->prepare($topWebsiteSql);
    if (!$isAdministrator) {
        $topWebsiteStmt->bindValue(':user_id', $currentUserId, PDO::PARAM_INT);
    }
    $topWebsiteStmt->execute();
    $topWebsiteRows = $topWebsiteStmt->fetchAll(PDO::FETCH_ASSOC);

    // Prepare 24 hourly labels and one line dataset for each of the top 5 websites.
    $hourBuckets = [];
    $currentHour = new DateTimeImmutable('now');
    for ($i = 23; $i >= 0; $i--) {
        $hour = $currentHour->setTime((int) $currentHour->format('H'), 0)->modify('-' . $i . ' hours');
        $hourKey = $hour->format('Y-m-d H:00:00');
        $hourBuckets[$hourKey] = null;
        $topWebsiteChartLabels[] = $hour->format('H:i');
    }

    $lineColors = ['#4f8cff', '#22c55e', '#f59e0b', '#a78bfa', '#f472b6'];

    foreach ($topWebsiteRows as $index => $row) {
        $websiteId = (int) $row['id'];
        $topWebsiteLabels[] = (string) $row['name'];
        $topWebsiteResponses[] = (int) $row['average_response'];
        $topWebsiteUrls[] = (string) $row['url'];

        $hourlySql = "
            SELECT
                DATE_FORMAT(ml.checked_at, '%Y-%m-%d %H:00:00') AS hour_label,
                ROUND(AVG(ml.response_time_ms)) AS average_response
            FROM monitoring_logs ml
            WHERE ml.website_id = :website_id
              AND ml.status = 'up'
              AND ml.response_time_ms IS NOT NULL
              AND ml.checked_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            GROUP BY DATE_FORMAT(ml.checked_at, '%Y-%m-%d %H:00:00')
            ORDER BY hour_label ASC
        ";
        $hourlyStmt = $pdo->prepare($hourlySql);
        $hourlyStmt->bindValue(':website_id', $websiteId, PDO::PARAM_INT);
        $hourlyStmt->execute();

        $hourlyValues = $hourBuckets;
        foreach ($hourlyStmt->fetchAll(PDO::FETCH_ASSOC) as $hourRow) {
            $key = (string) $hourRow['hour_label'];
            if (array_key_exists($key, $hourlyValues)) {
                $hourlyValues[$key] = (int) $hourRow['average_response'];
            }
        }

        $topWebsiteChartDatasets[] = [
            'label' => (string) $row['name'],
            'url' => (string) $row['url'],
            'data' => array_values($hourlyValues),
            'borderColor' => $lineColors[$index % count($lineColors)],
            'backgroundColor' => $lineColors[$index % count($lineColors)],
            'tension' => 0.35,
            'spanGaps' => false,
            'fill' => false,
            'pointRadius' => 2,
            'pointHoverRadius' => 5,
            'borderWidth' => 2
        ];
    }

    // Recent monitoring events.
    $activitySql = "
        SELECT
            ml.status,
            ml.http_status_code,
            ml.error_message,
            ml.checked_at,
            w.name AS website_name
        FROM monitoring_logs ml
        INNER JOIN websites w ON w.id = ml.website_id
    ";

    if (!$isAdministrator) {
        $activitySql .= " WHERE w.user_id = :user_id";
    }

    $activitySql .= "
        ORDER BY ml.checked_at DESC, ml.id DESC
        LIMIT 6
    ";

    $activityStmt = $pdo->prepare($activitySql);
    if (!$isAdministrator) {
        $activityStmt->bindValue(':user_id', $currentUserId, PDO::PARAM_INT);
    }
    $activityStmt->execute();
    $activities = $activityStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $exception) {
    error_log('Intaisite dashboard error: ' . $exception->getMessage());
    $databaseError = true;
}

$statistics = [
    [
        'title' => 'Total Websites',
        'value' => number_format($websiteTotal),
        'icon' => 'bi-globe2',
        'color' => 'blue',
        'description' => 'All registered websites'
    ],
    [
        'title' => 'Online Websites',
        'value' => number_format($onlineTotal),
        'icon' => 'bi-check-circle',
        'color' => 'green',
        'description' => 'Currently operational'
    ],
    [
        'title' => 'Offline Websites',
        'value' => number_format($offlineTotal),
        'icon' => 'bi-exclamation-circle',
        'color' => 'red',
        'description' => 'Require attention'
    ],
    [
        'title' => 'Average Response',
        'value' => $averageResponse !== null
            ? number_format($averageResponse) . ' ms'
            : '-',
        'icon' => 'bi-speedometer2',
        'color' => 'purple',
        'description' => 'Successful checks in last 24 hours'
    ]
];

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard | Intaisite</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        rel="stylesheet"
    >

    <link href="assets/css/style.css" rel="stylesheet">

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>

<body>

    <!-- SIDEBAR -->
    <aside class="sidebar">

        <div class="brand">
            <i class="bi bi-activity text-primary"></i>
            Intai<span>site</span>
        </div>

        <div class="menu-label">MAIN MENU</div>

        <a href="index.php" class="menu-link active">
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

        <?php if ($isAdministrator): ?>
            <div class="menu-label mt-4">SYSTEM</div>

            <a href="users.php" class="menu-link">
                <i class="bi bi-people"></i>
                <span class="menu-text">Users Management</span>
            </a>

            <a href="#" class="menu-link">
                <i class="bi bi-gear"></i>
                <span class="menu-text">Settings</span>
            </a>
        <?php endif; ?>

        <div class="sidebar-bottom">

            <div class="d-flex align-items-center gap-2">

                <div class="user-avatar">
                    <?= dashboardEscape($userInitial) ?>
                </div>

                <div>
                    <div class="small fw-bold">
                        <?= dashboardEscape($userName) ?>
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

        <header class="topbar">

            <div>
                <h1 class="page-title">Dashboard Overview</h1>

                <div class="subtitle">
                    Monitor your websites performance in real-time.
                </div>
            </div>

            <div class="top-actions">

                <div class="user-info text-end">
                    <div class="small fw-bold">
                        <?= dashboardEscape($userName) ?>
                    </div>

                    <div class="website-url">
                        <?= $isAdministrator ? 'Administrator' : 'User' ?>
                    </div>
                </div>

                <div class="user-avatar">
                    <?= dashboardEscape($userInitial) ?>
                </div>

            </div>

        </header>

        <?php if ($databaseError): ?>
            <div class="alert alert-danger" role="alert">
                Dashboard tidak dapat mengambil sebagian data dari database.
                Silakan periksa koneksi database dan log aplikasi.
            </div>
        <?php endif; ?>

        <!-- SUMMARY CARDS -->
        <div class="row g-3 mb-4">

            <?php foreach ($statistics as $stat): ?>
                <div class="col-xl-3 col-md-6">
                    <div class="stat-card">

                        <div class="stat-top">
                            <div class="stat-icon <?= dashboardEscape($stat['color']) ?>">
                                <i class="bi <?= dashboardEscape($stat['icon']) ?>"></i>
                            </div>

                            <i class="bi bi-three-dots text-secondary"></i>
                        </div>

                        <div class="stat-value">
                            <?= dashboardEscape($stat['value']) ?>
                        </div>

                        <div class="stat-title">
                            <?= dashboardEscape($stat['title']) ?>
                        </div>

                        <div class="website-url mt-2">
                            <?= dashboardEscape($stat['description']) ?>
                        </div>

                    </div>
                </div>
            <?php endforeach; ?>

        </div>

        <!-- CHARTS -->
        <div class="row g-3 mb-4">

            <div class="col-xl-8">
                <div class="panel">

                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <div>
                            <div class="panel-title">
                                Top 5 Fastest Websites
                            </div>

                            <div class="panel-subtitle">
                                Hourly response time of the 5 fastest websites over the last 24 hours
                            </div>
                        </div>

                        <span class="badge bg-primary-subtle text-primary">
                            Last 24 Hours
                        </span>
                    </div>

                    <div class="chart-container">
                        <?php if (empty($topWebsiteRows)): ?>
                            <div class="h-100 d-flex align-items-center justify-content-center text-secondary text-center">
                                No successful monitoring data available in the last 24 hours.
                            </div>
                        <?php else: ?>
                            <canvas id="responseChart"></canvas>
                        <?php endif; ?>
                    </div>

                </div>
            </div>

            <div class="col-xl-4">
                <div class="panel">

                    <div class="panel-title">Website Status</div>

                    <div class="panel-subtitle">
                        Current monitoring distribution
                    </div>

                    <div class="status-chart-container mt-3">
                        <canvas id="statusChart"></canvas>
                    </div>

                    <div class="d-flex justify-content-around mt-3">

                        <div class="text-center">
                            <div class="fw-bold text-success">
                                <?= number_format($onlineTotal) ?>
                            </div>
                            <div class="website-url">Online</div>
                        </div>

                        <div class="text-center">
                            <div class="fw-bold text-danger">
                                <?= number_format($offlineTotal) ?>
                            </div>
                            <div class="website-url">Offline</div>
                        </div>

                        <div class="text-center">
                            <div class="fw-bold text-secondary">
                                <?= number_format($pendingTotal) ?>
                            </div>
                            <div class="website-url">Pending</div>
                        </div>

                    </div>

                </div>
            </div>

        </div>

        <!-- WEBSITE LIST AND ACTIVITIES -->
        <div class="row g-3">

            <div class="col-xl-8">
                <div class="panel">

                    <div class="d-flex justify-content-between align-items-center mb-3">

                        <div>
                            <div class="panel-title">Monitored Websites</div>

                            <div class="panel-subtitle">
                                Overview of your monitored websites
                            </div>
                        </div>

                        <a href="websites.php" class="btn btn-primary">
                            <i class="bi bi-globe2 me-1"></i>
                            Manage Websites
                        </a>

                    </div>

                    <div class="table-responsive">

                        <table class="table align-middle">

                            <thead>
                                <tr>
                                    <th>Website</th>
                                    <th>Status</th>
                                    <th>Response</th>
                                    <th>Uptime 24h</th>
                                    <th>Last Check</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php if (empty($websites)): ?>
                                    <tr>
                                        <td colspan="5" class="text-center py-4">
                                            <div class="text-secondary">
                                                Belum ada website yang terdaftar.
                                            </div>

                                            <a href="websites.php" class="btn btn-sm btn-primary mt-2">
                                                Add Website
                                            </a>
                                        </td>
                                    </tr>
                                <?php else: ?>

                                    <?php foreach ($websites as $website): ?>
                                        <?php
                                            [$statusLabel, $statusClass] = dashboardStatus(
                                                $website['current_status'] ?? null
                                            );

                                            $response = $website['latest_response'] !== null
                                                ? number_format((int) $website['latest_response']) . ' ms'
                                                : '-';

                                            // Keep the existing dashboard rule:
                                            // do not show uptime when the current status is Offline.
                                            $uptime = ($website['current_status'] ?? '') === 'down'
                                                ? '-'
                                                : (
                                                    $website['uptime_24h'] !== null
                                                        ? number_format((float) $website['uptime_24h'], 2) . '%'
                                                        : '-'
                                                );
                                        ?>

                                        <tr>
                                            <td>
                                                <div class="website-name">
                                                    <?= dashboardEscape($website['name']) ?>
                                                </div>

                                                <div class="website-url">
                                                    <?= dashboardEscape($website['url']) ?>
                                                </div>
                                            </td>

                                            <td>
                                                <span class="status <?= dashboardEscape($statusClass) ?>">
                                                    <span class="status-dot"></span>
                                                    <?= dashboardEscape($statusLabel) ?>
                                                </span>
                                            </td>

                                            <td><?= dashboardEscape($response) ?></td>

                                            <td><?= dashboardEscape($uptime) ?></td>

                                            <td class="website-url">
                                                <?= dashboardEscape(dashboardTimeAgo($website['last_checked_at'])) ?>
                                            </td>
                                        </tr>

                                    <?php endforeach; ?>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                    <div class="text-end mt-2">
                        <a href="websites.php" class="small text-decoration-none">
                            View all websites
                            <i class="bi bi-arrow-right"></i>
                        </a>
                    </div>

                </div>
            </div>

            <div class="col-xl-4">
                <div class="panel">

                    <div class="panel-title">Recent Activities</div>

                    <div class="panel-subtitle">
                        Latest monitoring events
                    </div>

                    <div class="mt-3">

                        <?php if (empty($activities)): ?>
                            <div class="text-secondary small py-3">
                                Belum ada aktivitas monitoring.
                            </div>
                        <?php else: ?>

                            <?php foreach ($activities as $activity): ?>
                                <?php
                                    $isUp = $activity['status'] === 'up';
                                    $activityIconClass = $isUp ? 'green' : 'red';
                                    $activityIcon = $isUp
                                        ? 'bi-check-circle'
                                        : 'bi-exclamation-circle';

                                    $activityTitle = $isUp
                                        ? $activity['website_name'] . ' is online'
                                        : $activity['website_name'] . ' is offline';

                                    if ($isUp) {
                                        $activityDescription = $activity['http_status_code']
                                            ? 'HTTP ' . (int) $activity['http_status_code'] . ' response received'
                                            : 'Website responded successfully';
                                    } else {
                                        $activityDescription = trim((string) ($activity['error_message'] ?? '')) !== ''
                                            ? $activity['error_message']
                                            : (
                                                $activity['http_status_code']
                                                    ? 'HTTP ' . (int) $activity['http_status_code'] . ' response'
                                                    : 'Connection failed'
                                            );
                                    }
                                ?>

                                <div class="activity-item">

                                    <div class="activity-icon <?= dashboardEscape($activityIconClass) ?>">
                                        <i class="bi <?= dashboardEscape($activityIcon) ?>"></i>
                                    </div>

                                    <div>
                                        <div class="activity-title">
                                            <?= dashboardEscape($activityTitle) ?>
                                        </div>

                                        <div class="activity-time">
                                            <?= dashboardEscape($activityDescription) ?>
                                        </div>

                                        <div class="activity-time mt-1">
                                            <?= dashboardEscape(dashboardTimeAgo($activity['checked_at'])) ?>
                                        </div>
                                    </div>

                                </div>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </div>

                    <div class="text-end mt-3">
                        <a href="monitoring-history.php" class="small text-decoration-none">
                            View monitoring history
                            <i class="bi bi-arrow-right"></i>
                        </a>
                    </div>

                </div>
            </div>

        </div>

        <footer class="text-center mt-4 py-3">
            <div class="website-url">
                &copy; <?= date('Y') ?> Intaisite. Website Monitoring System.
            </div>
        </footer>

    </main>

    <script>
        const topWebsiteChartLabels = <?= json_encode($topWebsiteChartLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
        const topWebsiteChartDatasets = <?= json_encode($topWebsiteChartDatasets, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

        const responseCanvas = document.getElementById('responseChart');

        if (responseCanvas) {
            new Chart(responseCanvas, {
                type: 'line',
                data: {
                    labels: topWebsiteChartLabels,
                    datasets: topWebsiteChartDatasets
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: {
                        intersect: false,
                        mode: 'index'
                    },
                    plugins: {
                        legend: {
                            display: true,
                            position: 'bottom',
                            labels: {
                                color: '#aab4c4',
                                usePointStyle: true,
                                padding: 18
                            }
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    const value = context.parsed.y;
                                    return context.dataset.label + ': ' + (value === null ? 'No data' : value + ' ms');
                                },
                                afterLabel: function(context) {
                                    return context.dataset.url || '';
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            grid: { color: 'rgba(148, 163, 184, 0.08)' },
                            ticks: { color: '#8b95a7', maxTicksLimit: 8 }
                        },
                        y: {
                            beginAtZero: true,
                            title: {
                                display: true,
                                text: 'Response Time (ms)',
                                color: '#8b95a7'
                            },
                            grid: { color: 'rgba(148, 163, 184, 0.08)' },
                            ticks: {
                                color: '#8b95a7',
                                callback: function(value) { return value + ' ms'; }
                            }
                        }
                    }
                }
            });
        }

        const statusCanvas = document.getElementById('statusChart');

        if (statusCanvas) {
            new Chart(statusCanvas, {
                type: 'doughnut',
                data: {
                    labels: ['Online', 'Offline', 'Pending'],
                    datasets: [{
                        data: [
                            <?= $onlineTotal ?>,
                            <?= $offlineTotal ?>,
                            <?= $pendingTotal ?>
                        ],
                        backgroundColor: ['#22c55e', '#ef4444', '#94a3b8'],
                        borderWidth: 0,
                        hoverOffset: 5
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '72%',
                    plugins: {
                        legend: {
                            display: false
                        }
                    }
                }
            });
        }
    </script>

    <script src="assets/js/app.js"></script>

</body>
</html>
