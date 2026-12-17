<?php
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/project_services.php';
require_once __DIR__.'/../includes/panel_appearance.php';
checkAuth();
header('Cache-Control: private, no-store');
$pdo=(new Database())->getConnection();
$post=$_SERVER['REQUEST_METHOD']==='POST';
$owner=projectBind($pdo,$post);
$scope=$GLOBALS['hv_project_scope'];
$workspaceLite=true;
function secretEsc($s){return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function secretFields($row=[]){?>
<input type="hidden" name="form_csrf" value="<?=secretEsc(formCsrfToken())?>">
<input type="hidden" name="project" value="<?=projectId()?>">
<input type="hidden" name="id" value="<?=(int)($row['id']??0)?>">
<input type="hidden" name="revision" value="<?=(int)($row['revision']??0)?>">
<?php }
header('Referrer-Policy: no-referrer');
$integrationNonce=base64_encode(random_bytes(18));
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-$integrationNonce'; style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; font-src 'self' https://cdnjs.cloudflare.com; img-src 'self' data:; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
if($post){
    requirePostCsrf();
    $action=$_POST['action']??'';
    try{
        if((int)($_POST['project']??-1)!==projectId() || !in_array($action,['create','reveal','rotate','revoke','delete'],true))
            throw new DomainException('Обновите страницу проекта.');
        $result=psAction($pdo,(int)$_SESSION['user']['id'],projectId(),'secrets',$_POST);
        if($action==='reveal'){
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['value'=>$result],JSON_THROW_ON_ERROR);
            exit;
        }
    }catch(Throwable $e){
        if($action==='reveal'){http_response_code(403);exit;}
        $_SESSION['secret_notice']=$e instanceof DomainException?$e->getMessage():'Не удалось сохранить секрет.';
    }
    header('Location: /templates/secrets.php',true,303);
    exit;
}
$zones=psZones($pdo,$owner,'secrets');
$secrets=psRows($pdo,"SELECT s.id,s.name,s.state,s.revision,s.changed_at,z.name location FROM project_services s JOIN proxmox_clusters z ON z.id=s.cluster_id WHERE s.owner_id=? AND s.project_id=? AND s.kind='secrets' ORDER BY s.id DESC",[$owner,projectId()]);
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<?php require __DIR__.'/../includes/app_head.php'; ?>
<title>Секреты проекта | <?=panelNameHtml()?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="/css/workspace.css?v=15"><link rel="stylesheet" href="/css/workspace-navigation.css?v=1">
<link rel="stylesheet" href="/css/private-networks.css?v=7"><link rel="stylesheet" href="/css/services.css?v=1">
<style>
.vault-ui .pn-card{padding:18px;margin-bottom:14px}
.vault-ui .v-row{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.vault-ui .v-row>strong{flex:1;overflow-wrap:anywhere}
.vault-ui .v-row input,.vault-ui select{padding:10px;border-radius:8px;border:1px solid #879ba980;background:var(--workspace-surface,Canvas);color:inherit;max-width:100%;min-width:0}
.vault-ui details summary{cursor:pointer;font-weight:600}
.vault-ui details[open] summary{margin-bottom:15px}
.vault-ui .v-actions{padding-top:14px;margin-top:14px;border-top:1px solid #879ba944}
.vault-ui small{opacity:.8}
</style>
</head><body class="workspace">
<?php require __DIR__.'/headers/workspace_nav.php'; ?>
<div class="workspace-layout"><?php require __DIR__.'/headers/workspace_sidebar.php'; ?>
<main class="private-networks svc vault-ui">
<header class="pn-heading"><div><h1>Секреты проекта</h1><p><?=secretEsc($scope['name'])?> · <?=count($secrets)?> записей</p></div></header>
<?php if(isset($_SESSION['secret_notice'])):?><p role="alert"><?=secretEsc($_SESSION['secret_notice'])?></p><?php unset($_SESSION['secret_notice']);endif ?>
<?php if(!projectReadOnly() && $zones): ?>
<details class="pn-card" <?=!$secrets?'open':''?>><summary><i class="fas fa-plus"></i> Добавить секрет</summary>
<form method="post" class="v-row" autocomplete="off"><?php secretFields() ?>
<input name="name" required maxlength="63" placeholder="Название" aria-label="Название">
<select name="zone" aria-label="Зона"><?php foreach($zones as $z):?><option value="<?=(int)$z['id']?>"><?=secretEsc($z['name'])?></option><?php endforeach ?></select>
<input type="password" required name="secret" placeholder="Значение секрета" autocomplete="new-password" aria-label="Значение секрета">
<button class="pn-button" name="action" value="create">Сохранить</button></form></details>
<?php elseif(!$secrets):?><section class="pn-card"><?=projectReadOnly()?'В проекте пока нет секретов.':'Хранилище секретов не включено в доступных зонах.'?></section><?php endif ?>
<?php foreach($secrets as $secret): ?>
<article class="pn-card">
<div class="v-row"><i class="fas fa-key"></i><strong><?=secretEsc($secret['name'])?></strong>
<small><?=secretEsc($secret['location'])?> · <?=secretEsc($secret['changed_at'])?></small><b><?=secretEsc(PS_STATES[$secret['state']])?></b></div>
<?php if(!projectReadOnly()):?><div class="v-row v-actions">
<?php if($secret['state']==='active'):?>
<form method="post" class="v-row" data-copy><?php secretFields($secret) ?>
<select name="version" aria-label="Версия"><?php for($i=(int)$secret['revision'];$i>0;$i--):?><option value="<?=$i?>">Версия <?=$i?></option><?php endfor ?></select>
<button type="button" class="pn-button pn-secondary" disabled>Скопировать</button><small role="status"></small></form>
<form class="v-row" method="post" autocomplete="off"><?php secretFields($secret) ?>
<input type="password" name="secret" autocomplete="new-password" required aria-label="Новое значение" placeholder="Новое значение">
<button name="action" value="rotate" class="pn-button">Новая версия</button></form>
<?php endif ?>
<form method="post" data-confirm="<?= $secret['state']==='active'?'Отозвать доступ ко всем версиям?':'Удалить все версии без возможности восстановления?' ?>"><?php secretFields($secret) ?>
<button name="action" class="pn-button pn-danger" value="<?= $secret['state']==='active'?'revoke':'delete' ?>"><?= $secret['state']==='active'?'Отозвать':'Удалить' ?></button></form>
</div><?php endif ?></article><?php endforeach ?>
</main></div>
<script nonce="<?=$integrationNonce?>">
document.querySelectorAll('[data-confirm]').forEach(f=>f.onsubmit=()=>confirm(f.dataset.confirm));
document.querySelectorAll('[data-copy]').forEach(f=>{
    const b=f.querySelector('button'),m=f.querySelector('small');
    b.disabled=false;
    b.onclick=async()=>{
        b.disabled=true;
        try{
            const data=new FormData(f);data.set('action','reveal');
            const r=await fetch('/templates/secrets.php',{method:'POST',body:data,cache:'no-store',redirect:'error'});
            if(!r.ok)throw Error();
            await navigator.clipboard.writeText((await r.json()).value);
            m.textContent='Скопировано';
        }catch{m.textContent='Не удалось скопировать';}
        finally{b.disabled=false;setTimeout(()=>m.textContent='',3000);}
    };
});
</script></body></html>
