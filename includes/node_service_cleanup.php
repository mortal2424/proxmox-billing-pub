<?php
declare(strict_types=1);
require_once __DIR__.'/node_setup.php';
require_once __DIR__.'/haproxy_runtime.php';

function nodeFamilyBusy(PDO $db,int $node,string $family): bool
{
    $q=$db->prepare('SELECT s.kind,i.spec FROM managed_instances i JOIN managed_services s ON s.id=i.service_id WHERE i.node_id=?');
    $q->execute([$node]);
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){
        if($row['kind']!==HV_NODE_SERVICES[$family][2]) continue;
        if($family==='haproxy') return true;
        $engine=json_decode($row['spec'],true,32,JSON_THROW_ON_ERROR)['engine']??null;
        if(!isset(ManagedDatabase::ENGINES[$engine]) || $engine===$family) return true;
    }
    return false;
}

function nodeTemplateGuard(array $cfg,string $family,int $vmid,array $local): void
{
    if ($vmid<980021 || $vmid>=981000 || !empty($cfg['lock']) || !empty($cfg['protection']) ||
        preg_grep('/^(?:unused|ide|sata|virtio|net|efidisk|tpmstate|scsi(?!0$))\d+$/',array_keys($cfg)))
        throw new RuntimeException('Unexpected template configuration');
    if(in_array($family,['shares','objects'],true)){
        storageTemplateGuard($cfg,substr($cfg['name']??'',strlen('hv-storage-template-')));
    } elseif ($family==='haproxy') lbTemplate($cfg);
    else ManagedDatabase::checkTemplate($cfg,$family,substr($cfg['name'],strlen("hv-db-$family-")));
    $disk=explode(',',$cfg['scsi0'])[0];
    if (!preg_match('~^([a-zA-Z0-9_.-]+):(?:'.$vmid.'/)?base-'.$vmid.'-disk-0(?:\.qcow2|\.raw)?$~D',$disk,$m) ||
        !in_array($m[1],$local,true)) throw new RuntimeException('Unverified storage');
}

function nodeCleanFamily(PDO $db,array $job,?callable $makeClient=null): void
{
    $id=(int)$job['node_id'];
    $family=$job['family'];
    if (!in_array($family,['haproxy','pgsql','mysql','shares','objects'],true)) throw new RuntimeException('Unexpected service');
    $current=serviceRows($db,'SELECT * FROM node_service_cleanup WHERE node_id=? AND family=?',[$id,$family])[0]??null;
    if(!$current) return;
    $node=nodeProfileRow($db,$id);
    if (!hash_equals($current['identity_hash'],nodeIdentity($node)) || in_array($family,nodeFamilies($node),true))
        throw new RuntimeException('Node profile changed');
    if(nodeFamilyBusy($db,$id,$family)){
        $db->prepare("UPDATE node_service_cleanup SET state='busy' WHERE node_id=? AND family=?")->execute([$id,$family]);
        return;
    }
    $storage=in_array($family,['shares','objects'],true);
    if($storage){
        $other=$family==='shares'?'objects':'shares';
        if(in_array($other,nodeFamilies($node),true) || nodeFamilyBusy($db,$id,$other)){
            $db->prepare('DELETE FROM node_service_cleanup WHERE node_id=? AND family=?')->execute([$id,$family]);
            return;
        }
    }
    $api=$makeClient ? $makeClient($node) : new ProxmoxApiClient($node,20);
    $base='/nodes/'.rawurlencode($node['node_name']);
    $local=[];
    foreach($api->request('GET',$base.'/storage') as $s)
        if(isset($s['shared']) && !(int)$s['shared'] && !empty($s['active']) && in_array($s['type'],['dir','lvmthin','lvm','zfspool'],true)) $local[]=$s['storage'];
    $prefix=$storage?'hv-storage-template-':($family==='haproxy'?'hv-haproxy-template-':"hv-db-$family-");
    $targets=[];
    foreach($api->request('GET',$base.'/qemu') as $vm){
        $name=$vm['name']??'';
        if($storage && str_starts_with($name,'hvst-')) throw new RuntimeException('Storage guest exists');
        if(!$storage && str_starts_with($name,$family==='haproxy'?'hvlb-':'hvdb-')){
            if($family==='haproxy') throw new RuntimeException('Existing appliance');
            $known=serviceRows($db,'SELECT spec FROM managed_instances WHERE node_id=? AND vmid=?',[$id,$vm['vmid']]);
            if(!$known || (json_decode($known[0]['spec'],true)['engine']??$family)===$family) throw new RuntimeException('Existing database');
        }
        if (!str_starts_with($name,$prefix)) continue;
        $vmid=(int)$vm['vmid'];
        if (empty($vm['template']) || $vm['status']!=='stopped' ||
            serviceRows($db,"SELECT id FROM vms_admin WHERE node_id=? AND vm_id=?",[$id,$vmid]) ||
            serviceRows($db,"SELECT id FROM vms WHERE node_id=? AND vm_id=? AND status<>'deleted'",[$id,$vmid]))
            throw new RuntimeException('Guest in use');
        $path=$base.'/qemu/'.$vmid;
        nodeTemplateGuard($api->request('GET',$path.'/config'),$family,$vmid,$local);
        $targets[$vmid]=$path;
    }
    $refs=$storage?serviceRows($db,"SELECT installed_vmid template_vmid FROM database_image_jobs WHERE node_id=? AND engine='storage' AND installed_vmid IS NOT NULL",[$id]):($family==='haproxy'?serviceRows($db,'SELECT template_vmid FROM managed_service_nodes WHERE node_id=?',[$id]):
        serviceRows($db,'SELECT template_vmid FROM managed_database_templates WHERE node_id=? AND engine=?',[$id,$family]));
    foreach($refs as $ref){
        $vid=(int)$ref['template_vmid'];
        if(!isset($targets[$vid]) && (int)$api->request('GET','/cluster/nextid',['vmid'=>$vid])!==$vid)
            throw new RuntimeException('Missing template');
    }
    foreach($targets as $vmid=>$path){
        nodeTemplateGuard($api->request('GET',$path.'/config'),$family,$vmid,$local);
        $api->requestAndWait('DELETE',$path,[],300);
        if ((int)$api->request('GET','/cluster/nextid',['vmid'=>$vmid])!==$vmid) throw new RuntimeException('Deletion not confirmed');
    }
    $db->beginTransaction();
    try{
        if ($family==='haproxy'){
            $db->prepare('DELETE FROM managed_service_nodes WHERE node_id=?')->execute([$id]);
            $db->prepare('DELETE FROM service_image_jobs WHERE node_id=?')->execute([$id]);
        } elseif($storage) {
            $db->prepare("DELETE FROM database_image_jobs WHERE node_id=? AND engine='storage'")->execute([$id]);
        } else {
            $db->prepare('DELETE FROM managed_database_templates WHERE node_id=? AND engine=?')->execute([$id,$family]);
            $db->prepare('DELETE FROM database_image_jobs WHERE node_id=? AND engine=?')->execute([$id,$family]);
        }
        $db->prepare('DELETE FROM node_service_cleanup WHERE node_id=? AND family=?')->execute([$id,$family]);
        $db->commit();
    } catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
