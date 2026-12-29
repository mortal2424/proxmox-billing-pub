#!/usr/bin/python3
"""Fixed Proxmox command and matching appliance entry point. Never accept shell or HAProxy text."""
import ipaddress
import hashlib
import tempfile
import json
import os
from pathlib import Path
import re
import subprocess
import sys

STATE = Path('/etc/homevlad-lb.json')
CONFIG = Path('/etc/haproxy/haproxy.cfg')
ENTRY = '/usr/local/sbin/homevlad-lb'


def check(ok):
    if not ok:
        raise ValueError('invalid service request')


def number(value, maximum=65535):
    check(type(value) is int and 1 <= value <= maximum)
    return value


def render(data):
    address = ipaddress.IPv4Address(data['address'])
    network = ipaddress.IPv4Network(data['subnet'])
    check(network.prefixlen == 24 and address in network and 251 <= int(address) % 256 <= 254)
    check(any(network.subnet_of(ipaddress.ip_network(block)) for block in
              ('10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16')))
    check(re.fullmatch('02(:[0-9a-f]{2}){5}', data['mac']))
    check(re.fullmatch('vmbr[0-9]{9}', data['bridge']))
    check(re.fullmatch('[a-f0-9]{32}', data['marker']))
    mode, algorithm = data['mode'], data['algorithm']
    check(mode in ('tcp','http') and algorithm in ('roundrobin','leastconn','source'))
    port = number(data['port'])
    tls = data.get('tls_file','')
    if tls:
        check(mode=='http' and re.fullmatch(r'hv-[a-f0-9]{64}\.pem', tls))
    suffix = ' ssl crt /etc/haproxy/'+tls+' ssl-min-ver TLSv1.2' if tls else ''
    cfg = f"""global
    user haproxy
    group haproxy
    maxconn 2048

defaults
    mode {mode}
    timeout connect 5s
    timeout client 60s
    timeout server 60s
    timeout check 3s

frontend ingress
    bind {address}:{port}{suffix}
    default_backend members

backend members
    balance {algorithm}
"""
    if mode == 'http':
        check(re.fullmatch('/[a-zA-Z0-9_./-]{0,119}',data['path']))
        cfg += '    option httpchk GET '+data['path']+'\n    http-check expect rstatus ^[23]\n'
    else:
        cfg += '    option tcp-check\n'
    check(isinstance(data['targets'],dict) and 1 <= len(data['targets']) <= 32)
    seen = set()
    for key, server in data['targets'].items():
        check(re.fullmatch('[1-9][0-9]{0,9}',key))
        ip = ipaddress.IPv4Address(server['ip'])
        check(ip in network and 1 < int(ip)%256 < 255 and ip != address and ip not in seen)
        seen.add(ip)
        cfg += f"    server guest_{key} {ip}:{number(server['port'])} weight {number(server['weight'],256)} check inter 5s fall 3 rise 2\n"
    return cfg


def run(*args, payload=None):
    return subprocess.run(args, input=payload, check=True, capture_output=True, timeout=40).stdout.decode()


def node(vmid, data):
    check(re.fullmatch('[1-9][0-9]{2,8}',vmid))
    check('tls_file' not in data)
    if data.get('tls_update'):
        check(data.get('mode')=='https')
    else:
        render(dict(data,mode='http') if data.get('mode')=='https' else data)
    raw = run('/usr/sbin/qm','config',vmid,'--current')
    conf = dict(x.split(': ',1) for x in raw.splitlines() if ': ' in x)
    marker = data['marker']
    check(re.fullmatch('[a-f0-9]{32}',marker))
    check(re.fullmatch('02(:[0-9a-f]{2}){5}',data['mac']) and re.fullmatch('vmbr[0-9]{9}',data['bridge']))
    check('lock' not in conf and not int(conf.get('template','0')))
    check(conf.get('description') == 'HomeVlad LB '+marker and conf.get('name')=='hvlb-'+marker[:16])
    check([k for k in conf if re.fullmatch('net[0-9]+',k)] == ['net0'])
    nic = conf['net0'].lower().split(',')
    check('virtio='+data['mac'] in nic and 'bridge='+data['bridge'] in nic)
    # The loader and source come exclusively from this root-owned node file.
    if data['mode']=='https':
        source=Path(__file__).read_bytes()
        loader="""import sys,os,tempfile
src=sys.stdin.buffer.read()
assert len(src)==%d
import hashlib
assert hashlib.sha256(src).hexdigest()=='%s'
fd,tmp=tempfile.mkstemp(dir='/usr/local/sbin')
with os.fdopen(fd,'wb') as f:
    f.write(src)
os.chmod(tmp,0o700)
os.replace(tmp,'/usr/local/sbin/homevlad-lb')
""" % (len(source),hashlib.sha256(source).hexdigest())
        installed=json.loads(run('/usr/sbin/qm','guest','exec',vmid,'--timeout','12','--pass-stdin','1','--',
                                 '/usr/bin/python3','-I','-c',loader,payload=source))
        check(installed.get('exited') and installed.get('exitcode')==0)
    reply=json.loads(run('/usr/sbin/qm','guest','exec',vmid,'--timeout','32','--pass-stdin','1','--',
                         '/usr/bin/python3','-I',ENTRY,'apply',payload=json.dumps(data).encode()))
    check(reply.get('exited'))
    if reply.get('exitcode')==12:
        print('conflict')
        return
    check(reply.get('exitcode')==0 and reply.get('out-data','').strip()=='active')
    print('active')


