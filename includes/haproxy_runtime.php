<?php
declare(strict_types=1);
require_once __DIR__.'/service_runtime.php';
require_once __DIR__.'/service_images.php';
require_once __DIR__.'/database_runtime.php';

function lbImageDescription(string $version): string
{
    $catalog=imageVersions();
    return 'HomeVlad HAProxy template '.$version.(is_file(imageStore().'/'.$version.'.sha256')?' sha256='.$catalog[$version]:'');
}

function lbTemplate(array $cfg): void
{
    if (empty($cfg['template']) || !preg_match('/^hv-haproxy-template-(v[1-9][0-9]{0,6})$/D',$cfg['name']??'',$match) ||
        !isset(imageVersions()[$match[1]]) || trim($cfg['description']??'')!==lbImageDescription($match[1]) || empty($cfg['scsi0']) ||
        empty($cfg['agent']) || preg_grep('/^net[0-9]+$/',array_keys($cfg))) {
        throw new DomainException('Нужен подготовленный шаблон HAProxy из каталога без сетевых адаптеров.');
    }
}

function lbOwnedVm(array $vm,array $cfg): void
{
    if(storageKind($vm)){
        $store=storageKind($vm)==='objects'?'hv-s3':'hv-files';
        if(preg_grep('/^(?:unused|ide|sata|virtio(?!1$)|scsi(?!0$))\d+$/',array_keys($cfg)) ||
            !preg_match('~^[a-zA-Z0-9_.-]+:(?:'.(int)$vm['vmid'].'/)?vm-'.(int)$vm['vmid'].'-disk-[0-9]+(?:\.qcow2|\.raw)?,~',$cfg['scsi0']??'') ||
            (isset($cfg['virtio1']) && (!str_starts_with($cfg['virtio1'],$store.':'.$vm['vmid'].'/vm-'.$vm['vmid'].'-disk-') || !in_array('serial=hv'.substr($vm['marker'],0,16),explode(',',$cfg['virtio1']),true))))
            throw new RuntimeException('Unverified storage disks');
    }
    if (!preg_match('/^[a-f0-9]{32}$/D',$vm['marker']) || empty($vm['vmid']) || (int)$vm['vmid']===(int)$vm['template_vmid'] ||
        !empty($cfg['template']) || !empty($cfg['lock']) || !empty($cfg['protection']) ||
        ($cfg['name']??'')!==(storageKind($vm)?'hvst-':(isDatabaseVm($vm)?'hvdb-':'hvlb-')).substr($vm['marker'],0,16) ||
        trim($cfg['description']??'')!==(storageKind($vm)?'HomeVlad storage ':(isDatabaseVm($vm)?'HomeVlad DB ':'HomeVlad LB ')).$vm['marker']) {
        throw new DomainException('Не подтверждена принадлежность служебной ВМ. Требуется проверка администратора.');
    }
}

function lbGuestApply(array $node,array $vm,array $data): string
{
    $cmd=nodeSetupCommand($node,nodeSetupPaths());
    $cmd[count($cmd)-1]='homevlad-lb '.$node['node_name'].' '.(int)$vm['vmid'];
    $body=json_encode($data,JSON_THROW_ON_ERROR);
    $p=proc_open($cmd,[['pipe','r'],['pipe','w'],['file','/dev/null','a']],$pipes);
    if (!is_resource($p)) throw new RuntimeException('SSH channel unavailable');
    $written=fwrite($pipes[0],$body);
    fclose($pipes[0]);
    $reply=trim(stream_get_contents($pipes[1],128));
    fclose($pipes[1]);
    if (proc_close($p)!==0 || $written!==strlen($body) || !in_array($reply,['active','conflict'],true)) {
        throw new RuntimeException('HAProxy guest did not acknowledge');
    }
    return $reply;
}

function lbVmState(PDO $db,array $vm,string $state,?string $message=null,int $delay=0): void
{
    $db->prepare('UPDATE managed_instances SET state=?,message=?,next_check=? WHERE id=?')
        ->execute([$state,$message,time()+$delay,$vm['id']]);
}

