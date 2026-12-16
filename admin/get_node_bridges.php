<?php
session_start();
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/node_admin_guard.php';
require_once __DIR__.'/../includes/ProxmoxApiClient.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
$pdo=(new Database())->getConnection();requireNodeAdministrator($pdo);
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$id){http_response_code(400);echo json_encode(['error'=>'Укажите ноду']);exit;}
$q=$pdo->prepare('SELECT * FROM proxmox_nodes WHERE id=?');$q->execute([$id]);$node=$q->fetch(PDO::FETCH_ASSOC);
if(!$node){http_response_code(404);echo json_encode(['error'=>'Нода не найдена']);exit;}
session_write_close();
try{
 $rows=(new ProxmoxApiClient($node,10))->request('GET','/nodes/'.rawurlencode($node['node_name']).'/network',['type'=>'bridge']);$bridges=[];
 foreach($rows as$row){if(($row['type']??'')!=='bridge')continue;$name=(string)$row['iface'];$allowed=preg_match('/^vmbr[0-9]+$/D',$name)&&strlen($name)<=10&&!str_starts_with(trim((string)($row['comments']??'')),'HomeVlad private');
  $bridges[]=['name'=>$name,'ports'=>(string)($row['bridge_ports']??''),'active'=>!empty($row['active']),'allowed'=>(bool)$allowed];}
 usort($bridges,fn($a,$b)=>strnatcmp($a['name'],$b['name']));echo json_encode(['bridges'=>$bridges],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
}catch(Throwable $e){error_log('Node bridge inventory failed node='.$id.' class='.get_class($e));http_response_code(502);echo json_encode(['error'=>'Не удалось получить мосты Proxmox. Проверьте доступ API']);}
