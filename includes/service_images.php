<?php
declare(strict_types=1);
require_once __DIR__.'/service_image_upload.php';
require_once __DIR__.'/node_services.php';
require_once __DIR__.'/service_image_repository.php';

function imageVersions(string $family='haproxy'): array
{
    $versions=json_decode(file_get_contents(__DIR__.'/../install/cloud-init/service-images.json'),true,16,JSON_THROW_ON_ERROR);
    if ($family==='storage') $versions=json_decode(file_get_contents(__DIR__.'/../install/cloud-init/storage-images.json'),true,16,JSON_THROW_ON_ERROR);
    elseif ($family!=='haproxy') $versions=json_decode(file_get_contents(__DIR__.'/../install/cloud-init/database-images.json'),true,16,JSON_THROW_ON_ERROR)[$family]??throw new DomainException('Неизвестная СУБД.');
    foreach ($versions as $version=>$hash) {
        if (!preg_match('/^v[1-9][0-9]{0,6}$/D',$version) || !preg_match('/^[0-9a-f]{64}$/D',$hash)) throw new RuntimeException('Invalid image catalog');
    }
    if (!$versions) throw new RuntimeException('Empty image catalog');
    foreach (glob(imageStore(false,$family).'/*.sha256') ?: [] as $path) {
        $v=imageVersionId(basename($path,'.sha256'));
        $digest=trim(file_get_contents($path));
        if (!isset($versions[$v]) && preg_match('/^[a-f0-9]{64}$/D',$digest)) $versions[$v]=$digest;
    }
    krsort($versions,SORT_NATURAL);
    return $versions;
}

const IMAGE_STATES=['stable'=>'Стабильная','testing'=>'Тестовая','deprecated'=>'Устаревшая'];

function imagePolicy(array $versions,string $family='haproxy'): array
{
    $file=imageStore(false,$family).'/policy.json';
    $saved=is_file($file)?json_decode(file_get_contents($file),true,16,JSON_THROW_ON_ERROR):[];
    $states=[];
    foreach ($versions as $version=>$hash) {
        $state=$saved['states'][$version]??($version==='v1'?'stable':'testing');
        $states[$version]=isset(IMAGE_STATES[$state])?$state:'testing';
    }
    $default=$saved['default']??'v1';
    if (($states[$default]??null)!=='stable') $default=array_search('stable',$states,true) ?: '';
    return ['default'=>$default,'states'=>$states];
}

function saveImagePolicy(array $states,string $default,string $revision,string $family='haproxy'): void
{
    $dir=imageStore(true,$family);
    $lock=imageUploadLock($dir);
    $versions=imageVersions($family);
    if (!hash_equals(hash('sha256',json_encode(imagePolicy($versions,$family))),$revision))
        throw new DomainException('Каталог изменился. Обновите страницу и повторите выбор.');
    $valid=[];
    foreach ($versions as $version=>$hash) {
        $state=$states[$version]??null;
        if (!is_string($state) || !isset(IMAGE_STATES[$state])) throw new DomainException('Укажите статус каждой версии.');
        $valid[$version]=$state;
    }
    if (($valid[$default]??null)!=='stable') throw new DomainException('Для новых нод выберите стабильную версию.');
    $data=json_encode(['default'=>$default,'states'=>$valid],JSON_THROW_ON_ERROR);
    if (file_put_contents("$dir/policy.tmp",$data)!==strlen($data) || !rename("$dir/policy.tmp","$dir/policy.json"))
        throw new RuntimeException('Image policy write failed');
}

