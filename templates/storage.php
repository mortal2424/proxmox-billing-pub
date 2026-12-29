<?php
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/haproxy_runtime.php';
require_once __DIR__.'/../includes/panel_appearance.php';
checkAuth();
header('Cache-Control: no-store');
$pdo=(new Database())->getConnection();
$post=$_SERVER['REQUEST_METHOD']==='POST';
$owner=projectBind($pdo,$post);
$actor=(int)$_SESSION['user']['id'];
$scope=$GLOBALS['hv_project_scope'];
$workspaceLite=true;
function stEsc($s){return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function stFields($kind){?>
<input type="hidden" name="project" value="<?=projectId()?>">
<input type="hidden" name="form_csrf" value="<?=stEsc(formCsrfToken())?>">
<input type="hidden" name="kind" value="<?=stEsc($kind)?>">
<?php }
$types=['shares'=>['NFS','SMB'],'objects'=>['S3','Swift']];
if($post){
 requirePostCsrf();
 try{
    $kind=$_POST['kind']??'';
    if(!isset($types[$kind]) || (int)($_POST['project']??-1)!==projectId())throw new DomainException('Обновите страницу проекта.');
    projectResolve($pdo,$actor,projectId(),true);
    $action=$_POST['action']??'';
    if($action==='create'){
        $plan=resetPlan($pdo,$kind);
        $size=filter_var($_POST['size'],FILTER_VALIDATE_INT);
        $name=trim($_POST['name']);
        $protocol=$_POST['protocol'];
        $net=serviceNetworks($pdo,$scope,$kind)[(int)$_POST['network']]??null;
        if(!$net || !$size || !preg_match('/^[a-z][a-z0-9-]{1,61}[a-z0-9]$/D',$name) || !in_array($protocol,$types[$kind],true))
            throw new DomainException('Проверьте сеть, протокол, размер и имя (3–63 символа латиницей).');
        storagePrice((string)$plan['hourly_price'],$size);
        $node=nodeProfileRow($pdo,(int)$net['node_id']);
        nodeCheckStorage(new ProxmoxApiClient($node,10),$node['node_name'],[$kind],$size,storageBinding($pdo,(int)$net['node_id']));
        $spec=['storage_kind'=>$kind,'protocol'=>$protocol,'name'=>$name,'size'=>$size,'node'=>$net['node_id'],'network'=>$net['id']];
        $pdo->prepare("INSERT INTO managed_services(user_id,project_id,kind,name,plan_id,spec,state,artifact,changed_by) VALUES(?,?,?,?,?,?,'prepared','{}',?)")
            ->execute([$owner,projectId(),$kind,$name,$plan['id'],json_encode($spec,JSON_THROW_ON_ERROR),$actor]);
        $id=(int)$pdo->lastInsertId();
        try{lbAction($pdo,$actor,projectId(),['id'=>$id,'revision'=>1,'quote'=>$_POST['quote'],'action'=>'deploy'],$kind);}
        catch(Throwable $e){
            $pdo->prepare('DELETE FROM managed_services WHERE id=? AND NOT EXISTS(SELECT 1 FROM managed_instances WHERE service_id=?)')->execute([$id,$id]);
            throw $e;
        }
    }elseif(in_array($action,['resume','destroy','access'],true)){
        $item=instanceOne($pdo,"SELECT i.*,s.name FROM managed_instances i JOIN managed_services s ON s.id=i.service_id WHERE s.kind=? AND i.user_id=? AND i.project_id=? AND i.service_id=? AND i.id=?",[$kind,$owner,projectId(),(int)$_POST['id'],(int)$_POST['instance']]);
        if($action==='access'){
            if($item['state']!=='active')throw new DomainException('Ресурс ещё не готов.');
            $shown=$item['id'];
        }else{
            if($action==='destroy' && ($_POST['confirm']??'')!==$item['name'])throw new DomainException('Для удаления введите имя хранилища.');
            lbAction($pdo,$actor,projectId(),$_POST,$kind);
        }
    }else throw new DomainException('Неизвестное действие.');
    if(!isset($shown)){header('Location: /templates/storage.php',true,303);exit;}
 }catch(Throwable $e){$error=$e instanceof DomainException?$e->getMessage():'Не удалось выполнить операцию. Проверьте уникальность имени и состояние сервиса.';}
}
function resetPlan($pdo,$kind){
    foreach(servicePlans($pdo,$kind) as $p)if($p['code']==='nas')return $p;
    throw new DomainException('Тариф ещё не настроен.');
}
$items=serviceRows($pdo,"SELECT i.*,s.name,s.kind,s.revision,p.name network_name FROM managed_instances i JOIN managed_services s ON s.id=i.service_id JOIN private_networks p ON p.id=i.network_id WHERE i.user_id=? AND i.project_id=? AND s.kind IN ('shares','objects') ORDER BY i.id DESC",[$owner,projectId()]);
$states=['active'=>'Работает','requested'=>'В очереди','starting'=>'Запуск','cloning'=>'Создание','paused'=>'Приостановлено','error'=>'Ошибка','removing'=>'Удаление','stopping'=>'Остановка'];
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<?php require __DIR__.'/../includes/app_head.php'; ?>
<title>Хранилища | <?= panelNameHtml() ?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="/css/workspace.css?v=15"><link rel="stylesheet" href="/css/workspace-navigation.css?v=1">
<link rel="stylesheet" href="/css/private-networks.css?v=7"><link rel="stylesheet" href="/css/services.css?v=1">
<link rel="stylesheet" href="/css/service-rows.css?v=3">
<script defer src="/js/service-rows.js?v=1"></script>
</head><body class="workspace">
<?php require __DIR__.'/headers/workspace_nav.php'; ?>
<div class="workspace-layout"><?php require __DIR__.'/headers/workspace_sidebar.php'; ?>
<main class="private-networks svc service-list">
<header class="pn-heading"><div><h1>Хранилища</h1><p><?=stEsc($scope['name'])?> · <?=count($items)?> ресурсов</p></div><div class="sr-tools"><a class="pn-button pn-secondary" href="/templates/my_networks.php">Мои сети</a></div></header>
<style>.hv-st{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,350px),1fr));gap:16px;margin-bottom:18px}.hv-st form,.hv-st label{display:grid;gap:8px}.hv-st .pn-card{margin:0;min-width:0;overflow-wrap:anywhere}.hv-st input,.hv-st select{width:100%;min-height:40px;padding:8px;border:1px solid var(--border,#ccd6df);border-radius:8px;color:inherit;background:transparent}.hv-st summary{cursor:pointer;padding:10px 0;font-weight:600}.hv-st code{user-select:all}</style>
<?php if(isset($error)):?><p class="pn-card" role="alert"><?=stEsc($error)?></p><?php endif?>
<details id="sr-info" class="sr-info"><summary>Справка по хранилищам</summary>Файловые хранилища NFS и SMB доступны в приватной сети. Для S3 и Swift доступен также HTTPS. Стоимость зависит от объёма и включает шлюз.</details>
<details id="sr-create" class="sr-create pn-card"><summary><?=projectReadOnly()?'Тарифы':'Создать хранилище'?></summary>
<div class="hv-st">
<?php foreach($types as $kind=>$protocols):$plan=resetPlan($pdo,$kind);$nets=serviceNetworks($pdo,$scope,$kind);?>
<section class="pn-card"><h2><?=stEsc($plan['title'])?></h2><p><?=implode(' / ',$protocols)?> · <?=$kind==='objects'?'HTTPS и приватная сеть':'Только приватная сеть'?></p>
<?php if(!$plan['hourly_price']):?>Заказы закрыты до назначения цены.
<?php elseif(!projectReadOnly() && !$nets):?>Нет подходящей приватной сети в доступных зонах.
<?php elseif(!projectReadOnly()):?>
<details><summary>Создать · <?=stEsc($plan['hourly_price'])?> ₽/ГиБ в час</summary>
<form method="post" data-rate="<?=stEsc($plan['hourly_price'])?>"><?php stFields($kind)?>
<input type="hidden" name="quote" value="<?=lbQuote($plan)?>">
<label>Название<input required name="name" pattern="[a-z][a-z0-9\-]{1,61}[a-z0-9]" placeholder="project-data"></label>
<label>Протокол<select name="protocol"><?php foreach($protocols as $v):?><option><?=$v?></option><?php endforeach?></select></label>
<label>Приватная сеть<select name="network"><?php foreach($nets as $n):?><option value="<?=(int)$n['id']?>"><?=stEsc($n['name'].' · '.$n['node_name'].' · '.$n['subnet'])?></option><?php endforeach?></select></label>
<label>Объём диска, ГиБ<input type="number" min="1" max="1024" value="10" required name="size"></label>
<output></output><button class="pn-button" name="action" value="create">Создать хранилище</button></form></details>
<?php endif?></section><?php endforeach?></div>
</details>
<?php if(!$items):?><p class="sr-empty">В проекте пока нет хранилищ.</p><?php endif ?>
<?php foreach($items as $i):$s=json_decode($i['spec'],true);?>
<details class="pn-card sr-row" <?=($shown??null)===$i['id']?'open':''?>>
<summary><i class="fas fa-<?=$i['kind']==='objects'?'cubes':'folder-open'?>" aria-hidden="true"></i><span><?=stEsc($i['name'])?></span>
<span class="sr-type"><?=stEsc($s['protocol'])?> · <?=(int)$s['size']?> ГиБ</span><span class="sr-state" data-state="<?=stEsc($i['state'])?>"><?=stEsc($states[$i['state']]??'Обработка')?></span></summary>
<div class="sr-body"><b><?=number_format($i['hourly_cents']/100,2,',',' ')?> ₽/ч</b>
<p><?=stEsc($i['network_name'].' · '.$i['address'])?></p>
<?php if($i['message']):?><p><?=stEsc($i['message'])?></p><?php endif?>
<?php if($i['state']==='active'):?>
<code><?=stEsc(match($s['protocol']){'NFS'=>$i['address'].':/','SMB'=>'//'.$i['address'].'/'.$i['name'],default=>'https://'.$i['marker'].'.s3.dvcloud.ru'})?></code>
<?php if($i['kind']==='objects'):?><p>S3 · path-style · hv:access<br>Swift · /auth/v1.0 · hv:access<br>Бакет / контейнер · <?=stEsc($i['name'])?></p><?php elseif($s['protocol']==='SMB'):?><p>Пользователь nobody</p><?php endif;endif?>
<?php if(!projectReadOnly() && $i['state']!=='removing'):?>
<form method="post"><?php stFields($i['kind'])?>
<input type="hidden" name="id" value="<?=(int)$i['service_id']?>"><input type="hidden" name="revision" value="<?=(int)$i['revision']?>"><input type="hidden" name="instance" value="<?=(int)$i['id']?>">
<?php if($i['state']==='active' && $s['protocol']!=='NFS'):?>
<?php if(($shown??null)===$i['id']):?><code><?=stEsc(storageSecret($i))?></code><?php else:?><button class="pn-button" name="action" value="access">Показать ключ</button><?php endif?>
<?php elseif(in_array($i['state'],['paused','error'],true)):?><button class="pn-button" name="action" value="resume">Повторить запуск</button><?php endif?>
<details><summary>Удалить хранилище</summary><label>Данные будут удалены безвозвратно. Введите имя ресурса<input name="confirm" autocomplete="off"></label><button class="pn-button" name="action" value="destroy">Удалить с данными</button></details></form><?php endif?></div></details><?php endforeach?>
</main></div>
<script>for(const f of document.querySelectorAll('form[data-rate]')){const update=()=>{f.querySelector('output').textContent=(Math.ceil(Math.round(Number(f.dataset.rate)*1e6)*Number(f.elements.size.value)/10000)/100).toFixed(2)+' ₽ за час с учётом шлюза'};f.oninput=update;update()}</script>
</body></html>
