#!/bin/bash
set -euo pipefail
# Run only inside a disposable isolated QA guest with a dedicated empty test volume.
test -f /root/test-files || test -f /root/test-s3
test "$(cat /sys/block/vdb/serial)" = "hv-test-empty"
test "$(blockdev --getsize64 /dev/vdb)" = 1073741824
exec >/dev/ttyS0 2>&1
trap 'echo HV-END-$?; sync; systemctl poweroff' EXIT
echo HV-START
if ! blkid /dev/vdb; then mkfs.xfs /dev/vdb; fi
mkdir -p /srv/node/d1
mount /dev/vdb /srv/node/d1
ip link set lo up
if [[ -f /root/test-files ]]; then
mkdir -p /srv/node/d1/project /mnt/nfs
chown nobody:nogroup /srv/node/d1/project
echo '/srv/node/d1/project 127.0.0.1(rw,sync,root_squash,no_subtree_check)' >/etc/exports
systemctl restart nfs-server
mount -t nfs -o vers=4 127.0.0.1:/srv/node/d1/project /mnt/nfs
echo file-probe > /mnt/nfs/roundtrip
cmp /mnt/nfs/roundtrip /srv/node/d1/project/roundtrip
echo HV-NFS-OK
cat >/etc/samba/smb.conf <<'END'
[global]
interfaces = lo
bind interfaces only = yes
map to guest = Never
[project]
path = /srv/node/d1/project
read only = no
valid users = nobody
END
password=$(openssl rand -hex 20)
printf "%s\n%s\n" "$password" "$password" | smbpasswd -a -s nobody
mkdir -p /run/samba
smbd -D -s /etc/samba/smb.conf
sleep 3
if timeout 8 smbclient //127.0.0.1/project -N -c ls; then exit 9; fi
PASSWD="$password" timeout 15 smbclient //127.0.0.1/project -U nobody -c 'get roundtrip /tmp/probe; put /tmp/probe smb-roundtrip'
cmp /tmp/probe /srv/node/d1/project/smb-roundtrip
umount /mnt/nfs
echo HV-SMB-OK
else
cd /etc/swift
systemctl stop swift-proxy swift-account swift-object swift-container || true
systemctl restart memcached
echo "[swift-hash]
swift_hash_path_prefix = $(openssl rand -hex 16)
swift_hash_path_suffix = $(openssl rand -hex 16)
[storage-policy:0]
name = Default
default = yes" >swift.conf
port=6200
for svc in object container account; do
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
secret=$(openssl rand -hex 20)
cat >proxy-server.conf <<END
[DEFAULT]
bind_ip = 127.0.0.1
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
user_demo_test = $secret .admin
END
chown swift:swift /srv/node/d1
chgrp swift *.conf
chmod 640 *.conf
for svc in account container object proxy; do
swift-$svc-server /etc/swift/$svc-server.conf >/tmp/$svc.log 2>&1 &
done
sleep 7
for svc in account container object proxy; do tail -4 /tmp/$svc.log | grep -E "Error|Exception|failed" || true; done
KEY="$secret" python3 - <<'PY'
from swiftclient.client import Connection
import os, boto3
from botocore.config import Config
url='http://127.0.0.1:8080'
secret=os.environ['KEY']
c=Connection(authurl=url+'/auth/v1.0', user='demo:test',key=secret,auth_version='1',retries=1)
c.put_container('project-data')
c.put_object('project-data','swift.txt',b'probe')
assert c.get_object('project-data','swift.txt')[1]==b'probe'
print('HV-SWIFT-OK')
s=boto3.client('s3',aws_access_key_id='demo:test',aws_secret_access_key=secret,endpoint_url=url,region_name='us-east-1',config=Config(signature_version='s3v4',s3={'addressing_style':'path'}))
s.put_object(Bucket='project-data',Key='s3.txt',Body=b's3')
assert s.get_object(Bucket='project-data',Key='s3.txt')['Body'].read()==b's3'
print('HV-S3-OK')
import requests
signed=s.generate_presigned_url('get_object',Params={'Bucket':'project-data','Key':'s3.txt'},ExpiresIn=90)
assert requests.get(signed,timeout=10).content==b's3'
assert requests.get(c.url+'/project-data/s3.txt',timeout=10).status_code in (401,403,404)
assert not requests.get(url+'/project-data/s3.txt',timeout=10).ok
print('HV-SIGNED-OK')
params=dict(Bucket='project-data',Key='multipart')
u=s.create_multipart_upload(**params)['UploadId']
etag=s.upload_part(**params,PartNumber=1,UploadId=u,Body=b'multipart')['ETag']
s.complete_multipart_upload(**params,UploadId=u,MultipartUpload={'Parts':[dict(PartNumber=1,ETag=etag)]})
assert s.get_object(**params)['Body'].read()==b'multipart'
print('HV-MULTIPART-OK')
s.create_bucket(Bucket='version-probe')
s.put_bucket_versioning(Bucket='version-probe',VersioningConfiguration={'Status':'Enabled'})
opt=dict(Bucket='version-probe',Key='history')
first=s.put_object(**opt,Body=b'v1')['VersionId']
s.put_object(**opt,Body=b'v2')
assert s.get_object(**opt,VersionId=first)['Body'].read()==b'v1'
print('HV-VERSION-OK')
PY
fi
