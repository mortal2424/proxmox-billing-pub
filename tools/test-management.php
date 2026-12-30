<?php
if(PHP_SAPI!=='cli') exit;
require __DIR__.'/../includes/db.php';
require __DIR__.'/../includes/management.php';
$db=(new Database)->getConnection();
$db->exec(str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',file_get_contents(__DIR__.'/../migrations/20261231_management.sql')));
$db->exec(str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',file_get_contents(__DIR__.'/../migrations/20270101_allocations.sql')));
$db->exec(file_get_contents(__DIR__.'/../migrations/20270104_commercial.sql'));
foreach(['proxmox_nodes'=>'id INT,node_name TEXT','vms'=>'id INT,user_id INT,node_id INT','managed_instances'=>'id INT,user_id INT,node_id INT',
'transactions'=>'metadata TEXT,amount DECIMAL(15,6),balance_type TEXT,user_id INT,type TEXT,created_at DATE',
'payments'=>'status TEXT,amount DECIMAL(15,2),paid_at DATE,created_at DATE'] as $name=>$schema)
    $db->exec("CREATE TEMPORARY TABLE $name ($schema)");
$db->exec("INSERT INTO proxmox_nodes VALUES(1,'node-A'),(2,'node-B')");
$db->exec("INSERT INTO vms VALUES(9,3,2)");
$db->exec("INSERT INTO managed_instances VALUES(11,3,1)");
$db->exec("INSERT INTO payments VALUES('completed',999,'2024-02-10','2024-01-01')");
foreach([['{"node_id":1,"guest_id":9}',100,'main'],['{"guest_id":9}',11,'main'],['{"instance":11}',2,'main'],['invalid',3,'main'],['{"node_id":1}',7,'bonus']] as $line)
    $db->prepare("INSERT INTO transactions VALUES(?,?,?,3,'debit','2024-02-05')")->execute($line);
$profile=['watts'=>100,'kwh'=>5,'hardware'=>1200,'life'=>12,'rent'=>29,'network'=>0,'maintenance'=>0,'commissioned'=>'2023-03'];
$db->prepare("INSERT INTO finance_events(request_id,node_id,booked,kind,amount,note,actor,parameters) VALUES('a',1,'2024-01-01','profile',0,'',1,?),('b',1,'2024-02-01','expense',10,'',1,NULL),('c',0,'2024-02-02','income',50,'',1,NULL),('d',0,'2024-02-02','expense',90,'',1,NULL)")->execute([json_encode($profile)]);
$db->exec("UPDATE finance_events SET void_at=NOW() WHERE request_id='d'");
$r=managementReport($db,'2024-02','2024-03-01');
foreach(['sales'=>116,'receipts'=>999,'bonus'=>7,'cost'=>477,'total'=>487,'profit'=>-321] as $k=>$v)
    if($r['totals'][$k]!==$v*1000000) throw new Exception($k);
if($r['rows'][2]['sales']!==11000000 || !$r['rows'][2]['estimated'] || $r['missing']!==1) throw new Exception('assignment');
if(managementReport($db,'2024-03','2024-03-02')['rows'][1]['parts']['depreciation']!==0) throw new Exception('depreciation');
if(managementReport($db,'2024-02','2024-02-10')['totals']['cost']!==164482759) throw new Exception('partial month');
$stream=fopen('php://memory','w+');
managementCsv($stream,$r);
rewind($stream);
if (substr_count(stream_get_contents($stream),"\n")!==4) throw new Exception('CSV');
$input=[];
foreach(['cpu'=>8,'ram'=>32,'disk'=>1000] as $key=>$size) {
    $input['capacity_'.$key]=(string)$size;
    $input['weight_'.$key]=(string)ECON_WEIGHTS[$key];
    $input['load_'.$key]='50';
}
$profile['resources']=economicsInputs($input);
$case=['total'=>7200000000,'profit'=>900000000,'parts'=>['depreciation'=>100000000]];
$e=nodeEconomics($case,$profile,30,30);
if(abs($e['months']-1.2)>1e-8 || abs($e['unit']['cpu']-1000000)>0.001) throw new Exception('Cost or payback');
$sum=0;
foreach($e['unit'] as $key=>$unit) $sum+=$unit*$profile['resources'][$key]['capacity']*0.5*720;
if(abs($sum-$case['total'])>0.01) throw new Exception('Cost allocation');
$plan=['cpu'=>2,'ram'=>4096,'disk'=>100,'price'=>3000];
$result=tariffEconomics($e['unit'],$plan,$profile);
if($result['cost']!==2430000000 || $result['profit']!==570000000 || $result['margin']!=19) throw new Exception('Tariff');
if(tariffEconomics($e['unit'],['cpu'=>9]+$plan,$profile)['fits']) throw new Exception('Capacity');
if(nodeEconomics(['profit'=>-200000000]+$case,$profile,30,30)['months']!==null) throw new Exception('Loss');
try {economicsInputs(['weight_cpu'=>'1']+$input);throw new Exception('Invalid shares');} catch(DomainException $ex) {}
$db->prepare("UPDATE finance_events SET parameters=? WHERE request_id='a'")->execute([json_encode($profile)]);
if(!empty(managementReport($db,'2024-02','2024-02-10')['rows'][1]['economics']['unit'])) throw new Exception('Missing commercial measurements');
if(financeReserve($profile,'2024-03-01',31)!==100000000 || financeReserve($profile,'2024-02-01',29)!==0) throw new Exception('Reserve');
$withFees=tariffEconomics($e['unit'],$plan,$profile+['tax'=>6,'commission'=>4]);
if($withFees['cost']!==2730000000 || $withFees['profit']!==270000000) throw new Exception('Tariff fees');
if(financeAdvice(60000000,100000000,95,10000,10)['minimum']!==null) throw new Exception('Impossible margin');
if(financeAdvice(60000000,100000000,30,10000,10)['minimum']!=100000000) throw new Exception('Fee');
$vm=['vm_type'=>'qemu','status'=>'running','is_custom'=>0,'price'=>100,'cpu'=>2,'ram'=>2048,'disk'=>10];
$inventory=['a'=>$vm,'b'=>['admin_managed'=>1]+$vm,'c'=>['service'=>true],'d'=>['status'=>'stopped']+$vm,'e'=>['price'=>0]+$vm];
$configs=array_fill_keys(['a','b','c','d','e','f'],['scsi0'=>'local:test,size=10G']);
$commercial=financeCommercial($configs,$inventory,['price_per_hour_disk'=>1],[['storage'=>'local','active'=>1,'enabled'=>1,'shared'=>0,'content'=>'images','total'=>100]]);
if($commercial!==[2,2147483648,21474836480,2,1,1,2]) throw new Exception('Commercial classification');
$disk=financeDiskAllocation([['storage'=>'a','shared'=>0,'active'=>1,'enabled'=>1,'total'=>100000000000,'content'=>'images,rootdir'],['storage'=>'b','shared'=>1]],
 [['scsi0'=>'a:vm,size=10G','ide2'=>'a:iso,media=cdrom','scsi1'=>'a:vm2,size=512M','virtio0'=>'b:vm,size=1T'],['rootfs'=>'a:ct,size=2G','mp0'=>'/srv/local,mp=/mnt'],['template'=>1,'scsi0'=>'a:x,size=20G']]);
if($disk[0]!==13421772800) throw new Exception('Disk count');
foreach([12,20] as $i=>$cpu) {
    $slot='2024-02-02 00:'.($i?'15':'00').':00';
    $db->prepare("INSERT INTO finance_allocations(node_id,slot,sampled_at,cpu,cpu_max,ram,ram_max,disk,disk_max) VALUES(1,?,?,?,8,4294967296,8589934592,0,1073741824)")->execute([$slot,$slot,$cpu]);
}
$legacy=managementReport($db,'2024-02','2024-03-01')['rows'][1];
if(!empty($legacy['economics']['unit'])) throw new Exception('Technical history used for pricing');
$db->exec('UPDATE finance_allocations SET paid_cpu=cpu/2,paid_ram=ram,paid_disk=0');
$actual=managementReport($db,'2024-02','2024-03-01')['rows'][1];
if($actual['observed']['cpu']['load']!=100 || isset($actual['economics']['unit']['disk'])
   || abs($actual['economics']['unit']['cpu']-487000000*.4/8/696)>0.01) throw new Exception('Actual allocation');
require_once __DIR__.'/../includes/finance_trends.php';
$db->exec(str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',file_get_contents(__DIR__.'/../migrations/20270102_finance_trends.sql')));
$db->exec("CREATE TEMPORARY TABLE tariffs(id INT PRIMARY KEY,name TEXT,vm_type VARCHAR(8),cpu INT,ram INT,disk INT,price DECIMAL(10,2),is_active INT,is_custom INT)");
$db->exec("INSERT INTO tariffs VALUES(7,'test','qemu',1,1024,1,1000,1,0)");
$db->exec("UPDATE finance_allocations SET paid_disk=1073741824,disk=1073741824,disk_max=2147483648");
financeSnapshotTariffs($db,'2024-02-02 00:00:00');
$db->exec("UPDATE tariffs SET price=1200");
financeSnapshotTariffs($db,'2024-02-02 00:15:00');
$args=['node'=>1,'tariff'=>7,'period'=>'custom','from'=>'2024-02-02','to'=>'2024-02-02'];
$points=financeTrends($db,$args)['points'];
if(count($points)!==96 || $points[0]['cpu']!=150 || $points[1]['cpu']!=250 || isset($points[2]['cpu'])
    || $points[0]['price']!=1000 || $points[1]['price']!=1200 || !isset($points[0]['profit'],$points[1]['margin'])) throw new Exception('History');
foreach(['2024-02-08'=>3600,'2024-03-02'=>86400] as $end=>$step) {
    $args['to']=$end;
    $trend=financeTrends($db,$args);
    if($trend['step']!==$step || $trend['points'][0]['cpu']!=200) throw new Exception('Buckets');
}
if(financeAdvice(70000000,100000000,30)['status']!=='ok'
    || financeAdvice(70000001,100000000,30)['minimum']!=100010000
    || financeAdvice(1,0,0)['status']!=='loss'
    || financeAdvice(500,600,30,1)['status']!=='below'
    || financeAdvice(1025,1024,0,1024)['minimum']!=2048
    || financeMarginInput('33,33')!=='33.33') throw new Exception('Margin');
foreach(['100','-1','3.111',[]] as $bad) {
    try { financeMarginInput($bad); throw new Exception('Invalid margin'); } catch(DomainException $ok) {}
}
require_once __DIR__.'/../includes/finance_pricing.php';
$db->exec('CREATE TEMPORARY TABLE finance_config(id INT PRIMARY KEY,target_margin DECIMAL(5,2))');
$db->exec('INSERT INTO finance_config VALUES(1,30)');
$db->exec('CREATE TEMPORARY TABLE resource_prices(id INT PRIMARY KEY,updated_at DATETIME,price_per_hour_cpu DECIMAL(10,6),price_per_hour_disk DECIMAL(10,6),price_per_hour_ram DECIMAL(10,6),price_per_hour_lxc_cpu DECIMAL(10,6),price_per_hour_lxc_disk DECIMAL(10,6),price_per_hour_lxc_ram DECIMAL(10,6))');
$db->exec('INSERT INTO resource_prices VALUES(1,NOW(),0,0,0,0,0,0)');
$db->exec("UPDATE tariffs SET price=0.01");
$db->exec("INSERT INTO tariffs VALUES(8,'unchanged','qemu',1,1024,1,0.01,1,0)");
$keys=['plan_7','price_per_hour_lxc_disk'];
$review=financeReview($db,'2024-02',$keys);
$db->exec("UPDATE tariffs SET price=0.02 WHERE id=7");
try {financeApplyPrices($db,$review);throw new Exception('Stale preview');} catch(DomainException $e) {}
if($db->query('SELECT price_per_hour_lxc_disk FROM resource_prices')->fetchColumn()!=0) throw new Exception('Partial write');
$review=financeReview($db,'2024-02',$keys);
financeApplyPrices($db,$review);
if($db->query('SELECT price FROM tariffs WHERE id=8')->fetchColumn()!=0.01
    || $db->query('SELECT price FROM tariffs WHERE id=7')->fetchColumn()!=$review['items']['plan_7']['new']
    || $db->query('SELECT price_per_hour_lxc_disk FROM resource_prices')->fetchColumn()!=$review['items']['price_per_hour_lxc_disk']['new'])
    throw new Exception('Selective update');
echo "OK\n";
