#!/bin/bash
set -euo pipefail
[[ $EUID == 0 ]] || exit 2
source_dir=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
# dnsmasq-base supplies the daemon without starting a global DHCP/DNS service.
if ! command -v dnsmasq >/dev/null || ! command -v iptables-restore >/dev/null; then
    export DEBIAN_FRONTEND=noninteractive
    if ! apt-get -o DPkg::Lock::Timeout=60 install -y --no-install-recommends dnsmasq-base iptables; then
        apt-get -o DPkg::Lock::Timeout=60 update
        apt-get -o DPkg::Lock::Timeout=60 install -y --no-install-recommends dnsmasq-base iptables
    fi
fi
command -v dnsmasq >/dev/null
python3 -m py_compile "$source_dir/network-services.py"
install -d -m 0700 /etc/homevlad-networks
install -d -m 0755 /var/lib/homevlad-networks
for file in homevlad-network@.service homevlad-dnsmasq@.service homevlad-network-repair.service homevlad-network-repair.timer; do
    install -o root -g root -m 0644 "$source_dir/$file" "/etc/systemd/system/$file"
done
install -d -m 0755 /etc/network/if-up.d
printf '%s\n' '#!/bin/sh' 'systemctl start --no-block homevlad-network-repair.service >/dev/null 2>&1 || true' > /etc/network/if-up.d/90-homevlad-networks
chmod 0755 /etc/network/if-up.d/90-homevlad-networks
systemctl daemon-reload
systemctl enable --now homevlad-network-repair.timer
systemctl enable --now homevlad-network-repair.service
