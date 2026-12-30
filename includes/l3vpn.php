<?php
require_once __DIR__.'/private_networks.php';

function l3vpnReady(PDO $pdo): bool
{
    return l3vpnTransportColumnExists($pdo) && l3vpnBridgeSchemaReady($pdo) && (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables
        WHERE table_schema=DATABASE() AND table_name IN ('l3vpn_networks','l3vpn_nodes','l3vpn_history')")->fetchColumn()===3;
}

function l3vpnMigrate(PDO $pdo): void
{
    withGuestOperationLocks(['l3vpn-registry'],static function() use ($pdo): void {
        if (!privateNetworksReady($pdo)) throw new DomainException('Сначала примените миграцию приватных сетей');
        $pdo->exec(file_get_contents(__DIR__.'/../install/l3vpn-jobs.sql'));
        $schema=file_get_contents(__DIR__.'/../install/l3vpn.sql');
        if ($schema===false) throw new RuntimeException('Не удалось загрузить схему L3VPN');
        foreach (explode(';',$schema) as $statement) {
            if (trim($statement)!=='') $pdo->exec($statement);
        }
        if (!l3vpnTransportColumnExists($pdo)) {
            $pdo->exec('ALTER TABLE private_networks ADD COLUMN transport_port VARCHAR(15) DEFAULT NULL');
        }
        if (!l3vpnBridgeSchemaReady($pdo)) $pdo->exec('ALTER TABLE proxmox_nodes ADD COLUMN l3vpn_bridge VARCHAR(15) DEFAULT NULL');
        if (!l3vpnReady($pdo)) throw new RuntimeException('Схема L3VPN не подтверждена');
    });
}

function l3vpnBridgeSchemaReady(PDO $pdo): bool
{
    if($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite')return (bool)array_filter($pdo->query('PRAGMA table_info(proxmox_nodes)')->fetchAll(PDO::FETCH_ASSOC),fn($c)=>$c['name']==='l3vpn_bridge');
    return (bool)$pdo->query("SHOW COLUMNS FROM proxmox_nodes LIKE 'l3vpn_bridge'")->fetch();
}

function l3vpnFreshConnection(PDO $pdo): PDO
{
    return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql' ? (new Database())->getConnection() : $pdo;
}

function l3vpnConfig(?PDO $pdo=null): array
{
    $raw=getenv('HOMEVLAD_L3VPN_CONFIG');
    $config=$raw?json_decode($raw,true,16,JSON_THROW_ON_ERROR):['first_vlan'=>2,'last_vlan'=>4094,'trunks'=>[]];
    $first=$config['first_vlan']??null;
    $last=$config['last_vlan']??null;
    if (!is_array($config) || !is_int($first) || !is_int($last) || $first<2 || $last>4094 || $first>$last || !is_array($config['trunks']??null)) {
        throw new RuntimeException('Некорректная настройка пула VLAN');
    }
    foreach ($config['trunks'] as $id=>$trunk) {
        if (!is_int($id) || $id<1 || !is_string($trunk) || !preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,9}$/D',$trunk)) {
            throw new RuntimeException('Некорректная настройка выделенного транка');
        }
    }
    if($pdo && l3vpnBridgeSchemaReady($pdo))foreach($pdo->query("SELECT id,l3vpn_bridge FROM proxmox_nodes WHERE l3vpn_bridge IS NOT NULL AND l3vpn_bridge<>''")->fetchAll(PDO::FETCH_ASSOC)as$row)$config['trunks'][(int)$row['id']]=$row['l3vpn_bridge'];
    return $config['trunks']?$config:[];
}

// Creation requires an existing guest in the selected project. Expansion can provision a host in advance.
function l3vpnCustomerNodes(PDO $pdo,int $userId,array $config,?int $project=null): array
{
    $params=[$userId];
    $scope='';
    if ($project!==null) {
        $scope="AND EXISTS (SELECT 1 FROM vms v WHERE v.node_id=n.id AND v.user_id=? AND v.project_id=?
            AND v.vm_type IN ('qemu','lxc') AND v.status IN ('running','stopped','suspended'))";
        $params[]=$userId;
        $params[]=$project;
    }
    $q=$pdo->prepare("SELECT n.*,z.name AS zone FROM proxmox_nodes n
        JOIN proxmox_clusters z ON z.id=n.cluster_id WHERE n.is_active=1 AND n.available_for_users=1
        AND n.setup_state='ready' AND z.is_active=1 AND COALESCE(z.maintenance_mode,0)=0 AND ".ZONE_ACCESS_FILTER."
        $scope ORDER BY z.name,n.node_name,n.id");
    $q->execute($params);
    $nodes=[];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $node) {
        if (isset($config['trunks'][$node['id']])) $nodes[(int)$node['id']]=$node;
    }
    return $nodes;
}

