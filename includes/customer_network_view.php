<?php
require_once __DIR__.'/l3vpn.php';
require_once __DIR__.'/guest_install_image.php';

function customerNetworkPoolIndex(PDO $pdo, array $nodeIds): array
{
    if (!$nodeIds) return [];
    $marks=implode(',',array_fill(0,count($nodeIds),'?'));
    try {
        $statement=$pdo->prepare("SELECT node_id,pool_name,resource,display_name FROM node_placement_pools
            WHERE kind='network' AND node_id IN ($marks) ORDER BY resource,pool_name");
        $statement->execute(array_values($nodeIds));
        $index=[];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $index[$row['node_id']][$row['resource']][$row['pool_name']]=$row['display_name']?:$row['pool_name'];
        }
        return $index;
    } catch (PDOException $error) {
        if ((int)($error->errorInfo[1]??0)!==1146) throw $error;
        return [];
    }
}

/** Full SDN identity takes priority over a physical bridge with the same short name. */
function customerExternalIdentity(array $pools,array $guest,string $bridge,int $vlan=0): array
{
    $sdn=(string)($guest['sdn']??'');
    $resource=$bridge;
    if (str_contains($sdn,'/') && substr($sdn,strrpos($sdn,'/')+1)===$bridge) {
        $resource=$sdn;
    } else {
        $sdnMatches=array_keys(array_filter($pools,static fn($key) =>
            is_string($key) && str_contains($key,'/') && substr($key,strrpos($key,'/')+1)===$bridge,ARRAY_FILTER_USE_KEY));
        if (!isset($pools[$bridge]) && count($sdnMatches)===1) $resource=$sdnMatches[0];
    }
    $matches=$pools[$resource]??[];
    $pool=count($matches)===1?(string)array_key_first($matches):null;
    $node=(int)$guest['node_id'];
    $zone=(int)($guest['zone_id']??0);
    return [
        'group'=>$pool!==null?"pool:$zone:$pool":"bridge:$node:$resource:$vlan",
        'segment'=>"external:$node:$resource:$vlan",
        'label'=>$pool!==null?$matches[$pool]:$bridge,
        'mapped'=>$pool!==null,
        'vlan'=>$vlan,
        'zone'=>$guest['zone_name']??'',
        'node'=>$guest['node_name']??'',
    ];
}

