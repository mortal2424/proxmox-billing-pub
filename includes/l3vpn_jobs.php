<?php
require_once __DIR__.'/l3vpn.php';

function vpnQueueReady(PDO $db): bool
{
    return (bool)$db->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='l3vpn_jobs'")->fetchColumn();
}

function enqueueVpn(PDO $db,int $owner,int $vpnId,mixed $selection,string $name,string $subnet): int
{
    if (!vpnQueueReady($db)) throw new DomainException('Администратору нужно обновить схему L3VPN');
    $ids=l3vpnNodeIds($selection);
    $project=isset($GLOBALS['hv_project_scope'])?projectId():0;
    $eligible=l3vpnCustomerNodes($db,$owner,l3vpnConfig($db),$vpnId?null:$project);
    if (array_diff($ids,array_keys($eligible))) throw new DomainException('Выберите доступные подготовленные ноды');
    if ($vpnId) {
        $vpn=l3vpnOwned($db,$vpnId,$owner);
        if ($vpn['state']==='deleting'||array_intersect($ids,array_column(l3vpnEndpoints($db,$vpnId),'node_id'))) throw new DomainException('Выберите новые ноды для расширения сети');
        $name=$vpn['name'];
        $subnet=$vpn['subnet'];
    } else {
        if (count($ids)<2) throw new DomainException('Выберите минимум две ноды');
        $name=trim($name);
        if ($name===''||!mb_check_encoding($name,'UTF-8')||mb_strlen($name)>60||preg_match('/[[:cntrl:]]/u',$name)) throw new DomainException('Укажите название от 1 до 60 символов');
        $subnet=privateNetworkSubnet(trim($subnet));
    }
    $payload=json_encode([$vpnId,$ids,$name,$subnet,$project],JSON_THROW_ON_ERROR);
    $key=hash('sha256',$owner.'|'.$payload);
    $db->prepare('INSERT INTO l3vpn_jobs(user_id,payload,active_key,project_id) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)')->execute([$owner,$payload,$key,$project]);
    return (int)$db->lastInsertId();
}

function vpnJobList(PDO $db,int $owner): array
{
    if (!vpnQueueReady($db)) return [];
    $project=isset($GLOBALS['hv_project_scope'])?projectId():0;
    $q=$db->prepare("SELECT id,payload,state,ticket_id FROM l3vpn_jobs WHERE project_id=$project AND user_id=? AND (state IN ('queued','running') OR updated_at>NOW()-INTERVAL 1 DAY) ORDER BY active_key IS NOT NULL DESC,id DESC LIMIT 12");
    $q->execute([$owner]);
    $labels=['queued'=>'В очереди','running'=>'Создаём VLAN','done'=>'Интерфейсы VLAN созданы','review'=>'Нужна проверка администратора','failed'=>'Задание прервано. Обратитесь в поддержку с номером задания'];
    $jobs=[];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $jobs[]=['id'=>(int)$row['id'],'name'=>json_decode($row['payload'],true)[2],'status'=>$labels[$row['state']],'ticket'=>(int)$row['ticket_id'],'busy'=>in_array($row['state'],['queued','running'],true)];
    }
    return $jobs;
}
