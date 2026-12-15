<?php
session_start();
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/private_networks.php';
require_once __DIR__.'/../includes/external_network.php';
checkAuth();
$userId=(int)$_SESSION['user']['id'];
session_write_close();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$pdo=(new Database())->getConnection();
$query=$pdo->prepare("SELECT n.*,v.vm_id,v.vm_type,v.network,v.status FROM vms v JOIN proxmox_nodes n ON n.id=v.node_id
    WHERE v.id=? AND v.user_id=? AND v.status IN ('running','stopped','suspended') AND v.vm_type IN ('qemu','lxc')
    AND NOT EXISTS (SELECT 1 FROM vms other_guest WHERE other_guest.id<>v.id AND other_guest.node_id=v.node_id
        AND other_guest.vm_id=v.vm_id AND other_guest.status<>'deleted')");
$query->execute([$id?:0,$userId]);
$guest=$query->fetch(PDO::FETCH_ASSOC);
if (!$guest) { http_response_code(404); echo '{"error":"Ресурс не найден"}'; exit; }
try {
    $api=new ProxmoxApiClient($guest);
    $base='/nodes/'.rawurlencode($guest['node_name']).'/'.$guest['vm_type'].'/'.(int)$guest['vm_id'];
    $config=$api->request('GET',$base.'/config',['current'=>1]);
    if (!is_array($config) || !isset($config['digest'])) throw new RuntimeException('No guest configuration');
    $bridge=externalNetworkFields((string)($config['net0']??''))['bridge']??'';
    if (privateNetworksReady($pdo)) {
        $query=$pdo->prepare('SELECT 1 FROM private_networks WHERE node_id=? AND bridge=?');
        $query->execute([(int)$guest['id'],$bridge]);
        if ($query->fetchColumn()) { echo '{"private":true}'; exit; }
    }
    $interfaces=[];
    if ($guest['status']==='running') {
        try {
            $response=$api->request('GET',$base.($guest['vm_type']==='lxc'?'/interfaces':'/agent/network-get-interfaces'));
            if (is_array($response)) $interfaces=$response['result']??$response;
        } catch (Throwable $error) {
            // The configuration can still contain a statically assigned address.
        }
    }
    echo json_encode(externalNetworkDetails($config,$interfaces)??['error'=>'Нет данных об основном интерфейсе'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log('Could not read external network for resource '.(int)$id.' class='.get_class($error));
    http_response_code(503);
    echo '{"error":"Данные интерфейса недоступны"}';
}