function l3vpnNodeIds(mixed $selection): array
{
    if (!is_array($selection) || !$selection) throw new DomainException('Выберите ноды');
    $ids=[];
    foreach ($selection as $value) {
        $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$id) throw new DomainException('Некорректный выбор нод');
        $ids[$id]=$id;
    }
    sort($ids,SORT_NUMERIC);
    return $ids;
}

function l3vpnRecordTags(array &$used,string $value): void
{
    foreach (preg_split('/[;\s]+/',trim($value),-1,PREG_SPLIT_NO_EMPTY) as $range) {
        if (!preg_match('/^([0-9]{1,4})(?:-([0-9]{1,4}))?$/D',$range,$m)) {
            throw new RuntimeException('Невозможно разобрать VLAN в сетевой конфигурации');
        }
        $first=(int)$m[1]; $last=(int)($m[2]??$first);
        if ($first<1 || $last>4094 || $last<$first) throw new RuntimeException('Некорректный диапазон VLAN на ноде');
        for ($v=$first;$v<=$last;$v++) $used[$v]=true;
    }
}

function l3vpnRequireAudit(callable $request,string $base): void
{
    $node=$request('GET','/access/permissions',['path'=>$base]);
    $guests=$request('GET','/access/permissions',['path'=>'/vms']);
    if (!isset($node[$base]['Sys.Audit'],$guests['/vms']['VM.Audit'])) {
        throw new DomainException('Токену нужны Sys.Audit на ноде и VM.Audit для всех её гостей');
    }
}

