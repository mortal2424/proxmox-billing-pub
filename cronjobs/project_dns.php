<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/dns_config.php';
$db=(new Database())->getConnection();
if (!(int)$db->query("SELECT GET_LOCK('hv_dns_worker',0)")->fetchColumn()) exit;
$dir=dirname(__DIR__,2).'/.node-setup';
$target=getenv('HV_DNS_SSH')?:'root@10.178.57.26';
if (!is_readable("$dir/dns_publish") || !is_readable("$dir/dns_hosts")) exit;
// Publish a complete snapshot, including an explicitly empty selection.
[$typeCode,$typeReply]=dnsSend('{"op":"types"}');
$types=json_decode($typeReply,true);
if ($typeCode===0 && is_array($types) && array_is_list($types) && !array_diff($types,PS_DNS_TYPES,['REVERSE_PTR'])) {
    $cache=dirname(__DIR__).'/logs/dns-types.json';
    if (file_put_contents($cache.'.tmp',json_encode($types))!==false) rename($cache.'.tmp',$cache);
} else {
    error_log('DNS record types unavailable');
}
$ns=dnsList(dnsConfig($db)['nameservers']);
if (!$ns) exit;
foreach(psRows($db,"SELECT * FROM project_services WHERE state='queued' AND kind='dns' ORDER BY changed_at,id LIMIT 10") as $row){
    $state='failed';
    try{
        $domain=psDomain($row['name']);
        if (!isset(psZones($db,(int)$row['owner_id'],'dns')[$row['cluster_id']])) throw new DomainException();
        if (dnsNeedsTxt($domain)) {
            $txt=@dns_get_record('_homevlad.'.$domain.'.',DNS_TXT);
            if (!in_array(dnsProof($row),array_column($txt?:[],'txt'),true)) throw new DomainException();
        }
        [$code,$result]=dnsSend(implode(' ',[$domain,...$ns]));
        if ($code===0 && $result==='created') $state='active';
        elseif ($result==='conflict') $state='conflict';
    }catch(Throwable $e){error_log('DNS publication failed #'.(int)$row['id']);}
    $db->prepare("UPDATE project_services SET state=?,revision=revision+1 WHERE id=? AND kind='dns' AND state='queued' AND revision=?")
        ->execute([$state,$row['id'],$row['revision']]);
}
foreach(psRows($db,"SELECT j.* FROM dns_record_jobs j JOIN project_services s ON s.id=j.service_id AND s.revision=j.revision WHERE s.kind='dns' AND s.state='active' AND j.state='queued' LIMIT 15") as $job){
    try{
        $task=json_decode($job['payload'],true,16,JSON_THROW_ON_ERROR);
        [$code,$reply]=dnsSend(json_encode($task['request'],JSON_THROW_ON_ERROR));
        if($code!==0 || $reply!=='applied')throw new RuntimeException();
        $db->beginTransaction();
        $q=$db->prepare("UPDATE project_services SET details=?,revision=revision+1 WHERE id=? AND revision=? AND state='active'");
        $q->execute([json_encode($task['details'],JSON_THROW_ON_ERROR),$job['service_id'],$job['revision']]);
        if(!$q->rowCount()) throw new RuntimeException();
        $db->prepare('DELETE FROM dns_record_jobs WHERE service_id=? AND revision=?')->execute([$job['service_id'],$job['revision']]);
        $db->commit();
    } catch(Throwable $e){
        if($db->inTransaction())$db->rollBack();
        $db->prepare("UPDATE dns_record_jobs SET state='error' WHERE service_id=? AND revision=?")->execute([$job['service_id'],$job['revision']]);
    }
}
function dnsSend(string $input): array
{
    global $dir,$target;
    $proc=proc_open(['/usr/bin/timeout','60','/usr/bin/ssh','-T','-o','BatchMode=yes','-o','IdentitiesOnly=yes','-o','ConnectTimeout=7','-o','StrictHostKeyChecking=yes','-o',"UserKnownHostsFile=$dir/dns_hosts",'-i',"$dir/dns_publish",$target],
        [['pipe','r'],['pipe','w'],['file','/dev/null','a']],$pipes);
    if(!is_resource($proc)) throw new RuntimeException();
    fwrite($pipes[0],$input."\n");
    fclose($pipes[0]);
    $result=trim(stream_get_contents($pipes[1]));
    fclose($pipes[1]);
    $code=proc_close($proc);
    return [$code,$result];
}
require_once __DIR__.'/../includes/dns_guest_sync.php';
dnsReconcile($db,$ns);

// Diagnostics must not hold up the next round of DNS publication.
$db->query("SELECT RELEASE_LOCK('hv_dns_worker')");
try {
    require_once __DIR__.'/../includes/reverse_dns_monitor.php';
    hvReverseRun($db);
} catch(Throwable $e) {
    error_log('Reverse DNS monitor: '.get_class($e).' '.$e->getMessage());
}
