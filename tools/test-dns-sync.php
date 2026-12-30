<?php
require_once __DIR__.'/../includes/dns_guest_sync.php';
$config=['net0'=>'virtio=02:00:00:00:00:01,bridge=vmbr0','net1'=>'virtio=02:00:00:00:00:02,bridge=vmbr99','ipconfig0'=>'ip=192.0.2.42/24,ip6=2001:db8::42/64'];
$interfaces=[
 ['hardware-address'=>'02:00:00:00:00:02','ip-addresses'=>[['ip-address'=>'10.42.0.10']]],
 ['hardware-address'=>'02:00:00:00:00:01','ip-addresses'=>[['ip-address'=>'192.0.2.42'],['ip-address'=>'2001:db8::42'],['ip-address'=>'fe80::42']]]];
$expected=['192.0.2.42','2001:db8::42'];
if(dnsInterfaceIPs($config,['vmbr0'],$interfaces,'qemu')!==[$expected,$expected]) throw new Exception('QEMU addresses');
unset($config['ipconfig0']);
if(dnsInterfaceIPs($config,['vmbr0'],$interfaces,'qemu')!==[$expected,[]]) throw new Exception('Untrusted PTR');
if(dnsInterfaceIPs($config,[],$interfaces,'qemu')!==[[],[]]) throw new Exception('Private interfaces');
$lxc=['net0'=>'name=eth0,hwaddr=02:00:00:00:00:01,bridge=vmbr0,ip=192.0.2.42/24'];
$ips=['192.0.2.42'];
if(dnsInterfaceIPs($lxc,['vmbr0'],[['hwaddr'=>'02:00:00:00:00:01','inet'=>'192.0.2.42/24']],'lxc')!==[$ips,$ips]) throw new Exception('LXC');
$assigned=dnsAssignedIPs([
 ['id'=>44,'ip_address'=>'192.0.2.42, 2001:0DB8::42, 192.0.2.43'],
 ['id'=>45,'ip_address'=>'192.0.2.43'],
]);
if($assigned!==[44=>$expected]) throw new Exception('Duplicate IPv4');
$config['ipconfig0']='ip=dhcp,ip6=auto';
if(dnsInterfaceIPs($config,['vmbr0'],$interfaces,'qemu',$assigned[44])!==[$expected,$expected]) throw new Exception('DHCP IPv4 and SLAAC');
if(dnsInterfaceIPs($config,['vmbr0'],$interfaces,'qemu',['192.0.2.99','10.42.0.10'])!==[$expected,[]]) throw new Exception('Stale or private');
$config['ipconfig0']='ip=192.0.2.99/24';
if(dnsInterfaceIPs($config,['vmbr0'],$interfaces,'qemu',$ips)!==[$expected,[]]) throw new Exception('Static mismatch');
$lxc['net0']='name=eth0,hwaddr=02:00:00:00:00:01,bridge=vmbr0,ip=dhcp';
if(dnsInterfaceIPs($lxc,['vmbr0'],[['hwaddr'=>'02:00:00:00:00:01','inet'=>'192.0.2.42/24']],'lxc',$ips)!==[$ips,$ips]) throw new Exception('LXC DHCP');
echo "OK\n";