def write(path, content):
    with tempfile.NamedTemporaryFile(mode='w',dir=path.parent,delete=False) as stream:
        stream.write(content)
    os.replace(stream.name,path)


def interface(data):
    links=json.loads(run('/usr/sbin/ip','-j','link','show'))
    links=[link for link in links if link['ifname'] != 'lo']
    check(len(links)==1 and links[0]['address'].lower()==data['mac'])
    dev=links[0]['ifname']
    run('/usr/sbin/ip','link','set',dev,'up')
    existing=json.loads(run('/usr/sbin/ip','-j','-4','address','show','dev',dev))
    addresses=[a['local'] for link in existing for a in link['addr_info']]
    if data['address'] not in addresses:
        check(not addresses)
        try:
            run('/usr/bin/arping','-D','-q','-c','3','-w','4','-I',dev,data['address'])
        except subprocess.CalledProcessError as exc:
            if exc.returncode==1:
                sys.exit(12)
            raise
        run('/usr/sbin/ip','address','add',data['address']+'/24','dev',dev)


def main():
    os.umask(0o077)
    mode=sys.argv[1]
    if mode=='boot':
        data=json.loads(STATE.read_bytes())
        render(data)
        interface(data)
        return
    raw=sys.stdin.buffer.read(32769)
    check(len(raw)<=32768)
    data=json.loads(raw)
    if mode=='node':
        node(sys.argv[2],data)
        return
    check(mode=='apply')
    previous=STATE.read_text() if STATE.exists() else None
    old=json.loads(previous) if previous else {}
    if old:
        check(all(old[k]==data[k] for k in ('marker','mac','address','bridge')))
    check('tls_file' not in data)
    pem=data.pop('pem',None)
    if data.get('tls_update'):
        check(old.get('mode')=='http' and data['mode']=='https' and (pem or data.get('disable') is True))
        data=dict(old)
        data.pop('tls_file',None)
    elif data['mode']=='https':
        check(pem)
        data['mode']='http'
    else:
        check(not pem)
    if pem:
        check(data['mode']=='http' and isinstance(pem,str) and len(pem)<=16384)
        check(re.fullmatch(r'(?:-----BEGIN CERTIFICATE-----\n[A-Za-z0-9+/=\n]+-----END CERTIFICATE-----\n+)+-----BEGIN PRIVATE KEY-----\n[A-Za-z0-9+/=\n]+-----END PRIVATE KEY-----\n?',pem))
        data['tls_file']='hv-'+hashlib.sha256(pem.encode()).hexdigest()+'.pem'
    cfg=render(data)
    interface(data)
    tmp=CONFIG.with_suffix('.check')
    prior_cfg=CONFIG.read_text() if CONFIG.exists() else None
    tls=CONFIG.parent/data['tls_file'] if pem else None
    old_tls=old.get('tls_file','')
    replaced=False
    try:
        if tls:
            write(tls,pem)
        write(tmp,cfg)
        run('/usr/sbin/haproxy','-c','-f',str(tmp))
        os.replace(tmp,CONFIG)
        replaced=True
        write(STATE,json.dumps(data))
        run('/usr/bin/systemctl','restart','homevlad-lb.service')
        run('/usr/bin/systemctl','is-active','--quiet','homevlad-lb.service')
    except Exception:
        if replaced:
            if prior_cfg is not None:
                write(CONFIG,prior_cfg)
            if previous is not None:
                write(STATE,previous)
                run('/usr/bin/systemctl','restart','homevlad-lb.service')
            else:
                STATE.unlink(missing_ok=True)
        if tls and tls.name!=old_tls:
            tls.unlink(missing_ok=True)
        raise
    if old_tls!=data.get('tls_file') and re.fullmatch(r'hv-[a-f0-9]{64}\.pem',old_tls):
        (CONFIG.parent/old_tls).unlink(missing_ok=True)
    print('active')


if __name__=='__main__':
    main()
