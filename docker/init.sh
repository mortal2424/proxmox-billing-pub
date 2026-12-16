#!/bin/bash

set -euo pipefail

# Cron does not inherit the container environment. Share only this non-secret setting.
backup_db_local=0
if [ "${HOMEVLAD_BACKUP_DB_LOCAL:-0}" = 1 ]; then
    backup_db_local=1
fi
sed -i "s/^HOMEVLAD_BACKUP_DB_LOCAL=.*/HOMEVLAD_BACKUP_DB_LOCAL=$backup_db_local/" /etc/crontab

# Apply safe permissions to bind-mounted runtime directories as well as image layers.
mkdir -p /var/www/html/uploads /var/www/html/logs /var/www/html/backups
mkdir -p /var/www/html/admin/backups
chown -R www-data:www-data /var/www/html/uploads /var/www/html/logs /var/www/html/backups
chown -R www-data:www-data /var/www/html/admin/backups
chmod 0755 /var/www/html/uploads
chmod 0750 /var/www/html/logs /var/www/html/backups
chmod 0750 /var/www/html/admin/backups
install -d -o www-data -g www-data -m 0700 \
    /var/lib/homevlad-private /var/lib/homevlad-private/license /var/lib/homevlad-private/console

echo "⏳ Waiting for database connection..."

MAX_TRIES=30
COUNT=0
until MYSQL_PWD="$DB_PASSWORD" mysql -h"$DB_HOST" -u"$DB_USER" --ssl=0 -e "SELECT 1" &>/dev/null; do
    COUNT=$((COUNT+1))
    if [ $COUNT -ge $MAX_TRIES ]; then
        echo "❌ Database not available after $MAX_TRIES attempts. Exiting."
        exit 1
    fi
    echo "⏳ Waiting for database... (${COUNT}/${MAX_TRIES})"
    sleep 2
done

echo "✅ Database is ready."

cd /var/www/html
php docker/configure.php
php docker/migrate.php
echo "✅ Init script finished."
