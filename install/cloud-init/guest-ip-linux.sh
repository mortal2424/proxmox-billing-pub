#!/bin/sh
set -eu
export LC_ALL=C
mac=$1
addr=$2
mode=$3
dev=''
for path in /sys/class/net/*; do
    [ "$(cat "$path/address")" = "$mac" ] || continue
    [ -z "$dev" ] || exit 11
    dev=${path##*/}
done
case "$dev" in ''|lo|*[!a-zA-Z0-9_.-]*) exit 11;; esac
command -v ip >/dev/null || exit 12
[ ! -e "/sys/class/net/$dev/master" ] || exit 13
[ -z "$(ip -4 route show default dev "$dev")" ] || exit 13
[ -z "$(ip -4 -o addr show dev "$dev" scope global)" ] || exit 13
name=homevlad-$(echo "$mac" | tr -d :)
manager=''
if command -v nmcli >/dev/null && nmcli -t -f RUNNING general 2>/dev/null | grep -qx running &&
    ! nmcli -g GENERAL.STATE device show "$dev" | grep -q unmanaged; then
    manager=NetworkManager
elif command -v networkctl >/dev/null && systemctl is-active --quiet systemd-networkd; then
    manager=networkd
elif [ -d /etc/network/interfaces.d ] && grep -qE '^[[:space:]]*source(-directory)?[[:space:]]+(/etc/network/)?interfaces.d' /etc/network/interfaces; then
    manager=ifupdown
fi
[ -n "$manager" ] || exit 12
if [ "$mode" = check ]; then echo "$manager"; exit 0; fi
[ "$mode" = apply ] || exit 11
ip link set dev "$dev" up
if command -v arping >/dev/null && arping -V 2>&1 | grep -qi iputils; then
    arping -D -q -I "$dev" -c 2 -w 3 "$addr" || exit 14
fi
[ -z "$(ip -4 -o addr show dev "$dev" scope global)" ] || exit 13
case "$manager" in
    NetworkManager)
        if nmcli -g NAME connection show | grep -Fxq "$name"; then
            [ "$(nmcli -g 802-3-ethernet.mac-address con show "$name" | tr A-F a-f | tr -d '\\')" = "$mac" ] || exit 13
            nmcli con modify "$name" ipv4.addresses "$addr/24" ipv4.method manual ipv4.never-default yes
        else
            nmcli con add type ethernet con-name "$name" ifname "$dev" 802-3-ethernet.mac-address "$mac" connection.autoconnect yes connection.autoconnect-priority 100 ipv4.method manual ipv4.addresses "$addr/24" ipv4.never-default yes ipv6.method link-local
        fi
        nmcli -w 12 con up "$name" ifname "$dev"
        ;;
    networkd)
        install -d -m 0755 /etc/systemd/network
        f="/etc/systemd/network/05-$name.network"
        printf '[Match]\nMACAddress=%s\n[Network]\nAddress=%s/24\nDHCP=no\nIPv6AcceptRA=no\n' "$mac" "$addr" > "$f"
        networkctl reload
        networkctl reconfigure "$dev"
        ;;
    ifupdown)
        f="/etc/network/interfaces.d/$name"
        printf 'allow-hotplug %s\niface %s inet static\n    address %s/24\n    pre-up test "$(cat /sys/class/net/%s/address)" = "%s"\n' "$dev" "$dev" "$addr" "$dev" "$mac" > "$f"
        ip address add "$addr/24" dev "$dev"
        ;;
esac
for i in 1 2 3 4 5; do
    if ip -4 -o addr show dev "$dev" | grep -Fq " $addr/24 "; then exit 0; fi
    sleep 1
done
exit 15
