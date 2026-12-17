#!/usr/bin/python3
"""Restricted DB appliance channel. Only accept a fixed operation and typed fields."""
import base64
import contextlib
import fcntl
import ipaddress
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import time
from cryptography.hazmat.primitives.ciphers.aead import AESGCM

def check(condition):
    if not condition:
        raise ValueError('invalid request')

def cmd(*args):
    return subprocess.check_output(args,timeout=20,text=True).strip()

def verify():
    c=dict(line.split(': ',1) for line in cmd('qm','config',vid,'--current').splitlines() if ': ' in line)
    check(c.get('name')=='hvdb-'+marker[:16] and c.get('description')=='HomeVlad DB '+marker)
    check('lock' not in c and not int(c.get('template','0')) and [k for k in c if re.fullmatch('net[0-9]+',k)]==['net0'])
    nic=c['net0'].lower().split(',')
    check('virtio='+common['mac'] in nic and 'bridge='+bridge in nic)
    if request['operation']!='export':
        check(cmd('qm','status',vid)=='status: running')

def guest(op,**args):
    payload=json.dumps(dict(common,operation=op,**args)).encode()
    response=subprocess.run(['qm','guest','exec',vid,'--pass-stdin','1','--timeout','350','--',
        '/usr/bin/python3','-I','-c',program],input=payload,capture_output=True,check=True,timeout=365)
    info=json.loads(response.stdout)
    check(info.get('exited') and info.get('exitcode')==0 and not info.get('out-truncated'))
    return json.loads(info['out-data'])

@contextlib.contextmanager
def nas():
    base=Path('/mnt/homevlad-db-backups')
    source=Path('/etc/homevlad/db-nas.source').read_text().strip()
    check(source and cmd('findmnt','-rn','-M',str(base),'-o','SOURCE')==source)
    # Keep an open directory on this mount, even if a lazy unmount is issued.
    fd=os.open(base,os.O_DIRECTORY|os.O_NOFOLLOW)
    try:
        check(cmd('findmnt','-rn','-M',str(base),'-o','SOURCE')==source)
        os.fchdir(fd)
        try:
            os.mkdir(marker,0o700)
        except FileExistsError:
            pass
        sub=os.open(marker,os.O_DIRECTORY|os.O_NOFOLLOW)
        os.fchdir(sub)
        os.close(sub)
        yield
    finally:
        os.chdir('/')
        os.close(fd)

def backup():
    db=request['database']
    check(re.fullmatch('[a-z][a-z0-9_]{0,31}',db))
    key=AESGCM(bytes.fromhex(request['archive_key']))
    with nas():
        if operation=='backup':
            ref=db+'-'+str(int(time.time()))+'-'+os.urandom(4).hex()
            try:
                size=guest('dump',database=db)['size']
                check(0<size<=67108864)
                data=bytearray()
                while len(data)<size:
                    chunk=base64.b64decode(guest('read',offset=len(data))['data'],validate=True)
                    check(0<len(chunk)<=49152)
                    data.extend(chunk)
                check(len(data)==size)
                nonce=os.urandom(12)
                encrypted=nonce+key.encrypt(nonce,bytes(data),(marker+ref).encode())
                tmp=Path(ref+'.tmp')
                with tmp.open('xb') as out:
                    out.write(encrypted)
                    out.flush()
                    os.fsync(out.fileno())
                tmp.rename(ref+'.hvb')
                files=sorted(x for x in os.listdir() if re.fullmatch(db+r'-[0-9]{10}-[0-9a-f]{8}\.hvb',x))
                for old in files[:-7]:
                    os.unlink(old)
                return {'files':[x[:-4] for x in files[-7:]]}
            finally:
                guest('cleanup')
        ref=request['ref']
        check(re.fullmatch('[a-z][a-z0-9_]{0,31}-[0-9]{10}-[0-9a-f]{8}',ref))
        with os.fdopen(os.open(ref+'.hvb',os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK),'rb') as src:
            blob=src.read(67108893)
        check(28<len(blob)<=67108892)
        raw=key.decrypt(blob[:12],blob[12:],(marker+ref).encode())
        if operation=='export':
            sys.stdout.buffer.write(blob)
            sys.exit(0)
        try:
            for offset in range(0,len(raw),49152):
                guest('write',offset=offset,data=base64.b64encode(raw[offset:offset+49152]).decode())
            return guest('restore',database=db,login=request['login'],password=request['password'])
        finally:
            guest('cleanup')

os.umask(0o077)
vid=sys.argv[1]
check(re.fullmatch('[1-9][0-9]{2,8}',vid))
request=json.loads(sys.stdin.buffer.read(4096))
marker=request['marker']
bridge=request['bridge']
check(re.fullmatch('[0-9a-f]{32}',marker) and re.fullmatch('vmbr[0-9]{9}',bridge))
common={k:request[k] for k in ('address','engine')}
common['mac']='02:'+':'.join(marker[i:i+2] for i in range(0,10,2))
check(common['engine'] in ('pgsql','mysql') and ipaddress.IPv4Address(common['address']).is_private)
operation=request['operation']
program=Path(__file__).with_name('database-guest.py').read_text()
with open('/run/hv-db-'+vid+'.lock','a') as lock:
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    verify()
    if operation in ('backup','restore','export'):
        result=backup()
    else:
        check(operation in ('init','status','add','rotate','remove'))
        result=guest(operation,**{k:request[k] for k in ('login','password','database') if k in request})
    print(json.dumps(result))
