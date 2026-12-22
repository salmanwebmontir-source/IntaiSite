<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/../config/database.php';

const LOCK_NAME = 'intaisite_monitor_engine';
const BATCH_SIZE = 25;
const CONNECT_TIMEOUT = 8;
const TOTAL_TIMEOUT = 15;

function logLine(string $message): void {
    echo '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
}

function publicIpv4(string $ip): bool {
    return filter_var($ip, FILTER_VALIDATE_IP,
        FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
}

function resolvePublicTarget(string $url): array {
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        throw new RuntimeException('URL tidak valid.');
    }
    $parts = parse_url($url);
    if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
        throw new RuntimeException('Struktur URL tidak valid.');
    }

    $scheme = strtolower((string)$parts['scheme']);
    if (!in_array($scheme, ['http', 'https'], true)) {
        throw new RuntimeException('Hanya URL HTTP dan HTTPS yang diizinkan.');
    }

    $port = isset($parts['port']) ? (int)$parts['port'] : ($scheme === 'https' ? 443 : 80);
    if ($port !== ($scheme === 'https' ? 443 : 80)) {
        throw new RuntimeException('Hanya port standar 80 dan 443 yang diizinkan.');
    }

    $host = strtolower(rtrim((string)$parts['host'], '.'));
    if ($host === 'localhost' || str_ends_with($host, '.localhost') ||
        str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
        throw new RuntimeException('Alamat lokal/internal tidak dapat dimonitor.');
    }

    if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $ips = [$host];
    } else {
        $records = @dns_get_record($host, DNS_A);
        $ips = [];
        if (is_array($records)) {
            foreach ($records as $record) {
                if (!empty($record['ip'])) $ips[] = $record['ip'];
            }
        }
        if (!$ips) {
            $fallback = @gethostbynamel($host);
            if (is_array($fallback)) $ips = $fallback;
        }
        $ips = array_values(array_unique($ips));
    }

    if (!$ips) throw new RuntimeException('Domain tidak memiliki alamat IPv4 yang dapat diakses.');

    foreach ($ips as $ip) {
        if (!publicIpv4($ip)) {
            throw new RuntimeException('Domain mengarah ke alamat IP privat atau reserved.');
        }
    }

    return ['host' => $host, 'ip' => $ips[0], 'port' => $port];
}

function checkUrl(string $url): array {
    $target = resolvePublicTarget($url);
    $ch = curl_init($url);
    if ($ch === false) throw new RuntimeException('Gagal menginisialisasi cURL.');

    $started = microtime(true);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_MAXREDIRS => 0,
        CURLOPT_CONNECTTIMEOUT => CONNECT_TIMEOUT,
        CURLOPT_TIMEOUT => TOTAL_TIMEOUT,
        CURLOPT_NOSIGNAL => true,
        CURLOPT_USERAGENT => 'Intaisite-Monitor/1.0',
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_RESOLVE => [$target['host'] . ':' . $target['port'] . ':' . $target['ip']],
    ]);

    curl_exec($ch);
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $elapsed = (int)round((microtime(true) - $started) * 1000);
    curl_close($ch);

    $up = $errno === 0 && $httpCode >= 200 && $httpCode < 400;
    $message = $errno !== 0 ? 'cURL error ' . $errno . ': ' . $error
        : (!$up ? 'HTTP status ' . $httpCode : null);

    return [
        'status' => $up ? 'up' : 'down',
        'http_status_code' => $httpCode > 0 ? $httpCode : null,
        'response_time_ms' => max(0, $elapsed),
        'error_message' => $message,
    ];
}

function monitorCycle(PDO $pdo): void {
    $lock = (int)$pdo->query("SELECT GET_LOCK('" . LOCK_NAME . "', 0)")->fetchColumn();
    if ($lock !== 1) {
        logLine('Siklus lain masih berjalan; siklus ini dilewati.');
        return;
    }

    try {
        $stmt = $pdo->prepare("
            SELECT id, name, url
            FROM websites
            WHERE last_checked_at IS NULL
               OR last_checked_at <= DATE_SUB(NOW(), INTERVAL check_interval MINUTE)
            ORDER BY CASE WHEN last_checked_at IS NULL THEN 0 ELSE 1 END,
                     last_checked_at ASC, id ASC
            LIMIT :batch
        ");
        $stmt->bindValue(':batch', BATCH_SIZE, PDO::PARAM_INT);
        $stmt->execute();
        $sites = $stmt->fetchAll();

        if (!$sites) {
            logLine('Belum ada website yang waktunya diperiksa.');
            return;
        }

        foreach ($sites as $site) {
            $id = (int)$site['id'];
            try {
                $result = checkUrl((string)$site['url']);
            } catch (Throwable $e) {
                $result = [
                    'status' => 'down',
                    'http_status_code' => null,
                    'response_time_ms' => null,
                    'error_message' => mb_substr($e->getMessage(), 0, 2000),
                ];
            }

            $pdo->beginTransaction();
            try {
                $log = $pdo->prepare("
                    INSERT INTO monitoring_logs
                    (website_id, status, http_status_code, response_time_ms, error_message, checked_at)
                    VALUES (:website_id, :status, :http_code, :response_time, :error_message, NOW())
                ");
                $log->execute([
                    'website_id' => $id,
                    'status' => $result['status'],
                    'http_code' => $result['http_status_code'],
                    'response_time' => $result['response_time_ms'],
                    'error_message' => $result['error_message'],
                ]);

                $update = $pdo->prepare("
                    UPDATE websites
                    SET current_status = :status, last_checked_at = NOW()
                    WHERE id = :id
                ");
                $update->execute(['status' => $result['status'], 'id' => $id]);
                $pdo->commit();

                logLine(sprintf('%s (#%d): %s | HTTP %s | %s ms',
                    $site['name'], $id, strtoupper($result['status']),
                    $result['http_status_code'] ?? '-',
                    $result['response_time_ms'] ?? '-'));
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                logLine('Gagal menyimpan hasil website #' . $id . ': ' . $e->getMessage());
            }
        }
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('" . LOCK_NAME . "')");
    }
}

logLine('Intaisite Monitoring Engine aktif.');
while (true) {
    try {
        monitorCycle($pdo);
    } catch (Throwable $e) {
        logLine('Kesalahan siklus monitoring: ' . $e->getMessage());
    }
    sleep(60);
}
