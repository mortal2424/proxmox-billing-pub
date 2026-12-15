<?php
require __DIR__.'/../includes/cli_only.php';require __DIR__.'/../includes/db.php';require __DIR__.'/../includes/private_networks.php';
$result=privateNetworkServicesSchema((new Database())->getConnection(),in_array('--apply',$argv,true));
echo $result['ready']?"Network NAT/DHCP schema ready\n":"Run with --apply to add network service settings\n";
exit($result['ready']?0:2);
