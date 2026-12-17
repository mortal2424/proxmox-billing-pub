<?php
declare(strict_types=1);
require_once __DIR__.'/projects.php';
require_once __DIR__.'/node_services.php';
require_once __DIR__.'/service_capacity.php';

require_once __DIR__.'/storage_placement.php';
require_once __DIR__.'/node_resource_capacity.php';

// The same read-only placement check can be used for each future database replica.
function serviceVmPlan(PDO $db,int $owner,array $node,array $plan,callable $request): array
{
    $base='/nodes/'.rawurlencode($node['node_name']);
    $cpu=(int)$plan['vcpu'];
    $ram=(int)$plan['ram_mib'];
    $disk=(int)$plan['disk_gib'];
    $status=$request('GET',$base.'/status');
    $problems=[];
    if (($status['memory']['free']??0)<$ram*1048576 || ($status['cpuinfo']['cpus']??0)<$cpu) {
        $problems[]='На ноде недостаточно CPU или свободной RAM.';
    } else {
        try { assertNodeResourceCapacity($node,$request,$cpu,$ram); }
        catch (DomainException $e) { $problems[]='Размещение не проходит проверку переподписки.'; }
    }
    $pools=serviceRows($db,"SELECT resource FROM node_placement_pools WHERE node_id=? AND kind='storage'",[$node['id']]);
    $store=bestPlacementStorage($request('GET',$base.'/storage'),array_column($pools,'resource'),'qemu',$disk);
    if (!$store) $problems[]='В настроенных пулах недостаточно места для диска.';
    $quota=serviceRows($db,'SELECT max_vms,max_cpu,max_ram,max_disk FROM user_quotas WHERE user_id=?',[$owner])[0]??null;
    $used=serviceRows($db,"SELECT COUNT(*) guests,SUM(cpu) cpu,SUM(ram) ram,SUM(disk) disk FROM vms WHERE user_id=? AND status<>'deleted'",[$owner])[0];
    if (($plan['kind']??'')==='database') {
        $services=addServiceUsage($db,$owner,['vm_count'=>0,'total_cpu'=>0,'total_ram'=>0,'total_disk'=>0]);
        foreach (['guests'=>'vm_count','cpu'=>'total_cpu','ram'=>'total_ram','disk'=>'total_disk'] as $k=>$col)
            $used[$k]+=$services[$col]??0;
    }
    if (!$quota || $used['guests']+1>$quota['max_vms'] || $used['cpu']+$cpu>$quota['max_cpu'] ||
        $used['ram']+$ram>$quota['max_ram'] || $used['disk']+$disk>$quota['max_disk']) {
        $problems[]='Проверьте общие квоты владельца проекта.';
    }
    return ['type'=>'qemu','node_id'=>(int)$node['id'],'vcpu'=>$cpu,'ram_mib'=>$ram,
        'disk_gib'=>$disk,'storage'=>$store['name']??null,'warnings'=>$problems];
}

// Providers can only plan. Provisioning and charging are deliberately absent from this worker.
interface ManagedServiceProvider
{
    public function kind(): string;
    public function normalize(PDO $db, array $scope, array $input): array;
    public function prepare(PDO $db, array $scope, array $spec, array $plan): array;
}

function serviceRows(PDO $db,string $sql,array $params=[]): array
{
    $q=$db->prepare($sql);
    $q->execute($params);
    return $q->fetchAll(PDO::FETCH_ASSOC);
}

