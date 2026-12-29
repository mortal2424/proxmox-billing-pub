<?php
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/service_runtime.php';
require_once __DIR__.'/../includes/panel_appearance.php';
checkAuth();
header('Cache-Control: no-store');
$pdo=(new Database())->getConnection();
$post=$_SERVER['REQUEST_METHOD']==='POST';
$owner=projectBind($pdo,$post);
$actor=(int)$_SESSION['user']['id'];
$scope=$GLOBALS['hv_project_scope'];
$provider=new LoadBalancer();
$workspaceLite=true;
function lbEsc($value): string {return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function lbFields(int $id,int $revision): void { ?>
<input type="hidden" name="form_csrf" value="<?= lbEsc(formCsrfToken()) ?>">
<input type="hidden" name="project" value="<?= projectId() ?>">
<input type="hidden" name="id" value="<?= $id ?>">
<input type="hidden" name="revision" value="<?= $revision ?>">
<?php }
if ($post) {
    requirePostCsrf();
    try {
        if ((int)($_POST['project']??-1)!==projectId()) throw new DomainException('Активный проект изменился.');
        if (($_POST['action']??'')==='tls') {
            lbTlsChange($pdo,$actor,projectId(),$_POST);
        } elseif (in_array($_POST['action']??'', ['deploy','resume','destroy'],true)) {
            lbAction($pdo,$actor,projectId(),$_POST);
        } else serviceChange($pdo,$provider,$actor,projectId(),$_POST);
    } catch (Throwable $e) {
        $_SESSION['lb_error']=$e instanceof DomainException?$e->getMessage():'Не удалось сохранить настройки.';
        if (!$e instanceof DomainException) error_log('LB save: '.get_class($e).' '.$e->getCode());
    }
    header('Location: /templates/load_balancers.php',true,303);
    exit;
}
$certificates=vaultCertificates($pdo,$owner,projectId());
function lbCertificateSelect($certificates,$selected){ ?>
<label title="HAProxy принимает HTTPS и отправляет HTTP на серверы пула">Сертификат TLS<select name="certificate">
<option value="0">Без TLS · HTTP</option>
<?php if($selected && !isset($certificates[$selected])):?><option selected disabled>Сертификат недоступен</option><?php endif ?>
<?php foreach($certificates as $cid=>$cert):?><option value="<?=(int)$cid?>" <?=$cid==$selected?'selected':''?>><?=lbEsc($cert['domain'].($cert['wildcard']?' + *.':'').' · '.gmdate('d.m.Y',$cert['expires']))?></option><?php endforeach ?>
</select></label>
<?php }
$plans=servicePlans($pdo,$provider->kind());
$nets=LoadBalancer::networks($pdo,$scope);
$servers=[];
foreach ($nets as $key=>$net) $servers[$key]=LoadBalancer::members($pdo,$scope,$key);
$services=array_column(serviceRows($pdo,'SELECT * FROM managed_services WHERE user_id=? AND project_id=? AND kind=? ORDER BY id DESC',
    [$owner,projectId(),$provider->kind()]),null,'id');
$instances=array_column(serviceRows($pdo,'SELECT * FROM managed_instances WHERE user_id=? AND project_id=?',[$owner,projectId()]),null,'service_id');
$enabled=array_column(serviceRows($pdo,'SELECT node_id FROM managed_service_nodes WHERE enabled=1'),'node_id');
$edit=isset($instances[(int)($_GET['edit']??0)])?null:($services[(int)($_GET['edit']??0)]??null);
$phases=['requested'=>'В очереди','cloning'=>'Создаём ВМ','starting'=>'Настраиваем HAProxy','active'=>'Работает','stopping'=>'Останавливаем','paused'=>'Остановлен','removing'=>'Удаление','error'=>'Ошибка'];
$spec=json_decode($edit['spec']??'{}',true);
$selected=$spec['network']??array_key_first(array_filter($servers))??array_key_first($nets);
$states=['queued'=>'Проверяем','prepared'=>'План готов','error'=>'Нужна проверка'];
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<?php require __DIR__.'/../includes/app_head.php'; ?>
<title>Балансировщики | <?= panelNameHtml() ?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="/css/workspace.css?v=15"><link rel="stylesheet" href="/css/workspace-navigation.css?v=1">
<link rel="stylesheet" href="/css/private-networks.css?v=7"><link rel="stylesheet" href="/css/services.css?v=1">
<link rel="stylesheet" href="/css/service-rows.css?v=3">
<script defer src="/js/service-rows.js?v=1"></script>
</head><body class="workspace">
<?php require __DIR__.'/headers/workspace_nav.php'; ?>
<div class="workspace-layout"><?php require __DIR__.'/headers/workspace_sidebar.php'; ?>
<main class="private-networks svc service-list">
<header class="pn-heading"><div><h1>Балансировщики</h1><p><?= lbEsc($scope['name']) ?> · HAProxy · <?= count($services) ?> конфигураций</p></div>
<div class="sr-tools"><a class="pn-button pn-secondary" href="/templates/my_networks.php"><i class="fas fa-network-wired"></i> Мои сети</a></div></header>
<details id="sr-info" class="sr-info"><summary>Справка и оплата</summary><i class="fas fa-compass"></i> Подготовка плана бесплатна. После запуска оплачивается только тариф балансировщика.</details>
<?php if(isset($_SESSION['lb_error'])): ?><p role="alert" class="pn-alert pn-error"><?= lbEsc($_SESSION['lb_error']) ?></p><?php unset($_SESSION['lb_error']); endif ?>
<?php if (!projectReadOnly()): ?>
<details id="sr-create" class="pn-card svc-editor sr-create" <?= $edit?'open':'' ?>>
<summary><?= $edit?'Изменить настройки':'Создать балансировщик' ?></summary>
<?php if(!$nets): ?><p>В этом проекте нет готовых приватных сетей.</p><a class="pn-button" href="/templates/my_networks.php">Создать сеть</a>
<?php else: ?>
<form method="post" id="lb-config">
<?php lbFields((int)($edit['id']??0),(int)($edit['revision']??0)) ?>
<input type="hidden" name="action" value="save">
<div class="svc-fields">
<label>Название<input name="name" maxlength="64" placeholder="web-production" value="<?= lbEsc($edit['name']??'') ?>" required></label>
<label>Приватная сеть<select name="network" required>
<?php foreach($nets as $key=>$net): ?><option value="<?= $key ?>" <?= $key==$selected?'selected':'' ?>><?= lbEsc($net['name'].' · '.$net['node_name'].' · '.$net['subnet']) ?></option><?php endforeach ?>
</select></label>
<label>Тариф сервиса<select name="plan_id" required>
<?php foreach($plans as $plan): ?><option value="<?= $plan['id'] ?>" <?= $plan['id']==($edit['plan_id']??0)?'selected':'' ?>><?= lbEsc($plan['title']) ?> · <?= $plan['vcpu'] ?> vCPU · <?= $plan['ram_mib']/1024 ?> ГиБ · <?= $plan['disk_gib'] ?> ГиБ SSD · <?= $plan['hourly_price']===null?'цена не задана':lbEsc($plan['hourly_price']).' ₽/ч' ?></option><?php endforeach ?>
</select></label></div>
<h2>Входящие подключения</h2>
<div class="svc-fields svc-listener">
<label>Протокол<select name="mode"><option value="http">HTTP</option><option value="tcp" <?= ($spec['mode']??'')==='tcp'?'selected':'' ?>>TCP / TLS passthrough</option></select></label>
<label>Порт<input name="port" type="number" min="1" max="65535" value="<?= (int)($spec['port']??80) ?>" required></label>
<?php lbCertificateSelect($certificates,$spec['certificate']??0) ?>
<label>Алгоритм<select name="algorithm"><?php foreach(LoadBalancer::ALGORITHMS as $k=>$v): ?><option value="<?= $k ?>" <?= ($spec['algorithm']??'')===$k?'selected':'' ?>><?= lbEsc($v) ?></option><?php endforeach ?></select></label>
<label title="Проверка каждые 5 секунд. Рабочими считаются ответы HTTP 2xx и 3xx.">Путь проверки<input name="path" maxlength="120" value="<?= lbEsc(($spec['path']??'')?:'/') ?>"></label>
</div>
<h2>Серверы <small id="lb-count"></small></h2>
<?php foreach($servers as $key=>$members): ?>
<fieldset data-network="<?= $key ?>" <?= $key==$selected?'':'disabled hidden' ?> aria-label="Серверы сети">
<?php if(!$members): ?><p>Подключите к этой сети ВМ или контейнер в разделе «Мои сети».</p><?php endif ?>
<?php foreach($members as $guest=>$member): $target=$spec['targets'][$guest]??null; ?>
<div class="svc-target">
<label><input type="checkbox" name="targets[<?= $guest ?>][enabled]" <?= $target?'checked':'' ?>>
<span><?= lbEsc($member['hostname']) ?><small><?= $member['vm_type']==='lxc'?'LXC':'ВМ' ?> №<?= (int)$member['vm_id'] ?> · <?= lbEsc($member['slot']) ?><?= $member['status']==='running'?'':' · остановлен' ?></small></span></label>
<label>Порт<input type="number" name="targets[<?= $guest ?>][port]" min="1" max="65535" required value="<?= (int)($target['port']??80) ?>"></label>
<label title="Относительная доля нагрузки от 1 до 256">Вес<input type="number" name="targets[<?= $guest ?>][weight]" min="1" max="256" required value="<?= (int)($target['weight']??1) ?>"></label>
</div>
<?php endforeach ?></fieldset><?php endforeach ?>
<footer><?php if($edit): ?><a href="/templates/load_balancers.php">Отмена</a><?php endif ?>
<button class="pn-button" type="submit"><i class="fas fa-check"></i> Подготовить конфигурацию</button></footer></form>
<?php endif ?></details><?php endif ?>
<?php if(!$services): ?><p class="sr-empty">В проекте пока нет балансировщиков.</p><?php endif ?>
<?php foreach($services as $service):
$key=(int)$service['id'];
$live=$instances[$key]??null;
$rate=$plans[$service['plan_id']];
$s=json_decode($service['spec'],true);
$artifact=json_decode($service['artifact']??'null',true);
$net=$nets[$s['network']]??null;
$stale=!$net || array_diff_key($s['targets'],$servers[$s['network']]??[]);
?>
<details class="pn-card sr-row">
<summary><i class="fas fa-scale-balanced" aria-hidden="true"></i><span><?=lbEsc($service['name'])?></span>
<span class="sr-type"><?=lbEsc(empty($s['certificate'])?strtoupper($s['mode']):'HTTPS')?> · <?=(int)$s['port']?> · Серверов <?=count($s['targets'])?></span>
<span class="sr-state" data-state="<?=lbEsc($live['state']??$service['state'])?>"><?= $live?lbEsc($phases[$live['state']]??'Неизвестно'):($stale?'Сеть изменилась':lbEsc($states[$service['state']]??'Неизвестно')) ?></span></summary><div class="sr-body">
<p><?= lbEsc($net['name']??'Сеть недоступна') ?> · <?= lbEsc((empty($s['certificate'])?strtoupper($s['mode']):'HTTPS').':'.$s['port']) ?> · <?= lbEsc(LoadBalancer::ALGORITHMS[$s['algorithm']]) ?> · Серверов <?= count($s['targets']) ?> · <?= lbEsc($plans[$service['plan_id']]['title']) ?></p>
<?php if($live): ?>
<div class="lb-live">
<strong><?= lbEsc($live['address']) ?>:<?= (int)$s['port'] ?></strong>
<span><?= number_format($live['hourly_cents']/100,2,',',' ') ?> ₽/ч</span>
<span><?= (int)$live['vcpu'] ?> vCPU · <?= (int)$live['ram_mib'] ?> МиБ · <?= (int)$live['disk_gib'] ?> ГиБ</span>
<?php if($live['paid_until']>time()): ?><span>Оплачено до <?= date('d.m H:i',$live['paid_until']) ?> (<?= lbEsc(date('T')) ?>)</span><?php endif ?>
</div>
<?php if(!projectReadOnly() && $live['state']==='active' && $s['mode']==='http'):?>
<form method="post" class="pn-actions" onsubmit="return confirm('Изменить TLS на текущем порту и перезапустить HAProxy? Активные соединения могут прерваться.')">
<?php lbFields($key,(int)$service['revision']); lbCertificateSelect($certificates,$s['certificate']??0); ?>
<input type="hidden" name="instance" value="<?=(int)$live['id']?>">
<a href="/templates/secrets.php">Секреты проекта</a>
<button name="action" value="tls" class="pn-button">Применить TLS</button>
</form>
<?php if(!empty(json_decode($live['spec'],true)['tls_pending'])):?><small data-pending>Ожидает применения TLS</small><?php endif ?>
<?php endif ?>
<?php if($live['message']): ?><p role="status"><?= lbEsc($live['message']) ?></p><?php endif ?>
<?php if(!in_array($live['state'],['paused','active','error'],true)): ?><a data-pending href="/templates/load_balancers.php">Обновить статус</a><?php endif ?>
<?php if(!projectReadOnly() && $live['state']!=='removing'): ?>
<form method="post"><footer>
<?php lbFields($key,(int)$service['revision']) ?>
<input type="hidden" name="instance" value="<?= (int)$live['id'] ?>">
<?php if(in_array($live['state'],['paused','error'],true)): ?>
<button class="pn-button" name="action" value="resume" onclick="return confirm('Возобновить работу по указанному тарифу?')">Повторить запуск</button><?php endif ?>
<button class="pn-button pn-danger" name="action" value="destroy" onclick="return confirm('Удалить служебную ВМ и освободить адрес? Трафик прервётся. План и серверы сохранятся.')">Удалить служебную ВМ</button></footer></form>
<?php endif ?>
<?php elseif($service['state']==='queued'): ?><a data-pending href="/templates/load_balancers.php">Обновить статус</a>
<?php elseif($stale): ?><p>Выберите доступную сеть и серверы заново.</p>
<?php elseif($service['message']): ?><p role="alert"><?= lbEsc($service['message']) ?></p>
<?php elseif($artifact): $instance=$artifact['instance']; ?>
<p class="pn-muted">Служебная ВМ · <?= lbEsc($net['node_name']) ?> · <?= $rate['vcpu'] ?> vCPU · <?= $rate['ram_mib'] ?> МиБ RAM · <?= $rate['disk_gib'] ?> ГиБ диска</p>
<?php foreach($instance['warnings']??[] as $warning): ?><p class="pn-alert"><?= lbEsc($warning) ?></p><?php endforeach ?>
<details><summary>Конфигурация HAProxy · <?= lbEsc($service['updated_at']) ?></summary>
<pre><?= lbEsc($artifact['haproxy']) ?></pre></details>
<?php endif ?>
<?php if(!$live && !projectReadOnly()): ?>
<?php if(!$stale && $artifact): ?>
<?php if(!$rate['hourly_price'] || !(float)$rate['hourly_price']): ?><p class="pn-muted">Запуск откроется после назначения цены тарифа.</p>
<?php elseif(!in_array($net['node_id'],$enabled)): ?><p class="pn-muted">Для этой ноды ещё не настроен шаблон HAProxy.</p>
<?php else: ?>
<form method="post" onsubmit="return confirm('Развернуть балансировщик за <?= number_format((float)$rate['hourly_price'],2,',',' ') ?> ₽/ч? Первый час оплачивается после подтверждения запуска, далее ежечасно.')">
<?php lbFields($key,(int)$service['revision']) ?>
<input type="hidden" name="quote" value="<?= lbQuote($rate) ?>">
<footer><button class="pn-button" name="action" value="deploy">Запустить за <?= number_format((float)$rate['hourly_price'],2,',',' ') ?> ₽/ч</button></footer>
</form><?php endif;endif ?>
<footer><a class="pn-button pn-secondary" href="?edit=<?= $key ?>">Изменить</a>
<form method="post" onsubmit="return confirm('Удалить план балансировщика? Серверы останутся без изменений.')">
<?php lbFields($key,(int)$service['revision']) ?><button class="pn-button pn-danger" name="action" value="delete">Удалить план</button></form></footer><?php endif ?>
</div></details><?php endforeach ?>
</main></div>
<script>
if(document.querySelector('[data-pending]')){
    const poll=setInterval(()=>{
        if(!document.hidden && !document.querySelector('.service-list details[open]')) {
            clearInterval(poll);
            location.reload();
        }
    },15000);
}
const lbForm=document.getElementById('lb-config');
if (lbForm) {
    const sync=()=>{
        const tcp=lbForm.elements.mode.value==='tcp';
        lbForm.elements.certificate.disabled=tcp;
        lbForm.elements.certificate.parentElement.hidden=tcp;
        lbForm.elements.path.disabled=tcp;
        lbForm.elements.path.parentElement.hidden=tcp;
        let count=0;
        for (const group of lbForm.querySelectorAll('fieldset')) {
            group.disabled=group.hidden=group.dataset.network!==lbForm.elements.network.value;
            if (group.disabled) continue;
            for(const row of group.querySelectorAll('.svc-target')){
                const active=row.querySelector('input[type=checkbox]').checked;
                if(active) count++;
                for(const field of row.querySelectorAll('input[type=number]')) field.disabled=!active;
            }
        }
        document.getElementById('lb-count').textContent=count+' / 32';
        lbForm.querySelector('button[type=submit]').disabled=!count||count>32;
    };
    lbForm.elements.certificate.addEventListener('change',()=>{
        if(lbForm.elements.certificate.value!=='0' && lbForm.elements.port.value==='80')lbForm.elements.port.value='443';
    });
    lbForm.addEventListener('change',sync);
    sync();
}
</script></body></html>
