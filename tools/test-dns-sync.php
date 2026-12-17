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
echo "OK\n";
