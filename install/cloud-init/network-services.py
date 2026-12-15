#!/usr/bin/python3
"""Host-local NAT and dnsmasq. Only HomeVlad-marked bridges; no guest or uplink edits."""
import contextlib, fcntl, ipaddress, json, os, pathlib, re, subprocess, sys, tempfile, time

ROOT=pathlib.Path('/etc/homevlad-networks')
LIB=pathlib.Path('/var/lib/homevlad-networks')
BLOCKED=['0.0.0.0/8','10.0.0.0/8','100.64.0.0/10','127.0.0.0/8','169.254.0.0/16','172.16.0.0/12','192.168.0.0/16','224.0.0.0/4','240.0.0.0/4']

def run(*args, data=None, ok=True):
    p=subprocess.run([str(a) for a in args],input=data,text=True,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=60)
    if ok and p.returncode: raise RuntimeError('Command failed: '+str(args[0])+' '+p.stderr[:600])
    return p

def valid(c):
    if set(c)-{'marker','bridge','subnet','nat','dhcp','transit'}: raise ValueError('Unknown network fields')
    if not re.fullmatch('[a-f0-9]{32}',c.get('marker','')) or not re.fullmatch('vmbr[0-9]{9}',c.get('bridge','')): raise ValueError('Invalid network identity')
    n=ipaddress.ip_network(c.get('subnet',''),strict=True)
    if n.version!=4 or n.prefixlen!=24 or not any(n.subnet_of(ipaddress.ip_network(p)) for p in ['10.0.0.0/8','172.16.0.0/12','192.168.0.0/16']): raise ValueError('RFC1918 /24 required')
    if type(c.get('nat'))is not bool or type(c.get('dhcp'))is not bool: raise ValueError('Boolean settings required')
    if 'transit'in c:
        transit=ipaddress.ip_network(c['transit'],strict=True)
        if transit.prefixlen!=30 or not transit.subnet_of(ipaddress.ip_network('169.254.0.0/16')):raise ValueError('Invalid transit subnet')
    return c

def names(c):
    suffix=c['marker'][:10]
    return {'ns':'hvn'+suffix,'lan':'hvl'+suffix,'wan':'hvw'+suffix,'chain':'HVN_'+suffix.upper(),'nat_chain':'HVN_N'+suffix.upper()}

def write(path,data,mode=0o600):
    path=pathlib.Path(path); path.parent.mkdir(mode=0o700,parents=True,exist_ok=True)
    fd,tmp=tempfile.mkstemp(dir=path.parent)
    try:
        os.fchmod(fd,mode)
        with os.fdopen(fd,'w')as f: f.write(data);f.flush();os.fsync(f.fileno())
        os.replace(tmp,path)
    finally:
        if os.path.exists(tmp):os.unlink(tmp)

@contextlib.contextmanager
def lock(kind):
    with open('/run/lock/homevlad-network-'+kind+'.lock','a')as f:
        fcntl.flock(f,fcntl.LOCK_EX);yield

def load(marker):
    if not re.fullmatch('[a-f0-9]{32}',marker):raise ValueError('Invalid marker')
    return valid(json.loads((ROOT/(marker+'.json')).read_text()))

def check_bridge(c):
    node=run('hostname','-s').stdout.strip()
    r=json.loads(run('pvesh','get','/nodes/'+node+'/network/'+c['bridge'],'--output-format','json').stdout)
    if r.get('type')!='bridge' or r.get('comments','').strip()!='HomeVlad private '+c['marker'] or r.get('bridge_ports','').strip()not in ('','none'):raise ValueError('Unmanaged bridge or physical uplink')
    if any(r.get(k)for k in ['address','address6','cidr','cidr6','gateway','gateway6','ovs_bridge']):raise ValueError('Bridge has host addressing')
    if json.loads(run('ip','-j','link','show','dev',c['bridge']).stdout)[0].get('link_type')!='ether':raise ValueError('Bridge missing')

