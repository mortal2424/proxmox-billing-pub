<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/l3vpn_guest_ip.php';
function checkIp(bool $ok): void { if (!$ok) throw new LogicException('Guest network test failed'); }
$subnet='10.42.0.0/24';
$mac='02:11:22:33:44:AA';
$interfaces=[
    ['hardware-address'=>'02:00:00:00:00:01','ip-addresses'=>[['ip-address'=>'192.168.1.7','prefix'=>24]]],
    ['hardware-address'=>strtolower($mac),'ip-addresses'=>[['ip-address'=>'fe80::1','prefix'=>64]]]
];
checkIp(vpnIpInspect($interfaces,$mac,$subnet)===['addresses'=>[],'overlap'=>false]);
$interfaces[0]['ip-addresses'][0]=['ip-address'=>'10.42.3.20','prefix'=>16];
checkIp(vpnIpInspect($interfaces,$mac,$subnet)['overlap']);
$interfaces[1]['ip-addresses'][]=['ip-address'=>'10.42.0.14','prefix'=>24];
checkIp(vpnIpInspect($interfaces,$mac,$subnet)['addresses']===['10.42.0.14/24']);
checkIp(vpnIpChoose($subnet,[],null)==='10.42.0.10');
checkIp(vpnIpChoose($subnet,['10.42.0.10'=>true],'10.42.0.10')==='10.42.0.11');
checkIp(vpnIpChoose($subnet,[],'10.42.0.21')==='10.42.0.21');
$used=[];
for ($i=10;$i<=254;$i++) $used['10.42.0.'.$i]=true;
foreach ([fn()=>vpnIpChoose($subnet,$used,null),fn()=>vpnIpInspect([],$mac,$subnet),
    fn()=>vpnIpInspect([...$interfaces,$interfaces[1]],$mac,$subnet),
    fn()=>vpnIpTarget([['network_id'=>1,'vm_record_id'=>1,'member_state'=>'ready','vm_type'=>'qemu','slot'=>'net0']],1,1)] as $op) {
    try { $op(); throw new LogicException('Unsafe assignment'); } catch (DomainException $expected) {}
}
echo "PASS shared IP pool, reservations, existing address, overlap, MAC and primary NIC guard\n";