function l3vpnInventory(callable $request,array $interfaces,string $base,string $trunk): array
{
    $parent=$interfaces[$trunk]??[];
    if (!in_array($parent['type']??null,['eth','bond','bridge'],true) || empty($parent['active'])) {
        throw new DomainException('Внешний мост или транк ноды не подтверждён');
    }
    if(($parent['type']??'')==='bridge' && (!preg_match('/^vmbr[0-9]+$/D',$trunk)||str_starts_with(trim((string)($parent['comments']??'')),'HomeVlad private')))throw new DomainException('Выберите внешний мост, а не клиентскую сеть');
    foreach (($parent['type']==='bridge'?['vrf']:['address','address6','cidr','cidr6','gateway','gateway6','vrf']) as $field) {
        if (!empty($parent[$field])) throw new DomainException('Транк должен быть отдельным интерфейсом без IP и VRF');
    }
    l3vpnRequireAudit($request,$base);
    $sdn=$request('GET','/access/permissions',['path'=>'/sdn/zones']);
    if (!isset($sdn['/sdn/zones']['SDN.Audit'])) throw new DomainException('Токену нужно право проверки всех зон SDN');
    $used=[1=>true];
    foreach ($interfaces as $row) {
        foreach (['bridge_ports','ovs_ports','slaves','ovs_bonds'] as $key) {
            if (in_array($trunk,preg_split('/[\s,]+/',trim((string)($row[$key]??''))),true)) {
                throw new DomainException('Выделенный транк уже занят мостом или агрегацией');
            }
        }
        foreach (preg_split('/[\s,]+/',(string)($row['bridge_ports']??'')) as $port) {
            if (preg_match('/\.([0-9]{1,4})$/D',$port,$m)) l3vpnRecordTags($used,$m[1]);
        }
        foreach (['vlan-id','ovs_tag','tag'] as $key) {
            if (isset($row[$key])) l3vpnRecordTags($used,(string)$row[$key]);
        }
        if (preg_match('/\.([0-9]{1,4})$/D',$row['iface'],$m)) l3vpnRecordTags($used,$m[1]);
    }
    $vnets=$request('GET','/cluster/sdn/vnets');
    if (!is_array($vnets)) throw new RuntimeException('Не удалось проверить VLAN в SDN');
    foreach ($vnets as $vnet) {
        if (isset($vnet['tag']) && (int)$vnet['tag']<=4094) l3vpnRecordTags($used,(string)$vnet['tag']);
    }
    foreach (['qemu','lxc'] as $type) {
        $guests=$request('GET',$base.'/'.$type);
        if (!is_array($guests)) throw new RuntimeException('Не удалось проверить VLAN гостей');
        foreach ($guests as $guest) {
            $id=filter_var($guest['vmid']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if (!$id) throw new RuntimeException('Некорректный инвентарь гостей');
            foreach ([[],['current'=>1]] as $parameters) {
                $config=$request('GET',$base.'/'.$type.'/'.$id.'/config',$parameters);
                if (!is_array($config) || !isset($config['digest'])) throw new RuntimeException('Не удалось проверить конфигурацию гостя');
                foreach ($config as $key=>$value) {
                    if (!preg_match('/^net[0-9]+$/D',(string)$key)) continue;
                    if (preg_match_all('/(?:^|,)(?:tag|trunks)=([^,]+)/',(string)$value,$matches)) {
                        foreach ($matches[1] as $tags) l3vpnRecordTags($used,$tags);
                    }
                }
            }
        }
    }
    return $used;
}

function l3vpnPickVlan(array $used,int $first,int $last): int
{
    for ($vlan=max(2,$first);$vlan<=$last;$vlan++) if (!isset($used[$vlan])) return $vlan;
    throw new DomainException('На выбранных нодах нет общего свободного VLAN');
}

function l3vpnOwned(PDO $pdo,int $id,int $userId): array
{
    $query=$pdo->prepare('SELECT * FROM l3vpn_networks WHERE id=? AND user_id=? AND reserved_vlan IS NOT NULL');
    $query->execute([$id,$userId]);
    $row=$query->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new DomainException('Межзонная сеть не найдена');
    if (isset($GLOBALS['hv_project_scope'])) projectCheckRow($row);
    return $row;
}

function l3vpnEndpoints(PDO $pdo,int $id): array
{
    $query=$pdo->prepare('SELECT e.*, COALESCE(z.name,e.zone_name) AS current_zone_name
        FROM l3vpn_nodes e LEFT JOIN proxmox_clusters z ON z.id=e.zone_id
        WHERE e.vpn_id=? ORDER BY current_zone_name,e.node_name,e.node_id');
    $query->execute([$id]);
    $rows=$query->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $key=>$row) {
        $rows[$key]['zone_name']=$row['current_zone_name'];
        unset($rows[$key]['current_zone_name']);
    }
    return $rows;
}

function l3vpnAudit(PDO $pdo,array $vpn,int $actor,string $event,array $detail): void
{
    $pdo->prepare('INSERT INTO l3vpn_history (vpn_id,user_id,actor_id,event,detail) VALUES (?,?,?,?,?)')
        ->execute([$vpn['id'],$vpn['user_id'],$actor,$event,json_encode($detail,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
}

function l3vpnTicket(PDO $pdo,array $vpn,string $action,array $endpoints): int
{
    $labels=array_map(static fn(array $node): string => sprintf('%s · %s (нода #%d, внешний мост/транк %s%s)',
        $node['zone_name'],$node['node_name'],$node['node_id'],$node['trunk'],isset($node['bridge'])?', гостевой мост '.$node['bridge']:''),$endpoints);
    $text=$action.' для межзонной сети #'.$vpn['id'].' «'.$vpn['name'].'», VLAN '.$vpn['vlan'].
        ', подсеть '.$vpn['subnet'].".\n\n".implode("\n",$labels).
        "\n\nСоедините перечисленные ноды общим VLAN ".$vpn['vlan']." на коммутаторах/маршрутизаторах. VLAN-интерфейсы и гостевые мосты на Proxmox создаёт панель; ниже указано состояние каждой ноды. Проверьте изоляцию и связность после настройки внешнего оборудования.";
    foreach($endpoints as$endpoint)$text.="\n".$endpoint['node_name'].': '.($endpoint['state']??'pending').(!empty($endpoint['error'])?' — '.$endpoint['error']:'');
    if ($action==='Отключение ноды') {
        $text="Отключите VLAN ".$vpn['vlan']." на внешнем оборудовании только для указанной ноды сети #".$vpn['id'].
            " «".$vpn['name']."». Остальные ноды, их связность и резерв VLAN необходимо сохранить.\n\n".$labels[0];
    }
    // Some installations still store ticket text in utf8mb3.
    $text=preg_replace('/[\x{10000}-\x{10FFFF}]/u','�',$text);
    $pdo->prepare("INSERT INTO tickets (user_id,subject,message,department,priority,status) VALUES (?,?,?,'technical','medium','open')")
        ->execute([$vpn['user_id'],'L3VPN · '.$action.' · VLAN '.$vpn['vlan'],$text]);
    return (int)$pdo->lastInsertId();
}

function l3vpnRequest(PDO $pdo,int $userId,int $vpnId,mixed $rawNodes,string $name='',string $subnet='',int $project=0): int
{
    $ids=l3vpnNodeIds($rawNodes);
    $config=l3vpnConfig($pdo);
    if (!$config) throw new DomainException('Межзонные сети пока не настроены');
    return withGuestOperationLocks(array_merge(['l3vpn-registry','user:'.$userId],array_map(static fn(int $id): string=>'private-network-node:'.$id,$ids)),
        function()use($pdo,$userId,$vpnId,$name,$subnet,$ids,$config,$project): int {
            $allowed=l3vpnCustomerNodes($pdo,$userId,$config,$vpnId?null:$project);
            $vpn=$vpnId?l3vpnOwned($pdo,$vpnId,$userId):null;
            if ($vpn && (int)($vpn['project_id']??0)!==$project) throw new DomainException('Проект сети изменился.');
            if ($vpn && $vpn['state']==='deleting') throw new DomainException('Сеть ожидает удаления');
            $old=$vpn?l3vpnEndpoints($pdo,$vpnId):[];
            if ($vpn && ($vpn['state']!=='active' || array_diff(array_column($old,'state'),['ready']))) {
                throw new DomainException('Дождитесь завершения текущих изменений сети.');
            }
            $zones=array_column($old,'zone_id');
            $new=[];
            foreach ($ids as $id) {
                if (!isset($allowed[$id]) || in_array($id,array_map('intval',array_column($old,'node_id')),true)) {
                    throw new DomainException('Выберите доступные подготовленные ноды');
                }
                $node=$allowed[$id];
                $zones[]=$node['cluster_id'];
                $new[]=['node_id'=>$id,'zone_id'=>$node['cluster_id'],'zone_name'=>$node['zone'],'node_name'=>$node['node_name'],
                    'trunk'=>$config['trunks'][$id],'bridge'=>'vmbr'.random_int(100000000,999999999),'marker'=>bin2hex(random_bytes(16))];
            }
            if (count($old)+count($new)<2) throw new DomainException('Выберите минимум две ноды одной или разных зон');
            if (!$vpn) {
                $name=trim($name);
                $subnet=privateNetworkSubnet(trim($subnet));
                if ($name==='' || !mb_check_encoding($name,'UTF-8') || mb_strlen($name)>60 || preg_match('/[\x00-\x1f\x7f]/',$name)) {
                    throw new DomainException('Укажите название от 1 до 60 символов');
                }
            }
            $used=[];
            foreach ($new as $node) {
                $api=new ProxmoxApiClient($allowed[$node['node_id']]);
                $base='/nodes/'.rawurlencode($node['node_name']);
                $interfaces=privateNetworkInterfaces($api,$base);
                if (isset($interfaces[$node['bridge']])) throw new RuntimeException('Имя моста уже занято. Повторите запрос');
                $used+=l3vpnInventory([$api,'request'],$interfaces,$base,$node['trunk']);
            }
            $pdo=l3vpnFreshConnection($pdo);
            if ($vpn) {
                $vlan=(int)$vpn['vlan'];
                if (isset($used[$vlan])) throw new DomainException('VLAN этой сети уже занят на одной из новых нод');
            } else {
                foreach ($pdo->query('SELECT reserved_vlan FROM l3vpn_networks WHERE reserved_vlan IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN) as $reserved) $used[(int)$reserved]=true;
                $vlan=l3vpnPickVlan($used,$config['first_vlan'],$config['last_vlan']);
            }
            foreach($new as$endpoint)if(strlen($endpoint['trunk'].'.'.$vlan)>15)throw new DomainException('Имя VLAN-интерфейса слишком длинное. Выберите более короткий внешний мост');
            $pdo=l3vpnFreshConnection($pdo);
            $pdo->beginTransaction();
            try {
                if (!$vpn) {
                    $pdo->prepare('INSERT INTO l3vpn_networks (user_id,vlan,reserved_vlan,name,subnet,project_id) VALUES (?,?,?,?,?,?)')
                        ->execute([$userId,$vlan,$vlan,$name,$subnet,$project]);
                    $vpn=['id'=>(int)$pdo->lastInsertId(),'user_id'=>$userId,'vlan'=>$vlan,'name'=>$name,'subnet'=>$subnet];
                }
                $insert=$pdo->prepare('INSERT INTO l3vpn_nodes (vpn_id,node_id,zone_id,zone_name,node_name,trunk,bridge,marker) VALUES (?,?,?,?,?,?,?,?)');
                foreach ($new as $node) $insert->execute([$vpn['id'],$node['node_id'],$node['zone_id'],$node['zone_name'],$node['node_name'],$node['trunk'],$node['bridge'],$node['marker']]);
                $pdo->prepare("UPDATE l3vpn_networks SET state='pending' WHERE id=?")->execute([$vpn['id']]);
                l3vpnAudit($pdo,$vpn,$userId,$vpnId?'expanded':'requested',['nodes'=>array_map(static fn(array $node): array =>
                    array_intersect_key($node,array_flip(['node_id','node_name','zone_id','zone_name','trunk'])),$new)]);
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
            return l3vpnProvisionRequest($pdo,$vpn,$userId,$new,$vpnId?'Расширение сети':'Настройка сети',static function(PDO $db,int $id,int $nodeId)use($userId):void{l3vpnApplyEndpoint($db,$userId,$id,$nodeId,'activate');});
        });
}

function l3vpnNodeRemovalGuard(array $vpn,array $endpoints,int $nodeId,bool $processing=false): array
{
    if ($vpn['state']!=='active') throw new DomainException('Дождитесь подтверждения связности сети.');
    $target=null;
    $remaining=0;
    foreach ($endpoints as $row) {
        if ((int)$row['node_id']===$nodeId) {
            $target=$row;
            continue;
        }
        if ($row['state']!=='ready' || !$row['network_id']) throw new DomainException('Дождитесь завершения предыдущего изменения состава.');
        $remaining++;
    }
    if (!$target || !$target['network_id'] || !in_array($target['state'],$processing?['removing','remove_error']:['ready'],true)) {
        throw new DomainException('Нода недоступна для отключения.');
    }
    if ($remaining<2) throw new DomainException('В сети должны остаться минимум две ноды. Сначала добавьте новую ноду.');
    return $target;
}

function l3vpnAssertEmptyEndpoint(PDO $db,array $vpn,array $endpoint): void
{
    $q=$db->prepare('SELECT p.id FROM private_networks p WHERE p.id=? AND p.node_id=? AND p.user_id=?
        AND p.bridge=? AND p.marker=? AND p.transport_port=? AND NOT EXISTS
        (SELECT 1 FROM private_network_members m WHERE m.network_id=p.id)');
    $q->execute([$endpoint['network_id'],$endpoint['node_id'],$vpn['user_id'],$endpoint['bridge'],$endpoint['marker'],
        $endpoint['trunk'].'.'.$vpn['vlan']]);
    if (!$q->fetchColumn()) throw new DomainException('Отключите ресурсы этой ноды от сети и проверьте привязку моста.');
}

function l3vpnRequestNodeRemoval(PDO $db,int $owner,int $id,int $nodeId,int $networkId): int
{
    return withGuestOperationLocks(['l3vpn-registry','user:'.$owner,'private-network-node:'.$nodeId],
        static function()use($db,$owner,$id,$nodeId,$networkId) {
        $vpn=l3vpnOwned($db,$id,$owner);
        $endpoint=l3vpnNodeRemovalGuard($vpn,l3vpnEndpoints($db,$id),$nodeId);
        if ((int)$endpoint['network_id']!==$networkId) throw new DomainException('Состав изменился. Обновите страницу.');
        $db->beginTransaction();
        try {
            l3vpnAssertEmptyEndpoint($db,$vpn,$endpoint);
            $db->prepare("UPDATE private_networks SET state='attention' WHERE id=?")->execute([$networkId]);
            $db->prepare("UPDATE l3vpn_nodes SET state='removing' WHERE vpn_id=? AND node_id=?")->execute([$id,$nodeId]);
            $ticket=l3vpnTicket($db,$vpn,'Отключение ноды',[$endpoint]);
            $db->prepare('UPDATE l3vpn_networks SET ticket_id=? WHERE id=?')->execute([$ticket,$id]);
            l3vpnAudit($db,$vpn,$owner,'node_remove_requested',['ticket'=>$ticket,'node_id'=>$nodeId]);
            $db->commit();
            return $ticket;
        } catch(Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    });
}

function l3vpnRequestDelete(PDO $pdo,int $userId,int $id): int
{
    return withGuestOperationLocks(['l3vpn-registry','user:'.$userId],function()use($pdo,$userId,$id): int {
        $vpn=l3vpnOwned($pdo,$id,$userId);
        if ($vpn['state']==='deleting') throw new DomainException('Удаление уже запрошено');
        $pdo->beginTransaction();
        try {
            $nodes=l3vpnEndpoints($pdo,$id);
            if (array_intersect(array_column($nodes,'state'),['removing','remove_error'])) throw new DomainException('Дождитесь отключения ноды.');
            $ticket=l3vpnTicket($pdo,$vpn,'Очистка сети',$nodes);
            $pdo->prepare("UPDATE l3vpn_networks SET state='deleting',ticket_id=? WHERE id=?")->execute([$ticket,$id]);
            l3vpnAudit($pdo,$vpn,$userId,'delete_requested',['ticket'=>$ticket]);
            $pdo->commit();
            return $ticket;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    });
}

function l3vpnVlanSafe(array $row,array $network,int $vlan,bool $active=true): void
{
    $port=$network['transport_port'];
    $trunk=substr($port,0,strrpos($port,'.'));
    if (($row['iface']??null)!==$port || ($row['type']??null)!=='vlan' ||
        (string)($row['vlan-id']??$vlan)!==(string)$vlan ||
        ($row['vlan-raw-device']??$trunk)!==$trunk ||
        trim((string)($row['comments']??''))!=='HomeVlad private '.$network['marker'].' VLAN' ||
        ($active && empty($row['active']))) throw new DomainException('Не подтверждена принадлежность VLAN-интерфейса');
    foreach (['address','address6','cidr','cidr6','gateway','gateway6','vrf'] as $field) {
        if (!empty($row[$field])) throw new DomainException('Настройки VLAN-интерфейса изменились');
    }
}

function l3vpnAdminNode(PDO $pdo,int $id): array
{
    $query=$pdo->prepare('SELECT * FROM proxmox_nodes WHERE id=? AND is_active=1');
    $query->execute([$id]);
    $node=$query->fetch(PDO::FETCH_ASSOC);
    if (!$node) throw new DomainException('Нода недоступна. VLAN остаётся зарезервированным');
    return $node;
}

function l3vpnAdminApply(PDO $pdo,int $actor,int $id,int $nodeId,string $action): void
{
    withGuestOperationLocks(['l3vpn-registry','private-network-node:'.$nodeId],fn()=>l3vpnApplyEndpoint($pdo,$actor,$id,$nodeId,$action));
}

function l3vpnApplyEndpoint(PDO $pdo,int $actor,int $id,int $nodeId,string $action): void
{
        $query=$pdo->prepare('SELECT * FROM l3vpn_networks WHERE id=? AND reserved_vlan IS NOT NULL');
        $query->execute([$id]);
        $vpn=$query->fetch(PDO::FETCH_ASSOC);
        $query=$pdo->prepare('SELECT * FROM l3vpn_nodes WHERE vpn_id=? AND node_id=?');
        $query->execute([$id,$nodeId]);
        $endpoint=$query->fetch(PDO::FETCH_ASSOC);
        if (!$vpn || !$endpoint) throw new DomainException('Привязка VLAN не найдена');
        $single=$action==='detach_node';
        if ($single) {
            l3vpnNodeRemovalGuard($vpn,l3vpnEndpoints($pdo,$id),$nodeId,true);
            l3vpnAssertEmptyEndpoint($pdo,$vpn,$endpoint);
        } elseif (in_array($endpoint['state'],['removing','remove_error'],true)) {
            throw new DomainException('Нода ожидает отдельного отключения.');
        }
        $delete=$single || $action==='cleanup';
        if (!$single && $delete!==($vpn['state']==='deleting')) throw new DomainException('Операция недоступна в текущем состоянии сети');
        if (($delete && $endpoint['state']==='removed') || (!$delete && $endpoint['state']==='ready')) return;

        $node=l3vpnAdminNode($pdo,$nodeId);
        if ($node['node_name']!==$endpoint['node_name'] || (int)$node['cluster_id']!==(int)$endpoint['zone_id']) {
            throw new DomainException('Имя ноды или зона изменились. Проверьте привязку вручную');
        }
        if (!$delete && !isset(l3vpnCustomerNodes($pdo,(int)$vpn['user_id'],l3vpnConfig($pdo))[$nodeId])) {
            throw new DomainException('Нода больше недоступна владельцу сети');
        }
        $vlan=(int)$vpn['vlan'];
        $bridge=$endpoint['bridge'];
        $port=$endpoint['trunk'].'.'.$vlan;
        $network=['bridge'=>$bridge,'marker'=>$endpoint['marker'],'transport_port'=>$port];
        $api=new ProxmoxApiClient($node);
        $base='/nodes/'.rawurlencode($node['node_name']);
        $interfaces=privateNetworkInterfaces($api,$base);
        $bridgeExists=isset($interfaces[$bridge]);
        $portExists=isset($interfaces[$port]);
        if ($bridgeExists!==$portExists) throw new DomainException('Часть конфигурации отсутствует. Нужна ручная сверка на ноде');
        if ($bridgeExists) {
            privateNetworkBridgeSafe($interfaces[$bridge],$network,!$delete);
            l3vpnVlanSafe($interfaces[$port],$network,$vlan,!$delete);
            foreach ($interfaces as $iface=>$row) {
                if ($iface===$bridge) continue;
                foreach (['bridge_ports','ovs_ports','slaves','ovs_bonds'] as $property) {
                    if (in_array($port,preg_split('/[\s,]+/',(string)($row[$property]??'')),true)) {
                        throw new DomainException('VLAN-интерфейс используется другой сетью');
                    }
                }
            }
        }

        $pdo=l3vpnFreshConnection($pdo);
        $networkId=(int)$endpoint['network_id'];
        if ($delete) {
            l3vpnRequireAudit([$api,'request'],$base);
            privateNetworkAssertNoGuests($api,$base,$bridge);
        }
        if (!$delete && !$networkId) {
            $pdo->beginTransaction();
            try {
                $pdo->prepare("INSERT INTO private_networks (user_id,node_id,name,subnet,bridge,marker,transport_port,state,project_id)
                    VALUES (?,?,?,?,?,?,?,'attention',?)")->execute([$vpn['user_id'],$nodeId,$vpn['name'],$vpn['subnet'],$bridge,$endpoint['marker'],$port,(int)($vpn['project_id']??0)]);
                $networkId=(int)$pdo->lastInsertId();
                $pdo->prepare('UPDATE l3vpn_nodes SET network_id=? WHERE vpn_id=? AND node_id=?')->execute([$networkId,$id,$nodeId]);
                $pdo->commit();
            } catch (Throwable $error) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $error;
            }
        }
        if (!$single) $pdo->prepare("UPDATE l3vpn_nodes SET state='attention' WHERE vpn_id=? AND node_id=?")->execute([$id,$nodeId]);
        l3vpnAudit($pdo,$vpn,$actor,$delete?'cleanup_started':'activation_started',['node_id'=>$nodeId]);
        if ($delete && $bridgeExists) {
            $api->request('DELETE',$base.'/network/'.$bridge);
            $api->request('DELETE',$base.'/network/'.$port);
            privateNetworkApply($api,$base,$network,true);
        } elseif (!$delete && !$bridgeExists) {
            $config=l3vpnConfig($pdo);
            if (($config['trunks'][$nodeId]??null)!==$endpoint['trunk']) throw new DomainException('Конфигурация транка изменилась');
            if (isset(l3vpnInventory([$api,'request'],$interfaces,$base,$endpoint['trunk'])[$vlan])) {
                throw new DomainException('VLAN уже занят на ноде. Настройка остановлена');
            }
            $api->request('POST',$base.'/network',['iface'=>$port,'type'=>'vlan','vlan-raw-device'=>$endpoint['trunk'],'vlan-id'=>$vlan,'autostart'=>1,'comments'=>'HomeVlad private '.$endpoint['marker'].' VLAN']);
            $api->request('POST',$base.'/network',privateNetworkBridgeParameters($network)+['bridge_ports'=>$port]);
            privateNetworkApply($api,$base,$network,false);
            l3vpnVlanSafe(privateNetworkInterfaces($api,$base)[$port]??[],$network,$vlan);
        }
        $pdo=l3vpnFreshConnection($pdo);
        $pdo->beginTransaction();
        try {
            if ($delete) {
                $after=privateNetworkInterfaces($api,$base);
                if (isset($after[$port]) || isset($after[$bridge])) throw new RuntimeException('Удаление VLAN на ноде не подтверждено');
                $pdo->prepare('DELETE FROM private_network_members WHERE network_id=?')->execute([$networkId]);
                $pdo->prepare('DELETE FROM private_networks WHERE id=? AND user_id=?')->execute([$networkId,$vpn['user_id']]);
                if ($single) $pdo->prepare('DELETE FROM l3vpn_nodes WHERE vpn_id=? AND node_id=? AND network_id=?')->execute([$id,$nodeId,$networkId]);
                else $pdo->prepare("UPDATE l3vpn_nodes SET network_id=NULL,state='removed' WHERE vpn_id=? AND node_id=?")->execute([$id,$nodeId]);
            } else {
                $pdo->prepare("UPDATE private_networks SET state='ready' WHERE id=?")->execute([$networkId]);
                $pdo->prepare("UPDATE l3vpn_nodes SET state='ready' WHERE vpn_id=? AND node_id=?")->execute([$id,$nodeId]);
                $pdo->prepare("UPDATE l3vpn_networks SET state='provisioned' WHERE id=? AND NOT EXISTS
                    (SELECT 1 FROM l3vpn_nodes WHERE vpn_id=? AND state<>'ready')")->execute([$id,$id]);
            }
            l3vpnAudit($pdo,$vpn,$actor,$delete?'node_removed':'node_ready',['node_id'=>$nodeId]);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
}

function l3vpnProvisionRequest(PDO $pdo,array $vpn,int $actor,array $nodes,string $action,callable $apply): int
{
    $errors=[];
    foreach($nodes as$endpoint){
        try{$pdo=l3vpnFreshConnection($pdo);$apply($pdo,(int)$vpn['id'],(int)$endpoint['node_id']);}
        catch(Throwable $error){$errors[(int)$endpoint['node_id']]='Настройка не подтверждена; требуется проверка администратора';error_log('L3VPN automatic provisioning failed vpn='.$vpn['id'].' node='.$endpoint['node_id'].' class='.get_class($error));}
    }
    $pdo=l3vpnFreshConnection($pdo);$endpoints=l3vpnEndpoints($pdo,(int)$vpn['id']);
    foreach($endpoints as&$endpoint)if(isset($errors[(int)$endpoint['node_id']]))$endpoint['error']=$errors[(int)$endpoint['node_id']];unset($endpoint);
    $pdo->beginTransaction();
    try{
        $ticket=l3vpnTicket($pdo,$vpn,$action,$endpoints);
        $pdo->prepare('UPDATE l3vpn_networks SET ticket_id=? WHERE id=?')->execute([$ticket,$vpn['id']]);
        l3vpnAudit($pdo,$vpn,$actor,'provisioned_request',['ticket'=>$ticket,'failed_nodes'=>array_keys($errors)]);
        $pdo->commit();return $ticket;
    }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
}

function l3vpnAssertConfirmable(array $vpn,array $endpoints): void
{
    if(($vpn['state']??'')!=='provisioned'||empty($vpn['reserved_vlan']))throw new DomainException('Сначала завершите создание VLAN на нодах');
    if(count(array_unique(array_column($endpoints,'node_id')))<2||array_filter($endpoints,fn($e)=>$e['state']!=='ready'||empty($e['network_id'])))throw new DomainException('Все выбранные ноды должны быть настроены');
}

function l3vpnConfirmConnectivity(PDO $pdo,int $actor,int $id): void
{
    $q=$pdo->prepare('SELECT 1 FROM users WHERE id=? AND is_admin=1 AND is_active=1');$q->execute([$actor]);
    if(!$q->fetchColumn())throw new DomainException('Подтвердить связность может только администратор');
    $initial=l3vpnEndpoints($pdo,$id);$ids=array_map('intval',array_column($initial,'node_id'));
    withGuestOperationLocks(array_merge(['l3vpn-registry'],array_map(fn($nodeId)=>'private-network-node:'.$nodeId,$ids)),function()use($pdo,$actor,$id,$ids){
        $pdo=l3vpnFreshConnection($pdo);$q=$pdo->prepare('SELECT * FROM l3vpn_networks WHERE id=?');$q->execute([$id]);$vpn=$q->fetch(PDO::FETCH_ASSOC);
        if(!$vpn)throw new DomainException('Сеть не найдена');if($vpn['state']==='active')return;
        $endpoints=l3vpnEndpoints($pdo,$id);if(array_map('intval',array_column($endpoints,'node_id'))!==$ids)throw new DomainException('Список нод изменился. Обновите страницу');
        l3vpnAssertConfirmable($vpn,$endpoints);
        foreach($endpoints as$endpoint){
            $pdo=l3vpnFreshConnection($pdo);$node=l3vpnAdminNode($pdo,(int)$endpoint['node_id']);
            if($node['node_name']!==$endpoint['node_name']||(int)$node['cluster_id']!==(int)$endpoint['zone_id'])throw new DomainException('Нода или зона изменились');
            $api=new ProxmoxApiClient($node);$interfaces=privateNetworkInterfaces($api,'/nodes/'.$node['node_name']);
            $network=['marker'=>$endpoint['marker'],'bridge'=>$endpoint['bridge'],'transport_port'=>$endpoint['trunk'].'.'.$vpn['vlan']];
            privateNetworkBridgeSafe($interfaces[$endpoint['bridge']]??[],$network);
            l3vpnVlanSafe($interfaces[$network['transport_port']]??[],$network,(int)$vpn['vlan']);
        }
        $pdo=l3vpnFreshConnection($pdo);$pdo->beginTransaction();
        try{$pdo->prepare("UPDATE l3vpn_networks SET state='active' WHERE id=? AND state='provisioned'")->execute([$id]);l3vpnAudit($pdo,$vpn,$actor,'connectivity_confirmed',['ticket'=>$vpn['ticket_id'],'external_connectivity_checked'=>true]);$pdo->commit();}
        catch(Throwable$error){if($pdo->inTransaction())$pdo->rollBack();throw$error;}
    });
}

function l3vpnAdminRelease(PDO $pdo,int $actor,int $id): void
{
    withGuestOperationLocks(['l3vpn-registry'],function()use($pdo,$actor,$id): void {
        $query=$pdo->prepare("SELECT * FROM l3vpn_networks WHERE id=? AND state='deleting' AND reserved_vlan IS NOT NULL");
        $query->execute([$id]);
        $vpn=$query->fetch(PDO::FETCH_ASSOC);
        if (!$vpn) throw new DomainException('Сеть не ожидает освобождения');
        foreach (l3vpnEndpoints($pdo,$id) as $endpoint) {
            if ($endpoint['state']!=='removed' || $endpoint['network_id']!==null) throw new DomainException('Не подтверждена очистка всех нод');
            $node=l3vpnAdminNode($pdo,(int)$endpoint['node_id']);
            if ($node['node_name']!==$endpoint['node_name'] || (int)$node['cluster_id']!==(int)$endpoint['zone_id']) {
                throw new DomainException('Имя ноды или зона изменились. Проверьте привязку вручную');
            }
            $api=new ProxmoxApiClient($node);
            $base='/nodes/'.rawurlencode($node['node_name']);
            $interfaces=privateNetworkInterfaces($api,$base);
            $port=$endpoint['trunk'].'.'.$vpn['vlan'];
            if (isset($interfaces[$endpoint['bridge']]) || isset($interfaces[$port])) {
                throw new DomainException('Интерфейс VLAN снова появился. Освобождение отменено');
            }
        }
        $pdo->beginTransaction();
        try {
            l3vpnAudit($pdo,$vpn,$actor,'released',['vlan'=>(int)$vpn['vlan'],'fabric_checked'=>true]);
            $pdo->prepare("UPDATE l3vpn_networks SET reserved_vlan=NULL,state='released' WHERE id=?")->execute([$id]);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    });
}
