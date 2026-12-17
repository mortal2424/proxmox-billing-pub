#!/usr/bin/env bash
# Forced SSH command: the panel can rerun setup, never an arbitrary root command.
set -euo pipefail
read -r command node token extra <<< "${SSH_ORIGINAL_COMMAND:-}"
[[ -z ${extra:-} && $node =~ ^[A-Za-z0-9_.-]+$ && $(hostname -s) == "$node" ]] || exit 2
if [[ $command == homevlad-storage && $token =~ ^([1-9][0-9]{2,8}:[a-f0-9]{32}):(prepare|configure|release|stream)$ ]]; then
    exec /usr/bin/python3 -I /usr/local/lib/homevlad-node-setup/storage-node.py "${BASH_REMATCH[1]}" "${BASH_REMATCH[2]}"
fi
if [[ $command == homevlad-reference && $token =~ ^(2022|2025):[a-zA-Z0-9_.-]{1,64}:[0-9a-f]{64}$ ]]; then
    exec /usr/bin/python3 -I /usr/local/lib/homevlad-node-setup/import-reference.py "$token"
fi
if [[ $command == homevlad-image && $token =~ ^((pgsql|mysql|storage)-)?v[1-9][0-9]{0,6}(-[a-f0-9]{64})?$ ]]; then
    exec /usr/bin/python3 -I /usr/local/lib/homevlad-node-setup/install-service-image.py "$token"
fi
if [[ $command == homevlad-db && $token =~ ^[1-9][0-9]{2,8}$ ]]; then
    exec /usr/bin/python3 -I /usr/local/lib/homevlad-node-setup/database-node.py "$token"
fi
if [[ $command == homevlad-lb && $token =~ ^[1-9][0-9]{2,8}$ ]]; then
    exec /usr/bin/python3 -I /usr/local/lib/homevlad-node-setup/haproxy-appliance.py node "$token"
fi
if [[ $command == homevlad-ip && $token =~ ^[1-9][0-9]{2,8}$ ]]; then
    exec /usr/bin/python3 -I /usr/local/lib/homevlad-node-setup/guest-ip.py "$token"
fi
if [[ $command == homevlad-password && $token =~ ^[1-9][0-9]{2,8}$ ]]; then
    exec /usr/bin/perl /usr/local/lib/homevlad-node-setup/guest-password.pl "$token"
fi
if [[ $command == homevlad-network && $token =~ ^[a-f0-9]{32}$ ]]; then
    exec /usr/bin/python3 /usr/local/lib/homevlad-node-setup/network-services.py rpc "$token"
fi
[[ $command == homevlad-setup && $token =~ ^[A-Za-z0-9_.-]+@[A-Za-z0-9_.-]+![A-Za-z0-9_.-]+$ ]] || exit 2
exec /bin/bash /usr/local/lib/homevlad-node-setup/prepare-existing-node.sh "$token" "$node"
