<?php
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/l3vpn_guest_ip.php';
checkAuth();
$owner=(int)$_SESSION['user']['id'];
session_write_close();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    $db=(new Database())->getConnection();
    $network=(int)($_GET['network']??0);
    $guest=(int)($_GET['guest']??0);
    $owner=projectBind($db);
    projectCheckResource($db,'net',$network,$owner);
    projectCheckResource($db,'vm',$guest,$owner);
    $member=vpnIpTarget(vpnIpMembers($db,$owner,$network),$network,$guest);
    $busy=in_array($member['job_state'],['queued','running'],true);
    if ($member['status']!=='running') {
        $result=['text'=>$busy?'IP будет настроен после запуска ВМ':'Запустите ВМ для настройки IP'];
    } elseif ($busy) {
        $result=['text'=>$member['job_state']==='queued'?'В очереди на настройку IP':'Настраиваем IP…','pending'=>true];
    } else {
        $node=privateNetworkNode($db,(int)$member['node_id'],$owner);
        $live=vpnIpRead(new ProxmoxApiClient($node,5),$node,$member);
        if ($live['addresses']) {
            $result=['text'=>'IPv4 · '.implode(', ',$live['addresses'])];
        } elseif ($live['overlap']) {
            $result=['text'=>'Подсеть пересекается с другим интерфейсом ВМ'];
        } else {
            $result=['text'=>$member['job_state']==='failed'?$member['message']:'IPv4 не настроен','available'=>true];
        }
    }
} catch (Throwable $e) {
    $result=['text'=>$e instanceof DomainException?$e->getMessage():'Проверьте QEMU Guest Agent и доступность ВМ'];
}
echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
