<?php
declare(strict_types=1);
require_once __DIR__.'/managed_database.php';
require_once __DIR__.'/node_credentials.php';

function databaseRpc(array $node,array $vm,string $operation,array $args=[]): array
{
    $spec=json_decode($vm['spec'],true,32,JSON_THROW_ON_ERROR);
    $cmd=nodeSetupCommand($node,nodeSetupPaths());
    $cmd[count($cmd)-1]='homevlad-db '.$node['node_name'].' '.(int)$vm['vmid'];
    $data=['operation'=>$operation,'engine'=>$spec['engine'],'marker'=>$vm['marker'],'address'=>$vm['address'],'bridge'=>$vm['bridge']]+$args;
    if (in_array($operation,['backup','restore'],true)) {
        $data['archive_key']=hash_hmac('sha256','homevlad-db-v1:'.$vm['marker'],nodeCredentialKey());
    }
    $body=json_encode($data,JSON_THROW_ON_ERROR);
    $proc=proc_open(array_merge(['/usr/bin/timeout','1800'],$cmd),[['pipe','r'],['pipe','w'],['file','/dev/null','a']],$pipes);
    if (!is_resource($proc)) throw new RuntimeException('DB channel unavailable');
    $written=fwrite($pipes[0],$body);
    fclose($pipes[0]);
    $reply=stream_get_contents($pipes[1],8192);
    fclose($pipes[1]);
    if (proc_close($proc)!==0 || $written!==strlen($body) || !$reply) throw new RuntimeException('DB operation unconfirmed');
    return json_decode($reply,true,16,JSON_THROW_ON_ERROR);
}

function databaseSample(PDO $db,array $node,array $vm): void
{
    $s=databaseRpc($node,$vm,'status');
    $old=serviceRows($db,'SELECT sample,UNIX_TIMESTAMP(checked_at) stamp FROM managed_db_stats WHERE instance_id=?',[$vm['id']])[0]??[];
    $previous=json_decode($old['sample']??'{}',true);
    if (isset($previous['queries']) && $previous['boot']===$s['boot'] && time()>$old['stamp'])
        $s['rate']=round(max(0,$s['queries']-$previous['queries'])/(time()-$old['stamp']),2);
    $usage=(new ProxmoxApiClient($node,10))->request('GET','/nodes/'.rawurlencode($node['node_name']).'/qemu/'.(int)$vm['vmid'].'/status/current');
    $s['cpu']=round(100*($usage['cpu']??0),1);
    $s['ram']=round(($usage['mem']??0)/1048576);
    $db->prepare('INSERT INTO managed_db_stats(instance_id,sample,checked_at) VALUES(?,?,NOW()) ON DUPLICATE KEY UPDATE sample=VALUES(sample),checked_at=NOW()')
        ->execute([$vm['id'],json_encode($s,JSON_THROW_ON_ERROR)]);
}

function databaseInitialize(PDO $db,array $node,array $vm,array $net): void
{
    $spec=json_decode($vm['spec'],true,32,JSON_THROW_ON_ERROR);
    $vm['bridge']=$net['bridge'];
    $db->prepare("INSERT INTO managed_db_accounts(instance_id,db_name,login,secret) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE login=VALUES(login)")
        ->execute([$vm['id'],$spec['database'],$spec['login'],encryptNodePassword(bin2hex(random_bytes(24)))]);
    $acct=instanceOne($db,'SELECT * FROM managed_db_accounts WHERE instance_id=? AND login=?',[$vm['id'],$spec['login']]);
    for ($try=0;$try<30;$try++) {
        try {
            databaseRpc($node,$vm,'init',['database'=>$acct['db_name'],'login'=>$acct['login'],'password'=>decryptNodePassword($acct['secret'])]);
            databaseSample($db,$node,$vm);
            return;
        } catch (RuntimeException $e) {
            if ($try===29) throw $e;
            sleep(3);
        }
    }
}

