<?php
declare(strict_types=1);
require_once __DIR__.'/guest_operation_lock.php';

const HV_NODE_SERVICES=[
    'shares'=>['Файловое хранилище','NFS / SMB · hv-files','shares','fa-folder'],
    'objects'=>['Объектное хранилище','S3 / Swift · hv-s3','objects','fa-cloud'],
    'dns'=>['DNS','Домены и записи ВМ','dns','fa-globe'],
    'haproxy'=>['Балансировщики','HAProxy','load_balancer','fa-scale-balanced'],
    'pgsql'=>['PostgreSQL','Управляемая БД','database','fa-database'],
    'mysql'=>['MySQL','Управляемая БД','database','fa-database'],
];

function nodeFamilies(array $node): array
{
    if (!isset($node['service_profile'])) return ['dns','haproxy','pgsql','mysql'];
    return array_values(array_intersect(array_keys(HV_NODE_SERVICES),explode(',', $node['service_profile'])));
}

function storageTemplateGuard(array $cfg,string $version): void
{
    $catalog=imageVersions('storage');
    if (!isset($catalog[$version])) throw new RuntimeException('Unknown storage version');
    $desc='HomeVlad storage template '.$version;
    if ($version!=='v1') $desc.=' sha256='.$catalog[$version];
    if(empty($cfg['template']) || ($cfg['name']??'')!=='hv-storage-template-'.$version ||
       trim($cfg['description']??'')!==$desc || !empty($cfg['lock']) ||
       !preg_match('/(?:^|,)size=(3G|3072M)(?:,|$)/',$cfg['scsi0']??'') ||
       preg_grep('/^(?:net|virtio|unused|ide|sata|scsi(?!0$))\d+$/',array_keys($cfg)))
        throw new RuntimeException('Unverified storage template');
}

