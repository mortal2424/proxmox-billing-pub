<?php
declare(strict_types=1);
require_once __DIR__.'/yandex_vault.php';
require_once __DIR__.'/node_setup.php';

const YV_PART=16777216;
function yvInventory(PDO $db): array
{
    $files=[];
    foreach (['haproxy','pgsql','mysql','storage'] as $family) foreach (imageVersions($family) as $version=>$hash) {
        $file=repositoryArchive($family,$version);
        $files[basename($file)]=['file'=>$file,'sha'=>$hash,'bytes'=>filesize($file)];
    }
    foreach (json_decode(file_get_contents(__DIR__.'/../install/cloud-init/windows-references.json'),true,8,JSON_THROW_ON_ERROR) as $year=>$item) {
        $file=dirname(imageRepository())."/windows/win$year-base-v1/windows-server-$year.qcow2";
        $files[basename($file)]=['file'=>$file,'sha'=>$item['sha256'],'bytes'=>$item['bytes']];
    }
    foreach ($files as $item) {
        if (!is_file($item['file']) || is_link($item['file']) || !$item['bytes'] || filesize($item['file'])!==$item['bytes'])
            throw new RuntimeException('NAS file unavailable');
    }
    $rows=$db->query("SELECT i.id,i.node_id,i.vmid,i.marker,i.address,i.spec,p.bridge,s.backups FROM managed_instances i
        JOIN private_networks p ON p.id=i.network_id AND p.project_id=i.project_id AND p.user_id=i.user_id
        JOIN managed_db_stats s ON s.instance_id=i.id WHERE s.backups IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC);
    $archives=[];
    foreach ($rows as $vm) foreach (json_decode($vm['backups'],true,16,JSON_THROW_ON_ERROR) as $name=>$refs) foreach ($refs as $ref) {
        if (!preg_match('/^[a-z][a-z0-9_]{0,31}-[0-9]{10}-[0-9a-f]{8}$/D',$ref)) throw new RuntimeException('Backup name');
        $archives['db-'.$vm['marker'].'-'.$ref.'.hvb']=['vm'=>$vm,'database'=>$name,'ref'=>$ref];
    }
    return $archives+$files;
}

function yvArchive(PDO $db,array $item)
{
    $vm=$item['vm'];
    $q=$db->prepare('SELECT * FROM proxmox_nodes WHERE id=?');
    $q->execute([$vm['node_id']]);
    $node=$q->fetch(PDO::FETCH_ASSOC);
    $cmd=nodeSetupCommand($node,nodeSetupPaths());
    $cmd[count($cmd)-1]='homevlad-db '.$node['node_name'].' '.(int)$vm['vmid'];
    $data=['operation'=>'export','marker'=>$vm['marker'],'bridge'=>$vm['bridge'],'address'=>$vm['address'],
        'engine'=>json_decode($vm['spec'],true)['engine'],'database'=>$item['database'],'ref'=>$item['ref'],
        'archive_key'=>hash_hmac('sha256','homevlad-db-v1:'.$vm['marker'],nodeCredentialKey())];
    $stream=tmpfile();
    $p=proc_open(array_merge(['/usr/bin/timeout','180'],$cmd),[['pipe','r'],$stream,['file','/dev/null','a']],$pipes);
    if (!is_resource($p)) throw new RuntimeException('Export channel');
    fwrite($pipes[0],json_encode($data,JSON_THROW_ON_ERROR));
    fclose($pipes[0]);
    $size=fstat($stream)['size'];
    if (proc_close($p)!==0 || ($size=fstat($stream)['size'])<29 || $size>67108892) throw new RuntimeException('Export failure');
    rewind($stream);
    return $stream;
}

function yvActive(array $config): void
{
    $current=yvLoad();
    if (empty($current['enabled']) || $current['generation']!==$config['generation']) throw new DomainException('Копирование приостановлено.');
}

function yvStatus(array $state,string $message): void
{
    yvWrite('status.json',json_encode(['message'=>$message,'updated'=>date('Y-m-d H:i:s')]+$state,JSON_THROW_ON_ERROR));
}