function queueServiceImage(PDO $db,int $id,?string $version=null,string $family='haproxy'): void
{
    if ($family==='storage') {
        $profile=nodeProfileRow($db,$id);
        if ($profile['setup_state']!=='ready') throw new DomainException('Сначала подготовьте ноду.');
        if(serviceRows($db,"SELECT 1 FROM node_service_cleanup WHERE node_id=? AND family IN ('shares','objects')",[$id]))
            throw new DomainException('Дождитесь завершения очистки хранилищ.');
    } else nodeRequireFamily($db,$id,$family);
    $versions=imageVersions($family);
    if ($family!=='haproxy') {
        if ($version===null) {
            $q=$db->prepare('SELECT desired FROM database_image_jobs WHERE node_id=? AND engine=?');
            $q->execute([$id,$family]);
            $version=$q->fetchColumn() ?: imagePolicy($versions,$family)['default'];
        }
        if (!isset($versions[$version])) throw new DomainException('Выберите опубликованную версию.');
        $db->prepare("INSERT INTO database_image_jobs(node_id,engine,desired,state) VALUES(?,?,?,'queued')
            ON DUPLICATE KEY UPDATE desired=VALUES(desired),state='queued',changed=NOW()")->execute([$id,$family,$version]);
        return;
    }
    if ($version===null) {
        $q=$db->prepare('SELECT desired FROM service_image_jobs WHERE node_id=?');
        $q->execute([$id]);
        $version=$q->fetchColumn() ?: imagePolicy($versions,$family)['default'];
    }
    if (!isset($versions[$version])) throw new DomainException('Выберите версию из каталога.');
    $db->prepare("INSERT INTO service_image_jobs(node_id,desired,state) VALUES(?,?,'queued')
        ON DUPLICATE KEY UPDATE desired=VALUES(desired),state='queued',changed=NOW()")->execute([$id,$version]);
}

function installServiceImage(PDO $db,array $job): void
{
    $family=$job['engine']??'haproxy';
    $id=(int)$job['node_id'];
    if ($family==='storage') {
        $profile=nodeProfileRow($db,$id);
        if ($profile['setup_state']!=='ready') throw new DomainException('Сначала подготовьте ноду.');
        if(serviceRows($db,"SELECT 1 FROM node_service_cleanup WHERE node_id=? AND family IN ('shares','objects')",[$id]))
            throw new DomainException('Дождитесь завершения очистки хранилищ.');
    } else nodeRequireFamily($db,$id,$family);
    $version=$job['desired'];
    $hash=imageVersions($family)[$version]??throw new RuntimeException('Unknown image');
    $node=instanceOne($db,'SELECT * FROM proxmox_nodes WHERE id=?',[$id]);
    $paths=nodeSetupPaths();
    $custom=is_file(imageStore(false,$family).'/'.$version.'.sha256');
    $file=imageRepositoryConfigured()?repositoryArchive($family,$version):localImageArchive($family,$version);
    if (!is_file($file)||is_link($file)||!hash_equals($hash,hash_file('sha256',$file))) throw new RuntimeException('Image checksum');
    $cmd=nodeSetupCommand($node,$paths);
    $cmd[count($cmd)-1]='homevlad-image '.$node['node_name'].' '.($family==='haproxy'?'':$family.'-').$version.($custom||$family!=='haproxy'?'-'.$hash:'');
    $proc=proc_open(array_merge(['/usr/bin/timeout','1200'], $cmd),[['file',$file,'r'],['pipe','w'],['file','/dev/null','a']],$pipes);
    if (!is_resource($proc)) throw new RuntimeException('Transport');
    $vmid=trim(stream_get_contents($pipes[1],32));
    fclose($pipes[1]);
    if (proc_close($proc)!==0 || !preg_match('/^[1-9][0-9]{2,8}$/D',$vmid)) throw new RuntimeException('Node installation');
    $base='/nodes/'.rawurlencode($node['node_name']).'/qemu/'.$vmid;
    $api=new ProxmoxApiClient($node,25);
    $cfg=$api->request('GET',$base.'/config');
    if ($family==='haproxy') lbTemplate($cfg);
    elseif ($family==='storage') storageTemplateGuard($cfg,$version);
    else ManagedDatabase::checkTemplate($cfg,$family,$version);
    if ($cfg['name']!==(match($family){'haproxy'=>'hv-haproxy-template-','storage'=>'hv-storage-template-',default=>'hv-db-'.$family.'-'}).$version || ($api->request('GET',$base.'/status/current')['status']??'')!=='stopped') throw new RuntimeException('Template validation');
    $db->beginTransaction();
    try {
        $current=instanceOne($db,'SELECT * FROM proxmox_nodes WHERE id=? FOR UPDATE',[$id]);
        foreach (['hostname','node_name','api_port','ssh_port','username'] as $key) if ($node[$key]!==$current[$key]) throw new RuntimeException('Node changed');
        if ($family!=='haproxy') {
            $q=$db->prepare("UPDATE database_image_jobs SET installed=?,installed_vmid=?,state='ready' WHERE node_id=? AND engine=? AND desired=? AND state='running'");
            $q->execute([$version,$vmid,$id,$family,$version]);
            if ($q->rowCount()===1 && $family!=='storage') {
                $db->prepare('INSERT INTO managed_database_templates(node_id,engine,template_vmid,version) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE template_vmid=VALUES(template_vmid),version=VALUES(version)')->execute([$id,$family,$vmid,$version]);
            }
            $db->commit();
            return;
        }
        $q=$db->prepare("UPDATE service_image_jobs SET installed=?,installed_vmid=?,state='ready' WHERE node_id=? AND desired=? AND state='running'");
        $q->execute([$version,$vmid,$id,$version]);
        if ($q->rowCount()===1) $db->prepare('INSERT INTO managed_service_nodes(node_id,template_vmid,enabled) VALUES(?,?,1) ON DUPLICATE KEY UPDATE template_vmid=VALUES(template_vmid)')->execute([$id,$vmid]);
        $db->commit();
    } catch(Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}
