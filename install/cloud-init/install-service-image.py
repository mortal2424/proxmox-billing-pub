#!/usr/bin/python3
"""Install a pinned raw service disk. No URLs, paths or qm options supplied by the caller."""
import fcntl
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import resource
import socket
import subprocess
import sys
import tempfile

def run(*args):
    return subprocess.check_output(args, timeout=600, stderr=subprocess.DEVNULL).decode().strip()

def install(request):
    engine = request.split('-',1)[0] if request.startswith(('pgsql-','mysql-','storage-')) else None
    if engine:
        request = request[len(engine)+1:]
    version, _, provided = request.partition('-')
    if not re.fullmatch(r'v[1-9][0-9]{0,6}', version):
        raise ValueError()
    fixed = json.loads(Path(__file__).with_name('service-images.json').read_text()).get(version)
    storage = engine == 'storage'
    if storage:
        fixed = json.loads(Path(__file__).with_name('storage-images.json').read_text()).get(version)
    elif engine:
        fixed = json.loads(Path(__file__).with_name('database-images.json').read_text())[engine].get(version)
    digest = fixed or provided
    if not re.fullmatch('[a-f0-9]{64}',digest) or (provided and provided != digest):
        raise ValueError('invalid digest')
    name = 'hv-haproxy-template-' + version
    desc = 'HomeVlad HAProxy template ' + version
    if storage:
        name = 'hv-storage-template-' + version
        desc = 'HomeVlad storage template ' + version
    elif engine:
        name = 'hv-db-'+engine+'-'+version
        desc = 'HomeVlad DB '+engine+' '+version
    # Bind new versions to the digest received over the authenticated forced SSH channel.
    if not fixed:
        desc += ' sha256=' + digest
    host = socket.gethostname().split('.')[0]
    base = '/nodes/' + host
    def inventory(path):
        return json.loads(run('pvesh','get',base+path,'--output-format','json'))
    for vm in inventory('/qemu'):
        if vm.get('name') == name:
            vid = str(vm['vmid'])
            cfg = dict(line.split(': ',1) for line in run('qm','config',vid).splitlines() if ': ' in line)
            if cfg.get('template') != '1' or cfg.get('description') != desc or vm['status'] != 'stopped':
                raise RuntimeError('conflicting template')
            return vid
    stores = [s for s in inventory('/storage') if s.get('active') and 'images' in s.get('content','').split(',')
              and not int(s.get('shared',0)) and int(s.get('avail',0)) > 8*1024**3
              and s['type'] in ('lvmthin','dir','zfspool','lvm')]
    store = max(stores,key=lambda s:(s['type'] in ('lvmthin','zfspool'),int(s['avail'])))['storage']
    if shutil.disk_usage('/var/tmp').free < 11*1024**3:
        raise RuntimeError('staging space')
    with tempfile.TemporaryDirectory(dir='/var/tmp',prefix='hv-image-') as tmp:
        archive = Path(tmp)/'image.zst'
        raw = Path(tmp)/'disk.raw'
        sha = hashlib.sha256()
        with archive.open('wb') as out:
            while chunk := sys.stdin.buffer.read(1048576):
                if out.tell()+len(chunk)>2*1024**3:
                    raise ValueError()
                sha.update(chunk)
                out.write(chunk)
        if sha.hexdigest()!=digest:
            raise ValueError('checksum')
        raw_size = (3584 if engine and not storage else 3072)*1024**2
        def limit_disk():
            resource.setrlimit(resource.RLIMIT_FSIZE,(raw_size,raw_size))
        subprocess.run(['zstd','-q','-M128MB','-d',str(archive),'-o',str(raw)],check=True,timeout=240,preexec_fn=limit_disk)
        if raw.stat().st_size!=raw_size:
            raise ValueError('size')
        # Never allow auto-detection of untrusted backing paths by the importer.
        disk = Path(tmp)/'system.qcow2'
        run('qemu-img','convert','-f','raw','-O','qcow2',str(raw),str(disk))
        used = {int(x['vmid']) for x in json.loads(run('pvesh','get','/cluster/resources','--type','vm','--output-format','json'))}
        vid = str(next(i for i in range(980151 if storage else 980101 if engine else 980021,981000) if i not in used))
        run('pvesh','get','/cluster/nextid','--vmid',vid)
        if not re.fullmatch('[1-9][0-9]{2,8}',vid):
            raise ValueError()
        run('qm','create',vid,'--name',name,'--description',desc,'--memory','1536' if storage else '2048' if engine else '1024','--cores','2' if engine else '1',
            '--ostype','l26','--agent','enabled=1','--scsihw','virtio-scsi-single',
            '--scsi0',store+':0,import-from='+str(disk)+',discard=on','--boot','order=scsi0',
            '--serial0','socket','--onboot','0')
        run('qm','template',vid)
        return vid

if __name__=='__main__':
    os.umask(0o077)
    with open('/run/homevlad-image.lock','a') as lock:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        print(install(sys.argv[1]))