function customerNetworkView(PDO $pdo,int $userId,int $page,bool $privateReady,bool $vpnReady): array
{
    $pid=isset($GLOBALS['hv_project_scope'])?projectId():null;
    $vscope=$pid===null?'':" AND v.project_id=$pid";
    $pscope=$pid===null?'':" AND p.project_id=$pid";
    $chr = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql' && guestInstallImageColumn($pdo)
        ? "v.installation_image LIKE '%homevlad-mikrotik-chr-%' OR v.installation_image LIKE 'MikroTik CHR%'" : "0";
    $query=$pdo->prepare("SELECT ($chr) AS is_chr,v.id,v.node_id,v.hostname,v.vm_type,v.vm_id,v.status,v.network,v.sdn,
        n.node_name,n.cluster_id AS zone_id,z.name AS zone_name FROM vms v
        LEFT JOIN proxmox_nodes n ON n.id=v.node_id LEFT JOIN proxmox_clusters z ON z.id=n.cluster_id
        WHERE v.user_id=? $vscope AND v.status IN ('running','stopped','suspended') AND v.vm_type IN ('qemu','lxc')
        ORDER BY v.hostname,v.id LIMIT 21 OFFSET ?");
    $query->bindValue(1,$userId,PDO::PARAM_INT);
    $query->bindValue(2,($page-1)*20,PDO::PARAM_INT);
    $query->execute();
    $guests=$query->fetchAll(PDO::FETCH_ASSOC);
    $more=count($guests)>20;
    if ($more) array_pop($guests);

    $networks=[]; $membership=[];
    if ($privateReady) {
        $vpnFields=$vpnReady ? ',l.vn_id,l.vpn_name,l.vpn_vlan,l.vpn_state' : '';
        $vpnJoin=$vpnReady ? 'LEFT JOIN (SELECT e.network_id,v.id AS vn_id,v.name AS vpn_name,v.vlan AS vpn_vlan,v.state AS vpn_state
            FROM l3vpn_nodes e JOIN l3vpn_networks v ON v.id=e.vpn_id WHERE v.user_id=? AND v.reserved_vlan IS NOT NULL) l ON l.network_id=p.id' : '';
        $query=$pdo->prepare("SELECT p.id,p.name,p.subnet,p.state,p.nat_enabled,p.services_state,n.node_name,z.name AS zone_name
            $vpnFields FROM private_networks p LEFT JOIN proxmox_nodes n ON n.id=p.node_id
            LEFT JOIN proxmox_clusters z ON z.id=n.cluster_id $vpnJoin WHERE p.user_id=? $pscope ORDER BY p.name,p.id");
        $query->execute($vpnReady?[$userId,$userId]:[$userId]);
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $key=isset($row['vn_id'])?'vpn:'.$row['vn_id']:'private:'.$row['id'];
            $networks[$key]??=[
                'id'=>$key,'name'=>$row['vpn_name']??$row['name'],'kind'=>isset($row['vn_id'])?'vpn':'private',
                'state'=>$row['vpn_state']??$row['state'],'subnet'=>$row['subnet'],'vlan'=>(int)($row['vpn_vlan']??0),
                'nat'=>!empty($row['nat_enabled'])&&$row['services_state']==='ready',
                'segments'=>[],
            ];
            $networks[$key]['segments'][(int)$row['id']]=[
                'id'=>(int)$row['id'],'node'=>$row['node_name']??'','zone'=>$row['zone_name']??'','state'=>$row['state'],'ports'=>[],
            ];
        }
        $ids=array_map('intval',array_column($guests,'id'));
        if ($ids) {
            $marks=implode(',',array_fill(0,count($ids),'?'));
            $query=$pdo->prepare("SELECT m.network_id,m.vm_record_id,m.slot,m.mac,m.state FROM private_network_members m
                JOIN private_networks p ON p.id=m.network_id JOIN vms v ON v.id=m.vm_record_id AND v.user_id=p.user_id
                WHERE p.user_id=? $pscope AND v.id IN ($marks) ORDER BY m.slot");
            $query->execute([$userId,...$ids]);
            foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) $membership[$row['network_id']][]=$row;
        }
    }
    $privatePrimary=[];
    foreach ($networks as &$network) {
        foreach ($network['segments'] as $id=>&$segment) {
            foreach ($membership[$id]??[] as $member) {
                $guest=(int)$member['vm_record_id'];
                if ($member['slot']==='net0') $privatePrimary[$guest]=true;
                $segment['ports'][]=['guest'=>$guest,'slot'=>$member['slot'],'mac'=>$member['mac'],'ip'=>null,'state'=>$member['state']];
            }
        }
        unset($segment);
        $network['segments']=array_values($network['segments']);
    }
    unset($network);
    if ($vpnReady) {
        $query=$pdo->prepare("SELECT v.id,v.name,v.subnet,v.vlan,v.state,e.node_name,COALESCE(z.name,e.zone_name) AS zone_name,e.state AS endpoint_state
            FROM l3vpn_networks v JOIN l3vpn_nodes e ON e.vpn_id=v.id
            LEFT JOIN proxmox_clusters z ON z.id=e.zone_id
            WHERE v.user_id=? $vscope AND v.reserved_vlan IS NOT NULL AND e.network_id IS NULL AND e.state<>'removed'
            ORDER BY v.name,COALESCE(z.name,e.zone_name),e.node_name");
        $query->execute([$userId]);
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $key='vpn:'.$row['id'];
            $networks[$key]??=['id'=>$key,'name'=>$row['name'],'kind'=>'vpn','state'=>$row['state'],
                'subnet'=>$row['subnet'],'vlan'=>(int)$row['vlan'],'nat'=>false,'segments'=>[]];
            $networks[$key]['segments'][]=['node'=>$row['node_name'],'zone'=>$row['zone_name'],'state'=>$row['endpoint_state'],'ports'=>[]];
        }
    }
    $pools=customerNetworkPoolIndex($pdo,array_unique(array_column($guests,'node_id')));
    $ports=[];
    $resources=[];
    foreach ($guests as $guest) {
        $id=(int)$guest['id'];
        $resources[$id]=['name'=>$guest['hostname']?:'Ресурс #'.$guest['vm_id'],'type'=>$guest['vm_type'],'routerOS'=>!empty($guest['is_chr']),
            'status'=>$guest['status'],'node'=>$guest['node_name']??'','zone'=>$guest['zone_name']??''];
        if (!isset($privatePrimary[$id]) && !empty($guest['network'])) {
            $port=customerExternalIdentity($pools[$guest['node_id']]??[],$guest,$guest['network']);
            $ports[]=$port+['guest'=>$id,'slot'=>'net0','mac'=>'','ip'=>null,'state'=>'saved'];
        }
    }
    return ['resources'=>(object)$resources,'external'=>$ports,'private'=>array_values($networks),'more'=>$more];
}