function lbStop(object $api,string $path,array $vm): void
{
    lbOwnedVm($vm,$api->request('GET',$path.'/config'));
    storageRoute([],$vm,false);
    if (($api->request('GET',$path.'/status/current')['status']??'')!=='stopped') {
        $api->requestAndWait('POST',$path.'/status/stop');
    }
    if (($api->request('GET',$path.'/status/current')['status']??'')!=='stopped') throw new RuntimeException('Stop not confirmed');
}

// Use the same panel-wide reservations as normal guest orders, plus pending service clones.
function serviceNextVmid(PDO $db,object $api,int $template): int
{
    $first=filter_var($api->request('GET','/cluster/nextid'),FILTER_VALIDATE_INT,
        ['options'=>['min_range'=>100,'max_range'=>999999999]]);
    if($first===false)throw new RuntimeException('Invalid VMID');
    $last=min(999999999,$first+999);
    $used=[$template=>true];
    foreach($api->request('GET','/cluster/resources',['type'=>'vm']) as $guest){
        $used[(int)$guest['vmid']]=true;
    }
    $q=$db->prepare('SELECT vm_id FROM vms WHERE vm_id BETWEEN ? AND ?
        UNION ALL SELECT vm_id FROM vms_admin WHERE vm_id BETWEEN ? AND ?
        UNION ALL SELECT vmid FROM managed_instances WHERE vmid BETWEEN ? AND ?');
    $q->execute([$first,$last,$first,$last,$first,$last]);
    foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id)$used[(int)$id]=true;
    for($id=$first;$id<=$last;$id++){
        if(isset($used[$id]))continue;
        if((int)$api->request('GET','/cluster/nextid',['vmid'=>$id])!==$id)
            throw new RuntimeException('VMID reservation check failed');
        return $id;
    }
    throw new DomainException('Не удалось подобрать свободный VMID для служебной ВМ.');
}