function serviceNetworks(PDO $db,array $scope,string $kind='load_balancer'): array
{
    $rows=serviceRows($db,"SELECT p.id,p.name,p.subnet,p.node_id,n.node_name,n.service_profile,z.name zone
        FROM private_networks p JOIN proxmox_nodes n ON n.id=p.node_id
        JOIN proxmox_clusters z ON z.id=n.cluster_id
        WHERE p.user_id=? AND p.project_id=? AND p.state='ready' AND p.transport_port IS NULL
        AND n.is_active=1 AND n.available_for_users=1 AND n.setup_state='ready'
        AND FIND_IN_SET(?,COALESCE(z.service_flags,'load_balancer')) AND z.is_active=1 AND COALESCE(z.maintenance_mode,0)=0 AND ".ZONE_ACCESS_FILTER."
        ORDER BY p.name,p.id",[$scope['owner_id'],$scope['id'],$kind,$scope['owner_id']]);
    $allowed=match($kind){'database'=>['pgsql','mysql'],'shares','objects'=>[$kind],default=>['haproxy']};
    return array_column(array_filter($rows,fn($r)=>array_intersect(nodeFamilies($r),$allowed)),null,'id');
}

function servicePlans(PDO $db, string $kind): array
{
    return array_column(serviceRows($db,'SELECT * FROM managed_service_plans WHERE kind=? ORDER BY vcpu,id',[$kind]),null,'id');
}

function serviceChange(PDO $db,ManagedServiceProvider $provider,int $actor,int $project,array $input): int
{
    $kind=$provider->kind();
    $id=(int)($input['id']??0);
    $action=$input['action']??'';
    $db->beginTransaction();
    try {
        if (!serviceRows($db,'SELECT id FROM users WHERE id=? AND is_active=1 FOR UPDATE',[$actor])) throw new DomainException('Аккаунт недоступен.');
        $scope=projectResolve($db,$actor,$project,true);
        $owner=(int)$scope['owner_id'];
        $rev=1;
        if ($id) {
            $old=serviceRows($db,'SELECT * FROM managed_services WHERE id=? AND user_id=? AND project_id=? AND kind=? FOR UPDATE',
                [$id,$owner,$project,$kind])[0]??null;
            if (!$old || (int)$old['revision']!==(int)($input['revision']??0)) throw new DomainException('Проект или настройки изменились. Обновите страницу.');
            if (serviceRuntimeReady($db) && serviceRows($db,'SELECT id FROM managed_instances WHERE service_id=?',[$id])) {
                throw new DomainException('Сначала удалите служебную ВМ.');
            }
            $rev=1+(int)$old['revision'];
        }
        if ($action==='delete' && $id) {
            $db->prepare('DELETE FROM managed_services WHERE id=?')->execute([$id]);
        } elseif ($action==='save') {
            $name=is_string($input['name']??null)?trim($input['name']):'';
            if (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N} ._-]{0,63}$/uD',$name)) throw new DomainException('Название должно содержать от 1 до 64 символов.');
            $plan=(int)($input['plan_id']??0);
            if (!isset(servicePlans($db,$kind)[$plan])) throw new DomainException('Выберите тариф сервиса.');
            $spec=json_encode($provider->normalize($db,$scope,$input),JSON_THROW_ON_ERROR);
            if (!$id) {
                if ($project) serviceRows($db,'SELECT id FROM cloud_projects WHERE id=? FOR UPDATE',[$project]);
                if (count(serviceRows($db,'SELECT id FROM managed_services WHERE user_id=? AND project_id=? AND kind=? FOR UPDATE',[$owner,$project,$kind]))>=32) {
                    throw new DomainException('Сохранено 32 плана. Удалите ненужные конфигурации.');
                }
                $db->prepare('INSERT INTO managed_services(user_id,project_id,kind,name,plan_id,spec,changed_by) VALUES(?,?,?,?,?,?,?)')
                    ->execute([$owner,$project,$kind,$name,$plan,$spec,$actor]);
                $id=(int)$db->lastInsertId();
            } else {
                $db->prepare("UPDATE managed_services SET name=?,plan_id=?,spec=?,revision=?,changed_by=?,state='queued',artifact=NULL,message=NULL WHERE id=?")
                    ->execute([$name,$plan,$spec,$rev,$actor,$id]);
            }
            $db->prepare('INSERT INTO managed_service_jobs(service_id,revision) VALUES(?,?)
                ON DUPLICATE KEY UPDATE revision=VALUES(revision),attempt=0,lease=NULL,available_at=NOW()')->execute([$id,$rev]);
        } else throw new DomainException('Неизвестное действие.');
        projectEvent($db,$actor,$project,'service_'.$action,['kind'=>$kind,'id'=>$id,'revision'=>$rev]);
        $db->commit();
        return $id;
    } catch(Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        if ($e instanceof PDOException && ($e->errorInfo[1]??null)===1062) throw new DomainException('Такое название уже используется в проекте.');
        throw $e;
    }
}

// One job per desired configuration. Never hold SQL locks across a Proxmox request.
function serviceWork(PDO $db,array $providers): bool
{
    $lease=bin2hex(random_bytes(16));
    $claim=$db->prepare('UPDATE managed_service_jobs SET lease=?,available_at=NOW()+INTERVAL 5 MINUTE,attempt=attempt+1
        WHERE available_at<=NOW() ORDER BY available_at,service_id LIMIT 1');
    $claim->execute([$lease]);
    if (!$claim->rowCount()) return false;
    $job=serviceRows($db,'SELECT s.*,j.attempt FROM managed_service_jobs j JOIN managed_services s ON s.id=j.service_id AND s.revision=j.revision WHERE j.lease=?',[$lease])[0]??null;
    if (!$job) return true;
    $artifact=$message=null;
    try {
        if ($job['attempt']>3) throw new DomainException('Не удалось завершить подготовку. Повторите проверку.');
        $scope=projectResolve($db,(int)$job['changed_by'],(int)$job['project_id'],true);
        if ((int)$scope['owner_id']!==(int)$job['user_id'] || !serviceRows($db,'SELECT id FROM users WHERE is_active=1 AND id=?',[$job['changed_by']])) {
            throw new DomainException('Доступ к проекту изменился.');
        }
        $provider=$providers[$job['kind']]??null;
        if (!$provider || $provider->kind()!==$job['kind']) throw new DomainException('Неизвестный тип сервиса.');
        $plan=servicePlans($db,$job['kind'])[$job['plan_id']]??throw new DomainException('Тариф недоступен.');
        $spec=json_decode($job['spec'],true,32,JSON_THROW_ON_ERROR);
        $artifact=json_encode($provider->prepare($db,$scope,$spec,$plan),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    } catch (DomainException $e) {
        $message=mb_substr($e->getMessage(),0,240);
    } catch (Throwable $e) {
        error_log('Service plan #'.$job['id'].' failed: '.get_class($e));
        if ($job['attempt']<3) {
            $db->prepare('UPDATE managed_service_jobs SET lease=NULL,available_at=NOW()+INTERVAL 1 MINUTE WHERE service_id=? AND lease=?')->execute([$job['id'],$lease]);
            return true;
        }
        $message='Не удалось проверить ноду. Обновите конфигурацию и повторите проверку.';
    }
    $db->beginTransaction();
    try {
        $id=$job['id'];
        $revision=$job['revision'];
        $current=serviceRows($db,'SELECT id FROM managed_services WHERE id=? AND revision=? FOR UPDATE',[$id,$revision]);
        $remove=$db->prepare('DELETE FROM managed_service_jobs WHERE service_id=? AND revision=? AND lease=?');
        $remove->execute([$id,$revision,$lease]);
        if ($current && $remove->rowCount()) {
            $db->prepare('UPDATE managed_services SET state=?,artifact=?,message=? WHERE id=?')
                ->execute([$artifact===null?'error':'prepared',$artifact,$message,$id]);
        }
        $db->commit();
        return true;
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}
