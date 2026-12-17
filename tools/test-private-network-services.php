<?php
require __DIR__.'/../includes/private_networks.php';
$network=['marker'=>str_repeat('a',32),'bridge'=>'vmbr123456789','subnet'=>'10.42.0.0/24','state'=>'ready','nat_enabled'=>1,'dhcp_enabled'=>1,'services_state'=>'ready'];
if(!privateNetworkIsPrimaryReady($network))throw new RuntimeException('Ready primary network missing');
foreach ([[0,0,'off'],[1,0,'ready'],[0,1,'ready']] as [$nat,$dhcp,$state]) {
    if (!privateNetworkIsPrimaryReady(array_replace($network,['nat_enabled'=>$nat,'dhcp_enabled'=>$dhcp,'services_state'=>$state]))) throw new RuntimeException('Valid private primary network excluded');
}
foreach(['transport_port'=>'vmbr123.2','services_state'=>'attention','state'=>'creating']as$key=>$value)if(privateNetworkIsPrimaryReady(array_replace($network,[$key=>$value])))throw new RuntimeException('Unavailable primary network advertised');
$payload=privateNetworkServicePayload($network,true,false);
if($payload['nat']!==true||$payload['dhcp']!==false||array_key_exists('user_id',$payload))throw new RuntimeException('Bad service payload');
echo "PASS explicit flags, primary private networks with or without DHCP/NAT, uncertain state excluded, strict service payload\n";
