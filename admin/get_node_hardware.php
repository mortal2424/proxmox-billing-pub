<?php
session_start();
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/ProxmoxApiClient.php';
require_once __DIR__.'/../includes/node_hardware.php';
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
if(!isAdmin()){http_response_code(403);echo json_encode(['error'=>'Доступ запрещён']);exit;}
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$id){http_response_code(400);echo json_encode(['error'=>'Укажите ноду']);exit;}
try{
    $pdo=(new Database())->getConnection();
    if(empty(currentSessionAccount($pdo)['is_admin'])){http_response_code(403);echo json_encode(['error'=>'Доступ запрещён']);exit;}
    $query=$pdo->prepare('SELECT * FROM proxmox_nodes WHERE id=?');$query->execute([$id]);$node=$query->fetch(PDO::FETCH_ASSOC);
    if(!$node){http_response_code(404);echo json_encode(['error'=>'Нода не найдена']);exit;}
    session_write_close();
    $status=(new ProxmoxApiClient($node,8))->request('GET','/nodes/'.rawurlencode($node['node_name']).'/status');
    $inventoryApi=new ProxmoxApiClient($node,3);
    $deadline=microtime(true)+10;
    $read=static function($method,$path)use($inventoryApi,$deadline){
        if(microtime(true)>$deadline)throw new RuntimeException('Capacity inventory deadline exceeded');
        return $inventoryApi->request($method,$path);
    };
    echo json_encode(nodeHardwareResourceSummary($node,$status,$read),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}catch(Throwable $error){error_log('Node hardware read failed for node '.(int)$id.': '.get_class($error));http_response_code(502);echo json_encode(['error'=>'Не удалось получить конфигурацию ноды']+(isset($node)&&is_array($node)?['capacity_check_enabled'=>!empty($node['enforce_resource_capacity'])]:[]));}
