<?php
declare(strict_types=1);
require_once __DIR__.'/load_balancer.php';
require_once __DIR__.'/storage_runtime.php';
require_once __DIR__.'/license_guard.php';
require_once __DIR__.'/service_capacity.php';

function instanceOne(PDO $db,string $sql,array $params): array
{
    return serviceRows($db,$sql,$params)[0]??throw new DomainException('Запись недоступна или изменилась.');
}

function lbCents(string $price): int
{
    if (!preg_match('/^(0|[1-9][0-9]{0,3})(?:[.,]([0-9]{1,2})0{0,4})?$/D',trim($price),$m)) throw new DomainException('Укажите цену в рублях с точностью до копейки.');
    return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
}

function lbQuote(array $plan): string
{
    return hash('sha256',implode('|',[$plan['id'],$plan['vcpu'],$plan['ram_mib'],$plan['disk_gib'],$plan['hourly_price']]));
}

function lbReserveIp(PDO $db,array $network,array $targets): string
{
    $prefix=substr(privateNetworkSubnet($network['subnet']),0,-4);
    $used=array_column(serviceRows($db,'SELECT address FROM managed_instances WHERE network_id=?',[$network['id']]),'address');
    $used=array_merge($used,array_column($targets,'ip'));
    foreach(serviceRows($db,'SELECT v.ip_address FROM private_network_members m JOIN vms v ON v.id=m.vm_record_id WHERE m.network_id=?',[$network['id']]) as $m) {
        $used=array_merge($used,preg_split('/[\s,;\/]+/',(string)$m['ip_address']));
    }
    foreach(range(251,254) as $host) if(!in_array($prefix.$host,$used,true)) return $prefix.$host;
    throw new DomainException('В сети закончились адреса балансировщиков (.251–.254).');
}

function lbFunds(PDO $db,int $owner): array
{
    return instanceOne($db,'SELECT GREATEST(0,ROUND(balance*100)) main,GREATEST(0,ROUND(bonus_balance*100)) bonus FROM users WHERE id=? AND is_active=1 FOR UPDATE',[$owner]);
}

// One prepaid hour after the appliance confirms readiness. Entry, balance and period commit together.
function isDatabaseVm(array $vm): bool
{
    return isset(json_decode($vm['spec']??'{}',true)['engine']);
}

