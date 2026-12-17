<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/haproxy_runtime.php';
function verifyStorage(bool $ok):void{if(!$ok)throw new Exception('Unexpected storage behavior');}
verifyStorage(storagePrice('0.002345',11)===3);
verifyStorage(storagePrice('0.010000',100)===100);
foreach([['',10],['0.000000',2],['1',0],['1',1025]] as [$rate,$size]){
    try{storagePrice($rate,$size);throw new Exception('Accepted invalid quote');}catch(DomainException){}
}
verifyStorage(!in_array('objects',nodeFamilies(['service_profile'=>null]),true));
verifyStorage(nodeFamilies(['service_profile'=>'shares,objects'])===['shares','objects']);
$marker=str_repeat('e',32);
$vm=['marker'=>$marker,'vmid'=>789,'template_vmid'=>980151,'paid_until'=>0,'spec'=>'{"storage_kind":"shares","size":10}'];
$api=new class {
    public array $cfg=['digest'=>'test','description'=>'HomeVlad storage eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee','name'=>'hvst-eeeeeeeeeeeeeeee','scsi0'=>'local:vm-789-disk-0,size=3G'];
    public bool $started=false;
    function request($method,$path){return $this->cfg;}
    function requestAndWait($method,$path,$params=[],$timeout=0){
        if($method==='PUT'){
            verifyStorage($params['virtio1']==='hv-files:10,serial=hveeeeeeeeeeeeeeee');
            verifyStorage(!isset($params['net1']));
            $this->cfg['virtio1']='hv-files:789/vm-789-disk-0.raw,serial=hveeeeeeeeeeeeeeee,size=10G';
        }else{
            verifyStorage($method==='POST' && str_ends_with($path,'/status/start'));
            $this->started=true;
        }
    }
};
storageStart($api,'/nodes/test/qemu/789',$api->cfg,[],$vm,['bridge'=>'vmbr123'],'02:ee:ee:ee:ee:ee');
verifyStorage($api->started);
foreach(['virtio1'=>'hv-files:888/vm-888-disk-0.raw,serial=hveeeeeeeeeeeeeeee','template'=>1,'name'=>'foreign','unused0'=>'local:vm-789-disk-1'] as $k=>$v){
    try{lbOwnedVm($vm,[$k=>$v]+$api->cfg);throw new Exception('Foreign disk or VM accepted');}catch(RuntimeException|DomainException){}
}
$cfg=['name'=>'hv-storage-template-v1','template'=>1,'description'=>'HomeVlad storage template v1','scsi0'=>'fast:base-980170-disk-0,size=3G'];
storageTemplateGuard($cfg,'v1');
foreach([['net0'=>'virtio'],['virtio1'=>'data'],['template'=>0],['scsi0'=>'fast:base-980170-disk-0,size=4G'],['description'=>'other']] as $bad){
    try{storageTemplateGuard($bad+$cfg,'v1');throw new Exception('Unsafe template accepted');}catch(RuntimeException){}
}
echo "Storage checks passed\n";
