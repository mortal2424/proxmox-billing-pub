<?php
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/finance.php';
if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); exit; }
try {
    $event=json_decode(file_get_contents('php://input',false,null,0,65536),true,16);
    if (!in_array($event['event']??'',['payment.succeeded','payment.canceled'],true)) exit;
    $id=$event['object']['metadata']['order']??null;
    if (!is_string($id) || !preg_match('/^[0-9a-f]{32}$/D',$id)) exit;
    $db=(new Database())->getConnection();
    $order=financeOrder($db,$id);
    if (!$order || !$order['remote_id'] || $order['remote_id']!==($event['object']['id']??null)) exit;
    financeSync($db,$order);
} catch(Throwable $e) { http_response_code(503); }
