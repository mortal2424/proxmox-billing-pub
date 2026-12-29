<?php
declare(strict_types=1);
require_once __DIR__.'/dns_config.php';

function vaultZones(PDO $db,int $owner,int $project): array
{
    $available=psZones($db,$owner,'dns');
    $rows=psRows($db,"SELECT id,name,cluster_id FROM project_services WHERE owner_id=? AND project_id=? AND kind='dns' AND state='active'",[$owner,$project]);
    return array_column(array_filter($rows,fn($r)=>isset($available[$r['cluster_id']]) && !dnsInternal($r['name'])),null,'id');
}

function vaultOrder(PDO $db,int $actor,int $project,array $input): int
{
    $db->beginTransaction();
    try {
        $scope=projectResolve($db,$actor,$project,true);
        $owner=(int)$scope['owner_id'];
        $region=(int)($input['zone']??0);
        if (!isset(psZones($db,$owner,'secrets')[$region])) throw new DomainException('Хранилище недоступно в зоне.');
        $name=trim($input['name']??'');
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{1,62}$/D',$name)) throw new DomainException('Проверьте название секрета.');
        $type=$input['secret_type']??'';
        if (!in_array($type,['acme','sshgen'],true)) throw new DomainException('Выберите тип ключа.');
        $meta=['type'=>$type,'actor'=>$actor,'next'=>time()];
        if ($type==='acme') {
            if (empty($input['agree'])) throw new DomainException('Подтвердите условия выпуска сертификата.');
            $dns=vaultZones($db,$owner,$project)[(int)($input['dns_id']??0)]??throw new DomainException('Выберите активную публичную зону проекта.');
            $prefix=strtolower(trim($input['prefix']??''));
            $domain=psDomain(($prefix===''?'':$prefix.'.').$dns['name']);
            if (strlen($domain)>178 || str_contains($prefix,'*')) throw new DomainException('Проверьте имя домена.');
            $meta+=['dns'=>(int)$dns['id'],'zone'=>$dns['name'],'domain'=>$domain,'wildcard'=>!empty($input['wildcard']),'agreed'=>time()];
        }
        psRows($db,'SELECT id FROM users WHERE id=? FOR UPDATE',[$owner]);
        $existing=psRows($db,"SELECT state,details FROM project_services WHERE owner_id=? AND project_id=? AND kind='secrets' FOR UPDATE",[$owner,$project]);
        if (count($existing)>=64) throw new DomainException('Лимит — 64 секрета на проект.');
        foreach ($existing as $item) {
            $d=json_decode($item['details'],true);
            if ($type==='acme' && $item['state']!=='revoked' && ($d['domain']??null)===$domain && ($d['wildcard']??false)===$meta['wildcard'])
                throw new DomainException('Для этих имён уже есть сертификат или заявка.');
        }
        $db->prepare("INSERT INTO project_services(owner_id,project_id,cluster_id,kind,name,state,details) VALUES(?,?,?,'secrets',?,'queued',?)")
            ->execute([$owner,$project,$region,$name,json_encode($meta,JSON_THROW_ON_ERROR)]);
        $id=(int)$db->lastInsertId();
        projectEvent($db,$actor,$project,'vault_order',['id'=>$id,'type'=>$type]);
        $db->commit();
        return $id;
    } catch(Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        if ($e instanceof PDOException && $e->getCode()==='23000') throw new DomainException('Название уже занято.');
        throw $e;
    }
}

function vaultCertificates(PDO $db,int $owner,int $project): array
{
    $out=[];
    foreach(psRows($db,"SELECT id,name,details,revision FROM project_services WHERE owner_id=? AND project_id=? AND kind='secrets' AND state='active'",[$owner,$project]) as $row){
        $d=json_decode($row['details'],true);
        if (($d['type']??'')==='acme' && $d['expires']>time())
            $out[$row['id']]=['domain'=>$d['domain'],'wildcard'=>$d['wildcard'],'expires'=>$d['expires'],'revision'=>$row['revision']];
    }
    return $out;
}

function vaultTls(PDO $db,int $owner,int $project,int $id): array
{
    $row=psRows($db,"SELECT s.*,v.sealed FROM project_services s JOIN project_secret_versions v ON v.service_id=s.id AND v.revision=s.revision
        WHERE s.id=? AND s.owner_id=? AND s.project_id=? AND s.kind='secrets' AND s.state='active'",[$id,$owner,$project])[0]??null;
    $d=json_decode($row['details']??'{}',true);
    if (($d['type']??'')!=='acme' || $d['expires']<=time()) throw new DomainException('Для HTTPS нужен действующий сертификат проекта.');
    return ['pem'=>psSecret($row,(int)$row['revision'],$row['sealed'],true),'revision'=>(int)$row['revision']];
}
