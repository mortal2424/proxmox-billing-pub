<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/ProxmoxGuestApi.php';

foreach (['delete','move','system','cloudinit','unknown','boot','legacy','only','foreign','protected','stale',
    'running','hot-move','hot-disabled','pending','delayed','same','excluded','full','no-confirm','wrong-size','wrong-serial'] as $case) {
    $digest=str_repeat('a',40);
    $config=['digest'=>$digest,'boot'=>'order=ide2;scsi0','scsi0'=>'ssd:vm-101-disk-0,size=40G',
        'scsi1'=>'ssd:vm-101-cloudinit,media=cdrom','scsi2'=>'ssd:vm-101-disk-1,serial=HV0123456789abcdef,size=10G'];
    $slot='scsi2';
    switch($case) {
        case 'system': $slot='scsi0';$config[$slot].=',serial=HV0123456789abcdef';break;
        case 'cloudinit': $slot='scsi1';break;
        case 'unknown': unset($config['boot']);break;
        case 'boot': $config['boot']='order=scsi0;scsi2';break;
        case 'legacy': $config['scsi2']='ssd:vm-101-disk-1,size=10G';break;
        case 'only': unset($config['scsi0']);break;
        case 'foreign': $config['scsi2']=str_replace('vm-101','vm-102',$config['scsi2']);break;
        case 'protected': $config['protection']=1;break;
        case 'stale': $digest=str_repeat('b',40);break;
    }
    if ($case==='hot-disabled') $config['hotplug']='network,usb';
    $move=in_array($case,['move','hot-move','same','excluded','full','wrong-size','wrong-serial'],true);
    $writes=0;
    $api=new ProxmoxGuestApi(function($method,$path,$params) use (&$config,$case,$move,&$writes,$digest){
        if ($method==='GET') {
            if ($path==='/nodes/n1/qemu/101/config') {
                $active=$config;
                if (!empty($params['current']) && ($case==='pending'||($case==='delayed' && $writes))) {
                    $active['scsi2']='ssd:vm-101-disk-1,serial=HV0123456789abcdef,size=10G';
                    if ($case==='pending') $active['boot']='order=scsi2';
                }
                return $active;
            }
            if ($path==='/nodes/n1/qemu/101/status/current') return ['status'=>in_array($case,['running','hot-move','hot-disabled','pending','delayed'],true)?'running':'stopped'];
            if ($path==='/nodes/n1/storage') return [['storage'=>'data','enabled'=>1,'active'=>1,'content'=>'images','avail'=>($case==='full'?4:15)*1073741824]];
            throw new LogicException('Unexpected request');
        }
        $writes++;
        if ($move) {
            if ($method!=='POST' || $path!=='/nodes/n1/qemu/101/move_disk' ||
                $params!==['disk'=>'scsi2','storage'=>'data','delete'=>1,'digest'=>$digest]) throw new LogicException('Bad move');
            $config['scsi2']=str_replace('ssd:','data:',$config['scsi2']);
            if ($case==='wrong-size') $config['scsi2']=str_replace('10G','20G',$config['scsi2']);
            if ($case==='wrong-serial') $config['scsi2']=str_replace('HV0','HV1',$config['scsi2']);
        } else {
            if ($method!==(in_array($case,['running','delayed'],true)?'POST':'PUT') || $path!=='/nodes/n1/qemu/101/config' ||
                $params!==['delete'=>'scsi2','force'=>1,'digest'=>$digest]) throw new LogicException('Bad deletion');
            if ($case!=='no-confirm') unset($config['scsi2']);
        }
    },'n1');
    try {
        $size=$api->manageExtraDisk(101,$slot,$digest,$move?'move_disk':'delete_disk',$case==='same'?'ssd':'data',
            $case==='excluded'?[]:['data'],50);
        if (!in_array($case,['delete','move','running','hot-move'],true) || $size!==($move?50:40)) throw new LogicException('False success '.$case);
    } catch (DomainException|RuntimeException $e) {
        if (in_array($case,['delete','move','running','hot-move'],true)) throw $e;
    }
    if ($writes!==(int)in_array($case,['delete','move','running','hot-move','delayed','no-confirm','wrong-size','wrong-serial'],true)) throw new LogicException('Unsafe write '.$case);
}
echo "PASS extra volume migration, removal and guards\n";
