<?php
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/vault.php';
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
function secretInput(){?>
<div class="v-value">
<label>Значение<input name="secret" type="password" required autocomplete="new-password" placeholder="Введите значение"></label>
<label hidden>Текстовый файл до 16 КиБ<input type="file" disabled name="secret_file" required></label>
<button class="pn-button pn-secondary" type="button" data-switch title="Переключить способ ввода">Из файла</button>
</div>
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
        if(in_array($action,['create','rotate'],true)){
            $file=$_FILES['secret_file']??null;
            if($file && $file['error']!==UPLOAD_ERR_NO_FILE){
                if(($_POST['secret']??'')!=='') throw new DomainException('Выберите один источник значения.');
                if($file['error']!==UPLOAD_ERR_OK || $file['size']>16384 || !is_uploaded_file($file['tmp_name']))
                    throw new DomainException('Не удалось загрузить файл. Лимит — 16 КиБ.');
                $text=file_get_contents($file['tmp_name']);
                if(!is_string($text) || !preg_match('//u',$text) || str_contains($text,chr(0)))
                    throw new DomainException('Нужен текстовый файл UTF-8, например PEM или OpenSSH.');
                $_POST['secret']=$text;
            }
        }
        if ($action==='create' && in_array($_POST['secret_type']??'', ['sshgen','acme'],true)) {
            vaultOrder($pdo,(int)$_SESSION['user']['id'],projectId(),$_POST);
            header('Location: /templates/secrets.php',true,303);
            exit;
        }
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
$domains=vaultZones($pdo,$owner,projectId());
$types=PS_SECRET_TYPES+['sshgen'=>'Создать SSH Ed25519','acme'=>"Выпустить Let’s Encrypt"];
$zones=psZones($pdo,$owner,'secrets');
$secrets=psRows($pdo,"SELECT s.id,s.name,s.state,s.details,s.revision,s.changed_at,z.name location FROM project_services s JOIN proxmox_clusters z ON z.id=s.cluster_id WHERE s.owner_id=? AND s.project_id=? AND s.kind='secrets' ORDER BY s.id DESC",[$owner,projectId()]);
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<?php require __DIR__.'/../includes/app_head.php'; ?>
<title>Секреты проекта | <?=panelNameHtml()?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="/css/workspace.css?v=15"><link rel="stylesheet" href="/css/workspace-navigation.css?v=1">
<link rel="stylesheet" href="/css/private-networks.css?v=7"><link rel="stylesheet" href="/css/services.css?v=1">
<style>
.vault-ui{container-type:inline-size;font-size:14px}
.vault-ui .pn-card{padding:15px 18px;margin-bottom:12px}

.vault-ui .pn-card,.vault-ui label,.vault-ui form{min-width:0}
.vault-ui summary{font-size:14px;cursor:pointer;color:var(--svc-accent)}
.vault-ui summary i{margin-inline:6px}
.vault-ui .v-row,.vault-ui .v-value,.vault-ui .v-bar{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
.vault-ui .v-row>strong{overflow-wrap:anywhere}
.vault-ui .v-bar{margin-top:14px;justify-content:space-between}
.vault-ui .v-bar small{flex:1;min-width:170px}
.vault-ui .v-fields{display:grid;grid-template-columns:1.2fr 1fr 1fr;gap:12px;margin-top:14px}
.vault-ui label{display:grid;gap:5px;font-size:13px}
.vault-ui .v-value{margin-top:10px;align-items:end}
.vault-ui .v-value label{flex:1;min-width:min(170px,100%)}
.vault-ui :is(input,select,.pn-button){font-size:13px;height:38px;min-height:38px;max-width:100%;padding:7px 10px}
.vault-ui :is(input,select){font-weight:400}
.vault-ui .v-actions{margin-left:auto}
.vault-ui .v-actions select{width:auto}
.vault-ui .v-row small:empty{display:none}
.vault-ui .v-edit{border-top:1px solid var(--svc-line);padding-top:12px;margin-top:12px}
.vault-ui .v-edit form{max-width:680px}
.vault-ui .v-help p{line-height:1.55;margin:12px 0 0}
.vault-ui .v-toggle {display:flex;gap:8px;align-items:center;margin:12px 0}
.vault-ui .v-toggle input {width:16px;height:16px;min-height:0;flex:none}
.vault-ui code {overflow-wrap:anywhere;user-select:all}
.vault-ui [hidden]{display:none!important}
.vault-ui .pn-button:hover{filter:brightness(.92)}

@container(max-width:610px){.vault-ui .v-fields{grid-template-columns:1fr}.vault-ui .pn-card{padding:14px}.vault-ui .v-value label{flex-basis:100%}}
</style>
<link rel="stylesheet" href="/css/service-rows.css?v=3">
<script defer src="/js/service-rows.js?v=1"></script>
</head><body class="workspace">
<?php require __DIR__.'/headers/workspace_nav.php'; ?>
<div class="workspace-layout"><?php require __DIR__.'/headers/workspace_sidebar.php'; ?>
<main class="private-networks svc service-list vault-ui">
<header class="pn-heading"><div><h1>Секреты проекта</h1><p><?=secretEsc($scope['name'])?> · Секретов — <?=count($secrets)?></p></div><div class="sr-tools"></div></header>
<?php if(isset($_SESSION['secret_notice'])):?><p role="alert"><?=secretEsc($_SESSION['secret_notice'])?></p><?php unset($_SESSION['secret_notice']);endif ?>
<details id="sr-info" class="sr-info"><summary>Как работать с секретами</summary>
<p>Для пароля или токена введите значение. Для SSH-ключа или сертификата выберите «Из файла». Поддерживается текст UTF-8 до 16 КиБ.</p>
<p>Название видно всем участникам проекта. Не указывайте в нём сам секрет.</p>
<p>Выберите версию и нажмите «Скопировать». «Новая версия» сохраняет прежние значения.</p>
<p>«Отозвать» закрывает доступ в панели ко всем версиям. У поставщика сервиса ключ нужно отозвать отдельно.</p>
</details>

<?php if(!projectReadOnly() && $zones): ?>
<details id="sr-create" class="pn-card sr-create"><summary>Добавить секрет</summary>
<form method="post" enctype="multipart/form-data" autocomplete="off"><?php secretFields() ?>
<div class="v-fields">
<label>Название<input name="name" required minlength="2" maxlength="63" placeholder="prod-api" title="От 2 до 63 символов. Латиница, цифры, точка, дефис и подчёркивание"></label>
<label>Тип<select name="secret_type"><?php foreach($types as $key=>$caption):?><option value="<?=$key?>"><?=$caption?></option><?php endforeach ?></select></label>
<label>Зона<select name="zone"><?php foreach($zones as $z):?><option value="<?=(int)$z['id']?>"><?=secretEsc($z['name'])?></option><?php endforeach ?></select></label>
</div>
<label class="v-toggle" hidden data-api><input type="checkbox" name="generate_api" value="1"> Сгенерировать случайный API-ключ для приложения</label>
<div hidden data-acme>
<div class="v-fields">
<label>Домен проекта<select name="dns_id" required disabled><option value="">Выберите зону</option><?php foreach($domains as $d):?><option value="<?=(int)$d['id']?>"><?=secretEsc($d['name'])?></option><?php endforeach ?></select></label>
<label>Поддомен<input name="prefix" placeholder="Необязательно" disabled></label>
<label class="v-toggle"><input type="checkbox" name="wildcard" disabled> Включить *.</label>
</div>
<?php if(!$domains):?><p><a href="/templates/dns.php">Добавьте и делегируйте публичную DNS-зону</a></p><?php endif ?>
<p data-names></p>
<label class="v-toggle"><input type="checkbox" name="agree" required disabled> <span>Принимаю <a href="https://letsencrypt.org/repository/">условия Let’s Encrypt</a> и публикацию имён в открытых журналах. Продление автоматическое.</span></label>
</div>
<?php secretInput() ?>
<div class="v-bar"><small>Значение смогут скопировать администраторы и редакторы проекта.</small>
<button class="pn-button" name="action" value="create">Сохранить</button></div>
</form></details>
<?php else:?><section class="pn-card"><?=projectReadOnly()?'Режим просмотра. Значения секретов скрыты.':'Хранилище секретов не включено в доступных зонах.'?></section><?php endif ?>
<?php if(!$secrets && $zones): ?><p class="sr-empty">В проекте пока нет секретов.</p><?php endif ?><?php foreach($secrets as $secret): $active=$secret['state']==='active';
$meta=json_decode($secret['details'],true);
$type=$meta['type']??'text';
$managed=in_array($type,['sshgen','acme'],true);
$revoked=$secret['state']==='revoked'; ?>
<?php
$icon=match($type){'acme','pem'=>'certificate','ssh','sshgen'=>'key','api'=>'code',default=>'lock'};
$kind=match($type){'acme'=>'TLS · Let’s Encrypt','sshgen'=>'SSH · Ed25519',default=>$types[$type]??'Текст'};
?>
<details class="pn-card sr-row">
<summary><i class="fas fa-<?=$icon?>" aria-hidden="true"></i><span><?=secretEsc($secret['name'])?></span><span class="sr-type"><?=secretEsc($kind)?></span>

<span class="sr-state" data-state="<?=secretEsc($secret['state'])?>"><?=secretEsc(['queued'=>'В очереди','failed'=>'Ошибка выпуска'][$secret['state']]??PS_STATES[$secret['state']])?></span>
</summary><div class="sr-body">
<div class="sr-meta"><span>Версия<b>v<?=(int)$secret['revision']?></b></span><span>Зона<b><?=secretEsc($secret['location'])?></b></span><span>Обновлено<b><?=secretEsc($secret['changed_at'])?></b></span>
<?php if($type==='acme' && $active):?><span>Действует до<b><?=gmdate('d.m.Y H:i',$meta['expires'])?> UTC</b></span><span>Автопродление<b><?=gmdate('d.m.Y',$meta['next'])?></b></span><?php endif ?>
</div>
<?php if($type==='acme'):?>
<p><strong><?=secretEsc($meta['domain'])?></strong><?=!empty($meta['wildcard'])?' · *.'.secretEsc($meta['domain']):''?></p>
<?php if($active):?><p><?=time()>=$meta['expires']?'Срок истёк':'Осталось '.ceil(($meta['expires']-time())/86400).' дн.'?> · <a href="/templates/load_balancers.php">Балансировщики</a></p>
<small>При копировании версии вы получите цепочку PEM и закрытый ключ. Отзыв доступа в панели не аннулирует сертификат у центра сертификации.</small><?php endif ?>
<?php elseif($type==='sshgen' && $active):?><p>Открытый ключ</p><code><?=secretEsc($meta['public'])?></code><small>Кнопка «Скопировать» копирует закрытый ключ OpenSSH.</small><?php endif ?>
<?php if(!$revoked && isset($meta['error'])):?><p role="alert"><?=secretEsc(['dns'=>'Проверьте делегирование зоны','acme'=>'Не удалось пройти проверку DNS-01 или получить сертификат','access'=>'Проверьте доступ к проекту и зоне','store'=>'Ошибка хранения','ssh'=>'Ошибка генерации'][$meta['error']]??'Ошибка')?> · Повтор <?=gmdate('d.m.Y H:i',$meta['next'])?> UTC</p><?php endif ?>
<?php if(!projectReadOnly() && $active && !$managed):?>
<details class="v-edit"><summary>Новая версия</summary>
<form method="post" enctype="multipart/form-data" autocomplete="off"><?php secretFields($secret);secretInput() ?>
<?php if($type==='api'):?><label class="v-toggle"><input type="checkbox" name="generate_api" value="1"> Сгенерировать новый API-ключ</label><?php endif ?>
<div class="v-bar"><button name="action" value="rotate" class="pn-button">Сохранить новую версию</button></div></form>
</details><?php endif ?><?php if(!projectReadOnly()):?><div class="v-row v-actions">
<?php if($active):?>
<form method="post" class="v-row" data-copy><?php secretFields($secret) ?>
<select name="version" aria-label="Версия"><?php for($i=(int)$secret['revision'];$i>0;$i--):?><option value="<?=$i?>">Версия <?=$i?></option><?php endfor ?></select>
<button type="button" class="pn-button pn-secondary" disabled>Скопировать</button><small role="status"></small></form>
<?php endif ?>
<form method="post" data-confirm="<?=$revoked===false?'Закрыть доступ ко всем версиям в панели? Сам ключ у поставщика останется активным.':'Удалить все версии без возможности восстановления?'?>"><?php secretFields($secret) ?>
<button name="action" class="pn-button pn-danger" value="<?=$revoked?'delete':'revoke'?>"><?=$revoked?'Удалить':'Отозвать доступ'?></button></form>
</div><?php endif ?></div></details><?php endforeach ?>
</main></div>
<script nonce="<?=$integrationNonce?>">
document.querySelectorAll('[data-switch]').forEach(button=>{
    const form=button.form, text=form.elements.secret, file=form.elements.secret_file;
    function setFileMode(on){
        text.disabled=text.parentElement.hidden=on;
        file.disabled=file.parentElement.hidden=!on;
        button.textContent=on?'Ввести текст':'Из файла';
    }
    button.onclick=()=>setFileMode(file.disabled);
    const api=form.querySelector('[name=generate_api]'),kind=form.querySelector('[name=secret_type]');
    const cert=form.querySelector('[data-acme]');
    function update(){
        const type=kind?.value || 'api';
        const manual=!['sshgen','acme'].includes(type) && !(type==='api' && api?.checked);
        if(api) api.disabled=type!=='api';
        if(cert){
            form.querySelector('[data-api]').hidden=type!=='api';
            cert.hidden=type!=='acme';
            cert.querySelectorAll('input,select').forEach(el=>el.disabled=cert.hidden);
            const zone=form.elements.dns_id;
            const name=[form.elements.prefix.value.trim(),zone.selectedOptions[0]?.textContent].filter(Boolean).join('.');
            cert.querySelector('[data-names]').textContent=zone.value ? name+(form.elements.wildcard.checked?' · *.'+name:'') : '';
        }
        button.parentElement.hidden=!manual;
        text.disabled=!manual || text.parentElement.hidden;
        file.disabled=!manual || file.parentElement.hidden;
    }
    form.addEventListener('input',update);
    form.addEventListener('change',update);
    update();
    text.onpaste=e=>{
        if(/[\r\n]/.test(e.clipboardData.getData('text'))){
            e.preventDefault();
            text.setCustomValidity('Для многострочного значения выберите «Из файла».');
            text.reportValidity();
        }
    };
    text.oninput=()=>text.setCustomValidity('');
    file.onchange=()=>file.setCustomValidity(file.files[0]?.size>16384?'Максимальный размер файла — 16 КиБ.':'');
});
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
