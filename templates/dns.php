<?php
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/dns_config.php';
require_once __DIR__.'/../includes/panel_appearance.php';
checkAuth();
header('Cache-Control: private, no-store');
$pdo=(new Database())->getConnection();
$post=$_SERVER['REQUEST_METHOD']==='POST';
$checking=$post && in_array($_POST['action']??null,['check_dns','check_ptr'],true);
$owner=projectBind($pdo,$post && !$checking);
if ($checking) {
    requirePostCsrf();
    header('Content-Type: application/json; charset=utf-8');
    if ((int)($_POST['project']??0)!==projectId()) { http_response_code(409); exit; }
    $name=psRows($pdo,"SELECT name FROM project_services WHERE id=? AND owner_id=? AND project_id=? AND kind='dns'",
        [(int)($_POST['id']??0),$owner,projectId()])[0]['name']??null;
    if (!$name || dnsInternal($name)) { http_response_code(404); exit; }
    if (time()-($_SESSION['dns_checked_at']??0)<5) { http_response_code(429); exit; }
    $_SESSION['dns_checked_at']=time();
    session_write_close();
    require_once __DIR__.'/../includes/dns_checks.php';
    if($_POST['action']==='check_ptr'){
        $link=psRows($pdo,"SELECT l.label,d.published_ips FROM dns_guest_links l
            JOIN vms v ON v.id=l.guest_id
            JOIN dns_guest_sync d ON d.guest_id=v.id AND d.label=l.label
            WHERE l.service_id=? AND l.guest_id=? AND v.user_id=? AND v.project_id=?
                AND d.zone_name=? AND v.status<>'deleted'",
            [(int)$_POST['id'],(int)($_POST['guest']??0),$owner,projectId(),$name])[0]??null;
        $ip=$_POST['ip']??null;
        if(!$link || !is_string($ip) || !(json_decode($link['published_ips']??'{}',true)[$ip]??false)
            || !filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_GLOBAL_RANGE)){http_response_code(404);exit;}
        echo json_encode(hvDnsCheckPtr($ip,$link['label'].'.'.$name),JSON_THROW_ON_ERROR);
        exit;
    }
    echo json_encode(hvDnsCheck(psDomain($name),dnsList(dnsConfig($pdo)['nameservers'])),JSON_THROW_ON_ERROR);
    exit;
}
$scope=$GLOBALS['hv_project_scope'];
$workspaceLite=true;
function dnsEsc($s){return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function dnsFields($row=[]){?>
<input type="hidden" name="form_csrf" value="<?=dnsEsc(formCsrfToken())?>">
<input type="hidden" name="project" value="<?=projectId()?>">
<input type="hidden" name="id" value="<?=(int)($row['id']??0)?>">
<input type="hidden" name="revision" value="<?=(int)($row['revision']??0)?>">
<?php }
if($post){
    requirePostCsrf();
    try{
        if ((int)($_POST['project']??0)!==projectId() || !in_array($_POST['action']??null,['create','publish','delete','add_record','edit_record','remove_record','dismiss_record_error','link_guest','unlink_guest'],true))
            throw new DomainException('Обновите страницу проекта.');
        psAction($pdo,(int)$_SESSION['user']['id'],projectId(),'dns',$_POST);
    }catch(Throwable $e){
        $_SESSION['dnsError']=$e instanceof DomainException?$e->getMessage():'Не удалось сохранить изменения.';
    }
    $zoneId=(int)($_POST['id']??0);
    header('Location: /templates/dns.php'.($zoneId>0 && ($_POST['action']??'')!=='delete' ? '#dns-zone-'.$zoneId : ''),true,303);
    exit;
}
if (isset($_GET['types'])) {
    if ((int)$_GET['types']!==projectId()) { http_response_code(409); exit; }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(dnsRecordTypes());
    exit;
}
$available=psZones($pdo,$owner,'dns');
$dnsRows=psRows($pdo,"SELECT * FROM project_services WHERE owner_id=? AND project_id=? AND kind='dns' ORDER BY id DESC",[$owner,projectId()]);
$ns=dnsConfig($pdo)['nameservers'];
$jobs=array_column(psRows($pdo,"SELECT j.service_id,j.state FROM dns_record_jobs j JOIN project_services s ON j.service_id=s.id WHERE s.owner_id=? AND s.project_id=?",[$owner,projectId()]),'state','service_id');
$linked=[];
foreach(psRows($pdo,"SELECT l.service_id,l.label,v.id,v.vm_id,v.hostname,v.vm_type,d.status,d.checked_at,d.published_ips
    FROM dns_guest_links l JOIN vms v ON v.id=l.guest_id
    JOIN project_services s ON s.id=l.service_id AND s.project_id=v.project_id AND s.owner_id=v.user_id
    LEFT JOIN dns_guest_sync d ON d.guest_id=v.id AND d.label=l.label AND d.zone_name=s.name
    WHERE v.user_id=? AND v.project_id=? AND v.status<>'deleted' AND s.kind='dns'
    ORDER BY l.label",[$owner,projectId()]) as $link) $linked[$link['service_id']][]=$link;
$guests=projectReadOnly()?[]:psRows($pdo,"SELECT v.id,v.hostname,v.vm_id,v.ip_address FROM vms v
    LEFT JOIN dns_guest_links l ON l.guest_id=v.id LEFT JOIN dns_guest_sync d ON d.guest_id=v.id
    WHERE v.user_id=? AND v.project_id=? AND v.status<>'deleted' AND v.vm_type IN ('qemu','lxc')
    AND l.guest_id IS NULL AND d.guest_id IS NULL ORDER BY v.hostname",[$owner,projectId()]);
$ptrEnabled=in_array('REVERSE_PTR',dnsTypeSnapshot()??[],true) && dnsConfig($pdo)['reverse_zones'];
$syncStates=['synced'=>'DNS и PTR опубликованы','partial'=>'PTR опубликована для части адресов','forward_only'=>'PTR не создана · нет подтверждённого IP в обратной зоне','unavailable'=>'Нет данных от гостя','detached'=>'Внешняя сеть отключена','conflict'=>'Не удалось обновить DNS'];
if (isset($_GET['updates'])) {
    if ((int)$_GET['updates'] !== projectId()) { http_response_code(409); exit; }
    header('Content-Type: text/html; charset=UTF-8');
    header('X-DNS-Project: '.projectId());
    dnsCards($dnsRows,$jobs,$available,$ns,$linked,$syncStates,$guests,$ptrEnabled);
    exit;
}
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<?php require __DIR__.'/../includes/app_head.php'; ?>
<title>Управление DNS | <?=panelNameHtml()?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="/css/workspace.css?v=15"><link rel="stylesheet" href="/css/workspace-navigation.css?v=1">
<link rel="stylesheet" href="/css/private-networks.css?v=7"><link rel="stylesheet" href="/css/services.css?v=1">
<link rel="stylesheet" href="/css/dns.css?v=8">
<link rel="stylesheet" href="/css/service-rows.css?v=3"><script defer src="/js/service-rows.js?v=1"></script><script defer src="/js/dns.js?v=6"></script>
</head><body class="workspace">
<?php require __DIR__.'/headers/workspace_nav.php'; ?>
<div class="workspace-layout"><?php require __DIR__.'/headers/workspace_sidebar.php'; ?>
<main class="private-networks svc dns-ui service-list">
<header class="pn-heading"><div><h1>Управление DNS</h1><p><?=dnsEsc($scope['name'])?> · Зон в проекте <?=count($dnsRows)?></p></div>
<div class="sr-tools"><a class="pn-button pn-secondary" href="/templates/order_vm.php">Создать ресурс</a></div></header>
<?php if(isset($_SESSION['dnsError'])):?><p class="svc-note" role="alert"><?=dnsEsc($_SESSION['dnsError'])?></p><?php unset($_SESSION['dnsError']);endif ?>
<details class="sr-info" id="sr-info"><summary>Делегирование и серверы имён</summary>
<p>Добавьте домен и укажите серверы имён у регистратора или в родительской зоне. После публикации раскройте строку домена и проверьте делегирование.</p>
<?php if($ns):?><strong>Серверы имён</strong>
<?php foreach(dnsList($ns) as $server):?> <code><?=dnsEsc($server)?></code><?php endforeach; endif ?>
</details>
<?php if(!projectReadOnly()):?><details id="sr-create" class="pn-card sr-create"><summary>Добавить домен</summary>
<?php if(!$available || !$ns):?>
<?php if(!$available):?><p>Для проекта нет доступных зон с работающей услугой DNS. Попросите администратора проверить доступ к зоне и включение DNS в настройках зоны и ноды.</p><?php endif ?>
<?php if(!$ns):?><p>В панели не указаны NS-серверы. Попросите администратора добавить их в разделе «Управление DNS».</p><?php endif ?>
<?php else:?><form method="post" class="dns-fields"><?php dnsFields() ?>
<label>Домен<input required name="name" aria-label="Домен" placeholder="example.org" maxlength="180"></label>
<label>Зона доступности<select name="zone" aria-label="Зона доступности"><?php foreach($available as $z):?><option value="<?=(int)$z['id']?>"><?=dnsEsc($z['name'])?></option><?php endforeach ?></select></label>
<button class="pn-button" name="action" value="create">Добавить домен</button></form><?php endif ?></details><?php endif ?>
<?php if(!$dnsRows):?><p class="sr-empty">В этом проекте пока нет доменов.</p><?php endif ?>
<section id="dns-zones" aria-label="Домены" aria-live="polite" data-project="<?=projectId()?>">
<?php dnsCards($dnsRows,$jobs,$available,$ns,$linked,$syncStates,$guests,$ptrEnabled); ?>
</section>
</main></div></body></html>
<?php function dnsCopy($text){?><button type="button" class="dz-icon" data-copy="<?=dnsEsc($text)?>" title="Копировать" aria-label="Копировать"><i class="far fa-copy"></i></button><?php }
function dnsCards($dnsRows,$jobs,$available,$ns,$linked,$syncStates,$guests,$ptrEnabled){ $types=dnsRecordTypes(); ?>
<?php foreach($dnsRows as $row): $state=$row['state'];?>
<?php $pending=$jobs[$row['id']]??null; ?>
<article class="dns-zone" id="dns-zone-<?=(int)$row['id']?>" <?=($state==='queued'||$pending==='queued')?'data-waiting':''?>>
<?php $records=$state==='active' ? (json_decode($row['details'],true) ?: []) : []; ?>
<details class="pn-card sr-row"><summary><i class="fas fa-globe" aria-hidden="true"></i>
<span><?=dnsEsc($row['name'])?></span><span class="sr-type"><?=dnsInternal($row['name'])?'Локальная':'Публичная'?> · Записей <?=count($records)?></span>
<span class="sr-state" data-state="<?=dnsEsc($pending?:$state)?>"><?=dnsEsc($pending==='error'?'Ошибка изменения':($pending==='queued'?'Обновляется':(PS_STATES[$state]??$state)))?></span></summary>
<div class="sr-body">
<?php $links=$linked[$row['id']]??[]; $editable=$state==='active' && !projectReadOnly() && !$pending; ?>
<?php if($state==='active'):?>
<div class="dz-tabs" role="group" aria-label="Разделы зоны">
<?php foreach(['records'=>['list','Записи DNS ('.count($records).')'],'links'=>['server','Привязки ВМ ('.count($links).')'],'checks'=>['heartbeat','Диагностика'],'settings'=>['cog','Настройки']] as $tab=>[$icon,$title]):?>
<button type="button" data-tab="<?=$tab?>" aria-pressed="<?=$tab==='records'?'true':'false'?>"><i class="fas fa-<?=$icon?>"></i> <?=$title?></button>
<?php endforeach ?></div>
<?php if($pending):?><form method="post" class="dns-line"><?php dnsFields($row) ?>
<?= $pending==='error'?'Изменение не подтверждено. Проверьте конфликт имён.':'Применяем изменения…' ?>
<?php if($pending==='error' && !projectReadOnly()):?><button class="pn-button pn-secondary" name="action" value="dismiss_record_error">Закрыть</button><?php endif ?></form><?php endif ?>

<div data-pane="records">
<div class="dz-tools">
<label><i class="fas fa-search"></i><input type="search" placeholder="Поиск по записям" aria-label="Поиск по записям"></label>
<select aria-label="Фильтр по типу"><option value="">Все типы</option><?php foreach(array_unique(array_column($records,'type')) as $type):?><option><?=dnsEsc($type)?></option><?php endforeach ?></select>
<?php if($editable):?><button class="pn-button" data-open="record">＋ Добавить запись</button><?php endif ?>
</div>
<div class="dz-grid dz-head"><span>Тип</span><span>Имя</span><span>Значение</span><span>TTL</span><span>Действия</span></div>
<?php foreach($records as $rid=>$rec):?>
<div class="dz-grid" data-item data-type="<?=dnsEsc($rec['type'])?>">
<span><b class="dz-kind"><?=dnsEsc($rec['type'])?></b></span><code><?=dnsEsc($rec['name'])?></code>
<div><strong><?=dnsEsc($rec['value'])?></strong><?php dnsCopy($rec['value']) ?></div>
<span><small>TTL </small><?=(int)$rec['ttl']?></span>
<div class="dz-actions"><?php if($editable):?>
<button type="button" class="dz-icon" title="Изменить запись" aria-label="Изменить запись" data-open="record" data-id="<?=dnsEsc($rid)?>" data-rec="<?=dnsEsc(json_encode($rec))?>"><i class="fas fa-pen"></i></button>
<form method="post" data-confirm="Удалить запись <?=dnsEsc($rec['type'].' '.$rec['name'].' → '.$rec['value'])?>?"><?php dnsFields($row) ?><input type="hidden" name="record" value="<?=dnsEsc($rid)?>"><button name="action" value="remove_record" class="dz-icon" title="Удалить запись" aria-label="Удалить запись"><i class="far fa-trash-alt"></i></button></form><?php endif ?></div></div>
<?php endforeach ?>
<p data-empty <?=$records?'hidden':''?>><?=$records?'Ничего не найдено':'Пользовательских записей пока нет'?></p>
<?php if($editable):?><dialog data-dialog="record" aria-label="Запись DNS"><button class="dz-icon dz-close" aria-label="Закрыть">×</button><h2>Добавить запись</h2>
<form class="dns-fields dns-add" method="post"><?php dnsFields($row) ?>
<input type="hidden" name="record"><label>Тип<select name="type" aria-label="Тип записи"><?php foreach($types??[] as $type):?><option><?=dnsEsc($type)?></option><?php endforeach ?></select></label>
<label>Имя<input name="host" required placeholder="Имя или @" aria-label="Имя" maxlength="180"></label>
<label>Значение<input name="value" required placeholder="Значение" aria-label="Значение" maxlength="255"></label>
<label>TTL, сек.<input name="ttl" type="number" min="60" max="604800" value="300" required></label>
<button class="pn-button" name="action" value="add_record" <?=$types?'':'disabled'?>>Добавить</button>
<small class="dns-types-note" <?=$types?'hidden':''?>><?=$types===null?'Список типов временно недоступен':'Создание записей выключено в PowerDNS-Admin'?></small>
</form>
</dialog><?php endif ?></div>
<div data-pane="links" hidden>
<div class="dz-tools"><label><i class="fas fa-search"></i><input type="search" placeholder="Поиск по ресурсам" aria-label="Поиск по ресурсам"></label>
<?php if($editable && $ptrEnabled):?><button class="pn-button" data-open="link">＋ Привязать ресурс</button><?php endif ?></div>
<?php if($editable && $ptrEnabled):?><dialog data-dialog="link" aria-label="Привязать ресурс"><button class="dz-icon dz-close" aria-label="Закрыть">×</button><h2>Привязать ресурс</h2>
<?php if($guests):?><form class="dns-fields dns-ptr" method="post"><?php dnsFields($row) ?>
<label>Ресурс проекта<select required name="guest"><option value="">Выберите ресурс</option>
<?php foreach($guests as $g):?><option value="<?=(int)$g['id']?>"><?=dnsEsc($g['hostname'].' · #'.$g['vm_id'].' · '.$g['ip_address'])?></option><?php endforeach ?>
</select></label>
<label title="Только имя узла, без домена">Имя в <?=dnsEsc($row['name'])?><input required name="label" maxlength="63" placeholder="server" pattern="[a-zA-Z0-9][a-zA-Z0-9\-]{0,62}"></label>
<button class="pn-button" name="action" value="link_guest" title="PTR создаётся для подтверждённых IP внешнего интерфейса в обратных зонах панели">Связать A/AAAA и PTR</button>
</form><?php else:?><p>В этом проекте нет ресурсов без привязки DNS.</p><?php endif ?></dialog><?php endif ?>
<div class="dz-grid dz-head"><span>Ресурс</span><span>IPv4</span><span>IPv6</span><span>PTR в PowerDNS</span><span></span></div>
<?php foreach($links as $link):
$ips=json_decode($link['published_ips']??'{}',true)?:[];
$host=$link['label'].'.'.$row['name'];
$sync=$link['status']??'pending'; ?>
<div data-item>
<div class="dz-grid">
<button type="button" data-expand aria-expanded="false"><i class="fas fa-chevron-right"></i><span><b><?=dnsEsc($link['hostname'])?></b><small><?=dnsEsc($host)?></small></span></button>
<?php foreach([false,true] as $six):
$list=array_values(array_filter(array_keys($ips),fn($v)=>str_contains($v,':')===$six));
$first=$list[0]??'—'; ?>
<span title="<?=dnsEsc(implode(', ',$list))?>"><?=dnsEsc(strlen($first)>21?substr($first,0,10).'…'.substr($first,-5):$first)?><?=count($list)>1?' +'.(count($list)-1):''?></span>
<?php endforeach ?>
<span class="dz-state" data-sync="<?=dnsEsc($sync)?>"><?=$sync==='synced'?'✓ Создана':dnsEsc(['partial'=>'Частично','unavailable'=>'Нет данных','conflict'=>'Конфликт','detached'=>'Отключена','forward_only'=>'Не создана'][$sync]??'Ожидание')?></span>
<button class="dz-icon" data-open="vm-<?=(int)$link['id']?>" title="Действия" aria-label="Действия с <?=dnsEsc($link['hostname'])?>"><i class="fas fa-ellipsis-v"></i></button></div>
<dialog data-dialog="vm-<?=(int)$link['id']?>" aria-label="Действия"><button class="dz-icon dz-close" aria-label="Закрыть">×</button><h2><?=dnsEsc($host)?></h2>
<a class="pn-button pn-secondary" href="/templates/vm_settings.php?id=<?=(int)$link['id']?>">Настройки ресурса</a>
<?php if($editable):?><form method="post" data-confirm="Отключить <?=dnsEsc($host)?> и удалить управляемые записи A, AAAA и PTR?"><?php dnsFields($row) ?>
<input type="hidden" name="guest" value="<?=(int)$link['id']?>">
<button class="pn-button pn-secondary" name="action" value="unlink_guest">Отключить A/AAAA и PTR</button></form><?php endif ?></dialog>
<div class="dz-more" hidden>
<a href="/templates/vm_settings.php?id=<?=(int)$link['id']?>"><?=$link['vm_type']==='lxc'?'LXC':'ВМ'?> #<?=(int)$link['vm_id']?></a> · <?=dnsEsc($host)?><?php dnsCopy($host) ?>
<small><?=dnsEsc($syncStates[$sync]??'Ожидает обновления')?> · <?=dnsEsc($link['checked_at']??'')?></small>
<?php foreach(json_decode($link['published_ips']??'{}',true)?:[] as $ip=>$hasPtr):
$public=filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_GLOBAL_RANGE); ?>
<div class="dns-address">
<b><?=str_contains($ip,':')?'AAAA':'A'?></b><span class="dz-ip"><code><?=dnsEsc($ip)?></code><?php dnsCopy($ip) ?></span>
<span><?=!$hasPtr?'PTR не создана':($public?'PTR в PowerDNS':'Локальная PTR')?></span>
<?php if($public && $hasPtr && !dnsInternal($row['name'])):?>
<form class="dns-check" method="post"><?php dnsFields($row) ?>
<input type="hidden" name="guest" value="<?=(int)$link['id']?>">
<input type="hidden" name="ip" value="<?=dnsEsc($ip)?>">
<input type="hidden" name="action" value="check_ptr">
<button class="pn-button pn-secondary" title="Проверить обратную запись через Google и Cloudflare">Проверить PTR</button>
</form><div class="dns-report" role="status" hidden></div>
<?php endif ?></div>
<?php endforeach ?>
</div></div><?php endforeach ?>
<p data-empty <?=$links?'hidden':''?>><?=$links?'Ничего не найдено':'Нет привязанных ресурсов'?></p>
</div><?php endif ?>
<div data-pane="checks" <?=$state==='active'?'hidden':''?>>
<div class="dns-line dns-title">
<?php if(!dnsInternal($row['name'])):?><form class="dns-check" method="post">
<?php dnsFields($row) ?><input type="hidden" name="action" value="check_dns">
<button type="submit" class="pn-button pn-secondary" title="Сравнить NS родительской зоны с настройками панели и запросить SOA у Google и Cloudflare"><i class="fas fa-network-wired"></i> Проверить делегирование</button>
</form><?php endif ?></div>
<div class="dns-report" role="status" hidden></div>

<?php if(dnsInternal($row['name'])):?><p>Локальная зона. Публичная проверка отключена.</p><?php endif ?>
<?php foreach($links as $link):foreach(json_decode($link['published_ips']??'{}',true)?:[] as $ip=>$hasPtr):
if(!$hasPtr || !filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_GLOBAL_RANGE) || dnsInternal($row['name']))continue;?>
<div class="dns-address"><b><?=dnsEsc($link['label'])?></b><code><?=dnsEsc($ip)?></code>
<form class="dns-check" method="post"><?php dnsFields($row) ?>
<input type="hidden" name="guest" value="<?=(int)$link['id']?>">
<input type="hidden" name="ip" value="<?=dnsEsc($ip)?>">
<input type="hidden" name="action" value="check_ptr">
<button class="pn-button pn-secondary" title="Проверить обратную запись через Google и Cloudflare">Проверить PTR</button>
</form><div class="dns-report" role="status" hidden></div>

</div><?php endforeach;endforeach ?></div>
<div data-pane="settings" <?=$state==='active'?'hidden':''?>>
<p><b><?=dnsEsc($row['name'])?></b><?php dnsCopy($row['name']) ?> · <?=dnsInternal($row['name'])?'Локальная':'Публичная'?> · <?=dnsEsc(PS_STATES[$state]??$state)?></p>
<?php if($ns):?><h2>Серверы имён</h2>
<?php foreach(dnsList($ns) as $server):?><div><code><?=dnsEsc($server)?></code><?php dnsCopy($server) ?></div><?php endforeach;endif ?>
<?php if(!dnsInternal($row['name'])):?><p>Укажите эти NS у регистратора или в родительской зоне. Затем проверьте делегирование в разделе «Диагностика».</p><?php endif ?>
<?php if(!projectReadOnly() && in_array($state,['draft','failed','conflict'],true)):?>
<?php if($state!=='conflict' && dnsNeedsTxt($row['name'])):?><p>Добавьте TXT у текущего DNS-провайдера</p>
<code>_homevlad.<?=dnsEsc($row['name'])?></code><p><code><?=dnsEsc(dnsProof($row))?></code></p><?php endif ?>
<form method="post" class="dns-line"><?php dnsFields($row) ?>
<?php if($state!=='conflict' && isset($available[$row['cluster_id']]) && $ns):?><button name="action" class="pn-button" value="publish"><?=!dnsNeedsTxt($row['name'])?'Опубликовать':'Проверить TXT и опубликовать'?></button><?php endif ?>
<?php if($state!=='failed'):?><button class="pn-button pn-secondary" name="action" value="delete">Удалить черновик</button><?php endif ?></form>
<?php endif ?></div></div></details></article><?php endforeach ?>
<?php } ?>