function storageBinding(PDO $db,int $id,bool $lock=false): array
{
    $q=$db->prepare("SELECT installed_vmid template_vmid, installed version FROM database_image_jobs
        WHERE node_id=? AND engine='storage' AND installed IS NOT NULL AND installed_vmid IS NOT NULL".($lock?' FOR UPDATE':''));
    $q->execute([$id]);
    return $q->fetch(PDO::FETCH_ASSOC)?:throw new DomainException('Шаблон хранилищ ещё не установлен.');
}

function nodeCheckStorage(object $api,string $node,array $families,int $size=1,?array $binding=null): void
{
    $required=array_intersect(['shares','objects'],$families);
    if(!$required)return;
    $base='/nodes/'.rawurlencode($node);
    try{
        if($binding){
            $cfg=$api->request('GET',$base.'/qemu/'.(int)$binding['template_vmid'].'/config');
            storageTemplateGuard($cfg,$binding['version']);
        }
        foreach($required as $kind){
            $store=$kind==='objects'?'hv-s3':'hv-files';
            $info=$api->request('GET',$base.'/storage/'.$store.'/status');
            if(empty($info['active']) || ($info['avail']??0)<$size*1073741824)throw new RuntimeException();
        }
    }catch(Throwable $e){
        throw new DomainException('Проверьте шаблон хранилищ, доступ к NAS и свободное место на ноде.');
    }
}

function nodeIdentity(array $node): string
{
    return hash('sha256',json_encode(array_map(fn($k)=>(string)$node[$k],['id','node_name','hostname','api_port','ssh_port','username']),JSON_THROW_ON_ERROR));
}

function nodeProfileRevision(array $node): string
{
    return hash('sha256',nodeIdentity($node).'|'.($node['service_profile']??'-').'|'.$node['setup_state']);
}

function nodeProfileInput(array $node,array $input): array
{
    if (!array_key_exists('service_profile',$node) || !hash_equals(nodeProfileRevision($node),(string)($input['service_revision']??'')))
        throw new DomainException('Настройки ноды изменились. Обновите страницу.');
    $chosen=$input['node_services']??[];
    if (!is_array($chosen) || array_diff_key($chosen,HV_NODE_SERVICES) || array_diff($chosen,['1']))
        throw new DomainException('Некорректный выбор сервисов.');
    return array_keys(array_intersect_key(HV_NODE_SERVICES,$chosen));
}

function nodeProfileRow(PDO $db,int $id,bool $lock=false): array
{
    $q=$db->prepare('SELECT * FROM proxmox_nodes WHERE id=?'.($lock?' FOR UPDATE':''));
    $q->execute([$id]);
    return $q->fetch(PDO::FETCH_ASSOC)?:throw new DomainException('Нода не найдена.');
}

function nodeRequireFamily(PDO $db,int $id,string $family,bool $lock=false): void
{
    $node=nodeProfileRow($db,$id,$lock);
    if (!in_array($family,nodeFamilies($node),true)) throw new DomainException('Сервис отключён на этой ноде.');
}

// Caller holds the node row lock and the placement lock.
function nodeApplyProfile(PDO $db,array $node,array $chosen,bool $installAll=false): void
{
    $id=(int)$node['id'];
    $before=nodeFamilies($node);
    $db->prepare('UPDATE proxmox_nodes SET service_profile=? WHERE id=?')->execute([implode(',',$chosen),$id]);
    foreach(array_diff($before,$chosen) as $family){
        if ($family==='dns') continue; // Records follow their guest, not the lifetime of a node template.
        if ($node['service_profile']===null && !$node['setup_at']) {
            $sql=$family==='haproxy'?'SELECT 1 FROM managed_service_nodes WHERE node_id=?':'SELECT 1 FROM managed_database_templates WHERE node_id=? AND engine=?';
            $q=$db->prepare($sql);
            $q->execute($family==='haproxy'?[$id]:[$id,$family]);
            if (!$q->fetchColumn()) continue;
        }
        $db->prepare("INSERT INTO node_service_cleanup(node_id,family,identity_hash) VALUES(?,?,?)")
            ->execute([$id,$family,nodeIdentity($node)]);
    }
    $storage=array_intersect(['shares','objects'],$chosen);
    $installStorage=$storage && ($installAll || ($node['setup_state']==='ready' && !array_intersect(['shares','objects'],$before)));
    foreach($chosen as $family){
        if ($family==='dns') continue;
        $db->prepare('DELETE FROM node_service_cleanup WHERE node_id=? AND family=?')->execute([$id,$family]);
        if (in_array($family,['shares','objects'],true)) continue;
        if ($family==='haproxy' && !in_array($family,$before,true))
            $db->prepare('UPDATE managed_service_nodes SET enabled=1 WHERE node_id=?')->execute([$id]);
        if ($installAll || ($node['setup_state']==='ready' && !in_array($family,$before,true)))
            queueServiceImage($db,$id,null,$family);
    }
    if($installStorage) {
        $version=array_intersect(['shares','objects'],$before)?null:imagePolicy(imageVersions('storage'),'storage')['default'];
        queueServiceImage($db,$id,$version,'storage');
    }
}

function nodeServiceFields(PDO $db,array $node): void
{
    $q=$db->prepare('SELECT family,state FROM node_service_cleanup WHERE node_id=?');
    $q->execute([$node['id']]);
    $pending=$q->fetchAll(PDO::FETCH_KEY_PAIR);
    $q=$db->prepare('SELECT service_flags FROM proxmox_clusters WHERE id=?');
    $q->execute([$node['cluster_id']]);
    $zone=explode(',',(string)$q->fetchColumn());
    $q=$db->prepare("SELECT 'haproxy' family,state FROM service_image_jobs WHERE node_id=? UNION ALL SELECT engine,state FROM database_image_jobs WHERE node_id=?");
    $q->execute([$node['id'],$node['id']]);
    $images=$q->fetchAll(PDO::FETCH_KEY_PAIR);
    $images['objects']=$images['shares']=$images['storage']??'';
    $chosen=$node['service_profile']===null && empty($node['setup_at'])?
        array_keys(array_filter(HV_NODE_SERVICES,fn($f)=>in_array($f[2],$zone,true))):nodeFamilies($node);
    ?>
    <fieldset class="hv-node-services" id="node-services">
        <legend>Сервисы ноды</legend>
        <input type="hidden" name="service_revision" value="<?=nodeProfileRevision($node)?>">
        <div class="hv-node-options">
        <?php foreach(HV_NODE_SERVICES as $family=>[$title,$description,$flag,$icon]): ?>
            <label class="hv-node-option">
                <input type="checkbox" name="node_services[<?=$family?>]" value="1" <?=in_array($family,$chosen,true)?'checked':''?>>
                <span><b><i class="fas <?=$icon?>" aria-hidden="true"></i> <?=$title?></b>
                <small><?=$description?><?=in_array($flag,$zone,true)?'':' · в зоне выключен'?></small>
                <?php if(!isset($pending[$family]) && $family!=='dns' && in_array($family,$chosen,true)): ?>
                <small><?=match($images[$family]??''){
                    'queued'=>'Установка в очереди','running'=>'Установка шаблона','ready'=>'Шаблон установлен',
                    'error'=>'Ошибка установки',default=>'Шаблон не установлен'}?></small>
                <?php endif ?>
                <?php if(isset($pending[$family])):?><small role="status"><?=match($pending[$family]){
                    'error'=>'Очистка не завершена · повтор автоматически',
                    'busy'=>'Ожидает освобождения ресурсов',
                    default=>'В очереди на очистку'}?></small><?php endif ?></span>
            </label>
        <?php endforeach ?>
        </div>
        <p>При отключении новые заказы прекращаются сразу. После удаления или переноса последнего ресурса панель автоматически удалит все локальные версии шаблона этого сервиса. Записи DNS удаляются вместе с привязкой ВМ. Общие зоны и копии на NAS сохранятся.</p>
    </fieldset>
    <style>
    .hv-node-services{grid-column:1/-1;margin:18px 0;padding:16px;border:1px solid var(--line,#dae2ed);border-radius:12px;min-width:0}
    .hv-node-services legend{font-size:16px;font-weight:700;padding:0 6px}
    .hv-node-options{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,215px),1fr));gap:12px}
    .hv-node-services .hv-node-option{display:flex;align-items:center;gap:12px;border:1px solid var(--line,#dae2ed);border-radius:10px;padding:16px;cursor:pointer;margin:0}
    .hv-node-option:has(:checked){background:var(--tint,#e7f4ef);border-color:var(--accent,#397768)}
    .hv-node-option input[type=checkbox]{width:18px;height:18px;accent-color:var(--accent,#397768);flex:none;position:static;opacity:1}
    .hv-node-option small{display:block;margin-top:5px}
    .hv-node-services p{margin:14px 0 0;font-size:13px;line-height:1.5}
    </style>
    <?php
}
