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
    $q=$db->prepare("SELECT node_id,COUNT(*) samples,COUNT(disk) disk_samples,MAX(sampled_at) latest,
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
