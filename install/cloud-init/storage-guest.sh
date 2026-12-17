#!/bin/bash
set -euo pipefail
umask 077
exec 9>/run/hv-store.lock
flock -n 9
read -r kind marker name mac address subnet secret gib < /etc/hv-store
[[ "$marker" =~ ^[a-f0-9]{32}$ && "$secret" =~ ^[a-f0-9]{48}$ && "$name" =~ ^[a-z][a-z0-9-]{2,62}$ ]]
[[ "$kind" =~ ^(SMB|NFS|S3|Swift)$ ]]
nic() {
 for p in /sys/class/net/*; do
    if [[ "$(cat "$p/address")" == "$1" ]]; then basename "$p"; return; fi
 done
 return 1
}
dev=$(nic "$mac")
ip link set "$dev" up
if ! ip -4 addr show dev "$dev" | grep -Fq "inet $address/24 "; then
    arping -D -c 3 -w 4 -I "$dev" "$address"
    ip addr add "$address/24" dev "$dev"
fi
disk="/dev/disk/by-id/virtio-hv${marker:0:16}"
test -b "$disk"
test "$(blockdev --getsize64 "$disk")" = "$((gib*1073741824))"
mkdir -p /srv/node/d1
chmod 755 /srv/node
if ! mountpoint -q /srv/node/d1; then
    if ! blkid "$disk" >/dev/null; then
        test ! -e /etc/hv-initialized
        mkfs.xfs -L "hv${marker:0:10}" "$disk"
    fi
    test "$(blkid -o value -s LABEL "$disk")" = "hv${marker:0:10}"
    mount -o nosuid,nodev "$disk" /srv/node/d1
fi
chmod 755 /srv/node/d1
touch /etc/hv-initialized
if [[ "$kind" == SMB || "$kind" == NFS ]]; then
    mkdir -p /srv/node/d1/share
    chown nobody:nogroup /srv/node/d1/share
    chmod 770 /srv/node/d1/share
    if [[ "$kind" == NFS ]]; then
        echo "/srv/node/d1/share $subnet(rw,sync,all_squash,no_subtree_check,fsid=0)" >/etc/exports
        systemctl unmask --runtime nfs-server || true
        systemctl restart nfs-server
        exportfs -ra
        exportfs -v | grep -F /srv/node/d1/share
    else
        cat >/etc/samba/smb.conf <<END
[global]
interfaces = lo $dev
bind interfaces only = yes
map to guest = Never
server min protocol = SMB3
smb encrypt = required
[$name]
path = /srv/node/d1/share
read only = no
valid users = nobody
END
        printf "%s\n%s\n" "$secret" "$secret" | smbpasswd -s -a nobody
        mkdir -p /run/samba
        smbd -D -s /etc/samba/smb.conf 9>&-
        sleep 2
        PASSWD="$secret" smbclient "//127.0.0.1/$name" -U nobody -c ls >/dev/null
    fi
else
    wan=$(nic "06:${mac#*:}")
    ip link set "$wan" up
    ip addr replace 169.254.238.2/30 dev "$wan"
    cd /etc/swift

systemctl restart memcached
if [[ ! -e /etc/swift/hv-initialized ]]; then
echo "[swift-hash]
swift_hash_path_prefix = $(openssl rand -hex 16)
swift_hash_path_suffix = $(openssl rand -hex 16)
[storage-policy:0]
name = Default
default = yes" >swift.conf
port=6200
for svc in object container account; do
rm -f "$svc.builder" "$svc.ring.gz"
swift-ring-builder "$svc.builder" create 8 1 1
swift-ring-builder "$svc.builder" add r1z1-127.0.0.1:$port/d1 100
swift-ring-builder "$svc.builder" rebalance >/dev/null || test -s "$svc.ring.gz"
cat >"$svc-server.conf" <<END
[DEFAULT]
bind_ip = 127.0.0.1
bind_port = $port
workers = 1
mount_check = true
devices = /srv/node
user = swift
[pipeline:main]
pipeline = $svc-server
[app:$svc-server]
use = egg:swift#$svc
END
port=$((port+1))
done
touch /etc/swift/hv-initialized
fi
cat >proxy-server.conf <<END
[DEFAULT]
bind_ip = 0.0.0.0
bind_port = 8080
workers = 1
user = swift
[pipeline:main]
pipeline = catch_errors gatekeeper cache s3api tempauth versioned_writes slo symlink proxy-server
[app:proxy-server]
use = egg:swift#proxy
account_autocreate = true
[filter:catch_errors]
use = egg:swift#catch_errors
[filter:gatekeeper]
use = egg:swift#gatekeeper
[filter:cache]
use = egg:swift#memcache
[filter:s3api]
use = egg:swift#s3api
[filter:symlink]
use = egg:swift#symlink
[filter:slo]
use = egg:swift#slo
[filter:versioned_writes]
use = egg:swift#versioned_writes
allow_versioned_writes = true
allow_object_versioning = true
[filter:tempauth]
use = egg:swift#tempauth
user_hv_access = $secret .admin
END
chown swift:swift /srv/node/d1
chgrp swift *.conf *.ring.gz
chmod 640 *.ring.gz
chmod 640 *.conf
for svc in account container object proxy; do
swift-$svc-server /etc/swift/$svc-server.conf 9>&- >/tmp/$svc.log 2>&1 &
done
sleep 4

    KEY="$secret" BUCKET="$name" python3 - <<'PY'
from swiftclient.client import Connection
import os
c=Connection(authurl='http://127.0.0.1:8080/auth/v1.0',user='hv:access',key=os.environ['KEY'],auth_version='1',retries=2)
if not os.path.exists('/etc/hv-container-created'):
    c.put_container(os.environ['BUCKET'])
    open('/etc/hv-container-created','w').close()
c.head_account()
PY
fi
echo "$marker" >/run/hv-store-ready
