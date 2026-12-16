<?php
require_once __DIR__.'/private_networks.php';

function vpnIpReady(PDO $db): bool
{
    return (bool)$db->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='l3vpn_guest_ips'")->fetchColumn();
}

function vpnIpMembers(PDO $db,int $owner,int $networkId): array
{
    $query=$db->prepare("SELECT l.id vpn_id,l.subnet,p.id network_id,p.node_id,p.bridge,m.slot,m.mac,m.vm_record_id,
        m.state member_state,v.vm_type,v.vm_id,v.status,j.address,j.state job_state,j.message
        FROM l3vpn_nodes origin JOIN l3vpn_networks l ON l.id=origin.vpn_id
        JOIN l3vpn_nodes n ON n.vpn_id=l.id JOIN private_networks p ON p.id=n.network_id AND p.node_id=n.node_id
        JOIN private_network_members m ON m.network_id=p.id
        JOIN vms v ON v.id=m.vm_record_id AND v.node_id=p.node_id AND v.user_id=p.user_id
        JOIN users u ON u.id=v.user_id
        LEFT JOIN l3vpn_guest_ips j ON j.network_id=m.network_id AND j.vm_record_id=m.vm_record_id
        WHERE origin.network_id=? AND l.user_id=? AND p.user_id=l.user_id AND u.is_active=1
        AND l.state='active' AND n.state='ready' AND p.state='ready' AND p.transport_port IS NOT NULL");
    $query->execute([$networkId,$owner]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

function vpnIpTarget(array $members,int $networkId,int $guestId): array
{
    foreach ($members as $m) {
        if ((int)$m['network_id']===$networkId && (int)$m['vm_record_id']===$guestId
            && $m['vm_type']==='qemu' && $m['member_state']==='ready'
            && preg_match('/^net[1-9][0-9]?$/D',$m['slot']) && in_array($m['status'],['running','stopped'],true)) return $m;
    }
    throw new DomainException('Требуется дополнительный адаптер ВМ в активной сети L3VPN.');
}

function vpnIpQueue(PDO $db,int $owner,int $networkId,int $guestId): void
{
    $target=vpnIpTarget(vpnIpMembers($db,$owner,$networkId),$networkId,$guestId);
    if (in_array($target['job_state'],['queued','running'],true)) return;
    $q=$db->prepare("INSERT INTO l3vpn_guest_ips(network_id,vm_record_id,vpn_id) VALUES(?,?,?)
        ON DUPLICATE KEY UPDATE message='',requested_at=NOW(),state='queued'");
    $q->execute([$networkId,$guestId,$target['vpn_id']]);
}

function vpnIpInspect(array $interfaces,string $mac,string $subnet): array
{
    $prefix=substr(privateNetworkSubnet($subnet),0,-4);
    $found=0; $addresses=[]; $overlap=false;
    foreach ($interfaces as $i) {
        $match=strcasecmp($i['hardware-address']??'',$mac)===0;
        if ($match) $found++;
        foreach ($i['ip-addresses']??[] as $item) {
            $ip=$item['ip-address']??'';
            if (!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4) || str_starts_with($ip,'169.254.')) continue;
            $bits=(int)($item['prefix']??32);
            if ($match) $addresses[]=$ip.'/'.$bits;
            elseif ($bits>=0 && $bits<=32) {
                $mask=0xffffffff << (32-min($bits,24));
                if ((ip2long($ip)&$mask)===(ip2long($prefix.'0')&$mask)) $overlap=true;
            }
        }
    }
    if ($found!==1) throw new DomainException('Агент не видит уникальный адаптер с этим MAC.');
    return ['addresses'=>$addresses,'overlap'=>$overlap];
}

function vpnIpRead(ProxmoxApiClient $api,array $node,array $member): array
{
    $base='/nodes/'.rawurlencode($node['node_name']).'/'.$member['vm_type'].'/'.(int)$member['vm_id'];
    $data=$api->request('GET',$base.($member['vm_type']==='qemu'?'/agent/network-get-interfaces':'/interfaces'));
    $interfaces=$data['result']??$data;
    if ($member['vm_type']==='lxc') {
        foreach ($interfaces as &$i) {
            if (!empty($i['inet'])) {
                $pair=explode('/',$i['inet']);
                $i['ip-addresses'][]=['ip-address'=>$pair[0],'prefix'=>$pair[1]??32];
            }
        }
        unset($i);
    }
    return vpnIpInspect($interfaces,$member['mac'],$member['subnet']);
}

function vpnIpChoose(string $subnet,array $used,?string $reserved): string
{
    $prefix=substr(privateNetworkSubnet($subnet),0,-4);
    if ($reserved!==null && str_starts_with($reserved,$prefix) && !isset($used[$reserved])
        && filter_var($reserved,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4) && (int)substr($reserved,strlen($prefix))>=10
        && (int)substr($reserved,strlen($prefix))<=254) return $reserved;
    for ($i=10;$i<=254;$i++) if (!isset($used[$prefix.$i])) return $prefix.$i;
    throw new DomainException('В сети нет свободных адресов для автоматической настройки.');
}
