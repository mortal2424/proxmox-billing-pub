<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/vault.php';
require_once __DIR__.'/../includes/dns_checks.php';

function vaultAgent(array $request): array
{
    $p=proc_open(['/usr/bin/python3','-I',__DIR__.'/vault_agent.py'],[['pipe','r'],['pipe','w'],['pipe','w']],$io);
    if (!is_resource($p)) throw new RuntimeException('agent');
    fwrite($io[0],json_encode($request,JSON_THROW_ON_ERROR));
    fclose($io[0]);
    $output=stream_get_contents($io[1],32768);
    $error=trim(stream_get_contents($io[2],1024));
    fclose($io[1]); fclose($io[2]);
    $status=proc_close($p);
    if ($error!=='' && preg_match('/^[A-Za-z ]{1,64}$/D',$error)) error_log('vault worker '.$error);
    if ($status!==0) throw new RuntimeException('agent');
    return json_decode($output,true,16,JSON_THROW_ON_ERROR);
}

function vaultWork(PDO $db,array $row): void
{
    $d=json_decode($row['details'],true,16,JSON_THROW_ON_ERROR);
    $owner=(int)$row['owner_id'];
    $project=(int)$row['project_id'];
    $actor=$row['state']==='active'?$owner:(int)$d['actor'];
    $id=(int)$row['id'];
    $version=$row['state']==='active'?(int)$row['revision']+1:1;
    $step='access';
    try {
        nodeCredentialKey();
        if (!psRows($db,'SELECT id FROM users WHERE id=? AND is_active=1',[$actor]) ||
            (int)projectResolve($db,$actor,$project,true)['owner_id']!==$owner ||
            !isset(psZones($db,$owner,'secrets')[$row['cluster_id']])) throw new DomainException();
        if ($d['type']==='acme') {
            $step='dns';
            $dns=vaultZones($db,$owner,$project)[$d['dns']]??null;
            if (!$dns || $dns['name']!==$d['zone'] || empty($d['agreed'])) throw new DomainException();
            $check=hvDnsDelegation($d['zone'],dnsList(dnsConfig($db)['nameservers']),microtime(true)+12);
            if ($check[0]!=='ok') throw new DomainException();
            $step='acme';
            $result=vaultAgent(['op'=>'issue','staging'=>false,'domain'=>$d['domain'],'zone'=>$d['zone'],'wildcard'=>$d['wildcard']]);
            $pem=$result['value'];
            $cert=openssl_x509_parse($pem);
            if (!$cert || $cert['validTo_time_t']<=time() || !openssl_x509_check_private_key($pem,$pem)) throw new RuntimeException();
            $d['expires']=$cert['validTo_time_t'];
            $d['issuer']=$cert['issuer']['CN']??"Let's Encrypt";
            $d['next']=$d['expires']-min(30*86400,(int)(($d['expires']-$cert['validFrom_time_t'])/3));
        } else {
            $step='ssh';
            $result=vaultAgent(['op'=>'ssh']);
            $d['public']=$result['public'];
            unset($d['next']);
        }
        $step='store';
        $sealed=psSecret($row,$version,$result['value']);
        unset($result,$pem,$d['error'],$d['attempt']);
        $db->beginTransaction();
        $save=$db->prepare("UPDATE project_services SET state='active',revision=?,details=? WHERE id=? AND state=? AND revision=? AND details=?");
        $save->execute([$version,json_encode($d,JSON_THROW_ON_ERROR),$id,$row['state'],$row['revision'],$row['details']]);
        if (!$save->rowCount()) throw new RuntimeException();
        $db->prepare('INSERT INTO project_secret_versions(service_id,revision,sealed,actor_id) VALUES(?,?,?,?)')->execute([$id,$version,$sealed,$actor]);
        projectEvent($db,$actor,$project,'vault_issued',['id'=>$id,'version'=>$version]);
        $db->commit();
    } catch(Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log("vault #$id $step ".get_class($e));
        $d=json_decode($row['details'],true);
        $d['error']=$step;
        $d['attempt']=($d['attempt']??0)+1;
        $d['next']=time()+min(43200,900*(2**min(6,$d['attempt']-1)));
        $db->prepare("UPDATE project_services SET details=?,state=IF(state='active','active','failed') WHERE id=? AND state=? AND revision=? AND details=?")
            ->execute([json_encode($d),$id,$row['state'],$row['revision'],$row['details']]);
    }
}

$db=(new Database())->getConnection();
if (!(int)$db->query("SELECT GET_LOCK('hv_vault_worker',0)")->fetchColumn()) exit;
$db->exec('SET SESSION wait_timeout=GREATEST(@@session.wait_timeout,1200)');
if (is_file(dirname(__DIR__,2).'/.node-setup/acme-cleanup.json')) vaultAgent(['op'=>'cleanup']);
$jobs=psRows($db,"SELECT * FROM project_services WHERE kind='secrets' AND state IN ('active','failed','queued')
    AND JSON_UNQUOTE(JSON_EXTRACT(details,'$.type')) IN ('acme','sshgen')
    AND CAST(JSON_EXTRACT(details,'$.next') AS UNSIGNED)<=UNIX_TIMESTAMP() ORDER BY changed_at,id LIMIT 4");
foreach ($jobs as $job) vaultWork($db,$job);
