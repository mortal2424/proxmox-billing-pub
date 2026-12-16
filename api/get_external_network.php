<?php
session_start();
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/customer_network_view.php';
require_once __DIR__.'/../includes/external_network.php';
checkAuth();
$userId=(int)$_SESSION['user']['id'];
session_write_close();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$pdo=(new Database())->getConnection();
$userId=projectBind($pdo);
$pid=projectId();
$query=$pdo->prepare("SELECT n.*,v.node_id,v.vm_id,v.vm_type,v.network,v.sdn,v.status,n.cluster_id AS zone_id,z.name AS zone_name
    FROM vms v JOIN proxmox_nodes n ON n.id=v.node_id LEFT JOIN proxmox_clusters z ON z.id=n.cluster_id
    WHERE v.project_id=$pid AND v.id=? AND v.user_id=? AND v.status IN ('running','stopped','suspended') AND v.vm_type IN ('qemu','lxc')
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
    $privateBridges=[];
    if (privateNetworksReady($pdo)) {
        $query=$pdo->prepare('SELECT id,bridge,user_id,project_id FROM private_networks WHERE node_id=?');
        $query->execute([(int)$guest['node_id']]);
        $privateBridges=array_column($query->fetchAll(PDO::FETCH_ASSOC),null,'bridge');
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
    $pools=customerNetworkPoolIndex($pdo,[(int)$guest['node_id']])[$guest['node_id']]??[];
    $ports=[]; $privatePorts=[];
    foreach ($config as $slot=>$value) {
        if (!preg_match('/^net[0-9]+$/D',(string)$slot) || !is_string($value)) continue;
        $info=externalNetworkDetails($config,$interfaces,$slot);
        if (!$info) continue;
        $bridge=$info['name'];
        if (isset($privateBridges[$bridge])) {
            $network=$privateBridges[$bridge];
            if ((int)$network['project_id']===$pid && (int)$network['user_id']===$userId) $privatePorts[]=$info+['network'=>(int)$network['id'],'slot'=>$slot];
            continue;
        }
        $identity=customerExternalIdentity($pools,$guest,$bridge,$info['vlan']);
        // Additional adapters are external only if their bridge belongs to a configured pool.
        if ($slot==='net0' || $identity['mapped']) $ports[]=$identity+$info+['slot'=>$slot];
    }
    $primary=externalNetworkDetails($config,$interfaces);
    $legacy=$primary && !isset($privateBridges[$primary['name']??'']) ? $primary : ['private'=>true];
    echo json_encode($legacy+['ports'=>$ports,'privatePorts'=>$privatePorts],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log('Could not read external network for resource '.(int)$id.' class='.get_class($error));
    http_response_code(503);
    echo '{"error":"Данные интерфейса недоступны"}';
}
