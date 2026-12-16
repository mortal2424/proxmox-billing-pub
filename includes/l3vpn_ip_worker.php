<?php
require_once __DIR__.'/l3vpn_guest_ip.php';
require_once __DIR__.'/node_setup.php';

function vpnIpChannel(array $node,array $member,string $marker,string $ip,bool $check): string
{
    $cmd=nodeSetupCommand($node,nodeSetupPaths());
    $cmd[count($cmd)-1]='homevlad-ip '.$node['node_name'].' '.(int)$member['vm_id'];
    $payload=['mode'=>$check?'check':'apply','address'=>$ip,'marker'=>$marker,
        'mac'=>$member['mac'],'bridge'=>$member['bridge'],'slot'=>$member['slot']];
    $proc=proc_open($cmd,[['pipe','r'],['pipe','w'],['file','/dev/null','a']],$pipes);
    if (!$proc) throw new RuntimeException('IP channel unavailable');
    fwrite($pipes[0],json_encode($payload,JSON_THROW_ON_ERROR));
    fclose($pipes[0]);
    $reply=trim((string)stream_get_contents($pipes[1],128));
    fclose($pipes[1]);
    if (proc_close($proc)!==0) throw new RuntimeException('Node helper failed');
    return $reply;
}

function vpnIpApply(PDO $db,int $owner,int $network,int $guest,bool $check=false): string
{
    $initial=vpnIpTarget(vpnIpMembers($db,$owner,$network),$network,$guest);
    return withGuestOperationLocks(['user:'.$owner,'l3vpn-address:'.$initial['vpn_id'],
        'private-network-node:'.$initial['node_id'],'guest:'.$initial['node_id'].':qemu:'.$initial['vm_id']],
        static function() use ($db,$owner,$network,$guest,$initial,$check) {
        $members=vpnIpMembers($db,$owner,$network);
        $m=vpnIpTarget($members,$network,$guest);
        if ($m['mac']!==$initial['mac'] || (!$check && $m['job_state']!=='running')) throw new DomainException('Подключение изменилось.');
        $node=privateNetworkNode($db,(int)$m['node_id'],$owner);
        $api=new ProxmoxApiClient($node,5);
        $base='/nodes/'.rawurlencode($node['node_name']).'/qemu/'.(int)$m['vm_id'];
        $config=ProxmoxGuestApi::networkSnapshot([$api,'request'],$base,'qemu');
        privateNetworkMemberSafe($config,$m['slot'],$m['bridge'],$m['mac']);
        $marker=trim($config['description']??'');
        if (!preg_match('/^HomeVlad provisioning [a-f0-9]{32}$/D',$marker)) throw new DomainException('Нужна ВМ, созданная панелью.');
        $status=vpnIpRead($api,$node,$m);
        if ($status['addresses']) return 'Адрес уже настроен. Настройки сохранены.';
        if ($status['overlap']) throw new DomainException('Подсеть пересекается с другой сетью ВМ.');
        $reserved=$db->prepare('SELECT address FROM l3vpn_guest_ips WHERE vpn_id=? AND address IS NOT NULL
            AND NOT (network_id=? AND vm_record_id=?)');
        $reserved->execute([$m['vpn_id'],$network,$guest]);
        $used=array_fill_keys($reserved->fetchAll(PDO::FETCH_COLUMN),true);
        foreach ($members as $peer) {
            if ($peer['mac']===$m['mac']) continue;
            if ($peer['address']) $used[$peer['address']]=true;
            if ($peer['status']==='stopped' && $peer['address'] && $peer['job_state']==='ready') continue;
            try {
                $other=privateNetworkNode($db,(int)$peer['node_id'],$owner);
                $seen=vpnIpRead(new ProxmoxApiClient($other,5),$other,$peer);
                foreach($seen['addresses'] as $cidr) $used[explode('/',$cidr)[0]]=true;
            } catch (Throwable $e) {
                throw new DomainException('Не удалось проверить адреса всех участников L3VPN. Проверьте состояние ВМ и агентов.');
            }
        }
        $ip=vpnIpChoose($m['subnet'],$used,$m['address']);
        if (!$check) {
            $q=$db->prepare("UPDATE l3vpn_guest_ips SET address=? WHERE network_id=? AND vm_record_id=? AND state='running'");
            $q->execute([$ip,$network,$guest]);
        }
        $reply=vpnIpChannel($node,$m,$marker,$ip,$check);
        if ($check) return $reply;
        if ($reply!=='configured') throw new DomainException(match($reply){
            'unsupported'=>'Нет поддерживаемой службы управления сетью. Настройте IP вручную.',
            'busy'=>'Интерфейс уже используется. Проверьте его настройки в ОС.',
            'conflict'=>'Обнаружен конфликт адреса. Проверьте адреса в сети.',
            'missing'=>'Интерфейс с нужным MAC не найден в ОС.',
            default=>'ОС не подтвердила настройку. Проверьте QEMU Guest Agent и сетевой адаптер.'
        });
        for ($attempt=0;$attempt<4;$attempt++) {
            if (in_array($ip.'/24',vpnIpRead($api,$node,$m)['addresses'],true)) return 'Адрес настроен без шлюза.';
            sleep(1);
        }
        throw new DomainException('Агент ещё не подтвердил адрес. Проверьте интерфейс в ОС.');
    });
}
