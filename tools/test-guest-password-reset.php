<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/guest_password_reset.php';

foreach (['ok','stopped','missing','agent','refused'] as $scenario) {
    $calls=0;
    $request=static function($method,$path) use ($scenario) {
        if (str_ends_with($path,'/status/current')) return ['status'=>$scenario==='stopped'?'stopped':'running'];
        if (str_ends_with($path,'/agent/ping')) {
            if ($scenario==='agent') throw new RuntimeException();
            return [];
        }
        if (str_ends_with($path,'/config')) return ['description'=>$scenario==='missing'?'':'HomeVlad provisioning '.str_repeat('a',32)];
        throw new LogicException('Unexpected call');
    };
    $channel=static function($args) use (&$calls,$scenario) {
        $calls++;
        if ($args['mode']!=='reset'||$args['login']!=='cloud'||$args['password']!=='sample') throw new LogicException('Wrong payload');
        if ($scenario==='refused') throw new RuntimeException('denied');
    };
    try {
        applyGuestPassword($request,$channel,'test',101,'cloud','sample');
        if ($scenario!=='ok') throw new LogicException('Invalid success');
    } catch (DomainException $e) {
        if (!in_array($scenario,['stopped','agent','missing'],true)) throw $e;
    } catch (RuntimeException $e) {
        if ($scenario!=='refused') throw $e;
    }
    if ($calls !== (int)in_array($scenario,['ok','refused'],true)) throw new LogicException('Wrong call count');
}
foreach (['ok','privileged','foreign','wrong-login'] as $case) {
    $sent=false;
    $request=static function($method,$path) use ($case) {
        if ($method!=='GET' || !str_starts_with($path,'/nodes/test/lxc/114/')) throw new LogicException('Wrong LXC endpoint');
        if (str_ends_with($path,'/status/current')) return ['status'=>'running'];
        return ['unprivileged'=>$case!=='privileged','description'=>$case==='foreign'?'':'HomeVlad provisioning '.str_repeat('b',32)];
    };
    try {
        applyGuestPassword($request,static function($args) use (&$sent) {
            if ($args['type']!=='lxc' || $args['login']!=='root') throw new LogicException('Invalid LXC request');
            $sent=true;
        },'test',114,$case==='wrong-login'?'other':'root','sample','lxc');
    } catch (DomainException $e) {
        if ($case==='ok') throw $e;
    }
    if ($sent!==($case==='ok')) throw new LogicException('LXC validation failed');
}
if (guestPasswordRevision(1,'a')===guestPasswordRevision(1,'b')) throw new LogicException('Revision unchanged');
echo "Guest password tests passed\n";