function lbPay(PDO $db,int $instanceId,int $now): bool
{
    $db->beginTransaction();
    try {
        $vm=instanceOne($db,'SELECT * FROM managed_instances WHERE id=? FOR UPDATE',[$instanceId]);
        if (!in_array($vm['state'],['starting','active'],true)) throw new DomainException('Сервис ещё не запущен.');
        $due=(int)$vm['paid_until'];
        $cost=(int)$vm['hourly_cents'];
        if ($cost<1) throw new LogicException('Unpriced service');
        if ($due<=$now) {
            $funds=lbFunds($db,(int)$vm['user_id']);
            if ($funds['main']+$funds['bonus']<$cost) {
                $db->prepare("UPDATE managed_instances SET state='stopping',message='Недостаточно средств',next_check=0 WHERE id=?")->execute([$instanceId]);
                $db->commit();
                return false;
            }
            $start=$vm['state']==='active' && $due && $now-$due<3600?$due:$now;
            $due=$start+3600;
            $db->prepare('INSERT INTO managed_service_charges(instance_id,period_start,user_id,service_id,cents) VALUES(?,?,?,?,?)')
                ->execute([$instanceId,$start,$vm['user_id'],$vm['service_id'],$cost]);
            $bonus=min((int)$funds['bonus'],$cost);
            $db->prepare('UPDATE users SET bonus_balance=bonus_balance-?/100,balance=balance-?/100 WHERE id=?')
                ->execute([$bonus,$cost-$bonus,$vm['user_id']]);
            $meta=json_encode(['service'=>storageKind($vm)??(isDatabaseVm($vm)?'database':'load_balancer'),'service_id'=>$vm['service_id'],'instance'=>$instanceId,'node_id'=>(int)$vm['node_id'],'start'=>$start,'end'=>$due],JSON_THROW_ON_ERROR);
            $q=$db->prepare("INSERT INTO transactions(user_id,amount,type,description,balance_type,metadata) VALUES(?,?/100,'debit',?,?,?)");
            foreach(['bonus'=>$bonus,'main'=>$cost-$bonus] as $kind=>$part) {
                if ($part) $q->execute([$vm['user_id'],$part,(storageKind($vm)?'Хранилище №':(isDatabaseVm($vm)?'База данных №':'Балансировщик №')).$vm['service_id'].' · 1 час',$kind,$meta]);
            }
        }
        $db->prepare("UPDATE managed_instances SET state='active',message=NULL,paid_until=?,next_check=? WHERE id=?")
            ->execute([$due,$due,$instanceId]);
        $db->commit();
        return true;
    } catch(Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

function lbAction(PDO $db,int $actor,int $project,array $input,string $kind='load_balancer'): void
{
    $scope=projectResolve($db,$actor,$project,true);
    if (!isset($input['id'],$input['revision']) || (int)$input['id']<1) throw new DomainException('Проверьте план.');
    $owner=(int)$scope['owner_id'];
    $id=(int)$input['id'];
    $action=$input['action'];
    withGuestOperationLocks(['user:'.$owner,'service:'.$id],static function() use($db,$actor,$project,$owner,$id,$action,$input,$kind){
        $db->beginTransaction();
        try {
            $s=instanceOne($db,"SELECT * FROM managed_services WHERE user_id=? AND project_id=? AND id=? AND kind=? FOR UPDATE",[$owner,$project,$id,$kind]);
            if ((int)$s['revision']!==(int)$input['revision']) throw new DomainException('Обновите план.');
            $vm=serviceRows($db,'SELECT * FROM managed_instances WHERE service_id=? FOR UPDATE',[$id])[0]??null;
            if ($action==='deploy') {
                if ($vm || $s['state']!=='prepared') throw new DomainException('Сначала подготовьте план.');
                $p=instanceOne($db,"SELECT * FROM managed_service_plans WHERE id=? AND kind=? FOR UPDATE",[$s['plan_id'],$kind]);
                $storage=in_array($kind,['shares','objects'],true);
                if (!$p['hourly_price'] || !hash_equals(lbQuote($p),(string)($input['quote']??'')) || (!$storage && !($cost=lbCents($p['hourly_price'])))) throw new DomainException('Тариф изменился или выключен.');
                $spec=json_decode($s['spec'],true,32,JSON_THROW_ON_ERROR);
                if ($kind==='load_balancer') lbCheckCertificate($db,$owner,$project,(int)($spec['certificate']??0),$spec['mode']);
                $art=json_decode($s['artifact'],true,32,JSON_THROW_ON_ERROR);
                $net=instanceOne($db,"SELECT * FROM private_networks WHERE id=? AND node_id=? AND project_id=? AND user_id=? AND state='ready' AND transport_port IS NULL FOR UPDATE",[$spec['network'],$spec['node'],$project,$owner]);
                if (!isset(serviceNetworks($db,$scope=projectResolve($db,$actor,$project,true),$kind)[$net['id']])) throw new DomainException('Сервис недоступен в зоне.');
                if ($storage) {
                    nodeRequireFamily($db,(int)$net['node_id'],$kind,true);
                    if (storageKind($s)!==$kind) throw new DomainException('Неверный тип.');
                    $cost=storagePrice($p['hourly_price'],$spec['size']);
                    $p['disk_gib']+=$spec['size'];
                    $template=storageBinding($db,(int)$net['node_id'],true);
                    $spec['image_version']=$template['version'];
                    $s['spec']=json_encode($spec,JSON_THROW_ON_ERROR);
                } else {
                nodeRequireFamily($db,(int)$net['node_id'],$kind==='database'?$spec['engine']:'haproxy',true);
                $template=$kind==='database'?instanceOne($db,'SELECT template_vmid FROM managed_database_templates WHERE node_id=? AND engine=?',[$net['node_id'],$spec['engine']]):instanceOne($db,'SELECT template_vmid FROM managed_service_nodes WHERE node_id=? AND enabled=1',[$net['node_id']]);
                }
                $funds=lbFunds($db,$owner);
                if ($funds['main']+$funds['bonus']<$cost) throw new DomainException('Недостаточно средств для оплаты первого часа.');
                $ip=lbReserveIp($db,$net,$art['targets']??[]);
                $q=instanceOne($db,'SELECT * FROM user_quotas WHERE user_id=?',[$owner]);
                $used=addServiceUsage($db,$owner,instanceOne($db,"SELECT COUNT(*) vm_count,SUM(cpu) total_cpu,SUM(ram) total_ram,SUM(disk) total_disk FROM vms WHERE user_id=? AND status<>'deleted'",[$owner]));
                foreach(['vm_count'=>['max_vms',1],'total_cpu'=>['max_cpu',$p['vcpu']],'total_ram'=>['max_ram',$p['ram_mib']],'total_disk'=>['max_disk',$p['disk_gib']]] as $k=>[$limit,$amount]) {
                    if ($used[$k]+$amount>$q[$limit]) throw new DomainException('Недостаточно квоты владельца для служебной ВМ.');
                }
                $insert=$db->prepare("INSERT INTO managed_instances(service_id,user_id,project_id,actor_id,node_id,network_id,address,marker,template_vmid,spec,vcpu,ram_mib,disk_gib,hourly_cents,state) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,'requested')");
                homevladLicensedMutation($db,['vms_created'=>1,'vcpu'=>(int)$p['vcpu'],'ram_mib'=>(int)$p['ram_mib'],'vms_running'=>1],
                    fn()=>$insert->execute([$id,$owner,$project,$actor,$net['node_id'],$net['id'],$ip,bin2hex(random_bytes(16)),$template['template_vmid'],$s['spec'],$p['vcpu'],$p['ram_mib'],$p['disk_gib'],$cost]));
            } else {
                if (!$vm || (int)$vm['id']!==(int)($input['instance']??0)) throw new DomainException('Обновите страницу.');
                $next=match($action){
                    'destroy'=>'removing',
                    'resume'=>in_array($vm['state'],['paused','error'],true)?'requested':null,
                    default=>null,
                };
                if (!$next) throw new DomainException('Операция недоступна.');
                $db->prepare('UPDATE managed_instances SET state=?,actor_id=?,next_check=0,message=NULL WHERE id=?')->execute([$next,$actor,$vm['id']]);
            }
            projectEvent($db,$actor,$project,$kind.'_'.$action,['service'=>$id]);
            $db->commit();
        } catch(Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    });
}
