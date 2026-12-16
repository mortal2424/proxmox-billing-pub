<?php
session_start();
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/private_network_services.php';
checkAuth();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$id=filter_input(INPUT_POST,'id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if (!$id || empty($_SESSION['route_csrf']) || !is_string($_POST['csrf']??null)
    || !hash_equals($_SESSION['route_csrf'],$_POST['csrf'])) {
    http_response_code(403); echo '{}'; exit;
}
$owner=(int)$_SESSION['user']['id'];
session_write_close();
try {
    $pdo=(new Database())->getConnection();
    $owner=projectBind($pdo,($_POST['action']??'')==='enroll');
    $pid=projectId();
    require_once __DIR__.'/../includes/guest_install_image.php';
    $image=guestInstallImageColumn($pdo)?'v.installation_image':"''";
    $q=$pdo->prepare("SELECT v.node_id,v.vm_id,v.vm_type,$image AS image FROM vms v JOIN users u ON u.id=v.user_id
        WHERE v.project_id=$pid AND v.id=? AND v.user_id=? AND u.is_active=1 AND v.vm_type IN ('qemu','lxc') AND v.status='running'");
    $q->execute([$id,$owner]);
    $vm=$q->fetch(PDO::FETCH_ASSOC);
    if (!$vm) { http_response_code(404); echo '{}'; exit; }
    if ($vm['vm_type']==='qemu' && preg_match('/homevlad-mikrotik-chr-|^MikroTik CHR/i',$vm['image']??'')) {
        require_once __DIR__.'/../includes/chr_route.php';
        $reply=($_POST['action']??'')==='enroll'
            ? ['command'=>chrEnroll($pdo,$id,$owner,$_SERVER['SERVER_NAME'])]
            : chrRouteStatus($pdo,$id,$owner);
        echo json_encode($reply,JSON_THROW_ON_ERROR);
        exit;
    }
    $key=hash('sha256',implode(':',[$owner,$id,$vm['node_id'],$vm['vm_id']]));
    $dir=dirname(__DIR__,2).'/private/runtime';
    $cache=$dir.'/route-'.$key.'.json';
    $reply=withGuestOperationLocks(['route-check:'.$key],static function() use ($cache,$owner,$id,$dir) {
        if (is_file($cache) && filemtime($cache)>time()-30) {
            $cached=json_decode(file_get_contents($cache),true);
            if (is_array($cached)) return $cached;
        }
        $socket=getenv('HOMEVLAD_NETWORK_SOCKET')?:$dir.'/network.sock';
        $stream=@stream_socket_client('unix://'.$socket,$errno,$error,3);
        if (!$stream) throw new RuntimeException('Worker unavailable');
        try {
            stream_set_timeout($stream,35);
            fwrite($stream,json_encode(['action'=>'probe','owner'=>$owner,'id'=>$id],JSON_THROW_ON_ERROR)."\n");
            $result=json_decode((string)fgets($stream,2048),true,8,JSON_THROW_ON_ERROR);
        } finally { fclose($stream); }
        if (!isset($result['samples']) && !isset($result['reason'])) throw new RuntimeException('No results');
        file_put_contents($cache,json_encode($result,JSON_THROW_ON_ERROR),LOCK_EX);
        return $result;
    });
    echo json_encode($reply,JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    error_log('Route check unavailable guest='.$id.' class='.get_class($e));
    http_response_code(503);
    echo '{}';
}
