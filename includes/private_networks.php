<?php
require_once __DIR__.'/ProxmoxApiClient.php';
require_once __DIR__.'/guest_operation_lock.php';
require_once __DIR__.'/zone_access.php';

function privateNetworksReady(PDO $pdo): bool
{
    return (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('private_networks','private_network_members')")->fetchColumn()===2;
}

function privateNetworkSubnet(string $value): string
{
    if (!preg_match('#^(10\.[0-9]{1,3}\.[0-9]{1,3}|172\.(?:1[6-9]|2[0-9]|3[01])\.[0-9]{1,3}|192\.168\.[0-9]{1,3})\.0/24$#D', $value, $m) ||
        !filter_var($m[1].'.1', FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        throw new InvalidArgumentException('Укажите частную подсеть /24, например 10.42.0.0/24');
    }
    return $value;
}

function privateNetworkNode(PDO $pdo, int $nodeId, int $userId): array
{
    $q=$pdo->prepare('SELECT n.* FROM proxmox_nodes n JOIN proxmox_clusters z ON z.id=n.cluster_id WHERE n.id=? AND n.is_active=1 AND n.available_for_users=1 AND z.is_active=1 AND COALESCE(z.maintenance_mode,0)=0');
    $q->execute([$nodeId]); $node=$q->fetch(PDO::FETCH_ASSOC);
    if (!$node || !zoneAllowsUser($pdo,(int)$node['cluster_id'],$userId)) throw new DomainException('Нода недоступна');
    if (isset($node['setup_state']) && $node['setup_state']!=='ready') throw new DomainException('Нода ещё не подготовлена администратором');
    return $node;
}

function privateNetworkOwned(PDO $pdo, int $id, int $userId): array
{
    $q=$pdo->prepare('SELECT * FROM private_networks WHERE id=? AND user_id=?'); $q->execute([$id,$userId]);
    $network=$q->fetch(PDO::FETCH_ASSOC);
    if (!$network) throw new DomainException('Сеть не найдена');
    return $network;
}

function privateNetworkBridgeSafe(array $interface, array $network, bool $requireActive=true): void
{
    if (($interface['iface']??'')!==$network['bridge'] || ($interface['type']??'')!=='bridge' ||
        trim((string)($interface['comments']??''))!=='HomeVlad private '.$network['marker'] ||
        !in_array(trim((string)($interface['bridge_ports']??'')),['','none'],true) ||
        ($requireActive && empty($interface['active']))) throw new DomainException('Не подтверждена изоляция сети. Обратитесь в поддержку');
    foreach (['address','address6','cidr','cidr6','gateway','gateway6','ovs_bridge','vlan-raw-device','vrf'] as $key) {
        if (!empty($interface[$key])) throw new DomainException('Настройки моста изменены администратором. Операция остановлена');
    }
}

function privateNetworkInterfaces(ProxmoxApiClient $api, string $base, bool $clean=true): array
{
    $rows=$api->request('GET',$base.'/network');
    if (!is_array($rows)) throw new RuntimeException('Не удалось проверить сети ноды');
    if ($clean && !empty($api->responseMetadata()['changes'])) throw new DomainException('На ноде есть неприменённые изменения сети. Обратитесь в поддержку');
    $result=[];
    foreach ($rows as $row) { if (!isset($row['iface'])) throw new RuntimeException('Некорректный список сетей'); $result[$row['iface']]=$row; }
    return $result;
}

/** Before a global ifreload, allow only the addition/removal of our own isolated stanza. */
function privateNetworkDiffSafe(string $diff, array $network, bool $deleting): void
{
    if ($diff==='') throw new RuntimeException('Не получено подтверждение изменения конфигурации');
    $allowed=['auto '.$network['bridge'],'iface '.$network['bridge'].' inet manual',
        'iface '.$network['bridge'].' inet6 manual','bridge-ports none','bridge-stp off','bridge-fd 0',
        '#HomeVlad private '.$network['marker'],'# HomeVlad private '.$network['marker'],''];
    $found=false;
    foreach (explode("\n",$diff) as $line) {
        if ($line==='' || str_starts_with($line,'--- ') || str_starts_with($line,'+++ ') || $line[0]===' ' || str_starts_with($line,'@@') || $line[0]==='\\') continue;
        if (!in_array($line[0],['+','-'],true)) throw new RuntimeException('Неизвестный формат изменений сети');
        $value=trim(substr($line,1));
        if ($value==='') continue;
        if ($line[0]!==($deleting?'-':'+') || !in_array($value,$allowed,true)) throw new DomainException('Обнаружены посторонние изменения сети. Автоматическое применение отменено');
        if ($value==='iface '.$network['bridge'].' inet manual') $found=true;
    }
    if (!$found) throw new DomainException('Не подтверждена конфигурация изолированного моста');
}

function privateNetworkApply(ProxmoxApiClient $api, string $base, array $network, bool $delete): void
{
    privateNetworkInterfaces($api,$base,false);
    privateNetworkDiffSafe((string)($api->responseMetadata()['changes']??''),$network,$delete);
    $api->requestAndWait('PUT',$base.'/network',[],90);
    $after=privateNetworkInterfaces($api,$base);
    if ($delete) {
        if (isset($after[$network['bridge']])) throw new RuntimeException('Удаление моста не подтверждено');
    } else {
        privateNetworkBridgeSafe($after[$network['bridge']]??[],$network);
    }
}

function privateNetworkBridgeParameters(array $network): array
{
    // Proxmox writes "bridge-ports none" itself. Passing the string "none" as a
    // port would ask Proxmox to find a physical interface literally named none.
    return ['iface'=>$network['bridge'],'type'=>'bridge','autostart'=>1,'comments'=>'HomeVlad private '.$network['marker']];
}

/** No user supplied bridge names, NIC strings, node API addresses or MACs are accepted. */
function createPrivateNetwork(PDO $pdo, int $userId, int $nodeId, string $name, string $subnet): void
{
    $name=trim($name); $subnet=privateNetworkSubnet(trim($subnet));
    if ($name==='' || mb_strlen($name)>60 || preg_match('/[\x00-\x1f\x7f]/u',$name)) throw new InvalidArgumentException('Название должно содержать от 1 до 60 символов');
    withGuestOperationLocks(['user:'.$userId,'private-network-node:'.$nodeId],function()use($pdo,$userId,$nodeId,$name,$subnet){
        $node=privateNetworkNode($pdo,$nodeId,$userId);
        $q=$pdo->prepare('SELECT COUNT(*) FROM private_networks WHERE user_id=?'); $q->execute([$userId]);
        if ((int)$q->fetchColumn()>=10) throw new DomainException('Достигнут лимит: 10 сетей на аккаунт');
        $api=new ProxmoxApiClient($node); $base='/nodes/'.rawurlencode($node['node_name']);
        $permissions=$api->request('GET','/access/permissions',['path'=>$base]);
        if (!isset($permissions[$base]['Sys.Modify'])) throw new DomainException('На ноде не разрешено управление изолированными сетями. Обратитесь в поддержку');
        $interfaces=privateNetworkInterfaces($api,$base);
        $bridge='vmbr'.random_int(100000000,999999999);
        if (isset($interfaces[$bridge])) throw new RuntimeException('Совпадение имени моста. Повторите создание');
        $marker=bin2hex(random_bytes(16));
        $pdo->prepare('INSERT INTO private_networks (user_id,node_id,name,subnet,bridge,marker,state) VALUES (?,?,?,?,?,?,?)')->execute([$userId,$nodeId,$name,$subnet,$bridge,$marker,'creating']);
        $id=(int)$pdo->lastInsertId(); $network=privateNetworkOwned($pdo,$id,$userId);
        try {
            $api->request('POST',$base.'/network',privateNetworkBridgeParameters($network));
            privateNetworkApply($api,$base,$network,false);
            $pdo->prepare("UPDATE private_networks SET state='ready' WHERE id=?")->execute([$id]);
        } catch (Throwable $e) {
            // Retain the reservation on uncertain outcomes. Never revert somebody else's pending changes.
            $pdo->prepare("UPDATE private_networks SET state='attention' WHERE id=?")->execute([$id]);
            error_log('Private network create uncertain id='.$id.' class='.get_class($e));
            throw new RuntimeException('Создание сети не подтверждено. Запись сохранена для проверки поддержкой; не повторяйте создание. '.$e->getMessage());
        }
    });
}

function privateNetworkGuest(PDO $pdo, int $id, int $userId, int $nodeId): array
{
    $q=$pdo->prepare("SELECT * FROM vms WHERE id=? AND user_id=? AND node_id=? AND status IN ('running','stopped')"); $q->execute([$id,$userId,$nodeId]);
    $vm=$q->fetch(PDO::FETCH_ASSOC);
    if (!$vm || !in_array($vm['vm_type'],['qemu','lxc'],true)) throw new DomainException('Выберите свою ВМ на той же ноде');
    return $vm;
}

function privateNetworkNic(array $config, string $type, string $bridge, string $mac): array
{
    if (!in_array($type,['qemu','lxc'],true)) throw new InvalidArgumentException('Неизвестный тип гостя');
    if (!preg_match('/^vmbr[0-9]{9}$/D',$bridge) || !preg_match('/^02(?::[0-9A-F]{2}){5}$/D',$mac)) throw new InvalidArgumentException('Некорректный сетевой адаптер');
    foreach ($config as $key=>$value) {
        if (preg_match('/^net[0-9]+$/D',(string)$key) && preg_match('/(?:^|,)bridge='.preg_quote($bridge,'/').'(?:,|$)/',(string)$value)) throw new DomainException('ВМ уже подключена к этой сети');
    }
    for ($i=1;$i<32;$i++) if (!array_key_exists('net'.$i,$config)) {
        return ['slot'=>'net'.$i,'value'=>$type==='qemu'?'virtio='.$mac.',bridge='.$bridge.',firewall=1':'name=eth'.$i.',bridge='.$bridge.',hwaddr='.$mac.',ip=manual,ip6=manual,firewall=1'];
    }
    throw new DomainException('Нет свободного слота сетевого адаптера');
}

function privateNetworkMutate(PDO $pdo, int $userId, int $networkId, string $action, int $vmId=0): void
{
    $network=privateNetworkOwned($pdo,$networkId,$userId);
    withGuestOperationLocks(['user:'.$userId,'private-network-node:'.$network['node_id']],function()use($pdo,$userId,$networkId,$action,$vmId){
        $network=privateNetworkOwned($pdo,$networkId,$userId);
        $node=privateNetworkNode($pdo,(int)$network['node_id'],$userId);
        $api=new ProxmoxApiClient($node); $base='/nodes/'.rawurlencode($node['node_name']);
        $interfaces=privateNetworkInterfaces($api,$base);
        privateNetworkBridgeSafe($interfaces[$network['bridge']]??[],$network);
        if ($network['state']!=='ready') throw new DomainException('Сеть требует проверки поддержкой');
        if ($action==='delete') {
            // Scan all real guests, including those removed from billing, before removing any bridge.
            foreach (['qemu','lxc'] as $type) {
                $guests=$api->request('GET',$base.'/'.$type);
                if (!is_array($guests)) throw new RuntimeException('Не удалось проверить подключения');
                foreach ($guests as $guest) {
                    foreach ([[],['current'=>1]] as $parameters) {
                        $config=$api->request('GET',$base.'/'.$type.'/'.(int)$guest['vmid'].'/config',$parameters);
                        if (!is_array($config)) throw new RuntimeException('Не удалось проверить конфигурацию гостя');
                        foreach ($config as $key=>$value) if (preg_match('/^net[0-9]+$/D',(string)$key) && preg_match('/(?:^|,)bridge='.preg_quote($network['bridge'],'/').'(?:,|$)/',(string)$value)) throw new DomainException('Сначала отключите от сети все ВМ');
                    }
                }
            }
            $pdo->prepare("UPDATE private_networks SET state='deleting' WHERE id=?")->execute([$networkId]);
            try {
                $api->request('DELETE',$base.'/network/'.$network['bridge']);
                privateNetworkApply($api,$base,$network,true);
            }
            catch (Throwable $e) { $pdo->prepare("UPDATE private_networks SET state='attention' WHERE id=?")->execute([$networkId]); throw $e; }
            $pdo->prepare('DELETE FROM private_network_members WHERE network_id=?')->execute([$networkId]);
            $pdo->prepare('DELETE FROM private_networks WHERE id=? AND user_id=?')->execute([$networkId,$userId]);
            return;
        }
        if (!in_array($action,['attach','detach'],true)) throw new InvalidArgumentException('Неизвестная операция');
        $vm=privateNetworkGuest($pdo,$vmId,$userId,(int)$network['node_id']);
        withGuestOperationLocks(['guest:'.$network['node_id'].':'.$vm['vm_type'].':'.$vm['vm_id']],function()use($pdo,$api,$base,$network,$vm,$action){
            $guest=$base.'/'.$vm['vm_type'].'/'.(int)$vm['vm_id'];
            $state=$api->request('GET',$guest.'/status/current');
            if (($state['status']??'')!=='stopped') throw new DomainException('Для изменения подключения сначала выключите ВМ');
            $config=$api->request('GET',$guest.'/config');
            if (!is_array($config) || empty($config['digest']) || !empty($config['lock']) || !empty($config['template'])) throw new DomainException('Конфигурация ВМ недоступна для изменения');
            $find=$pdo->prepare('SELECT * FROM private_network_members WHERE network_id=? AND vm_record_id=?'); $find->execute([$network['id'],$vm['id']]); $member=$find->fetch(PDO::FETCH_ASSOC);
            if ($action==='attach') {
                if ($member) throw new DomainException('Подключение уже зарегистрировано. При ошибке обратитесь в поддержку');
                $mac='02:'.implode(':',str_split(strtoupper(bin2hex(random_bytes(5))),2));
                $nic=privateNetworkNic($config,$vm['vm_type'],$network['bridge'],$mac);
                // Durable intent before remote write: timeouts must not lose track of an attached NIC.
                $pdo->prepare('INSERT INTO private_network_members (network_id,vm_record_id,slot,mac,state) VALUES (?,?,?,?,?)')->execute([$network['id'],$vm['id'],$nic['slot'],$mac,'attention']);
                $api->requestAndWait('PUT',$guest.'/config',[$nic['slot']=>$nic['value'],'digest'=>$config['digest']]);
                $actual=$api->request('GET',$guest.'/config');
                privateNetworkMemberSafe($actual,$nic['slot'],$network['bridge'],$mac);
                $pdo->prepare("UPDATE private_network_members SET state='ready' WHERE network_id=? AND vm_record_id=?")->execute([$network['id'],$vm['id']]);
            } else {
                if (!$member) throw new DomainException('Подключение не найдено');
                if (isset($config[$member['slot']])) {
                    privateNetworkMemberSafe($config,$member['slot'],$network['bridge'],$member['mac']);
                    $api->requestAndWait('PUT',$guest.'/config',['delete'=>$member['slot'],'digest'=>$config['digest']]);
                    $actual=$api->request('GET',$guest.'/config');
                    if (isset($actual[$member['slot']])) throw new RuntimeException('Отключение не подтверждено');
                }
                $pdo->prepare('DELETE FROM private_network_members WHERE network_id=? AND vm_record_id=?')->execute([$network['id'],$vm['id']]);
            }
        });
    });
}

function privateNetworkMemberSafe(array $config, string $slot, string $bridge, string $mac): void
{
    $value=(string)($config[$slot]??'');
    if (!preg_match('/^net(?:[1-9]|[12][0-9]|3[01])$/D',$slot) ||
        !preg_match('/(?:^|,)bridge='.preg_quote($bridge,'/').'(?:,|$)/',$value) ||
        !preg_match('/(?:^|,)(?:virtio|hwaddr)='.preg_quote($mac,'/').'(?:,|$)/i',$value)) throw new DomainException('Сетевой адаптер изменён вне панели. Операция остановлена');
}
