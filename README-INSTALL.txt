INTAISITE MONITORING ENGINE - INSTALLATION

1. Backup current docker-compose.yml and docker/php/Docker.
2. Copy package files into matching paths under D:\IntaiSite.
3. Do not replace .env or database/schema.sql.
4. In PowerShell:

cd D:\IntaiSite
docker compose up -d --build

Do NOT run: docker compose down -v

Verify:

docker compose ps
docker compose logs --tail=100 monitor
docker compose exec monitor php -m
docker compose exec monitor php -l /var/www/app/scripts/monitor.php

Expected PHP modules include curl, pdo, and pdo_mysql.

The monitor container checks due sites every 60 seconds, respecting each
website's check_interval in minutes. A new website is normally checked
within 60 seconds. It uses the existing schema and does not require migration.

Status mapping for the UI:
unknown = Pending
up      = Online
down    = Offline

HTTP 2xx/3xx is considered Online. HTTP 4xx/5xx or connection errors are
Offline. Only public IPv4 HTTP/HTTPS on standard ports 80/443 is allowed.
Redirects are not followed. Connect timeout is 8 seconds; total timeout 15s.
At most 25 due websites are processed per cycle.

This is a dedicated long-running scheduler container, not the Linux cron
daemon. It is isolated from the Apache web container.
