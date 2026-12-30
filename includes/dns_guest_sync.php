<?php
declare(strict_types=1);
require_once __DIR__.'/guest_ip.php';

function dnsInterfaceIPs(array $config,array $external,array $interfaces,string $type, array $assigned=[]): array
{
    $ips=$verified=[];
    foreach($config as $key=>$value){
        if(!preg_match('/^net([0-9]+)$/D',(string)$key,$match)) continue;
        $index=$match[1];
        if(!preg_match('/(?:^|,)bridge=([^,]+)/',$value,$m) || !in_array($m[1],$external,true)
            || preg_match('/(?:^|,)(?:link_down=1|tag=|trunks=)/',$value)) continue;
        if(!preg_match('/(?:^|,)(?:hwaddr|virtio|e1000e?|rtl8139|vmxnet3|ne2k_pci|pcnet|i8255[79]er)=([0-9a-f:]{17})(?:,|$)/i',$value,$mac)) continue;
        $static=$type==='lxc'?$value:($config['ipconfig'.$index]??'');
        preg_match_all('/(?:^|,)ip6?=([0-9a-f:.]+)\//i',$static,$fixed);
        $allowed=[];
        foreach($fixed[1] as $addr) if(filter_var($addr,FILTER_VALIDATE_IP)) $allowed[]=inet_ntop(inet_pton($addr));
        foreach($interfaces as $i){
            $hw=$i['hardware-address']??$i['hwaddr']??'';
            if(strcasecmp($mac[1],$hw)!==0) continue;
            foreach(explode(', ',guestIpAddresses([$i])??'') as $ip){
                if($ip==='') continue;
                $ip=inet_ntop(inet_pton($ip));
                $ips[$ip]=true;
                if(in_array($ip,$allowed,true)) {
                    $verified[$ip]=true;
                } elseif(in_array($ip,$assigned,true)) {
                    // Do not override a different static address of the same family.
                    $field=str_contains($ip,':')?'ip6':'ip';
                    if(!preg_match('/(?:^|,)'.$field.'=([^,]+)/',$static,$mode)
                        || in_array($mode[1],['dhcp','auto'],true)) $verified[$ip]=true;
                }
            }
        }
    }
    ksort($ips);
    ksort($verified);
    return [array_keys($ips),array_keys($verified)];
}

// A guest can report additional addresses. Only accept an IP listed for
// this resource alone, and still match it to a live external NIC below.
function dnsAssignedIPs(iterable $guests): array
{
    $owners=[];
    foreach($guests as $guest){
        $id=(int)$guest['id'];
        foreach(preg_split('/[\s,;]+/',(string)$guest['ip_address']) as $ip){
            if(!filter_var($ip,FILTER_VALIDATE_IP)) continue;
            $ip=inet_ntop(inet_pton($ip));
            $owners[$ip]=($owners[$ip]??$id)===$id ? $id : 0;
        }
    }
    $byGuest=[];
    foreach($owners as $ip=>$id) if($id>0) $byGuest[$id][]=$ip;
    return $byGuest;
}