function yvStorePart(array $cfg,string $path,string $plain,bool $readBack=false): void
{
    for ($attempt=0; ; $attempt++) {
        try {
            yvStorePartOnce($cfg,$path,$plain,$readBack);
            return;
        } catch (RuntimeException $e) {
            // Re-read metadata after a timeout or conflict. Never overwrite an existing part.
            if ($attempt>=2 || !in_array($e->getCode(),[6,7,18,28,35,52,55,56,404,408,409,423,429,500,502,503,504],true)) throw $e;
            sleep($attempt===0?3:12);
            yvActive($cfg);
        }
    }
}

function yvStorePartOnce(array $cfg,string $path,string $plain,bool $readBack): void
{
    $key=hex2bin($cfg['key']);
    $token=$cfg['token'];
    [$code,$meta]=yvApi($token,'GET','/',$path,['fields'=>'sha256,size,type'],[200,404]);
    if ($code===404) {
        $cipher=yvSeal($key,$path,$plain);
        yvPut($token,$path,$cipher);
        [, $meta]=yvApi($token,'GET','/',$path,['fields'=>'sha256,size,type']);
        if (!empty($meta['sha256']) && hash_equals(hash('sha256',$cipher),$meta['sha256']) && !$readBack) return;
        unset($cipher);
    }
    if (!hash_equals(hash('sha256',$plain),hash('sha256',yvOpen($key,$path,yvGet($token,$path))))) throw new RuntimeException('Remote validation failed');
}

function yvBackup(PDO $db,array $cfg): void
{
    $key=hex2bin($cfg['key']);
    $token=$cfg['token'];
    $files=yvInventory($db);
    $state=['total'=>array_sum(array_column($files,'bytes')),'bytes'=>0,'verified'=>0,'count'=>count($files),'errors'=>0];
    yvStatus($state,'Проверяем доступ к папке приложения');
    yvConnect($token);
    foreach ($files as $name=>$item) {
        yvActive($cfg);
        $stream=null;
        $state['file']=isset($item['vm'])?'Копия БД №'.(int)$item['vm']['id']:$name;
        yvStatus($state,'Проверяем копию');
        try {
            $id=hash_hmac('sha256',$name.'|'.($item['sha']??''),$key);
            $index=$id.'.hvm';
            [$code]=yvApi($token,'GET','/',$index,['fields'=>'type'],[200,404]);
            if ($code===200) {
                $info=json_decode(yvOpen($key,$index,yvGet($token,$index)),true,12,JSON_THROW_ON_ERROR);
                if ($info['name']!==$name || (isset($item['sha']) && $info['sha']!==$item['sha'])) throw new RuntimeException('Manifest mismatch');
                $state['bytes']+=$item['bytes']??0;
                $state['verified']++;
                continue;
            }
            $stream=isset($item['vm']) ? yvArchive($db,$item) : fopen($item['file'],'rb');
            $size=fstat($stream)['size'];
            if (!isset($item['bytes'])) $state['total']+=$size;
            yvApi($token,'PUT','/',$id,[],[201,409]);
            $ctx=hash_init('sha256');
            $offset=0;
            for ($part=0;$offset<$size;$part++) {
                yvActive($cfg);
                $chunk=stream_get_contents($stream,min($size-$offset,YV_PART));
                if ($chunk===false || $chunk==='') throw new RuntimeException('Incomplete archive');
                hash_update($ctx,$chunk);
                yvStorePart($cfg,$id.'/'.$part.'.hvp',$chunk,$part===0);
                $offset+=strlen($chunk);
                $state['bytes']+=strlen($chunk);
                unset($chunk);
                yvStatus($state,'Копирование и проверка частей');
            }
            $sha=hash_final($ctx);
            if (isset($item['sha']) && !hash_equals($item['sha'],$sha)) throw new RuntimeException('NAS checksum mismatch');
            yvStorePart($cfg,$index,json_encode(['version'=>1,'name'=>$name,'size'=>$size,'parts'=>$part,'sha'=>$sha],JSON_THROW_ON_ERROR),true);
            $state['verified']++;
        } catch(Throwable $e) {
            if ($e instanceof DomainException) throw $e;
            $state['errors']++;
            error_log('Yandex backup '.get_class($e).' HTTP '.(int)$e->getCode().' at '.basename($e->getFile()).':'.$e->getLine());
        } finally {
            if (is_resource($stream)) fclose($stream);
        }
    }
    unset($state['file']);
    yvStatus($state,'Подтверждено копий '.$state['verified'].' из '.$state['count'].'. Ошибок '.$state['errors'].'.');
    yvWrite('next',(string)(time()+($state['errors']?3600:86400)));
}
