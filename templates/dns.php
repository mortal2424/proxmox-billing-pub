<?php
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/dns_config.php';
require_once __DIR__.'/../includes/panel_appearance.php';
checkAuth();
header('Cache-Control: private, no-store');
$pdo=(new Database())->getConnection();
$post=$_SERVER['REQUEST_METHOD']==='POST';
$owner=projectBind($pdo,$post);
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
        if ((int)($_POST['project']??0)!==projectId() || !in_array($_POST['action']??null,['create','publish','delete','add_record','remove_record','dismiss_record_error'],true))
            throw new DomainException('Обновите страницу проекта.');
        psAction($pdo,(int)$_SESSION['user']['id'],projectId(),'dns',$_POST);
    }catch(Throwable $e){
        $_SESSION['dnsError']=$e instanceof DomainException?$e->getMessage():'Не удалось сохранить изменения.';
    }
    header('Location: /templates/dns.php',true,303);
    exit;
}
$available=psZones($pdo,$owner,'dns');
$dnsRows=psRows($pdo,"SELECT * FROM project_services WHERE owner_id=? AND project_id=? AND kind='dns' ORDER BY id DESC",[$owner,projectId()]);
$ns=dnsConfig($pdo)['nameservers'];
$jobs=array_column(psRows($pdo,"SELECT j.service_id,j.state FROM dns_record_jobs j JOIN project_services s ON j.service_id=s.id WHERE s.owner_id=? AND s.project_id=?",[$owner,projectId()]),'state','service_id');
$linked=[];
foreach(psRows($pdo,"SELECT l.service_id,l.label,v.id,d.status,d.checked_at
    FROM dns_guest_links l JOIN vms v ON v.id=l.guest_id
    JOIN project_services s ON s.id=l.service_id AND s.project_id=v.project_id AND s.owner_id=v.user_id
    LEFT JOIN dns_guest_sync d ON d.guest_id=v.id
    WHERE v.user_id=? AND v.project_id=? AND v.status<>'deleted' AND s.kind='dns'
    ORDER BY l.label",[$owner,projectId()]) as $link) $linked[$link['service_id']][]=$link;
$syncStates=['synced'=>'DNS обновлён','forward_only'=>'Адрес опубликован · PTR требует подтверждения IP','unavailable'=>'Нет данных от гостя','detached'=>'Внешняя сеть отключена','conflict'=>'Не удалось обновить DNS'];
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<?php require __DIR__.'/../includes/app_head.php'; ?>
<title>Управление DNS | <?=panelNameHtml()?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="/css/workspace.css?v=15"><link rel="stylesheet" href="/css/workspace-navigation.css?v=1">
<link rel="stylesheet" href="/css/private-networks.css?v=7"><link rel="stylesheet" href="/css/services.css?v=1">
<style>.dns-ui .dns-line{display:flex;align-items:center;gap:12px;flex-wrap:wrap}.dns-ui .dns-line strong,.dns-ui input:not([type=hidden]){flex:1;min-width:0;overflow-wrap:anywhere}.dns-ui code{overflow-wrap:anywhere;user-select:all}.dns-ui .pn-card{margin-bottom:16px;padding:20px}.dns-ui input,.dns-ui select{padding:10px;border:1px solid #899bb466;border-radius:8px;background:var(--card-bg,transparent);color:inherit;max-width:100%}</style>
</head><body class="workspace">
<?php require __DIR__.'/headers/workspace_nav.php'; ?>
<div class="workspace-layout"><?php require __DIR__.'/headers/workspace_sidebar.php'; ?>
<main class="private-networks svc dns-ui">
<header class="pn-heading"><div><h1>Управление DNS</h1><p><?=dnsEsc($scope['name'])?> · Зон в проекте <?=count($dnsRows)?></p></div>
<a class="pn-button pn-secondary" href="/templates/order_vm.php">Создать ресурс</a></header>
<?php if(isset($_SESSION['dnsError'])):?><p class="svc-note" role="alert"><?=dnsEsc($_SESSION['dnsError'])?></p><?php unset($_SESSION['dnsError']);endif ?>
<?php if(!projectReadOnly()):?><section class="pn-card">
<?php if(!$available || !$ns):?>Создание зон DNS пока недоступно в этом проекте.
<?php else:?><form method="post" class="dns-line"><?php dnsFields() ?>
<input required name="name" aria-label="Домен" placeholder="example.org" maxlength="180">
<select name="zone" aria-label="Зона доступности"><?php foreach($available as $z):?><option value="<?=(int)$z['id']?>"><?=dnsEsc($z['name'])?></option><?php endforeach ?></select>
<button class="pn-button" name="action" value="create">Добавить домен</button></form><?php endif ?></section><?php endif ?>
<?php foreach($dnsRows as $row): $state=$row['state'];?>
<article class="pn-card"><div class="dns-line"><i class="fas fa-globe"></i><strong><?=dnsEsc($row['name'])?></strong>
<span><?=dnsEsc(PS_STATES[$state]??$state)?></span></div>
<?php if($state==='active'):
$pending=$jobs[$row['id']]??null;
$editable=!projectReadOnly() && !$pending; ?>
<?php if($pending):?><form method="post" class="dns-line"><?php dnsFields($row) ?>
<?= $pending==='error'?'Изменение не подтверждено. Проверьте конфликт имён.':'Применяем изменения…' ?>
<?php if($pending==='error' && !projectReadOnly()):?><button class="pn-button pn-secondary" name="action" value="dismiss_record_error">Закрыть</button><?php endif ?></form><?php endif ?>
<?php foreach(json_decode($row['details'],true) as $rid=>$rec):?>
<div class="dns-line" style="padding:10px 0;border-bottom:1px solid #8499ad44">
<b><?=dnsEsc($rec['type'])?></b><code><?=dnsEsc($rec['name'])?></code><strong><?=dnsEsc($rec['value'])?></strong><small>TTL <?=(int)$rec['ttl']?></small>
<?php if($editable):?><form method="post"><?php dnsFields($row) ?><input type="hidden" name="record" value="<?=dnsEsc($rid)?>"><button name="action" value="remove_record" class="pn-button pn-secondary">Удалить запись</button></form><?php endif ?></div>
<?php endforeach ?>
<?php if($editable):?><details style="margin:14px 0"><summary>Добавить запись</summary>
<form class="dns-line" method="post"><?php dnsFields($row) ?>
<select name="type" aria-label="Тип записи"><?php foreach(['A','AAAA','CNAME','MX','TXT'] as $type):?><option><?=$type?></option><?php endforeach ?></select>
<input name="host" required placeholder="Имя или @" aria-label="Имя" maxlength="180">
<input name="value" required placeholder="Значение" aria-label="Значение" maxlength="255">
<label>TTL <input name="ttl" type="number" min="60" max="604800" value="300" required></label>
<button class="pn-button" name="action" value="add_record">Добавить</button>
</form></details><?php endif; endif ?>
<?php foreach($linked[$row['id']]??[] as $link):?>
<div class="dns-line" style="margin-top:12px">
<a href="/templates/vm_settings.php?id=<?=(int)$link['id']?>"><?=dnsEsc($link['label'].'.'.$row['name'])?></a>
<span title="<?=dnsEsc($link['checked_at']??'')?>"><?=dnsEsc($syncStates[$link['status']??'']??'Ожидает обновления')?></span>
</div>
<?php endforeach ?>
<?php if(!projectReadOnly() && in_array($state,['draft','failed','conflict'],true)):?>
<?php if($state!=='conflict' && !dnsInternal($row['name'])):?><p>Добавьте TXT у текущего DNS-провайдера</p>
<code>_homevlad.<?=dnsEsc($row['name'])?></code><p><code><?=dnsEsc(dnsProof($row))?></code></p><?php endif ?>
<form method="post" class="dns-line"><?php dnsFields($row) ?>
<?php if($state!=='conflict' && isset($available[$row['cluster_id']]) && $ns):?><button name="action" class="pn-button" value="publish"><?=dnsInternal($row['name'])?'Опубликовать':'Проверить TXT и опубликовать'?></button><?php endif ?>
<?php if($state!=='failed'):?><button class="pn-button pn-secondary" name="action" value="delete">Удалить черновик</button><?php endif ?></form>
<?php endif ?></article><?php endforeach ?>
<?php if($ns):?><section class="pn-card"><strong>Серверы имён</strong><p><code><?=nl2br(dnsEsc($ns))?></code></p></section><?php endif ?>
</main></div></body></html>
