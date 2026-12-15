#!/usr/bin/env bash
# Forced SSH command: the panel can rerun setup, never an arbitrary root command.
set -euo pipefail
read -r command node token extra <<< "${SSH_ORIGINAL_COMMAND:-}"
[[ $command == homevlad-setup && -z ${extra:-} && $node =~ ^[A-Za-z0-9_.-]+$ && $token =~ ^[A-Za-z0-9_.-]+@[A-Za-z0-9_.-]+![A-Za-z0-9_.-]+$ ]] || exit 2
exec /bin/bash /usr/local/lib/homevlad-node-setup/prepare-existing-node.sh "$token" "$node"