function lbProvision(PDO $db,array $node,array $vm,object $api,array $artifact,array $network,callable $channel): void
{
    $base='/nodes/'.rawurlencode($node['node_name']).'/qemu/';
    $template=$base.(int)$vm['template_vmid'];
    $marker=$vm['marker'];
    $database=isDatabaseVm($vm);
    $name=(storageKind($vm)?'hvst-':($database?'hvdb-':'hvlb-')).substr($marker,0,16);
    $mac='02:'.implode(':',str_split(substr($marker,0,10),2));
    $bridge=$network['bridge'];
    $plan=$artifact['instance'];
    if (empty($vm['vmid'])) {
        $cfg=$api->request('GET',$template.'/config');
        if(storageKind($vm)){
            storageTemplateGuard($cfg,json_decode($vm['spec'],true)['image_version']??'v1');
        } elseif ($database) {
            $engine=json_decode($vm['spec'],true)['engine'];
            $binding=instanceOne($db,'SELECT version FROM managed_database_templates WHERE node_id=? AND engine=? AND template_vmid=?',[$vm['node_id'],$engine,$vm['template_vmid']]);
            ManagedDatabase::checkTemplate($cfg,$engine,$binding['version']);
        }
        else lbTemplate($cfg);
        $candidate=serviceNextVmid($db,$api,(int)$vm['template_vmid']);
        // Persist intent before cloning. A lost response must never trigger a second clone.
        $db->prepare("UPDATE managed_instances SET vmid=?,state='cloning' WHERE id=?")->execute([$candidate,$vm['id']]);
        $vm['vmid']=$candidate;
        $api->requestAndWait('POST',$template.'/clone',['newid'=>$candidate,'name'=>$name,'description'=>(storageKind($vm)?'HomeVlad storage ':($database?'HomeVlad DB ':'HomeVlad LB ')).$marker,
            'full'=>1,'storage'=>$plan['storage']],600);
    }
    $path=$base.(int)$vm['vmid'];
    $cfg=$api->request('GET',$path.'/config');
    lbOwnedVm($vm,$cfg);
    $status=$api->request('GET',$path.'/status/current')['status']??'';
    if ($status==='stopped' && storageKind($vm)) {
        storageStart($api,$path,$cfg,$node,$vm,$network,$mac);
    } elseif ($status==='stopped') {
        if (empty($cfg['digest']) || !preg_match('/(?:^|,)size=(\d+)([MG])(?:,|$)/',$cfg['scsi0']??'',$size) || ($diskSize=$size[1]/($size[2]==='M'?1024:1))>$vm['disk_gib']) {
            throw new DomainException('Размер системного диска не соответствует тарифу.');
        }
        $api->requestAndWait('PUT',$path.'/config',['cores'=>(int)$vm['vcpu'],'sockets'=>1,'memory'=>(int)$vm['ram_mib'],
            'agent'=>1,'onboot'=>0,'net0'=>"virtio=$mac,bridge=$bridge,firewall=1",'digest'=>$cfg['digest']]);
        if ($diskSize<$vm['disk_gib']) $api->requestAndWait('PUT',$path.'/resize',['disk'=>'scsi0','size'=>$vm['disk_gib'].'G']);
        lbOwnedVm($vm,$api->request('GET',$path.'/config'));
        $api->requestAndWait('POST',$path.'/status/start');
    } elseif ($status!=='running') throw new RuntimeException('Unexpected VM state');
    lbVmState($db,$vm,'starting');
    $spec=json_decode($vm['spec'],true,32,JSON_THROW_ON_ERROR);
    if (storageKind($vm)) storageReady($node,$vm,$network);
    elseif ($database) {
        databaseInitialize($db,$node,$vm,$network);
    } else {
    $data=array_intersect_key($spec,array_flip(['port','mode','algorithm','path']))+
        ['marker'=>$marker,'targets'=>$artifact['targets'],'bridge'=>$bridge,'mac'=>$mac,'subnet'=>$network['subnet'],'address'=>$vm['address']];
    if (!empty($spec['certificate'])) {
        $tls=vaultTls($db,(int)$vm['user_id'],(int)$vm['project_id'],(int)$spec['certificate']);
        $data['mode']='https';
        $data['pem']=$tls['pem'];
    }
    $ready=false;
    $excluded=[];
    for ($try=0;$try<30;$try++) {
        try {
            $result=$channel($node,$vm,$data);
            if ($result==='active') {$ready=true;break;}
            if ($result==='conflict') {
                $excluded[]=['ip'=>$data['address']];
                $data['address']=lbReserveIp($db,$network,array_merge($artifact['targets'],$excluded));
                $db->prepare('UPDATE managed_instances SET address=? WHERE id=?')->execute([$data['address'],$vm['id']]);
                continue;
            }
        } catch (RuntimeException $e) {
            if ($try>=29) throw $e;
        }
        sleep(3);
    }
    if (!$ready) throw new RuntimeException('No HAProxy readiness confirmation');
    if (isset($tls) || isset($spec['tls_pending'])) lbTlsApplied($db,$vm,$spec,$tls['revision']??0);
    }
    if (!lbPay($db,(int)$vm['id'],time())) {
        lbStop($api,$path,$vm);
        lbVmState($db,$vm,'paused','Недостаточно средств.');
    }
}

function lbTlsApplied(PDO $db,array $vm,array $spec,int $revision): void
{
    $spec['tls_revision']=$revision;
    unset($spec['tls_pending']);
    $db->prepare('UPDATE managed_instances SET spec=? WHERE id=? AND spec=?')->execute([json_encode($spec,JSON_THROW_ON_ERROR),$vm['id'],$vm['spec']]);
}

function lbTlsRefresh(PDO $db,array $node,array $vm): void
{
    $spec=json_decode($vm['spec'],true,32,JSON_THROW_ON_ERROR);
    $cert=(int)($spec['certificate']??0);
    if (!$cert && empty($spec['tls_pending'])) return;
    $owner=(int)$vm['user_id'];
    $project=(int)$vm['project_id'];
    if ($cert && empty($spec['tls_pending']) && (int)($spec['tls_revision']??0)>0 &&
        (int)(vaultCertificates($db,$owner,$project)[$cert]['revision']??0)===(int)$spec['tls_revision']) return;
    $tls=$cert?vaultTls($db,$owner,$project,$cert):null;
    $net=instanceOne($db,'SELECT bridge FROM private_networks WHERE id=? AND node_id=? AND user_id=? AND project_id=?',
        [$vm['network_id'],$vm['node_id'],$owner,$project]);
    $mac='02:'.implode(':',str_split(substr($vm['marker'],0,10),2));
    $data=['mode'=>'https','tls_update'=>true,'marker'=>$vm['marker'],'address'=>$vm['address'],'mac'=>$mac,'bridge'=>$net['bridge']];
    if ($tls) $data['pem']=$tls['pem']; else $data['disable']=true;
    if (lbGuestApply($node,$vm,$data)!=='active') throw new RuntimeException('TLS update failed');
    lbTlsApplied($db,$vm,$spec,$tls['revision']??0);
}