function dnsReconcile(PDO $db,array $ns): void
{
    $db->exec("INSERT IGNORE INTO dns_guest_sync(guest_id,zone_name,label)
        SELECT l.guest_id,s.name,l.label FROM dns_guest_links l JOIN project_services s ON s.id=l.service_id
        JOIN vms v ON v.id=l.guest_id AND v.project_id=s.project_id AND v.user_id=s.owner_id
        WHERE s.kind='dns' AND s.state='active' AND v.status<>'deleted'");
    $rows=psRows($db,"SELECT d.*,v.node_id,v.vm_type,v.vm_id,v.status AS power,s.id AS valid_zone
        FROM dns_guest_sync d LEFT JOIN vms v ON v.id=d.guest_id
        LEFT JOIN dns_guest_links l ON l.guest_id=d.guest_id AND l.label=d.label
        LEFT JOIN project_services s ON s.id=l.service_id AND s.kind='dns' AND s.state='active'
            AND s.name=d.zone_name AND s.owner_id=v.user_id AND s.project_id=v.project_id
        ORDER BY d.checked_at,d.guest_id LIMIT 40");
    if(!$rows) return;
    require_once __DIR__.'/proxmox_functions.php';
    $reverse=dnsList(dnsConfig($db)['reverse_zones'],true);
    $assigned=dnsAssignedIPs($db->query("SELECT id,ip_address FROM vms WHERE status<>'deleted' AND ip_address IS NOT NULL"));
    foreach($rows as $r){
        $id=(int)$r['guest_id'];
        $status='unavailable';
        try {
            $remove=!$r['valid_zone'] || $r['power']==='deleted';
            $ips=$verified=[];
            if(!$remove){
                if(!in_array($r['vm_type'],['qemu','lxc'],true)) continue;
                $node=psRows($db,'SELECT * FROM proxmox_nodes WHERE id=? AND is_active=1',[$r['node_id']])[0]??null;
                if(!$node) continue;
                $api=new ProxmoxAPI($node['hostname'],$node['username'],$node['password'],22,$node['node_name'],$node['id'],$db);
                $path='/nodes/'.rawurlencode($node['node_name']).'/'.$r['vm_type'].'/'.(int)$r['vm_id'];
                $config=$api->request('GET',$path.'/config');
                if(!is_array($config) || !$config) continue;
                $external=array_map('basename',array_column(psRows($db,"SELECT resource FROM node_placement_pools WHERE kind='network' AND node_id=?",[$node['id']]),'resource'));
                $attached=false;
                foreach($config as $k=>$v) if(preg_match('/^net\d+$/D',$k) && preg_match('/(?:^|,)bridge=([^,]+)/',$v,$m) && in_array($m[1],$external,true)) $attached=true;
                if($attached){
                    if(($api->request('GET',$path.'/status/current')['status']??'')!=='running') continue;
                    $data=$api->request('GET',$path.($r['vm_type']==='qemu'?'/agent/network-get-interfaces':'/interfaces'));
                    $interfaces=$data['result']??$data;
                    if(!is_array($interfaces) || !$interfaces) continue;
                    [$ips,$verified]=dnsInterfaceIPs($config,$external,$interfaces,$r['vm_type'],$assigned[$id]??[]);
                    if(!$ips) continue;
                }
            }
            $payload=json_encode(['id'=>$id,'zone'=>$r['zone_name'],'label'=>$r['label'],'ips'=>$ips,
                'verified'=>$verified,'reverse'=>$reverse,'ns'=>$ns],JSON_THROW_ON_ERROR);
            $digest=hash('sha256',$payload);
            if($remove || $digest!==$r['applied']){
                [$code,$reply]=dnsSend($payload);
                if($code!==0 || $reply!=='synced'){ $status='conflict'; continue; }
                if($remove){
                    $db->prepare('DELETE FROM dns_guest_sync WHERE guest_id=?')->execute([$id]);
                    $db->prepare('DELETE FROM dns_guest_links WHERE guest_id=? AND label=?')->execute([$id,$r['label']]);
                    continue;
                }
                $db->prepare('UPDATE dns_guest_sync SET applied=? WHERE guest_id=?')->execute([$digest,$id]);
            }
            $covered=0;
            $published=array_fill_keys($ips,false);
            foreach($verified as $ip){
                $reverseName=str_contains($ip,':')
                    ? implode('.',array_reverse(str_split(bin2hex(inet_pton($ip))))).'.ip6.arpa'
                    : implode('.',array_reverse(explode('.',$ip))).'.in-addr.arpa';
                foreach($reverse as $suffix) if(str_ends_with($reverseName,'.'.$suffix)){ $published[$ip]=true; $covered++; break; }
            }
            $snapshot=json_encode($published,JSON_THROW_ON_ERROR);
            if($snapshot!==$r['published_ips']){
                $db->prepare('UPDATE dns_guest_sync SET published_ips=? WHERE guest_id=?')->execute([$snapshot,$id]);
            }
            $status=!$ips?'detached':(!$covered?'forward_only':($covered<count($ips)?'partial':'synced'));
        }catch(Throwable $e){error_log('DNS sync #'.$id.' '.get_class($e));}
        finally{$db->prepare('UPDATE dns_guest_sync SET checked_at=NOW(),status=? WHERE guest_id=?')->execute([$status,$id]);}
    }
}
