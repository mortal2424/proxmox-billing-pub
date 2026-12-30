<?php
declare(strict_types=1);

function financeDiskAllocation(array $stores,array $guests): array {
    $local=[]; $total=0; $used=0;
    foreach ($stores as $s) {
        if (!isset($s['storage'],$s['shared'])) return [null,null];
        $active=!empty($s['active']) && !empty($s['enabled']);
        $eligible=array_intersect(['images','rootdir'],explode(',',(string)($s['content']??'')));
        if (!$s['shared'] && (!$active || !$eligible)) continue;
        $local[$s['storage']]=!$s['shared'];
        if ($s['shared']) continue;
        if (empty($s['total'])) return [null,null];
        $total+=(int)$s['total'];
    }
    foreach($guests as $guest) {
        if (!empty($guest['template'])) continue;
        foreach ($guest as $bus=>$spec) {
            if (!preg_match('/^(?:(?:scsi|virtio|sata|ide|mp)[0-9]+|rootfs)$/D',$bus)) continue;
            $volume=preg_replace('/^(?:file|volume)=/','',explode(',',(string)$spec,2)[0]);
            if (str_contains($spec,'media=cdrom') || str_contains($volume,'cloudinit') || $volume==='none' || str_starts_with($volume,'/')) continue;
            $store=explode(':',$volume,2)[0];
            if (!isset($local[$store])) return [null,null];
            if (!$local[$store]) continue;
            if (!preg_match('/(?:^|,)size=([0-9]+(?:[.][0-9]+)?)([KMGTPE]?)(?:,|$)/i',$spec,$m)) return [null,null];
            $used+=(int)round((float)$m[1]*1024**strpos(' KMGTPE',strtoupper($m[2])));
        }
    }
    return $total>0?[$used,$total]:[null,null];
}

function financeAllocationHistory(PDO $db,string $start,string $until): array {
    $q=$db->prepare("SELECT node_id,COUNT(*) samples,COUNT(disk) disk_samples,
        COUNT(paid_cpu) commercial_samples,COUNT(paid_disk) commercial_disks,
        AVG(paid_cpu) paid_cpu,AVG(paid_ram)/1073741824 paid_ram,AVG(paid_disk)/1073741824 paid_disk,
        AVG(paid_guests) paid_guests,AVG(admin_guests) admin_guests,AVG(service_guests) service_guests,AVG(other_guests) other_guests,MAX(sampled_at) latest,
        AVG(cpu) cpu,AVG(cpu_max) cpu_max,AVG(ram)/1073741824 ram,AVG(ram_max)/1073741824 ram_max,
        AVG(disk)/1073741824 disk,AVG(disk_max)/1073741824 disk_max,
        TIMESTAMPDIFF(MINUTE,MAX(sampled_at),NOW()) age,
        CEIL(TIMESTAMPDIFF(SECOND,?,LEAST(NOW(),?))/900) expected
        FROM finance_allocations WHERE slot>=? AND slot<? GROUP BY node_id");
    $q->execute([$start,$until,$start,$until]);
    $result=[];
    foreach($q as $r) $result[$r['node_id']]=$r;
    return $result;
}

function observedResources(array $profile,array $sample): array {
    $resources=[];
    foreach(ECON_WEIGHTS as $key=>$weight) {
        $capacity=(float)$sample[$key.'_max'];
        if ($capacity<=0 || $sample[$key]===null) continue;
        $resources[$key]=['capacity'=>$capacity,'weight'=>$profile['resources'][$key]['weight']??$weight,
            'load'=>100*$sample[$key]/$capacity];
    }
    return $resources;
}

// Technical inventory comes from Proxmox. Only quantities priced by the VM billing job
// contribute to the cost denominator. Managed services have their own price lists.
function financeBillableInventory(PDO $db,int $node): array {
    $q=$db->prepare("SELECT v.vm_type,v.vm_id,v.admin_managed,v.status,v.is_custom,v.cpu,v.ram,v.disk,t.price
        FROM vms v JOIN users u ON u.id=v.user_id LEFT JOIN tariffs t ON t.id=v.tariff_id
        WHERE v.node_id=?");
    $q->execute([$node]);
    $map=[];
    foreach($q as $v) $map[$v['vm_type'].':'.$v['vm_id']]=$v;
    $q=$db->prepare('SELECT vmid FROM managed_instances WHERE node_id=? AND vmid IS NOT NULL');
    $q->execute([$node]);
    foreach($q as $row) $map['qemu:'.$row['vmid']]=['service'=>true];
    return $map;
}

function financeCommercial(array $configs,array $map,array $rates,array $stores): array {
    $cpu=$ram=$disk=$paid=$admin=$service=$other=0;
    foreach($configs as $key=>$config) {
        if(!empty($config['template'])) continue;
        $v=$map[$key]??null;
        if(!empty($v['service'])) { $service++; continue; }
        if(!empty($v['admin_managed'])) { $admin++; continue; }
        if(!$v || !in_array($v['status'],['running','stopped','suspended'],true)) { $other++; continue; }
        $running=$v['status']==='running';
        $fixed=$running && !$v['is_custom'];
        $prefix='price_per_hour_'.($v['vm_type']==='lxc'?'lxc_':'');
        $bill=static fn($k)=>$fixed ? (float)$v['price']>0 : (float)$rates[$prefix.$k]>0;
        $hasDisk=$bill('disk') && $v['disk']>0;
        $cores=$running && $bill('cpu')?(int)$v['cpu']:0;
        $memory=$running && $bill('ram')?(int)$v['ram']:0;
        if(!$cores && !$memory && !$hasDisk) { $other++; continue; }
        $paid++;
        $cpu+=$cores;
        $ram+=$memory*1048576;
        if($hasDisk && $disk!==null) {
            [$local]=financeDiskAllocation($stores,[$config]);
            $disk=$local===null?null:$disk+min($local,(int)round($v['disk']*1073741824));
        }
    }
    return [$cpu,$ram,$disk,$paid,$admin,$service,$other];
}

function commercialResources(array $profile,array $sample): array {
    foreach(ECON_WEIGHTS as $key=>$weight) $sample[$key]=$sample['paid_'.$key]??null;
    return observedResources($profile,$sample);
}
