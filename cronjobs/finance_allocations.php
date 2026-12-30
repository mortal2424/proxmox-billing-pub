<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/node_api_info.php';
require_once __DIR__.'/../includes/node_resource_capacity.php';
require_once __DIR__.'/../includes/finance_allocations.php';
$db=(new Database)->getConnection();
if (!$db->query("SELECT GET_LOCK(CONCAT('alloc:',DATABASE()),0)")->fetchColumn()) exit;
require_once __DIR__.'/../includes/finance_trends.php';
$slot=$db->query('SELECT FROM_UNIXTIME(FLOOR(UNIX_TIMESTAMP()/900)*900)')->fetchColumn();
try { financeSnapshotTariffs($db,$slot); }
catch(Throwable $e) { error_log('Finance: tariff snapshot failed'); }
$save=$db->prepare("INSERT INTO finance_allocations(node_id,slot,sampled_at,cpu,cpu_max,ram,ram_max,disk,disk_max,paid_cpu,paid_ram,paid_disk,paid_guests,admin_guests,service_guests,other_guests)
    VALUES(?,?,NOW(),?,?,?,?,?,?,?,?,?,?,?,?,?)
    ON DUPLICATE KEY UPDATE sampled_at=VALUES(sampled_at),cpu=VALUES(cpu),cpu_max=VALUES(cpu_max),
    ram=VALUES(ram),ram_max=VALUES(ram_max),disk=VALUES(disk),disk_max=VALUES(disk_max),
    paid_cpu=VALUES(paid_cpu),paid_ram=VALUES(paid_ram),paid_disk=VALUES(paid_disk),
    paid_guests=VALUES(paid_guests),admin_guests=VALUES(admin_guests),service_guests=VALUES(service_guests),other_guests=VALUES(other_guests)");
$failed=false;
$rates=$db->query('SELECT * FROM resource_prices ORDER BY updated_at DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
foreach($db->query('SELECT * FROM proxmox_nodes WHERE is_active=1') as $node) {
    try {
        $api=new ProxmoxApiClient(panelNodeApiCredentials($node));
        $base='/nodes/'.rawurlencode($node['node_name']);
        $read=static fn($path)=>$api->request('GET',$base.$path);
        $guests=[];
        $b=nodeResourceCapacityBudget($read('/status'),['qemu'=>$read('/qemu'),'lxc'=>$read('/lxc')],
            static function($type,$id)use($read,&$guests){
                $config=$read("/$type/$id/config");
                $guests[$type.':'.$id]=$config;
                return $config;
            });
        $stores=[];
        try { $stores=$read('/storage'); [$disk,$max]=financeDiskAllocation($stores,$guests); }
        catch(Throwable $e) { $disk=$max=null; }
        $paid=array_fill(0,7,null);
        try {
            $paid=financeCommercial($guests,financeBillableInventory($db,(int)$node['id']),$rates,$stores);
            if($disk===null) $paid[2]=null;
        } catch(Throwable $e) { $failed=true; error_log('Commercial inventory unavailable on node #'.$node['id']); }
        $save->execute([$node['id'],$slot,$b['allocated_cpu'],$b['total_cpu'],$b['allocated_memory'],$b['total_memory'],$disk,$max,...$paid]);
        if ($disk===null) error_log('Allocation: disk data unavailable on node #'.$node['id']);
    } catch(Throwable $e) {
        $failed=true;
        error_log('Allocation: incomplete inventory on node #'.$node['id']);
    }
}
exit($failed?1:0);
