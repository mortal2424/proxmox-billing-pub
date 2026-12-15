#!/bin/bash
# Run as root on the Proxmox cluster. No credentials or token regeneration.
set -euo pipefail
if [[ $EUID -ne 0 || $# -ne 2 ]]; then
    echo 'Usage as root: bash proxmox-enable-private-networks.sh NODE TOKEN_ID' >&2
    exit 2
fi
node=$1
token=$2
[[ $node =~ ^[A-Za-z0-9_.-]+$ && $token =~ ^homevlad-billing@pve!homevlad-node-[0-9]+-v1$ ]] || exit 2
role=HomeVladPrivateNetworksV1
# Stop if an existing role with this name has other privileges; never overwrite it.
role_state=$(pveum role list --output-format json | python3 -c 'import json,sys; r=[r for r in json.load(sys.stdin) if r["roleid"]=="HomeVladPrivateNetworksV1"]; print("missing" if not r else "ok" if set(r[0].get("privs", "").replace(",", " ").split())=={"Sys.Modify"} else "conflict")')
case "$role_state" in
    missing) pveum role add "$role" --privs Sys.Modify ;;
    ok) ;;
    *) echo 'Role conflict: no permissions changed' >&2; exit 1 ;;
esac
pvesh get "/nodes/$node/status" --output-format json >/dev/null
pveum user token list homevlad-billing@pve --output-format json | python3 -c 'import json,sys; name=sys.argv[1].split("!",1)[1]; rows=[r for r in json.load(sys.stdin) if r["tokenid"]==name]; assert len(rows)==1 and rows[0].get("privsep",0), "Expected existing privilege-separated token"' "$token"
pveum acl modify "/nodes/$node" --users homevlad-billing@pve --roles "$role,HomeVladAuditV1" --propagate 0
pveum acl modify "/nodes/$node" --tokens "$token" --roles "$role,HomeVladAuditV1" --propagate 0
echo "Enabled private bridge management only at /nodes/$node for $token"
