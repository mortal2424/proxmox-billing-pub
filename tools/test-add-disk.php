<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/ProxmoxGuestApi.php';
require_once __DIR__.'/../includes/resource_usage.php';

foreach (['same','other','running','full','disabled','excluded','iso','stale','unconfirmed'] as $case) {
    $config=['digest'=>str_repeat('a',40),'scsi0'=>'ssd:vm-101-disk-0,size=40G','scsi1'=>'ssd:vm-101-cloudinit,media=cdrom'];
    $store=$case==='same'?'ssd':'data';
    $writes=0;
    $api=new ProxmoxGuestApi(function($method,$path,$params) use (&$config,$case,$store,&$writes) {
        if ($path==='/nodes/n1/storage') return [['storage'=>$store,'active'=>1,'enabled'=>$case!=='disabled',
            'content'=>$case==='iso'?'iso':'images,rootdir','avail'=>($case==='full'?3:50)*1073741824]];
        if ($path==='/nodes/n1/qemu/101/status/current') return ['status'=>$case==='running'?'running':'stopped'];
        if ($path!=='/nodes/n1/qemu/101/config') throw new LogicException('Bad endpoint');
        if ($method==='GET') return $config;
        if ($method!==($case==='running'?'POST':'PUT')||$params['digest']!==$config['digest'] || !preg_match('/^'.$store.':10,serial=HV[a-f0-9]{16}$/D',$params['scsi2']??'')) throw new LogicException('Unexpected disk write');
        if ($case==='stale') throw new RuntimeException('stale');
        $writes++;
        if ($case!=='unconfirmed') $config['scsi2']=$store.':vm-101-disk-1,size=10G';
    },'n1');
    try {
        $size=$api->createDisk(101,$config,$store,10,$case==='excluded'?['ssd']:['ssd','data']);
        if (!in_array($case,['same','other','running'],true) || $size!==50) throw new LogicException('Wrong size or false success');
    } catch (DomainException|RuntimeException $e) {
        if (in_array($case,['same','other','running'],true)) throw $e;
    }
    if ($writes!==(int)in_array($case,['same','other','running','unconfirmed'],true)) throw new LogicException('Unexpected writes');
}
$vm=['vm_type'=>'qemu','status'=>'running','disk'=>50,'tariff_disk'=>40,'tariff_price'=>720,'is_custom'=>0];
$rates=['price_per_hour_disk'=>0.01];
$cost=resourceUsageBreakdown([$vm],$rates,1)['qemu'];
if ($cost['disk']['cost']!==0.1 || $cost['bundle']['cost']!==1.0) throw new LogicException('Wrong surcharge');
$vm['status']='stopped';
$cost=resourceUsageBreakdown([$vm],$rates,1)['qemu'];
if ($cost['disk']['cost']!==0.05 || isset($cost['bundle'])) throw new LogicException('Double charge');
echo "Disk and pricing tests passed\n";
