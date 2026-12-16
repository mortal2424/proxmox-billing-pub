#!/usr/bin/env bash
set -euo pipefail
umask 077
[[ $EUID == 0 && $# == 2 ]] || exit 2
token=$1
node=$2
[[ $node =~ ^[A-Za-z0-9_.-]+$ && $token =~ ^[A-Za-z0-9_.-]+@[A-Za-z0-9_.-]+![A-Za-z0-9_.-]+$ ]] || exit 2
[[ $(hostname -s) == "$node" ]] || { echo 'Node name mismatch' >&2; exit 2; }
for cmd in pveum pvesh pvesm python3 flock ifreload; do command -v "$cmd" >/dev/null; done
[[ -d /usr/share/ifupdown2 ]] || { echo 'Install Proxmox ifupdown2 before setup' >&2; exit 1; }
source_dir=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
state=/root/.homevlad-node
install -d -m 0700 "$state"
account=${token%%!*}
pvesh get "/nodes/$node/status" --output-format json >/dev/null
# New panel registrations do not need a manually created API token.
if ! pveum user token list "$account" --output-format json 2>/dev/null | python3 -c 'import json,sys; sys.exit(0 if any(r["tokenid"]==sys.argv[1] for r in json.load(sys.stdin)) else 1)' "${token#*!}"; then
    [[ $account == homevlad-billing@pve && ${token#*!} =~ ^homevlad-node-[0-9]+-v1$ ]] || exit 2
    bash "$source_dir/setup-homevlad-node.sh" "${token#*!}" >"$state/setup-create.log" 2>&1
fi
exec 9>"$state/setup.lock"
flock -n 9
pveum user token list "$account" --output-format json | python3 -c 'import json,sys,time
rows=[r for r in json.load(sys.stdin) if r["tokenid"]==sys.argv[1]]
assert len(rows)==1 and int(rows[0].get("privsep",0))==1 and (not rows[0].get("expire") or rows[0]["expire"]>time.time()), "Existing non-expired privilege-separated token required"
' "${token#*!}"
audit="$state/before-$(date -u +%Y%m%dT%H%M%S)-$$.json"
pveum acl list --output-format json > "$audit"
logfile="$state/setup-last.log"
{
    ensure_role() {
        local role=$1 privileges=$2
        if ! pveum role add "$role" --privs "$privileges" 2>/dev/null; then
            pveum role list --output-format json | python3 -c 'import json,re,sys
rows=[r for r in json.load(sys.stdin) if r["roleid"]==sys.argv[1]]
assert len(rows)==1 and set(filter(None,re.split(r"[\s,]+",rows[0].get("privs",""))))==set(sys.argv[2].split()), "Existing role differs from requested policy"
' "$role" "$privileges"
        fi
    }
    while IFS='|' read -r role scope privileges; do
        ensure_role "$role" "$privileges"
        pveum acl modify "$scope" --roles "$role" --users "$account" --propagate 1
        pveum acl modify "$scope" --roles "$role" --tokens "$token" --propagate 1
    done <<'POLICY'
HomeVladAuditV1|/|Sys.Audit
HomeVladGuestsV1|/vms|VM.Allocate VM.Audit VM.Clone VM.Console VM.PowerMgmt VM.Config.CPU VM.Config.Memory VM.Config.Disk VM.Config.Network VM.Config.Options VM.Config.CDROM VM.Config.HWType VM.Config.Cloudinit VM.GuestAgent.Audit
HomeVladStorageV1|/storage|Datastore.Audit Datastore.AllocateSpace Datastore.AllocateTemplate
HomeVladNetworksV1|/sdn/zones|SDN.Audit SDN.Use
POLICY
    ensure_role HomeVladPrivateNetworksV1 Sys.Modify
    pveum acl modify "/nodes/$node" --roles HomeVladPrivateNetworksV1,HomeVladAuditV1 --users "$account" --propagate 0
    pveum acl modify "/nodes/$node" --roles HomeVladPrivateNetworksV1,HomeVladAuditV1 --tokens "$token" --propagate 0
    bash "$source_dir/install-qemu-agent-snippet.sh" "$token"
    bash "$source_dir/install-network-services.sh"
    bash "$source_dir/install-guest-password.sh"
} >"$logfile" 2>&1
python3 -c 'import json,sys,os
result={"ready":True,"node":sys.argv[1],"token":sys.argv[2],"network_services":True,"guest_password_reset":True}
path="/root/.homevlad-node/"+sys.argv[2].split("!",1)[1]+".json"
if os.path.isfile(path):
    with open(path) as f: saved=json.load(f)
    assert saved["full-tokenid"]==sys.argv[2] and saved["info"]["privsep"]
    result["secret"]=saved["value"]
print(json.dumps(result))' "$node" "$token"
