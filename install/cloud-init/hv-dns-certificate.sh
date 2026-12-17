#!/bin/bash
set -euo pipefail
umask 077
live=/etc/letsencrypt/live/dns.dvcloud.ru
[[ ${RENEWED_LINEAGE:-$live} == "$live" ]] || exit 0
openssl x509 -in "$live/fullchain.pem" -checkend 86400 -noout
openssl verify -CApath /etc/ssl/certs -untrusted "$live/chain.pem" -verify_hostname dns.dvcloud.ru "$live/cert.pem"
conf=/etc/nginx/conf.d/pdnsadmin.conf
backup=$(mktemp /root/pdnsadmin.conf.XXXXXXXX)
cp -p "$conf" "$backup"
sed -i -e "s|/etc/ssl/certs/pdnsadmin_ssl.crt|$live/fullchain.pem|" -e "s|/etc/ssl/private/pdnsadmin_ssl.key|$live/privkey.pem|" "$conf"
if ! nginx -t || ! systemctl reload nginx; then
    cp -p "$backup" "$conf"
    exit 1
fi
sleep 2
curl --resolve dns.dvcloud.ru:443:127.0.0.1 -fsS --max-time 15 -o /dev/null https://dns.dvcloud.ru/login
