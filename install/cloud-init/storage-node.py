#!/usr/bin/python3
import json,sys,os,re,subprocess as sp,ipaddress,pathlib
def check(ok):
    if not ok: raise ValueError("storage identity mismatch")
def run(*args,data=None):
    return sp.check_output(args,input=data,timeout=175)
vid,marker=sys.argv[1].split(':')
check(re.fullmatch('[1-9][0-9]{2,8}',vid) and re.fullmatch('[a-f0-9]{32}',marker))
cfg=dict(line.split(': ',1) for line in run('qm','config',vid,'--current','1').decode().splitlines() if ': ' in line)
check(cfg['name']=='hvst-'+marker[:16] and cfg['description'].strip()=='HomeVlad storage '+marker and not {'lock','template','protection'}.intersection(cfg))
br='vmbr8'+vid
ns='hvst'+vid
peer='hvp'+vid
alias='hv-storage-'+marker
path=pathlib.Path('/sys/class/net')/br
mac=':'.join(re.findall('..',marker[:10]))
op=sys.argv[2]
if op in ('prepare','release'):
    check('stopped' in run('qm','status',vid).decode())
    if path.exists():
        check((path/'ifalias').read_text().strip()==alias)
        if op=='release':
            if os.path.exists('/run/netns/'+ns): run('ip','netns','del',ns)
            run('ip','link','del',br)
    elif op=='prepare':
        check(not os.path.exists('/run/netns/'+ns))
        run('ip','link','add',br,'type','bridge')
        run('ip','link','set',br,'alias',alias)
        run('ip','link','set',br,'up')
        run('ip','netns','add',ns)
        run('ip','link','add',peer,'type','veth','peer','name','eth0','netns',ns)
        run('ip','link','set',peer,'master',br,'up')
        run('ip','-n',ns,'addr','add','169.254.238.1/30','dev','eth0')
        run('ip','-n',ns,'link','set','eth0','up')
    print('OK')
    sys.exit()
disk=cfg['virtio1'].split(',')
check('serial=hv'+marker[:16] in disk and re.fullmatch('hv-(s3|files):'+vid+'/vm-'+vid+'-disk-[0-9]+.raw',disk[0]))
obj=disk[0].startswith('hv-s3:')
if obj:
    check((path/'ifalias').read_text().strip()==alias and 'bridge='+br in cfg['net1'].split(',') and cfg['net1'].lower().startswith('virtio=06:'+mac+','))
if op=='stream':
    check(obj)
    os.execv('/usr/sbin/ip',['ip','netns','exec',ns,'socat','STDIO','TCP:169.254.238.2:8080,connect-timeout=5'])
check(op=='configure')
kind,name,addr,subnet,key,gib,bridge=json.loads(sys.stdin.buffer.read(1024))
check(kind in (['Swift','S3'] if obj else ['NFS','SMB']))
check(re.fullmatch('[a-z][a-z0-9-]{2,62}',name) and re.fullmatch('[a-f0-9]{48}',key))
net=ipaddress.IPv4Network(subnet)
check(net.prefixlen==24 and ipaddress.IPv4Address(addr) in list(net.hosts())[-4:])
check(type(gib)==int and 1<=gib<=1024 and 'size='+str(gib)+'G' in disk)
check(re.fullmatch('vmbr[0-9]+',bridge) and 'bridge='+bridge in cfg['net0'].split(',') and cfg['net0'].lower().startswith('virtio=02:'+mac+','))
body=f'{kind} {marker} {name} 02:{mac} {addr} {subnet} {key} {gib}\n'
code="""import pathlib,sys,os,subprocess
os.umask(0o077)
p=pathlib.Path('/etc/hv-store')
data=sys.stdin.buffer.read()
if not p.exists():
    with p.open('xb') as f:f.write(data)
if p.read_bytes()!=data:sys.exit(1)
subprocess.run(['systemctl','start','homevlad-storage'],check=True)
print(pathlib.Path('/run/hv-store-ready').read_text().strip())"""
r=json.loads(run('qm','guest','exec',vid,'--pass-stdin','1','--timeout','160','--','/usr/bin/python3','-I','-c',code,data=body.encode()))
check(r.get('exitcode')==0 and r['out-data'].strip()==marker)
print('OK')
