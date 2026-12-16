#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
umask 077
if [[ -e .env || -L .env ]]; then
    echo "Файл .env уже существует. Оставляю настройки без изменений." >&2
    exit 1
fi
read -rp 'Домен панели без https:// (например panel.example.org): ' domain </dev/tty
read -rp 'Email для сертификата и первого администратора: ' email </dev/tty
if [[ ! $domain =~ ^([a-zA-Z0-9][a-zA-Z0-9-]*\.)+[a-zA-Z]{2,63}$ || ! $email =~ ^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,63}$ ]]; then
    echo "Проверьте домен и почту." >&2
    exit 1
fi
db_pass=$(openssl rand -hex 32)
root_pass=$(openssl rand -hex 32)
node_key=$(openssl rand -base64 32)
totp_key=$(openssl rand -base64 32)
set -C
cat > .env <<ENV
DOMAIN=$domain
EMAIL=$email
DB_HOST=db
DB_NAME=proxmox_billing
DB_USER=billing_user
DB_PASSWORD=$db_pass
MYSQL_ROOT_PASSWORD=$root_pass
PROXMOX_NODE_KEY=$node_key
BILLING_TOTP_KEY=$totp_key
HOMEVLAD_ENABLE_INSTALL=0
ENV
umask 022
mkdir -p uploads logs backups webroot docker/proxmox-tls .docker-private/{license,update-trust}
docker compose config --quiet
echo "Настройки сохранены в .env. Сохраните защищённую копию вне сервера."
