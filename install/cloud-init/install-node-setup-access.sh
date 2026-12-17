#!/usr/bin/env bash
set -euo pipefail
[[ $EUID == 0 && $# == 1 ]] || { echo 'Usage as root: install-node-setup-access.sh PANEL_PUBLIC_KEY_FILE' >&2; exit 2; }
source_dir=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
public=$(cat -- "$1")
[[ $public =~ ^ssh-ed25519\ [A-Za-z0-9+/=]+(\ .*)?$ && $public != *$'\n'* ]] || exit 2
ssh-keygen -lf "$1" >/dev/null
install -d -m 0755 /usr/local/lib/homevlad-node-setup
for file in prepare-existing-node.sh node-setup-command.sh haproxy-appliance.py storage-node.py database-node.py database-guest.py install-service-image.py service-images.json database-images.json storage-images.json import-reference.py windows-references.json guest-ip.py guest-ip-linux.sh guest-ip-windows.ps1 install-guest-password.sh setup-homevlad-node.sh install-qemu-agent-snippet.sh homevlad-qemu-agent.yaml network-services.py install-network-services.sh homevlad-network@.service homevlad-dnsmasq@.service homevlad-network-repair.service homevlad-network-repair.timer; do
    install -o root -g root -m 0644 "$source_dir/$file" "/usr/local/lib/homevlad-node-setup/$file"
    sed -i 's/\r$//' "/usr/local/lib/homevlad-node-setup/$file"
done
bash "$source_dir/install-guest-password.sh"
install -d -m 0700 /root/.ssh
touch /root/.ssh/authorized_keys
chmod 0600 /root/.ssh/authorized_keys
entry="restrict,command=\"/bin/bash /usr/local/lib/homevlad-node-setup/node-setup-command.sh\" $public"
grep -Fqx -- "$entry" /root/.ssh/authorized_keys || printf '%s\n' "$entry" >> /root/.ssh/authorized_keys
echo 'Restricted HomeVlad node setup access installed'
