"""SSH forced command. Only panel-created zones and their managed A, AAAA and PTR records."""
import fcntl
import os
import re
import subprocess
import sys
import json
import ipaddress
from pathlib import Path

def valid(name):
    return len(name) <= 253 and re.fullmatch(
        r'(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}', name)

def pdns(*args):
    return subprocess.check_output(
        ['/usr/bin/docker', 'exec', 'pdns-master', 'pdnsutil', *args],
        timeout=15, stderr=subprocess.DEVNULL, text=True)

ROOT = Path('/var/lib/hv-pdns')

def save(path, obj):
    tmp = path.with_suffix('.tmp')
    tmp.write_text(json.dumps(obj))
    os.replace(tmp, path)

def refresh(zone):
    for cmd in (['rediscover'], ['purge', zone+'$']):
        subprocess.check_output(['/usr/bin/docker','exec','pdns-master','pdns_control',*cmd],timeout=10)

def create(zone, servers):
    if not valid(zone) or not 1 <= len(servers) <= 8 or not all(map(valid, servers)):
        raise ValueError()
    for item in pdns('zone','list-all').lower().split():
        other = item.rstrip('.')
        if not valid(other) or zone == other or zone.endswith('.'+other) or other.endswith('.'+zone):
            return False
    pdns('zone','create',zone,servers[0]+'.')
    pdns('rrset','replace',zone,zone+'.','SOA','3600',
         f'{servers[0]}. hostmaster.{zone}. 1 10800 3600 604800 3600')
    pdns('rrset','replace',zone,zone+'.','NS','3600',*(s+'.' for s in servers))
    pdns('zone','check',zone)
    save(ROOT / (zone+'.json'), {})
    refresh(zone)
    return True

def apply(zone, name, kind, values, owner, ttl=300):
    path = ROOT / (zone+'.json')
    state = json.loads(path.read_text())
    key = name+' '+kind
    old = state.get(key, {})
    if old and old['owner'] != owner:
        raise ValueError()
    actual = []
    for row in pdns('zone','list',zone).splitlines():
        fields = row.split(None,4)
        if len(fields)<5 or fields[0].lower().rstrip('.') != name:
            continue
        if fields[3]!=kind and 'CNAME' in (fields[3],kind):
            raise ValueError()
        if fields[3]==kind:
            value=fields[4].strip()
            actual.append(value if kind=='TXT' else value.lower().rstrip('.'))
    values = sorted(set(values))
    if sorted(actual) != old.get('values',[]):
        raise ValueError()
    if sorted(actual)==values:
        return
    if values:
        pdns('rrset','replace',zone,name+'.',kind,str(ttl),
             *(v+'.' if kind in ('PTR','MX','CNAME') else v for v in values))
        state[key]={'owner':owner,'values':values}
    else:
        pdns('rrset','delete',zone,name+'.',kind)
        state.pop(key,None)
    save(path,state)
    pdns('zone','increase-serial',zone)
    refresh(zone)

def sync(data):
    zone, label = data['zone'], data['label']
    owner=str(int(data['id']))
    if not valid(zone) or zone.endswith('.arpa') or not valid(label+'.'+zone) or '.' in label:
        raise ValueError()
    name=label+'.'+zone
    if not (ROOT/(zone+'.json')).exists():
        raise ValueError()
    guest=ROOT / ('guest-'+owner+'.json')
    old=json.loads(guest.read_text()) if guest.exists() else {'name':name,'ptr':{}}
    if old['name']!=name or len(data['ips'])>16:
        raise ValueError()
    ips=[ipaddress.ip_address(i) for i in data['ips']]
    if any(i.is_loopback or i.is_link_local or i.is_multicast or i.is_unspecified for i in ips):
        raise ValueError()
    ptr={}
    for i in ips:
        if str(i) not in data['verified']:
            continue
        reverse=i.reverse_pointer
        for suffix in sorted(data['reverse'],key=len,reverse=True):
            if (reverse.endswith('.'+suffix) and
                re.fullmatch(r'(?:[0-9]+\.){1,3}in-addr\.arpa|(?:[a-f0-9]\.){1,31}ip6\.arpa',suffix)):
                ptr[reverse]=suffix
                break
    for version,kind in ((4,'A'),(6,'AAAA')):
        apply(zone,name,kind,[str(i) for i in ips if i.version==version],owner)
    for reverse,suffix in old['ptr'].items():
        if reverse not in ptr:
            apply(suffix,reverse,'PTR',[],owner)
    for reverse,suffix in ptr.items():
        if not (ROOT/(suffix+'.json')).exists() and not create(suffix,data['ns']):
            raise ValueError()
        apply(suffix,reverse,'PTR',[name],owner)
    save(guest,{'name':name,'ptr':ptr})
    print('synced')

def records(data):
    zone, label, kind = data['zone'], data['host'], data['type']
    if not valid(zone) or zone.endswith('.arpa') or not (ROOT/(zone+'.json')).is_file():
        raise ValueError()
    if not re.fullmatch(r'@|\*|[a-z0-9_][a-z0-9._-]*',label) or '..' in label or label.endswith('.'):
        raise ValueError()
    name = zone if label=='@' else label+'.'+zone
    if len(name)>253 or any(len(x)>63 for x in name.split('.')):
        raise ValueError()
    ttl=int(data['ttl'])
    if kind not in ('A','AAAA','CNAME','MX','TXT') or not 60<=ttl<=604800 or len(data['values'])>128:
        raise ValueError()
    if kind=='CNAME' and (label=='@' or len(data['values'])>1):
        raise ValueError()
    values=[]
    for v in data['values']:
        if not isinstance(v,str) or not v.isprintable() or len(v)>520:
            raise ValueError()
        if kind in ('A','AAAA'):
            ip=ipaddress.ip_address(v)
            if ip.version != (4 if kind=='A' else 6):
                raise ValueError()
            v=str(ip)
        elif kind=='TXT':
            if not re.fullmatch(r'"(?:[^"\\]|\\["\\])*"',v):
                raise ValueError()
        else:
            v=v.rstrip('.')
            target=v
            if kind=='MX':
                priority,target=v.split(' ')
                if not priority.isdigit() or not 0<=int(priority)<=65535:
                    raise ValueError()
            if not valid(target):
                raise ValueError()
        values.append(v)
    apply(zone,name,kind,values,'manual',ttl)
    print('applied')

def main():
    if os.getenv('SSH_ORIGINAL_COMMAND'):
        return 1
    line=sys.stdin.readline(131072)
    os.umask(0o077)
    ROOT.mkdir(mode=0o700,exist_ok=True)
    with open('/run/homevlad-dns.lock','a') as lock:
        fcntl.flock(lock,fcntl.LOCK_EX)
        if line.startswith('{'):
            data=json.loads(line)
            if data.get('op')=='records':
                records(data)
            else:
                sync(data)
            return 0
        zone,*servers=line.strip().split()
        if zone.endswith('.arpa') or not create(zone,servers):
            print('conflict')
            return 2
        print('created')
        return 0

if __name__=='__main__':
    try:
        sys.exit(main())
    except (ValueError,TypeError,KeyError,OSError,subprocess.SubprocessError):
        sys.exit(3)