def allocate(c):
    occupied=set()
    for p in ROOT.glob('*.json'):
        other=load(p.stem)
        if other['marker']!=c['marker'] and 'transit'in other:occupied.add(other['transit'])
    ips=[ipaddress.ip_address(a['local'])for r in json.loads(run('ip','-j','-4','address').stdout)for a in r.get('addr_info',[])if a.get('family')=='inet']
    start=int(c['marker'][:8],16)%15872
    for offset in range(15872):
        idx=256+(start+offset)%15872
        n=ipaddress.ip_network('169.254.%d.%d/30'%(idx//64,(idx%64)*4))
        if str(n)not in occupied and not any(ip in n for ip in ips):return str(n)
    raise RuntimeError('No available transit subnet')

def ipt(*args,ok=True):return run('iptables','-w','10',*args,ok=ok)

def delete_rule(table,chain,args):
    for _ in range(16):
        if ipt('-t',table,'-C',chain,*args,ok=False).returncode:return
        ipt('-t',table,'-D',chain,*args)
    raise RuntimeError('Duplicate firewall references')

def base_guard(c,remove=False):
    bridge=c['bridge'];marker=c['marker']
    rules=[('INPUT',['-i',bridge]),('FORWARD',['-i',bridge,'!','-o',bridge]),('FORWARD',['-o',bridge,'!','-i',bridge])]
    for binary in ['iptables','ip6tables']:
        for hook,match in rules:
            args=match+['-m','comment','--comment',marker,'-j','DROP']
            if remove:
                for _ in range(4):
                    if run(binary,'-w','10','-C',hook,*args,ok=False).returncode:break
                    run(binary,'-w','10','-D',hook,*args)
            elif run(binary,'-w','10','-C',hook,*args,ok=False).returncode:
                run(binary,'-w','10','-I',hook,'1',*args)

def cleanup(c,keep_guard=False):
    n=names(c);wan=n['wan'];chain=n['chain'];nat=n['nat_chain']
    # Names are exclusively owned by this instance. Never flush any shared chain/table.
    for table,hook,args in [('filter','FORWARD',['-i',wan,'-j',chain]),('filter','FORWARD',['-o',wan,'-j',chain]),('filter','INPUT',['-i',wan,'-j',chain]),('nat','POSTROUTING',['-s',str(ipaddress.ip_network(c['transit'])[2])+'/32','-j',nat])]:
        delete_rule(table,hook,args)
    for table,private in [('filter',chain),('nat',nat)]:
        if ipt('-t',table,'-S',private,ok=False).returncode==0:ipt('-t',table,'-F',private);ipt('-t',table,'-X',private)
    for hook,iface in [('INPUT',wan),('FORWARD',wan)]:
        args=['-i',iface,'-m','comment','--comment',c['marker'],'-j','DROP']
        for _ in range(4):
            if run('ip6tables','-w','10','-C',hook,*args,ok=False).returncode:break
            run('ip6tables','-w','10','-D',hook,*args)
    run('ip','link','del',n['lan'],ok=False);run('ip','link','del',wan,ok=False)
    run('ip','netns','del',n['ns'],ok=False)
    base_guard(c,remove=not keep_guard)

def dns_config(c):
    prefix=c['subnet'].rsplit('.',1)[0];gw=prefix+'.1';lease=LIB/c['marker']
    lease.mkdir(mode=0o700,parents=True,exist_ok=True)
    import pwd,grp
    os.chown(lease,pwd.getpwnam('nobody').pw_uid,grp.getgrnam('nogroup').gr_gid)
    lines=['interface=lan0','except-interface=lo','bind-dynamic','listen-address='+gw,'no-hosts','no-resolv','server=1.1.1.1','server=9.9.9.9','domain-needed','bogus-priv','stop-dns-rebind','dhcp-authoritative','dhcp-range='+prefix+'.10,'+prefix+'.250,255.255.255.0,12h','dhcp-option=option:dns-server,'+gw,'dhcp-option=option:router'+(','+gw if c['nat']else ''),'domain=hv'+c['marker'][:10]+'.internal','local=/hv'+c['marker'][:10]+'.internal/','dhcp-leasefile='+str(lease/'leases'),'user=nobody','group=nogroup','log-facility=-']
    path=ROOT/(c['marker']+'.conf');write(path,'\n'.join(lines)+'\n')
    run('dnsmasq','--test','--conf-file='+str(path))

def apply(c):
    check_bridge(c);n=names(c);ns=n['ns'];bridge=c['bridge'];wan=n['wan'];chain=n['chain'];nat=n['nat_chain']
    if not(c['nat']or c['dhcp']):cleanup(c,keep_guard=True);return
    # Remove only a previous instance of our own namespace before reconstructing it.
    cleanup(c,keep_guard=True)
    transit=ipaddress.ip_network(c['transit']);host=str(transit[1]);client=str(transit[2]);gw=c['subnet'].rsplit('.',1)[0]+'.1'
    uplinks=json.loads(run('ip','-j','-4','route','get','1.1.1.1').stdout)
    uplink=uplinks[0]['dev']
    if not re.fullmatch('[A-Za-z0-9_.-]{1,15}',uplink)or uplink.startswith(('hvw','hvl'))or uplink==bridge:raise ValueError('Invalid default uplink')
    run('ip','netns','add',ns)
    run('ip','link','add',n['lan'],'type','veth','peer','name','lan0','netns',ns)
    run('ip','link','set',n['lan'],'master',bridge);run('ip','link','set',n['lan'],'up')
    run('ip','link','add',wan,'type','veth','peer','name','wan0','netns',ns)
    run('ip','address','add',host+'/30','dev',wan);run('ip','link','set',wan,'up')
    for iface in [n['lan'],wan]:run('sysctl','-q','-w','net.ipv6.conf.'+iface+'.disable_ipv6=1')
    def nr(*args,data=None):return run('ip','netns','exec',ns,*args,data=data)
    nr('sysctl','-q','-w','net.ipv6.conf.all.disable_ipv6=1','net.ipv4.ip_forward='+('1'if c['nat']else '0'))
    for iface,ip in [('lan0',gw+'/24'),('wan0',client+'/30')]:nr('ip','address','add',ip,'dev',iface);nr('ip','link','set',iface,'up')
    nr('ip','link','set','lo','up');nr('ip','route','add','default','via',host)
    # Namespace owns this ruleset. DHCP/DNS never listen on a host/global interface.
    rules=['*filter',':INPUT DROP [0:0]',':FORWARD DROP [0:0]',':OUTPUT ACCEPT [0:0]','-A INPUT -i lo -j ACCEPT','-A INPUT -m conntrack --ctstate ESTABLISHED,RELATED -j ACCEPT','-A INPUT -i lan0 -p icmp -j ACCEPT']
    if c['dhcp']:rules+=['-A INPUT -i lan0 -p udp --dport 67 -j ACCEPT','-A INPUT -i lan0 -s '+c['subnet']+' -p udp --dport 53 -j ACCEPT','-A INPUT -i lan0 -s '+c['subnet']+' -p tcp --dport 53 -j ACCEPT']
    if c['nat']:rules+=['-A FORWARD -i lan0 -o wan0 -s '+c['subnet']+' -j ACCEPT','-A FORWARD -i wan0 -o lan0 -m conntrack --ctstate ESTABLISHED,RELATED -j ACCEPT']
    rules+=['COMMIT','*nat',':POSTROUTING ACCEPT [0:0]']
    if c['nat']:rules+=['-A POSTROUTING -s '+c['subnet']+' -o wan0 -j MASQUERADE']
    nr('iptables-restore',data='\n'.join(rules+['COMMIT','']))
    hostrules=['*filter',':'+chain+' - [0:0]','-F '+chain]
    hostrules+=['-A '+chain+' -i '+wan+' -d '+prefix+' -j DROP'for prefix in BLOCKED]
    hostrules+=['-A '+chain+' -i '+wan+' -o '+uplink+' -s '+client+'/32 -j ACCEPT','-A '+chain+' -o '+wan+' -m conntrack --ctstate ESTABLISHED,RELATED -j ACCEPT','-A '+chain+' -j DROP','COMMIT','*nat',':'+nat+' - [0:0]','-F '+nat,'-A '+nat+' -s '+client+'/32 -o '+uplink+' -j MASQUERADE','COMMIT','']
    run('iptables-restore','--wait','10','--noflush',data='\n'.join(hostrules))
    for hook,args in [('FORWARD',['-i',wan,'-j',chain]),('FORWARD',['-o',wan,'-j',chain]),('INPUT',['-i',wan,'-j',chain])]:ipt('-I',hook,'1',*args)
    ipt('-t','nat','-I','POSTROUTING','1','-s',client+'/32','-j',nat)
    for hook,iface in [('INPUT',wan),('FORWARD',wan)]:run('ip6tables','-w','10','-I',hook,'1','-i',iface,'-m','comment','--comment',c['marker'],'-j','DROP')
    run('sysctl','-q','-w','net.ipv4.ip_forward=1')
    if c['dhcp']:dns_config(c)

def status(c):
    enabled=c['nat']or c['dhcp'];ready=run('systemctl','is-active','--quiet','homevlad-network@'+c['marker'],ok=False).returncode==0
    if enabled:ready=ready and run('ip','netns','exec',names(c)['ns'],'true',ok=False).returncode==0
    if c['dhcp']:
        ready=ready and run('systemctl','is-active','--quiet','homevlad-dnsmasq@'+c['marker'],ok=False).returncode==0
        sockets=run('ip','netns','exec',names(c)['ns'],'ss','-H','-lun',ok=False).stdout
        ready=ready and bool(re.search(r':53\s',sockets))and bool(re.search(r':67\s',sockets))
    return {'ready':ready,'marker':c['marker'],'bridge':c['bridge'],'nat':c['nat'],'dhcp':c['dhcp'],'gateway':c['subnet'].rsplit('.',1)[0]+'.1'}

def configure(c,remove=False):
    valid(c);ROOT.mkdir(mode=0o700,exist_ok=True);LIB.mkdir(mode=0o755,exist_ok=True)
    path=ROOT/(c['marker']+'.json');old=load(c['marker'])if path.exists()else None
    for p in ROOT.glob('*.json'):
        if p.stem!=c['marker'] and p.stem[:10]==c['marker'][:10]:raise ValueError('Network namespace collision')
    if old is None and names(c)['ns'] in [row.split()[0]for row in run('ip','netns','list').stdout.splitlines()]:raise ValueError('Namespace already exists outside managed state')
    if old and any(c[k]!=old[k]for k in ['marker','bridge','subnet']):raise ValueError('Network identity changed')
    if not remove:check_bridge(c)
    c['transit']=old['transit']if old else allocate(c)
    marker=c['marker'];net='homevlad-network@'+marker;dns='homevlad-dnsmasq@'+marker
    run('systemctl','disable','--now',dns,ok=False)
    run('systemctl','disable','--now',net,ok=False)
    if old:
        with lock('runtime'):cleanup(old,keep_guard=not remove)
    if remove:
        base_guard(c,remove=True)
        for p in [path,ROOT/(marker+'.conf')]:
            if p.exists():p.unlink()
        leases=LIB/marker
        if leases.exists():
            if leases.is_symlink() or leases.resolve().parent!=LIB.resolve():raise ValueError('Unexpected lease path')
            for p in leases.iterdir():
                if p.is_file()or p.is_symlink():p.unlink()
                else:raise ValueError('Unexpected lease directory')
            leases.rmdir()
        return {'ready':True,'marker':marker,'removed':True}
    write(path,json.dumps(c))
    try:
        run('systemctl','enable','--now',net)
        if c['dhcp']:run('systemctl','enable','--now',dns)
        result=status(c)
        for _ in range(25):
            if result['ready']:break
            time.sleep(.2);result=status(c)
        if not result['ready']:raise RuntimeError('Service not active')
        return result
    except Exception:
        run('systemctl','disable','--now',dns,ok=False);run('systemctl','disable','--now',net,ok=False)
        with lock('runtime'):cleanup(c,keep_guard=True)
        if old:
            write(path,json.dumps(old))
            run('systemctl','enable','--now',net,ok=False)
            if old['dhcp']:run('systemctl','enable','--now',dns,ok=False)
        else:path.unlink(missing_ok=True)
        raise

def main():
    if os.geteuid()!=0:raise PermissionError('Root required')
    mode=sys.argv[1]
    if mode=='repair':
        with lock('runtime'):
            node=run('hostname','-s').stdout.strip()
            interfaces=json.loads(run('pvesh','get','/nodes/'+node+'/network','--type','bridge','--output-format','json').stdout)
            for row in interfaces:
                marker=re.fullmatch('HomeVlad private ([a-f0-9]{32})',row.get('comments','').strip())
                if marker and re.fullmatch('vmbr[0-9]{9}',row['iface'])and row.get('bridge_ports','').strip()in ('','none'):
                    base_guard({'marker':marker.group(1),'bridge':row['iface']})
            for p in ROOT.glob('*.json'):
                c=load(p.stem);n=names(c)
                if (c['nat']or c['dhcp'])and run('ip','link','show','dev',n['lan'],ok=False).returncode==0:run('ip','link','set',n['lan'],'master',c['bridge']);run('ip','link','set',n['lan'],'up')
        return
    marker=sys.argv[2]
    if mode in ['apply','stop']:
        with lock('runtime'):
            c=load(marker)
            if mode=='apply':apply(c)
            else:cleanup(c,keep_guard=True)
        return
    if mode=='dns':
        c=load(marker)
        if not c['dhcp']:raise ValueError('DHCP disabled')
        os.execvp('ip',['ip','netns','exec',names(c)['ns'],'/usr/sbin/dnsmasq','--keep-in-foreground','--conf-file='+str(ROOT/(marker+'.conf'))])
    if mode!='rpc':raise ValueError('Unknown action')
    request=json.loads(sys.stdin.buffer.read(16385))
    if len(json.dumps(request))>16384 or set(request)!= {'action','network'}:raise ValueError('Invalid request')
    c=valid(request['network'])
    if c['marker']!=marker:raise ValueError('Marker mismatch')
    with lock('config'):
        if request['action']=='status':result=status(load(marker))
        elif request['action']in ['configure','remove']:result=configure(c,request['action']=='remove')
        else:raise ValueError('Unknown action')
    print(json.dumps(result))

if __name__=='__main__':
    try:main()
    except Exception as error:
        print(str(error),file=sys.stderr);sys.exit(1)
