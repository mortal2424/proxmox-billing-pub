<?php
require_once __DIR__.'/../includes/chr_route.php';
header('Cache-Control: no-store');
http_response_code(403);
$id=filter_input(INPUT_POST,'id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$key=$_POST['key']??'';
$a=$_POST['a']??'';
$b=$_POST['b']??'';
if (!$id || !is_string($key) || !preg_match('/^[a-f0-9]{64}$/D',$key)
    || !in_array($a,['0','1','2'],true) || !in_array($b,['0','1','2'],true)) exit;
$file=chrReportFile($id);
if (!is_file($file)) exit;
require_once __DIR__.'/../includes/guest_operation_lock.php';
withGuestOperationLocks(['chr-report:'.$id],static function()use($id,$file,$key,$a,$b){
    $state=json_decode(file_get_contents($file),true);
    if (!$state || !hash_equals($state['hash'],hash('sha256',$key))) return;
    if (time()-($state['time']??0)<15) {http_response_code(429);return;}
    require_once __DIR__.'/../includes/db.php';
    $binding=chrReportAccount((new Database())->getConnection(),$id);
    if (!$binding || $binding!=$state['binding']) return;
    $state['time']=time();
    $state['ping']=[(int)$a,(int)$b];
    chrWriteState($file,$state);
    http_response_code(200);
    echo 'OK';
});
