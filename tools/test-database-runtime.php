<?php
if (PHP_SAPI!=='cli') exit(1);
require_once __DIR__.'/../includes/haproxy_runtime.php';
require_once __DIR__.'/../includes/zone_services.php';
function checkDbBoundary($ok): void { if (!$ok) throw new RuntimeException('DB boundary failed'); }
checkDbBoundary(zoneServiceInput(['zone_services_form'=>'1','services'=>['database'=>1,'unknown'=>1]])==='database');
checkDbBoundary(zoneServiceInput(['zone_services_form'=>'1'])==='');
$marker=str_repeat('a',32);
$vm=['vmid'=>117,'template_vmid'=>980101,'marker'=>$marker,'spec'=>'{"engine":"pgsql"}'];
$config=['name'=>'hvdb-'.substr($marker,0,16),'description'=>'HomeVlad DB '.$marker];
lbOwnedVm($vm,$config);
foreach ([['template'=>1],['description'=>'HomeVlad LB '.$marker],['name'=>'hvlb-'.substr($marker,0,16)],['lock'=>'backup']] as $change) {
    try {lbOwnedVm($vm,$change+$config);throw new RuntimeException('Unexpected VM accepted');} catch(DomainException $e){}
}
echo "PASS zone flags and database VM ownership\n";
