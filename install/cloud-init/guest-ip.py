#!/usr/bin/python3
"""Fixed, MAC-scoped network provisioning. No command, path or script supplied by the panel."""
import base64
import ipaddress
import json
from pathlib import Path
import re
import subprocess
import sys

HERE = Path(__file__).resolve().parent


def qm(*args):
    return subprocess.run(['/usr/sbin/qm', *args], check=True, timeout=35,
                          stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, text=True).stdout


def configure(vmid, data):
    if not re.fullmatch(r'[1-9][0-9]{2,8}', vmid):
        return 'invalid'
    slot, mac, bridge = data['slot'], data['mac'].lower(), data['bridge']
    addr, mode = data['address'], data['mode']
    if not (re.fullmatch(r'net(?:[1-9]|[12][0-9]|3[01])', slot)
            and re.fullmatch(r'02(:[0-9a-f]{2}){5}', mac)
            and re.fullmatch(r'vmbr[0-9]{9}', bridge)
            and mode in ('check','apply')):
        return 'invalid'
    ip = ipaddress.IPv4Address(addr)
    if str(ip) != addr or not 10 <= int(ip) % 256 <= 254 or not any(
            ip in ipaddress.ip_network(net) for net in ('10.0.0.0/8','172.16.0.0/12','192.168.0.0/16')):
        return 'invalid'
    cfg = dict(line.split(': ',1) for line in qm('config',vmid,'--current').splitlines() if ': ' in line)
    if ('lock' in cfg or cfg.get('template') == '1'
            or not re.fullmatch('HomeVlad provisioning [a-f0-9]{32}',cfg.get('description',''))
            or cfg['description'] != data['marker']):
        return 'invalid'
    nic = cfg.get(slot,'').lower().split(',')
    if ('virtio='+mac not in nic or 'bridge='+bridge not in nic
            or any(mac in v.lower() for k,v in cfg.items() if k != slot and re.fullmatch('net[0-9]+',k))):
        return 'invalid'
    osinfo = json.loads(qm('guest','cmd',vmid,'get-osinfo'))
    windows = osinfo.get('id') in ('mswindows','windows') or osinfo.get('kernel-version','').startswith('Windows')
    if windows:
        script = f"$mac='{mac}';$addr='{addr}';$mode='{mode}';\n"+(HERE/'guest-ip-windows.ps1').read_text()
        cmd = ['powershell.exe','-NoProfile','-NonInteractive','-EncodedCommand',
               base64.b64encode(script.encode('utf-16le')).decode('ascii')]
    elif osinfo.get('kernel-release') and (cfg.get('ostype','').startswith('l') or osinfo.get('id') in (
            'ubuntu','debian','selectos','centos','almalinux','rocky','rhel','fedora','ol','alpine','opensuse','arch','altlinux')):
        cmd = ['/bin/sh','-c',(HERE/'guest-ip-linux.sh').read_text(),'homevlad-ip',mac,addr,mode]
    else:
        return 'unsupported'
    result = json.loads(qm('guest','exec',vmid,'--timeout','26','--',*cmd))
    if not result.get('exited'):
        return 'pending'
    code = result.get('exitcode')
    if code == 0:
        if mode == 'apply':
            return 'configured'
        output=result.get('out-data','').strip()
        return output if output in ('networkd','NetworkManager','ifupdown','Windows') else 'unsupported'
    return {11:'missing',12:'unsupported',13:'busy',14:'conflict'}.get(code,'failed')



# Probe names, addresses and code are fixed here. No caller input enters the guest.
LINUX_PROBE = r"""
export LC_ALL=C PATH=/usr/sbin:/usr/bin:/sbin:/bin
command -v ip >/dev/null || exit 10
if command -v timeout >/dev/null && command -v bash >/dev/null; then
    check() { timeout 4 bash -c 'exec 3<>/dev/tcp/$1/443' probe "$1" 2>/dev/null; }
elif command -v curl >/dev/null; then
    check() { curl -q --noproxy '*' -sI --max-time 4 "https://$1/" >/dev/null; }
else
    exit 10
fi
for dst in 1.1.1.1 8.8.8.8; do
    route=$(ip -4 route get "$dst" 2>&1) || {
        case "$route" in
            *unreachable*|*'No route'*) echo "no_route - - -";;
            *) echo "unknown - - -";;
        esac
        continue
    }
    dev= gw=-
    set -- $route
    while [ "$#" -gt 1 ]; do
        case "$1" in dev) dev=$2;; via) gw=$2;; esac
        shift
    done
    if check "$dst"; then state=online; else state=failed; fi
    mac=$(cat "/sys/class/net/$dev/address" 2>/dev/null)
    peer=-
    if [ "$gw" != - ]; then
        set -- $(ip -4 neigh show to "$gw" dev "$dev" 2>/dev/null)
        while [ "$#" -gt 1 ]; do
            if [ "$1" = lladdr ]; then peer=$2; break; fi
            shift
        done
    fi
    echo "$state $gw ${mac:--} $peer"
done
"""

