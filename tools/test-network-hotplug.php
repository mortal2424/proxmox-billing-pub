<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/ProxmoxGuestApi.php';
foreach (['qemu','lxc'] as $type) {
    foreach (['running','stopped','pending','disabled','locked','delayed','net0'] as $case) {
        $live=$config=['digest'=>str_repeat('b',40),'net0'=>'bridge=vmbr0'];
        if ($case==='disabled') $live['hotplug']=$config['hotplug']='disk,usb';
        if ($case==='pending') $config['net3']='bridge=vmbr1';
        if ($case==='locked') $config['lock']='backup';
        $writes=0;
        $api=new ProxmoxGuestApi(function($method,$path,$params)use(&$config,&$live,$case,&$writes){
            if (str_ends_with($path,'/status/current')) return ['status'=>$case==='stopped'?'stopped':'running'];
            if ($method==='GET') return !empty($params['current'])?$live:$config;
            if ($method!=='PUT'||$params['digest']!==$config['digest']) throw new LogicException('Bad update');
            $writes++;
            if (isset($params['delete'])) {
                foreach (explode(',',$params['delete']) as $key) unset($config[$key]);
            } else {
                foreach ($params as $key=>$value) if (str_starts_with($key,'net')) $config[$key]=$value;
            }
            if ($case!=='delayed') $live=$config;
        },'n1');
        if ($type==='qemu' && $case==='net0') {
            $config['ipconfig0']=$live['ipconfig0']='ip=dhcp';
            $after=$api->removeNetwork(101,$type,'net0');
            if (isset($after['net0']) || isset($live['ipconfig0']) || $writes!==1) throw new LogicException('Last NIC or IP remained');
            $api->addNetwork(101,$type,'net0','vmbr2');
            if (!str_contains($live['net0'],'bridge=vmbr2')) throw new LogicException('Cannot restore first NIC');
            $api->addNetwork(101,$type,'net1','vmbr1');
            $api->removeNetwork(101,$type,'net0');
            if (!isset($live['net1']) || isset($live['net0'])) throw new LogicException('Wrong NIC removed');
            $api->removeNetwork(101,$type,'net1');
            if (isset($live['net1'])) throw new LogicException('Last secondary NIC remained');
            continue;
        }
        $ok=in_array($case,['running','stopped'],true)||($case==='disabled'&&$type==='lxc');
        try {
            if ($case==='net0') $api->removeNetwork(101,$type,'net0');
            $api->addNetwork(101,$type,'net1','vmbr1');
            $api->removeNetwork(101,$type,'net1');
            if (!$ok || isset($live['net1'])) throw new LogicException('Unexpected result '.$case);
        } catch (DomainException|RuntimeException|InvalidArgumentException $e) {
            if ($ok) throw $e;
        }
        if ($writes!==($ok?2:($case==='delayed'?1:0)) || $live['net0']!=='bridge=vmbr0') throw new LogicException('Unexpected write');
    }
}
echo "PASS hotplug and pending configuration checks\n";
