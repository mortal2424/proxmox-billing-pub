#!/usr/bin/python3
"""Stream a pinned Windows reference into a Proxmox Import store, never publish it."""
import sys
import os
import stat
import socket
from pathlib import Path
import subprocess
import shutil
import re
import json
import hashlib
import tempfile

def require(ok):
    if not ok:
        raise ValueError('invalid reference')

def run(*args):
    return subprocess.check_output(args,timeout=120,text=True).strip()

year,store,digest=sys.argv[1].split(':')
require(year in ('2022','2025') and re.fullmatch('[A-Za-z0-9][A-Za-z0-9_.-]{0,63}',store))
meta=json.loads(Path(__file__).with_name('windows-references.json').read_text())[year]
require(meta['sha256']==digest and re.fullmatch('[a-f0-9]{64}',digest))
size=meta['bytes']
require(0<size<=55*1024**3)
stores=json.loads(run('pvesh','get','/nodes/'+socket.gethostname().split('.')[0]+'/storage','--output-format','json'))
require(any(s['storage']==store and s.get('active') and 'import' in s.get('content','').split(',') for s in stores))
filename='hv-reference-windows-server-'+year+'-'+digest[:12]+'.qcow2'
dest=Path(run('pvesm','path',store+':import/'+filename))
require(dest.is_absolute() and dest.name==filename and dest.parent.name=='import' and not dest.parent.is_symlink())
dest.parent.mkdir(exist_ok=True)
os.umask(0o077)
if dest.exists():
    require(not dest.is_symlink() and stat.S_ISREG(dest.stat().st_mode) and dest.stat().st_size==size)
    with dest.open('rb') as src:
        sha=hashlib.sha256()
        while chunk:=src.read(1048576):
            sha.update(chunk)
        require(sha.hexdigest()==digest)
else:
    require(shutil.disk_usage(dest.parent).free>size+2*1024**3)
    with tempfile.TemporaryDirectory(dir=dest.parent,prefix='.hv-transfer-') as stage:
        path=Path(stage)/'disk.part'
        with path.open('xb') as tmp:
            sha=hashlib.sha256()
            while chunk:=sys.stdin.buffer.read(1048576):
                require(tmp.tell()+len(chunk)<=size)
                sha.update(chunk)
                tmp.write(chunk)
            require(tmp.tell()==size and sha.hexdigest()==digest)
            tmp.flush()
            os.fsync(tmp.fileno())
        info=json.loads(run('qemu-img','info','--output=json','-f','qcow2',str(path)))
        require(info['virtual-size']==50*1024**3 and 'backing-filename' not in info)
        if os.name=='nt':
            os.rename(path,dest)  # Fails if the destination already exists on Windows.
        else:
            os.link(path,dest)
print(filename)