WINDOWS_PROBE = r"""
$ErrorActionPreference='Stop'
foreach ($dst in '1.1.1.1','8.8.8.8') {
    $route = Find-NetRoute -RemoteIPAddress $dst -ErrorAction SilentlyContinue |
        Where-Object { $_.NextHop } | Select-Object -First 1
    if (!$route) { Write-Output 'unknown - - -'; continue }
    $idx=$route.InterfaceIndex
    $gw=$route.NextHop
    $mac=(Get-NetAdapter -InterfaceIndex $idx -ErrorAction SilentlyContinue).MacAddress
    $state='failed'
    $tcp=New-Object Net.Sockets.TcpClient
    try {
        $job=$tcp.BeginConnect($dst,443,$null,$null)
        if ($job.AsyncWaitHandle.WaitOne(4000)) { $tcp.EndConnect($job); $state='online' }
    } catch {} finally { $tcp.Dispose() }
    $peer=(Get-NetNeighbor -InterfaceIndex $idx -IPAddress $gw -ErrorAction SilentlyContinue | Select-Object -First 1).LinkLayerAddress
    if (!$peer) { $peer='-' }
    if (!$mac) { $mac='-' }
    Write-Output "$state $gw $mac $peer"
}
"""


def probe(vmid, data):
    if set(data) != {'mode', 'marker'} or not re.fullmatch(r'[1-9][0-9]{2,8}', vmid):
        return 'invalid'
    cfg = dict(line.split(': ', 1) for line in qm('config', vmid, '--current').splitlines() if ': ' in line)
    if ('lock' in cfg or cfg.get('template') == '1' or not cfg.get('agent')
            or not re.fullmatch('HomeVlad provisioning [a-f0-9]{32}', cfg.get('description', ''))
            or data['marker'] != cfg['description']):
        return 'invalid'
    info = json.loads(qm('guest', 'cmd', vmid, 'get-osinfo'))
    if info.get('id') in ('windows', 'mswindows') or info.get('kernel-version', '').startswith('Windows'):
        cmd = ['powershell.exe', '-NoProfile', '-NonInteractive', '-EncodedCommand',
               base64.b64encode(WINDOWS_PROBE.encode('utf-16le')).decode('ascii')]
    elif info.get('kernel-release'):
        cmd = ['/bin/sh', '-c', LINUX_PROBE]
    else:
        return 'unsupported'
    result = json.loads(qm('guest', 'exec', vmid, '--timeout', '22', '--', *cmd))
    if not result.get('exited') or result.get('exitcode') != 0:
        return 'unsupported'
    return summarize(result.get('out-data', ''), cfg)


def probe_lxc(vmid, data):
    if set(data) != {'mode', 'marker'} or not re.fullmatch(r'[1-9][0-9]{2,8}', vmid):
        return 'invalid'
    pct = '/usr/sbin/pct'
    config = subprocess.check_output([pct, 'config', vmid, '--current'], text=True, timeout=8)
    cfg = dict(line.split(': ', 1) for line in config.splitlines() if ': ' in line)
    cfg['description'] = cfg.get('description', '').removesuffix('%0A')
    if ('lock' in cfg or cfg.get('template') == '1' or cfg.get('unprivileged') != '1'
            or not re.fullmatch('HomeVlad provisioning [a-f0-9]{32}', cfg.get('description', ''))
            or cfg['description'] != data['marker']):
        return 'invalid'
    cmd = [pct, 'exec', vmid, '--keep-env', '0', '--', '/bin/sh', '-c', LINUX_PROBE]
    with subprocess.Popen(cmd, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL,
                          start_new_session=True) as process:
        import os
        import signal
        try:
            process.wait(timeout=20)
            if process.returncode != 0:
                return 'unsupported'
            os.set_blocking(process.stdout.fileno(), False)
            return summarize(process.stdout.read(1024).decode('ascii'), cfg)
        except subprocess.TimeoutExpired:
            os.killpg(process.pid, signal.SIGKILL)
            return 'failed'


def summarize(output, cfg):
    rows = output.strip().splitlines()
    if len(rows) != 2:
        return 'failed'
    samples = []
    for line in rows:
        state, gw, mac, peer = line.lower().split()
        if state not in ('online', 'failed', 'no_route', 'unknown'):
            return 'invalid'
        mac, peer = mac.replace('-', ':'), peer.replace('-', ':')
        slots = [k for k, v in cfg.items() if re.fullmatch(r'net[0-9]+', k)
                 and re.fullmatch(r'(?:[a-f0-9]{2}:){5}[a-f0-9]{2}', mac)
                 and (v.lower().split(',')[0].endswith('=' + mac) or 'hwaddr=' + mac in v.lower().split(','))
                 and 'link_down=1' not in v.split(',')]
        samples.append(dict(state=state, gateway=str(ipaddress.IPv4Address(gw)) if gw != '-' else None,
                            slot=slots[0] if len(slots)==1 else None,
                            peer=peer.upper() if re.fullmatch(r'(?:[a-f0-9]{2}:){5}[a-f0-9]{2}', peer) else None))
    return json.dumps(samples)


if __name__ == '__main__':
    try:
        request = json.loads(sys.stdin.buffer.read(1024))
        operation = {'probe': probe, 'probe_lxc': probe_lxc}.get(request.get('mode'), configure)
        print(operation(sys.argv[1], request))
    except Exception:
        print('failed')
