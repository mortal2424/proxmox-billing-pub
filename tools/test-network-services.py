#!/usr/bin/python3
import importlib.util,json,pathlib,tempfile,types,sys
if sys.platform=='win32':print('SKIP Linux network namespace fixture on Windows; run on Proxmox/Linux CI');sys.exit(0)
source=pathlib.Path(__file__).parents[1]/'install/cloud-init/network-services.py'
spec=importlib.util.spec_from_file_location('hv_network',source);agent=importlib.util.module_from_spec(spec);spec.loader.exec_module(agent)
network={'marker':'a'*32,'bridge':'vmbr123456789','subnet':'10.42.0.0/24','nat':True,'dhcp':True,'transit':'169.254.20.0/30'}
agent.valid(network)
for change in [{'bridge':'vmbr0'},{'marker':'../../etc'},{'subnet':'8.8.8.0/24'},{'nat':'1'},{'transit':'0.0.0.0/0'}]:
    try:agent.valid(dict(network,**change))
    except ValueError:pass
    else:raise AssertionError('Invalid configuration accepted')
assert all(len(v)<16 for k,v in agent.names(network).items()if k in ['ns','lan','wan'])
calls=[]
def fake(*args,data=None,ok=True):
    calls.append((args,data));out='';code=0
    if args==('hostname','-s'):out='fixture'
    elif args[0]=='pvesh':out=json.dumps({'type':'bridge','comments':'HomeVlad private '+network['marker'],'bridge_ports':''})
    elif args[:4]==('ip','-j','link','show'):out='[{"link_type":"ether"}]'
    elif args[:5]==('ip','-j','-4','route','get'):out='[{"dev":"vmbr0"}]'
    elif args[0]in ['iptables','ip6tables']and any(x in args for x in ['-C','-S']):code=1
    return types.SimpleNamespace(stdout=out,stderr='',returncode=code)
agent.run=fake
with tempfile.TemporaryDirectory()as directory:
    agent.ROOT=pathlib.Path(directory)/'conf';agent.LIB=pathlib.Path(directory)/'leases';agent.ROOT.mkdir()
    original=agent.dns_config;agent.dns_config=lambda c:None
    agent.apply(network)
    assert any(args[0]=='iptables' and '-I' in args and 'FORWARD' in args and network['bridge'] in args and '!' in args for args,_ in calls)
    calls.clear()
    agent.apply(dict(network,nat=False,dhcp=False))
    assert any(args[0]=='iptables' and '-I' in args and network['bridge'] in args for args,_ in calls)
    calls.clear()
    agent.apply(network)
    assert any(args[0]=='iptables-restore' and '--noflush'in args for args,_ in calls)
    assert not any(args[0]=='iptables'and'-F'in args and args[-1]not in [agent.names(network)['chain'],agent.names(network)['nat_chain']]for args,_ in calls)
    assert any('MASQUERADE'in(data or '')for _,data in calls)
    assert any('net.ipv4.ip_forward=1'in args for args,_ in calls)
    assert any(' -d 10.0.0.0/8 -j DROP'in(data or '')for _,data in calls)
    agent.dns_config=original
    # Linux-only passwd/groups are available on the nodes and CI runners.
    import os
    if os.name!='nt':
        old_chown=os.chown;os.chown=lambda *args:None
        try:
            agent.dns_config(dict(network,nat=False))
            text=(agent.ROOT/(network['marker']+'.conf')).read_text()
            assert 'interface=lan0\n' in text and 'except-interface=lo' in text and 'bind-dynamic' in text
            assert 'dhcp-option=option:router\n' in text and 'no-hosts' in text and 'no-resolv' in text
            assert 'listen-address=10.42.0.1' in text
        finally:os.chown=old_chown
print('PASS service validation, namespace isolation, private-only firewall changes, NAT, management LAN filtering and bound DHCP/DNS')