function databaseTask(PDO $db,array $vm,int $actor,array $input): void
{
    if ($vm['state']!=='active') throw new DomainException('Экземпляр не запущен.');
    $op=(string)$input['action'];
    $spec=json_decode($vm['spec'],true,32,JSON_THROW_ON_ERROR);
    $params=ManagedDatabase::settings(['engine'=>$spec['engine'],'login'=>$input['login']??'','database'=>$input['database']??'']);
    unset($params['engine']);
    $accounts=serviceRows($db,'SELECT * FROM managed_db_accounts WHERE instance_id=?',[$vm['id']]);
    $account=array_column($accounts,null,'login')[$params['login']]??null;
    if (in_array($op,['add','restore'],true)) {
        if ($account || in_array($params['database'],array_column($accounts,'db_name'),true) || count($accounts)>=12)
            throw new DomainException('Используйте свободные имена базы и пользователя. Лимит — 12 баз.');
        if ($op==='restore') {
            $refs=json_decode(instanceOne($db,'SELECT backups FROM managed_db_stats WHERE instance_id=?',[$vm['id']])['backups']??'{}',true);
            $params['ref']=(string)($input['ref']??'');
            if (!in_array($params['ref'],array_merge([], ...array_values($refs)),true)) throw new DomainException('Копия недоступна.');
        }
    } elseif (!in_array($op,['rotate','remove','backup'],true) || !$account || $account['db_name']!==$params['database'] ||
        ($op==='remove' && $account['login']===$spec['login'])) throw new DomainException('Операция недоступна.');
    if (serviceRows($db,"SELECT id FROM managed_db_tasks WHERE instance_id=? AND state IN ('queued','running')",[$vm['id']]))
        throw new DomainException('Дождитесь завершения текущей операции.');
    if (in_array($op,['rotate','restore','add'],true)) $params['secret']=encryptNodePassword(bin2hex(random_bytes(24)));
    $db->prepare('INSERT INTO managed_db_tasks(instance_id,actor_id,operation,payload) VALUES(?,?,?,?)')
        ->execute([$vm['id'],$actor,$op,json_encode($params,JSON_THROW_ON_ERROR)]);
}

function databaseBackup(PDO $db,array $node,array $vm,string $name): void
{
    $files=databaseRpc($node,$vm,'backup',['database'=>$name])['files'];
    $refs=json_decode(instanceOne($db,'SELECT backups FROM managed_db_stats WHERE instance_id=?',[$vm['id']])['backups']??'{}',true);
    $refs[$name]=$files;
    $db->prepare('UPDATE managed_db_stats SET backups=? WHERE instance_id=?')->execute([json_encode($refs,JSON_THROW_ON_ERROR),$vm['id']]);
}

function databaseMaintain(PDO $db,int $id): void
{
    $vm=serviceRows($db,"SELECT i.*,p.bridge FROM managed_instances i JOIN private_networks p ON p.id=i.network_id AND p.node_id=i.node_id AND p.user_id=i.user_id AND p.project_id=i.project_id WHERE i.id=? AND i.state='active'",[$id])[0]??null;
    if (!$vm || !isDatabaseVm($vm)) return;
    $node=instanceOne($db,'SELECT * FROM proxmox_nodes WHERE id=?',[$vm['node_id']]);
    databaseSample($db,$node,$vm);
    $task=serviceRows($db,"SELECT * FROM managed_db_tasks WHERE instance_id=? AND state='queued' ORDER BY id LIMIT 1",[$id])[0]??null;
    if ($task) {
        $op=$task['operation'];
        $data=json_decode($task['payload'],true,16,JSON_THROW_ON_ERROR);
        $db->prepare("UPDATE managed_db_tasks SET state='running' WHERE id=?")->execute([$task['id']]);
        try {
            $scope=projectResolve($db,(int)$task['actor_id'],(int)$vm['project_id'],true);
            if ((int)$scope['owner_id']!==(int)$vm['user_id'] || !serviceRows($db,'SELECT id FROM users WHERE is_active=1 AND id=?',[$task['actor_id']])) throw new DomainException('Access changed');
            if ($op==='backup') databaseBackup($db,$node,$vm,$data['database']);
            else {
                $args=array_intersect_key($data,array_flip(['database','login','ref']));
                if (isset($data['secret'])) $args['password']=decryptNodePassword($data['secret']);
                $response=databaseRpc($node,$vm,$op,$args);
                if (empty($response['ok'])) throw new RuntimeException('Missing confirmation');
                if ($op==='remove') $db->prepare('DELETE FROM managed_db_accounts WHERE instance_id=? AND login=?')->execute([$id,$data['login']]);
                else $db->prepare('INSERT INTO managed_db_accounts(instance_id,login,db_name,secret) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE secret=VALUES(secret)')
                        ->execute([$id,$data['login'],$data['database'],$data['secret']]);
            }
            $db->prepare("UPDATE managed_db_tasks SET state='done',payload='{}' WHERE id=?")->execute([$task['id']]);
        } catch(Throwable $e) {
            $db->prepare("UPDATE managed_db_tasks SET state='error',payload='{}' WHERE id=?")->execute([$task['id']]);
            throw $e;
        }
        return;
    }
    if (serviceRows($db,'SELECT instance_id FROM managed_db_stats WHERE instance_id=? AND (last_backup IS NULL OR last_backup<NOW()-INTERVAL 1 DAY) AND (last_attempt IS NULL OR last_attempt<NOW()-INTERVAL 1 HOUR)',[$id])) {
        $db->prepare('UPDATE managed_db_stats SET last_attempt=NOW() WHERE instance_id=?')->execute([$id]);
        foreach (serviceRows($db,'SELECT db_name FROM managed_db_accounts WHERE instance_id=?',[$id]) as $row)
            databaseBackup($db,$node,$vm,$row['db_name']);
        $db->prepare('UPDATE managed_db_stats SET last_backup=NOW() WHERE instance_id=?')->execute([$id]);
    }
}
