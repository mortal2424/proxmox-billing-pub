#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
email=$(sed -n 's/^EMAIL=//p' .env)
read -rp "Email администратора [$email]: " input </dev/tty
email=${input:-$email}
read -rsp 'Пароль администратора (12–72 байта): ' password </dev/tty
echo
read -rsp 'Повторите пароль: ' repeat </dev/tty
echo
if [[ "$password" != "$repeat" ]]; then
    echo "Пароли не совпадают." >&2
    exit 1
fi
printf '%s\n%s\n' "$email" "$password" | docker compose exec -T --user www-data apache php docker/first-admin.php