function lbReconcile(PDO $db,array $vm): void
{
    $node=instanceOne($db,'SELECT * FROM proxmox_nodes WHERE id=?',[$vm['node_id']]);
    $api=new ProxmoxApiClient($node,25);
    $path='/nodes/'.rawurlencode($node['node_name']).'/qemu/'.(int)$vm['vmid'];
    $state=$vm['state'];
    if(in_array($state,['removing','stopping'],true)) storageRoute($node,$vm,false);
    if ($state==='removing') {
        if ($vm['vmid']) {
            $ids=array_column($api->request('GET','/cluster/resources',['type'=>'vm']),'vmid');
            if (in_array($vm['vmid'],$ids)) {
                lbStop($api,$path,$vm);
                lbOwnedVm($vm,$api->request('GET',$path.'/config'));
                if(storageKind($vm)==='objects')storageChannel($node,$vm,'release');
                $api->requestAndWait('DELETE',$path,[],600);
            }
            // A permission-filtered inventory alone cannot prove that the VM is gone.
            if ((int)$api->request('GET','/cluster/nextid',['vmid'=>(int)$vm['vmid']]) !== (int)$vm['vmid']) {
                throw new RuntimeException('VMID release not confirmed');
            }
        }
        $db->prepare('DELETE FROM managed_instances WHERE id=?')->execute([$vm['id']]);
        if(storageKind($vm))$db->prepare("DELETE FROM managed_services WHERE id=? AND kind=?")->execute([$vm['service_id'],storageKind($vm)]);
        return;
    }
    if ($state==='stopping') {
        lbStop($api,$path,$vm);
        lbVmState($db,$vm,'paused','Не оплачен следующий час.');
        return;
    }
    if ($state==='active') {
        if (!serviceRows($db,'SELECT id FROM users WHERE is_active=1 AND id=?',[$vm['user_id']])) {
            lbVmState($db,$vm,'stopping','Аккаунт отключён.');
            lbStop($api,$path,$vm);
            lbVmState($db,$vm,'paused','Аккаунт отключён.');
            return;
        }
        lbOwnedVm($vm,$api->request('GET',$path.'/config'));
        if (($api->request('GET',$path.'/status/current')['status']??'')!=='running') {
            storageRoute($node,$vm,false);
            lbVmState($db,$vm,'paused','Служебная ВМ остановлена.');
            return;
        }
        if (isDatabaseVm($vm)) {
            $vm['bridge']=instanceOne($db,'SELECT bridge FROM private_networks WHERE id=? AND node_id=? AND user_id=? AND project_id=?',[$vm['network_id'],$vm['node_id'],$vm['user_id'],$vm['project_id']])['bridge'];
            databaseRpc($node,$vm,'status');
        }
        if (!lbPay($db,(int)$vm['id'],time())) {
            lbStop($api,$path,$vm);
            lbVmState($db,$vm,'paused','Недостаточно средств.');
        } elseif (!isDatabaseVm($vm) && !storageKind($vm)) {
            try { lbTlsRefresh($db,$node,$vm); }
            catch (Throwable $e) { lbVmState($db,$vm,'active','Не удалось обновить TLS. Повтор через минуту.',60); }
        }
        return;
    }
    $owner=(int)$vm['user_id'];
    $scope=projectResolve($db,(int)$vm['actor_id'],(int)$vm['project_id'],true);
    if ((int)$scope['owner_id']!==$owner || !serviceRows($db,'SELECT id FROM users WHERE is_active=1 AND id=?',[$vm['actor_id']])) throw new DomainException('Доступ к проекту изменился.');
    $funds=lbFunds($db,$owner);
    if ((int)$vm['paid_until']<=time() && $funds['main']+$funds['bonus']<$vm['hourly_cents']) throw new DomainException('Недостаточно средств.');
    $database=isDatabaseVm($vm);
    if (!storageKind($vm) && !$database && !serviceRows($db,'SELECT node_id FROM managed_service_nodes WHERE node_id=? AND template_vmid=? AND enabled=1',[$vm['node_id'],$vm['template_vmid']])) throw new DomainException('Шаблон ноды отключён.');
    $network=privateNetworkOwned($db,(int)$vm['network_id'],$owner);
    if ((int)$network['project_id']!==(int)$vm['project_id']) throw new DomainException('Проект сети изменился.');
    $spec=json_decode($vm['spec'],true,32,JSON_THROW_ON_ERROR);
    if ($database && !$vm['vmid'] && !serviceRows($db,'SELECT node_id FROM managed_database_templates WHERE node_id=? AND engine=? AND template_vmid=?',[$vm['node_id'],$spec['engine'],$vm['template_vmid']])) throw new DomainException('Шаблон БД изменился.');
    if($kind=storageKind($vm)){
        $plan=['warnings'=>[]];
        if(!$vm['vmid']){
            $local=array_replace($vm,['disk_gib'=>3]);
            $plan=serviceVmPlan($db,$owner,$node,$local,[$api,'request']);
            $store=$kind==='objects'?'hv-s3':'hv-files';
            $info=$api->request('GET','/nodes/'.rawurlencode($node['node_name']).'/storage/'.$store.'/status');
            if(empty($info['active']) || ($info['avail']??0)<$spec['size']*1073741824 || !$plan['storage'] || $plan['warnings'])throw new DomainException('Проверьте NAS и ресурсы ноды.');
        }
        lbProvision($db,$node,$vm,$api,['instance'=>$plan],$network,'lbGuestApply');
        return;
    }
    $artifact=($database?new ManagedDatabase():new LoadBalancer())->prepare($db,$scope,$spec,$vm);
    if ($artifact['instance']['warnings'] && !$vm['vmid']) throw new DomainException(implode(' ',$artifact['instance']['warnings']));
    lbProvision($db,$node,$vm,$api,$artifact,$network,'lbGuestApply');
}

