#!/bin/bash
set -eu
umask 077
/usr/local/sbin/hv-certbot certonly --non-interactive --agree-tos --register-unsafely-without-email --keep-until-expiring -a dns-selectel-api-v2 --dns-selectel-api-v2-credentials /etc/hv-acme/selectel.ini --dns-selectel-api-v2-propagation-seconds 120 -d dns.dvcloud.ru >/root/hv-cert-result.log 2>&1
/etc/letsencrypt/renewal-hooks/deploy/hv-dns
