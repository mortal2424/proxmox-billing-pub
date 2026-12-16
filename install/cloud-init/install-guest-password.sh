#!/usr/bin/env bash
set -euo pipefail
[[ $EUID == 0 ]] || exit 2
source_dir=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
target=/usr/local/lib/homevlad-node-setup
install -d -m 0755 "$target"
test -x /usr/sbin/pct
tmp=$(mktemp "$target/.guest-password.XXXXXXXX")
trap 'rm -f -- "$tmp"' EXIT
sed 's/\r$//' "$source_dir/guest-password.pl" > "$tmp"
perl -c "$tmp" >&2
chmod 0700 "$tmp"
mv -f -- "$tmp" "$target/guest-password.pl"