function lbRun(PDO $db): void
{
    // Keep this worker's connection alive across full clones and guest-agent startup.
    $db->exec("SET SESSION wait_timeout = GREATEST(@@session.wait_timeout, 3600)");
    $jobs=serviceRows($db,"SELECT * FROM managed_instances WHERE state NOT IN ('paused','error') AND next_check<=UNIX_TIMESTAMP()
        ORDER BY state IN ('active','stopping') DESC,next_check,id LIMIT 30");
    foreach ($jobs as $job) {
        try {
            withGuestOperationLocks(['user:'.$job['user_id'],'service:'.$job['service_id'],'placement-node:'.$job['node_id'],'private-network-node:'.$job['node_id']],static function() use($db,$job) {
                $vm=serviceRows($db,'SELECT * FROM managed_instances WHERE id=? AND state=? AND next_check<=UNIX_TIMESTAMP()',[$job['id'],$job['state']])[0]??null;
                if (!$vm) return;
                try {
                    lbReconcile($db,$vm);
                } catch (Throwable $e) {
                    error_log('LB instance '.$vm['id'].' '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());
                    $fresh=instanceOne($db,'SELECT * FROM managed_instances WHERE id=?',[$vm['id']]);
                    if (in_array($fresh['state'],['active','stopping','removing'],true)) {
                        lbVmState($db,$fresh,$fresh['state'],'Ожидание ответа ноды. Повтор через минуту.',60);
                        return;
                    }
                    $reason=$e instanceof DomainException?mb_substr($e->getMessage(),0,220):'Не удалось подтвердить запуск. Проверьте шаблон и гостевой агент.';
                    if ($fresh['vmid']) {
                        try {
                            $node=instanceOne($db,'SELECT * FROM proxmox_nodes WHERE id=?',[$fresh['node_id']]);
                            lbStop(new ProxmoxApiClient($node),'/nodes/'.rawurlencode($node['node_name']).'/qemu/'.$fresh['vmid'],$fresh);
                        } catch (Throwable $stopError) {
                            $reason='Состояние ВМ не подтверждено. Обратитесь к администратору.';
                        }
                    }
                    lbVmState($db,$fresh,'error',$reason);
                }
            });
        } catch(Throwable $e) { error_log('LB worker deferred #'.$job['id'].' '.get_class($e)); }
    }
}
