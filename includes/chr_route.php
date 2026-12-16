<?php
// One report-only credential per registered router. Never store the RouterOS password.
function chrReportFile(int $id): string
{
    return dirname(__DIR__,2).'/private/runtime/chr-route-'.$id.'.json';
}

function chrReportAccount(PDO $db,int $id): ?array
{
    $q=$db->prepare("SELECT v.user_id,v.vm_id,v.node_id FROM vms v JOIN users u ON u.id=v.user_id
        WHERE v.id=? AND u.is_active=1 AND v.vm_type='qemu' AND v.status='running'
        AND (v.installation_image LIKE '%homevlad-mikrotik-chr-%' OR v.installation_image LIKE 'MikroTik CHR%')");
    $q->execute([$id]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

function chrRouteStatus(PDO $db,int $id,int $owner): array
{
    $binding=chrReportAccount($db,$id);
    if (!$binding || (int)$binding['user_id']!==$owner) throw new DomainException('Unavailable');
    $file=chrReportFile($id);
    if (!is_file($file)) return ['reason'=>'not_configured'];
    $state=json_decode(file_get_contents($file),true);
    if (($state['binding']??null)!=$binding) return ['reason'=>'not_configured'];
    $time=(int)($state['time']??0);
    if (!$time || time()-$time>150) return ['reason'=>'stale','time'=>$time];
    return ['time'=>$time,'ping'=>$state['ping']];
}

function chrWriteState(string $file,array $state): void
{
    $tmp=tempnam(dirname($file),'chr-');
    if (!$tmp || file_put_contents($tmp,json_encode($state,JSON_THROW_ON_ERROR))===false || !rename($tmp,$file)) {
        throw new RuntimeException('Cannot save router status');
    }
}

function chrEnroll(PDO $pdo,int $id,int $owner,string $host): string
{
    if (!filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)) throw new DomainException('Invalid host');
    $binding=chrReportAccount($pdo,$id);
    if (!$binding || (int)$binding['user_id']!==$owner) throw new DomainException('Unavailable');
    $key=bin2hex(random_bytes(32));
    withGuestOperationLocks(['chr-report:'.$id],static function()use($id,$binding,$key){
        chrWriteState(chrReportFile($id),['binding'=>$binding,'hash'=>hash('sha256',$key)]);
    });
    return '/system scheduler add name=HomeVlad-Internet interval=1m policy=read,test on-event={'
        .':local a [/ping address=1.1.1.1 count=2]; :local b [/ping address=8.8.8.8 count=2]; '
        .'/tool fetch url="https://'.$host.'/api/chr_report.php" http-method=post http-max-redirect-count=0 '
        .'check-certificate=yes-without-crl output=none http-header-field="Content-Type:application/x-www-form-urlencoded" http-data=("id='.$id.'&key='.$key.'&a=".$a."&b=".$b)}';
}
