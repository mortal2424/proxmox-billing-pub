#!/usr/bin/python3
"""Explicit root-only smoke test on an EMPTY disposable HomeVlad network, never a real VM."""
import ipaddress,json,os,pathlib,secrets,socket,struct,subprocess,sys,time

def run(*args):return subprocess.check_output(args,text=True).strip()

def dhcp(config):
    mac=bytes.fromhex(pathlib.Path('/sys/class/net/eth0/address').read_text().strip().replace(':',''))
    xid=secrets.randbits(32);s=socket.socket(socket.AF_PACKET,socket.SOCK_RAW,socket.htons(0x0800));s.bind(('eth0',0));s.settimeout(1)
    def send(kind,requested=None,server=None):
        options=bytes([53,1,kind,61,7,1])+mac+bytes([55,4,1,3,6,15])
        if requested:options+=bytes([50,4])+socket.inet_aton(requested)
        if server:options+=bytes([54,4])+server
        boot=struct.pack('!BBBBIHHIIII16s64s128s',1,1,6,0,xid,0,0x8000,0,0,0,0,mac+b'\0'*10,b'',b'')+b'\x63\x82\x53\x63'+options+b'\xff'
        udp=struct.pack('!HHHH',68,67,8+len(boot),0)+boot
        ip=struct.pack('!BBHHHBBH4s4s',0x45,0,20+len(udp),0,0,64,17,0,b'\0'*4,b'\xff'*4)
        total=sum(struct.unpack('!10H',ip));total=(total&65535)+(total>>16);checksum=~((total&65535)+(total>>16))&65535
        ip=ip[:10]+struct.pack('!H',checksum)+ip[12:]
        s.send(b'\xff'*6+mac+b'\x08\x00'+ip+udp)
    def receive(kind):
        end=time.time()+12
        while time.time()<end:
            try:packet=s.recv(65535)
            except socket.timeout:continue
            if len(packet)<282 or packet[12:14]!=b'\x08\x00':continue
            offset=14+(packet[14]&15)*4
            if struct.unpack('!HH',packet[offset:offset+4])!=(67,68):continue
            boot=packet[offset+8:]
            if len(boot)<240 or struct.unpack('!I',boot[4:8])[0]!=xid:continue
            opts={};i=240
            while i<len(boot):
                code=boot[i];i+=1
                if code==255:break
                if code==0:continue
                length=boot[i];i+=1;opts[code]=boot[i:i+length];i+=length
            if opts.get(53)==bytes([kind]):return socket.inet_ntoa(boot[16:20]),opts
        raise RuntimeError('DHCP response timeout')
    try:
        send(1);address,offer=receive(2);send(3,address,offer[54]);address,ack=receive(5)
        assert ipaddress.ip_address(address)in ipaddress.ip_network(config['subnet'])
        gateway=config['subnet'].rsplit('.',1)[0]+'.1'
        assert ack.get(6)==socket.inet_aton(gateway)
        assert bool(ack.get(3))==config['nat']
        run('ip','addr','add',address+'/24','dev','eth0')
        run('ip','route','add','default','via',gateway)
        return gateway
    finally:s.close()

def client(config):
    gateway=dhcp(config)
    s=socket.socket(socket.AF_INET,socket.SOCK_DGRAM);s.settimeout(10)
    query=secrets.randbits(16);message=struct.pack('!6H',query,0x0100,1,0,0,0)+b'\x07example\x03com\x00'+struct.pack('!HH',1,1)
    s.sendto(message,(gateway,53));response,_=s.recvfrom(4096);s.close()
    assert struct.unpack('!H',response[:2])[0]==query and response[3]&15==0 and struct.unpack('!H',response[6:8])[0]>0
    connected=False
    try:
        with socket.create_connection(('1.1.1.1',443),timeout=4):connected=True
    except OSError:pass
    assert connected==config['nat'],'NAT state does not match packet forwarding'
    print('PASS DHCP lease, DNS, '+('Internet NAT'if connected else 'no default gateway option and forwarding blocked'))

def main():
    if os.geteuid()!=0:raise PermissionError('Root required')
    if sys.argv[1]=='--client':client(json.loads(sys.argv[2]));return
    marker=sys.argv[1]
    if len(marker)!=32 or any(c not in '0123456789abcdef'for c in marker):raise ValueError('Marker required')
    config=json.loads(pathlib.Path('/etc/homevlad-networks/'+marker+'.json').read_text())
    if not config['dhcp']:raise ValueError('Enable DHCP on the disposable network')
    ns='hvt'+marker[:9];iface='hvc'+marker[:9]
    # All created interfaces/namespaces are test-owned and are removed even on a failed assertion.
    if subprocess.run(['ip','link','show','dev',iface],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL).returncode==0:raise ValueError('Test interface already exists')
    try:
        run('ip','netns','add',ns);run('ip','link','add',iface,'type','veth','peer','name','eth0','netns',ns)
        run('ip','link','set',iface,'master',config['bridge']);run('ip','link','set',iface,'up');run('ip','-n',ns,'link','set','eth0','up');run('ip','-n',ns,'link','set','lo','up')
        subprocess.run(['ip','netns','exec',ns,'python3',str(pathlib.Path(__file__).resolve()),'--client',json.dumps(config)],check=True,timeout=45)
    finally:
        subprocess.run(['ip','link','del',iface],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
        subprocess.run(['ip','netns','del',ns],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)

if __name__=='__main__':main()
