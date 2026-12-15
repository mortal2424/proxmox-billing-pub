<?php
require __DIR__.'/../includes/private_networks.php';
function pnAssert(bool $value): void { if (!$value) throw new RuntimeException('Private network assertion failed'); }
function pnReject(callable $fn): void { try { $fn(); } catch (DomainException|InvalidArgumentException|RuntimeException $e) { return; } throw new RuntimeException('Unsafe input accepted'); }
foreach (['10.42.0.0/24','172.16.2.0/24','172.31.255.0/24','192.168.1.0/24'] as $cidr) pnAssert(privateNetworkSubnet($cidr)===$cidr);
foreach (['8.8.8.0/24','172.32.0.0/24','10.42.0.1/24','10.256.0.0/24','10.42.0.0/16','10.42.0.0/24,gw=1.2.3.4'] as $cidr) pnReject(fn()=>privateNetworkSubnet($cidr));
$network=['bridge'=>'vmbr123456789','marker'=>str_repeat('a',32)];
$parameters=privateNetworkBridgeParameters($network);
pnAssert($parameters['type']==='bridge' && !isset($parameters['bridge_ports'],$parameters['address'],$parameters['gateway']));
$bridge=['iface'=>$network['bridge'],'type'=>'bridge','comments'=>'HomeVlad private '.$network['marker'], 'bridge_ports'=>'none','active'=>1];
privateNetworkBridgeSafe($bridge,$network);
foreach (['gateway'=>'10.42.0.1','address'=>'10.42.0.1','address6'=>'fe80::1','bridge_ports'=>'eno1','comments'=>'other tenant','active'=>0,'type'=>'OVSBridge','iface'=>'vmbr0'] as $key=>$value) pnReject(fn()=>privateNetworkBridgeSafe(array_replace($bridge,[$key=>$value]),$network));
$diff="--- /etc/network/interfaces\n+++ /etc/network/interfaces.new\n@@ -1,2 +1,8 @@\n auto lo\n+auto vmbr123456789\n+iface vmbr123456789 inet manual\n+\tbridge-ports none\n+\tbridge-stp off\n+\tbridge-fd 0\n+#HomeVlad private ".$network['marker']."\n+\n";
privateNetworkDiffSafe($diff,$network,false);
privateNetworkDiffSafe(preg_replace('/^\+(?!\+\+)/m','-',$diff),$network,true);
foreach ([$diff."+gateway 1.2.3.4\n",$diff."-auto vmbr0\n",$diff."+post-up evil\n",$diff."+iface vmbr999999999 inet manual\n",''] as $bad) pnReject(fn()=>privateNetworkDiffSafe($bad,$network,false));
$mac='02:AA:BB:CC:DD:EE';
$nic=privateNetworkNic(['net0'=>'virtio=AA:00:00:00:00:00,bridge=vmbr0'],'qemu',$network['bridge'],$mac);
pnAssert($nic['slot']==='net1'); privateNetworkMemberSafe(['net1'=>$nic['value']],'net1',$network['bridge'],$mac);
pnReject(fn()=>privateNetworkNic(['net1'=>$nic['value']],'qemu',$network['bridge'],$mac));
pnReject(fn()=>privateNetworkMemberSafe(['net1'=>str_replace($mac,'02:00:00:00:00:01',$nic['value'])],'net1',$network['bridge'],$mac));
pnReject(fn()=>privateNetworkMemberSafe(['net0'=>$nic['value']],'net0',$network['bridge'],$mac));
$lxc=privateNetworkNic(['net0'=>'name=eth0,bridge=vmbr0','net1'=>'name=eth1,bridge=vmbr1'],'lxc',$network['bridge'],$mac);
pnAssert($lxc['slot']==='net2' && str_contains($lxc['value'],'ip=manual,ip6=manual') && !str_contains($lxc['value'],'gw='));
privateNetworkMemberSafe(['net2'=>$lxc['value']],'net2',$network['bridge'],$mac);
$full=array_fill_keys(array_map(fn($i)=>'net'.$i,range(1,31)),'virtio=AA:00:00:00:00:00,bridge=vmbr0');
pnReject(fn()=>privateNetworkNic($full,'qemu',$network['bridge'],$mac));
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE private_networks (id INT,user_id INT,node_id INT); INSERT INTO private_networks VALUES(1,7,5); CREATE TABLE vms(id INT,user_id INT,node_id INT,status TEXT,vm_type TEXT); INSERT INTO vms VALUES(10,7,5,'stopped','qemu'),(11,8,5,'stopped','qemu'),(12,7,6,'stopped','qemu'),(13,7,5,'deleted','qemu')");
pnAssert((int)privateNetworkOwned($db,1,7)['node_id']===5);
pnReject(fn()=>privateNetworkOwned($db,1,8));
pnAssert((int)privateNetworkGuest($db,10,7,5)['id']===10);
foreach ([11,12,13] as $id) pnReject(fn()=>privateNetworkGuest($db,$id,7,5));
echo "PASS private subnets, bridge isolation, foreign pending change rejection, NIC slot/MAC ownership, primary NIC preservation, QEMU/LXC, tenant and host boundaries\n";
