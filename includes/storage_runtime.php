<?php
declare(strict_types=1);
require_once __DIR__.'/node_credentials.php';
require_once __DIR__.'/node_setup.php';

function storageKind(array $vm): ?string {
    $kind=json_decode($vm['spec']??'{}',true)['storage_kind']??null;
    return in_array($kind,['shares','objects'],true)?$kind:null;
}
function storagePrice(string $price,int $size): int {
    if($size<1 || $size>1024 || !preg_match('/^(\d{1,3})(?:\.(\d{1,6}))?$/D',$price,$m))
        throw new DomainException('Укажите объём от 1 до 1024 ГиБ и цену до 999,999999 ₽.');
    $micro=(int)$m[1]*1000000+(int)str_pad($m[2]??'',6,'0');
    if(!$micro) throw new DomainException('Тариф выключен.');
    return intdiv($size*$micro+9999,10000);
}
function storageSecret(array $vm): string {
    return substr(hash_hmac('sha256','storage-v1:'.$vm['marker'],nodeCredentialKey()),0,48);
}
function storageChannel(array $node,array $vm,string $action,array $body=[]): void {
    $cmd=nodeSetupCommand($node,nodeSetupPaths());
    $cmd[count($cmd)-1]='homevlad-storage '.$node['node_name'].' '.(int)$vm['vmid'].':'.$vm['marker'].':'.$action;
    $p=proc_open(array_merge(['/usr/bin/timeout','190'],$cmd),[['pipe','r'],['pipe','w'],['file','/dev/null','a']],$pipes);
    if(!$p) throw new RuntimeException('Storage RPC');
    fwrite($pipes[0],json_encode($body,JSON_THROW_ON_ERROR));
    fclose($pipes[0]);
    $out=stream_get_contents($pipes[1],128);
    fclose($pipes[1]);
    if(proc_close($p)!==0 || trim($out)!=='OK') throw new RuntimeException('Storage operation not confirmed');
}
function storageRoute(array $node,array $vm,bool $enable): void {
    if(storageKind($vm)!=='objects')return;
    if(!preg_match('/^[a-f0-9]{32}$/D',$vm['marker']))throw new RuntimeException('Invalid route');
    $file=dirname(nodeSetupPaths()[0]).'/object-routes/'.$vm['marker'];
    if(!$enable){
        if(is_file($file) && !unlink($file))throw new RuntimeException('Route removal failed');
        return;
    }
    $json=json_encode([$node['hostname'],(int)($node['ssh_port']??22),$node['node_name'],(int)$vm['vmid']],JSON_THROW_ON_ERROR);
    if(file_put_contents($file.'.tmp',$json)!==strlen($json) || !rename($file.'.tmp',$file))throw new RuntimeException('Route unavailable');
}
function storageStart(object $api,string $path,array $cfg,array $node,array $vm,array $network,string $mac): void {
    $obj=storageKind($vm)==='objects';
    $store=$obj?'hv-s3':'hv-files';
    $spec=json_decode($vm['spec'],true,32,JSON_THROW_ON_ERROR);
    $size=(int)$spec['size'];
    $params=['digest'=>$cfg['digest'],'net0'=>"virtio=$mac,bridge=".$network['bridge'],'agent'=>1,'onboot'=>0];
    if(!isset($cfg['virtio1'])){
        if(isset($cfg['net0']) || $vm['paid_until'])throw new RuntimeException('Missing data volume');
        $params['virtio1']=$store.':'.$size.',serial=hv'.substr($vm['marker'],0,16);
    }
    if($obj){
        storageChannel($node,$vm,'prepare');
        $params['net1']='virtio=06'.substr($mac,2).',bridge=vmbr8'.$vm['vmid'];
    }
    $api->requestAndWait('PUT',$path.'/config',$params,300);
    lbOwnedVm($vm,$api->request('GET',$path.'/config'));
    $api->requestAndWait('POST',$path.'/status/start');
}
function storageReady(array $node,array $vm,array $network): void {
    $spec=json_decode($vm['spec'],true,32,JSON_THROW_ON_ERROR);
    for($i=0;$i<15;$i++){
        try{
            storageChannel($node,$vm,'configure',[$spec['protocol'],$spec['name'],$vm['address'],$network['subnet'],storageSecret($vm),(int)$spec['size'],$network['bridge']]);
            storageRoute($node,$vm,true);
            return;
        }catch(RuntimeException $e){if($i===14)throw $e;sleep(4);}
    }
}
