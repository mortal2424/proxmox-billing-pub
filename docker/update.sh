#!/usr/bin/env bash
# Run from the checked-out release, after git pull. Never remove named volumes.
set -euo pipefail
cd "$(dirname "$0")/.."
umask 077
test -s .env || { echo 'Не найден .env установленной панели.' >&2; exit 1; }
docker compose config --quiet
docker compose build apache nginx
# Older images kept this key only inside their generated config.php.
docker compose exec -T apache php -r '
    require "includes/config.php";
    $key="/var/lib/homevlad-private/panel-encryption.key";
    if (!defined("ENCRYPTION_KEY") || ENCRYPTION_KEY==="") exit(1);
    if (file_exists($key)) {
        if (!hash_equals(ENCRYPTION_KEY,trim((string)file_get_contents($key)))) exit(1);
    } else {
        umask(0077);
        $file=fopen($key,"x");
        if (!$file || fwrite($file,ENCRYPTION_KEY)!==strlen(ENCRYPTION_KEY)) exit(1);
        fclose($file);
    }'
archive=$(mktemp -d "${HOMEVLAD_DUMP_DIR:-$HOME}/homevlad-update-XXXXXXXX")
cp .env "$archive/.env"
echo "Резервная копия: $archive"
docker compose stop apache
trap 'echo "Обновление прервано. Проверьте docker compose logs apache и резервную копию $archive. Не удаляйте тома." >&2' ERR
docker compose exec -T db sh -ec 'MYSQL_PWD="$MYSQL_PASSWORD" mariadb-dump --single-transaction --skip-lock-tables --no-tablespaces --hex-blob -u "$MYSQL_USER" "$MYSQL_DATABASE"' > "$archive/database.sql"
grep -q 'CREATE TABLE.*users' "$archive/database.sql"
# Do not restart init-ssl on port 80 while nginx is running.
docker compose up -d --no-deps --force-recreate apache
for ((i=0;i<120;i++)); do
    if docker compose exec -T apache test -S /run/homevlad-console/issuer.sock 2>/dev/null &&
       docker compose exec -T apache php -r 'exit(@fsockopen("127.0.0.1",80) ? 0 : 1);' 2>/dev/null; then
        docker compose up -d --no-deps --force-recreate nginx
        docker compose exec -T apache php -r 'require "includes/version.php"; echo "HomeVlad v",HOMEVLAD_VERSION,PHP_EOL;'
        exit 0
    fi
    sleep 2
done
echo 'Apache не запустился за 4 минуты. Проверьте docker compose logs apache.' >&2
exit 1
