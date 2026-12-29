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
$provider=new ManagedDatabase();
$workspaceLite=true;
function mdbEsc($value): string {return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function mdbFields(int $id,int $revision): void { ?>
<input type="hidden" name="form_csrf" value="<?= mdbEsc(formCsrfToken()) ?>">
<input type="hidden" name="project" value="<?= projectId() ?>">
<input type="hidden" name="id" value="<?= $id ?>">
<input type="hidden" name="revision" value="<?= $revision ?>">
<?php }
if ($post) {
    requirePostCsrf();
    try {
        if ((int)($_POST['project']??-1)!==projectId()) throw new DomainException('Активный проект изменился.');
        $action=$_POST['action']??'';
        if(in_array($action,['deploy','resume','destroy'],true)){
            lbAction($pdo,$actor,projectId(),$_POST,'database');
        } elseif(in_array($action,['save','delete'],true)){
            serviceChange($pdo,$provider,$actor,projectId(),$_POST);
        } else {
            $id=(int)($_POST['id']??0);
            withGuestOperationLocks(['service:'.$id],function()use($pdo,$actor,$owner,$id,$action){
                $vm=instanceOne($pdo,"SELECT i.* FROM managed_instances i JOIN managed_services s ON s.id=i.service_id AND s.kind='database' WHERE i.service_id=? AND i.user_id=? AND i.project_id=? AND i.id=?",[$id,$owner,projectId(),(int)($_POST['instance']??0)]);
                projectResolve($pdo,$actor,projectId(),true);
                if ($action==='reveal') {
                    $account=instanceOne($pdo,'SELECT secret FROM managed_db_accounts WHERE instance_id=? AND login=?',[$vm['id'],$_POST['login']]);
                    if($vm['state']!=='active') throw new DomainException('Экземпляр не запущен.');
                    projectEvent($pdo,$actor,projectId(),'db_reveal',['instance'=>$vm['id']]);
                    header('Content-Type: application/json');
                    echo json_encode(['password'=>decryptNodePassword($account['secret'])],JSON_THROW_ON_ERROR);
                    exit;
                }
                databaseTask($pdo,$vm,$actor,$_POST);
                projectEvent($pdo,$actor,projectId(),'db_'.$action,['instance'=>$vm['id']]);
            });
        }
    } catch (Throwable $e) {
        $_SESSION['mdb_error']=$e instanceof DomainException?$e->getMessage():'Не удалось сохранить настройки.';
        if (!$e instanceof DomainException) error_log('DB plan: '.get_class($e).' '.$e->getCode());
    }
    header('Location: /templates/databases.php',true,303);
    exit;
}
$plans=servicePlans($pdo,$provider->kind());
$nets=serviceNetworks($pdo,$scope,$provider->kind());
$services=array_column(serviceRows($pdo,'SELECT * FROM managed_services WHERE user_id=? AND project_id=? AND kind=? ORDER BY id DESC',
    [$owner,projectId(),$provider->kind()]),null,'id');
$instances=array_column(serviceRows($pdo,"SELECT i.*,s.sample,s.checked_at,s.backups,s.last_backup,s.last_attempt FROM managed_instances i LEFT JOIN managed_db_stats s ON s.instance_id=i.id WHERE i.user_id=? AND i.project_id=?",[$owner,projectId()]),null,'service_id');
$edit=isset($instances[(int)($_GET['edit']??0)])?null:$services[(int)($_GET['edit']??0)]??null;
$spec=json_decode($edit['spec']??'{}',true);
$selected=$spec['network']??array_key_first($nets);
$states=['queued'=>'Проверяем','prepared'=>'Проверено','error'=>'Ошибка проверки'];
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<?php require __DIR__.'/../includes/app_head.php'; ?>
<title>Базы данных | <?= panelNameHtml() ?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="/css/workspace.css?v=15"><link rel="stylesheet" href="/css/workspace-navigation.css?v=1">
<link rel="stylesheet" href="/css/private-networks.css?v=7"><link rel="stylesheet" href="/css/services.css?v=1">
<link rel="stylesheet" href="/css/service-rows.css?v=3">
<script defer src="/js/service-rows.js?v=1"></script>
</head><body class="workspace">
<?php require __DIR__.'/headers/workspace_nav.php'; ?>
<div class="workspace-layout"><?php require __DIR__.'/headers/workspace_sidebar.php'; ?>
<main class="private-networks svc service-list">
<header class="pn-heading"><div><h1>Базы данных</h1><p><?= mdbEsc($scope['name']) ?> · PostgreSQL и MySQL · <?= count($services) ?> конфигураций</p></div>
<div class="sr-tools"><a class="pn-button pn-secondary" href="/templates/my_networks.php"><i class="fas fa-network-wired"></i> Мои сети</a></div></header>
<details id="sr-info" class="sr-info"><summary>Справка и оплата</summary>Проверка размещения бесплатна. После запуска оплачивается тариф БД, включая служебную ВМ.</details>
<?php if(isset($_SESSION['mdb_error'])): ?><p role="alert" class="pn-alert pn-error"><?= mdbEsc($_SESSION['mdb_error']) ?></p><?php unset($_SESSION['mdb_error']); endif ?>
<?php if (!projectReadOnly()): ?>
<details id="sr-create" class="pn-card svc-editor sr-create" <?= $edit?'open':'' ?>>
<summary><?= $edit?'Изменить настройки':'Создать план БД' ?></summary>
<?php if(!$nets): ?><p>В этом проекте нет готовых приватных сетей.</p><a class="pn-button" href="/templates/my_networks.php">Создать сеть</a>
<?php else: ?>
<form method="post" id="db-config">
<?php mdbFields((int)($edit['id']??0),(int)($edit['revision']??0)) ?>
<input type="hidden" name="action" value="save">
<div class="svc-fields">
<label>Название<input name="name" maxlength="64" placeholder="db-production" value="<?= mdbEsc($edit['name']??'') ?>" required></label>
<label>Приватная сеть<select name="network" required>
<?php foreach($nets as $key=>$net): ?><option data-engines="<?= mdbEsc(implode(',',nodeFamilies($net))) ?>" value="<?= $key ?>" <?= $key==$selected?'selected':'' ?>><?= mdbEsc($net['name'].' · '.$net['node_name'].' · '.$net['subnet']) ?></option><?php endforeach ?>
</select></label>
<label>Система управления<select name="engine" required>
<?php foreach(ManagedDatabase::ENGINES as $code=>[$label,$port]): ?><option value="<?= $code ?>" <?= ($spec['engine']??'')===$code?'selected':'' ?>><?= $label ?> · TCP <?= $port ?></option><?php endforeach ?>
</select></label>
<label>База данных<input name="database" value="<?= mdbEsc($spec['database']??'appdb') ?>" required pattern="[a-z][a-z0-9_]{0,31}" title="Строчные латинские буквы, цифры и подчёркивание. Начните с буквы."></label>
<label>Пользователь БД<input name="login" value="<?= mdbEsc($spec['login']??'appuser') ?>" required pattern="[a-z][a-z0-9_]{0,31}" title="Пользователь получит доступ только к своей базе."></label>
<label>Тариф<select name="plan_id" required>
<?php foreach($plans as $key=>$plan): ?><option value="<?= $key ?>" <?= ($edit['plan_id']??0)==$key?'selected':'' ?>><?= mdbEsc($plan['title'].' · '.$plan['vcpu'].' CPU · '.($plan['ram_mib']/1024).' ГиБ RAM · '.$plan['disk_gib'].' ГиБ · '.($plan['hourly_price']===null?'Цена не задана':number_format($plan['hourly_price'],2,',',' ').' ₽/ч')) ?></option><?php endforeach ?>
</select></label></div>
<footer><?php if ($edit): ?><a href="/templates/databases.php">Отмена</a><?php endif ?><button class="pn-button" type="submit"><i class="fas fa-check"></i> Проверить размещение</button></footer></form>
<?php endif ?></details><?php endif ?>
<?php if (!$services): ?><p class="sr-empty">В проекте пока нет конфигураций БД.</p><?php endif ?>
<?php foreach($services as $key=>$row):
$live=$instances[$key]??null;
$item=json_decode($row['spec'],true);
$result=json_decode($row['artifact']??'{}',true);
$vm=$result['instance']??null;
[$label,$port]=ManagedDatabase::ENGINES[$item['engine']];
?>
<details class="pn-card sr-row">
<summary><i class="fas fa-database" aria-hidden="true"></i><span><?= mdbEsc($row['name']) ?></span><span class="sr-type"><?=mdbEsc($label)?> · <?=(int)$port?></span><span class="sr-state" data-state="<?=mdbEsc($live['state']??$row['state'])?>"><?= $live ? mdbEsc(['requested'=>'В очереди','cloning'=>'Создаём ВМ','starting'=>'Настраиваем СУБД','active'=>'Запущена','paused'=>'Остановлена','removing'=>'Удаление','stopping'=>'Остановка','error'=>'Ошибка'][$live['state']]??'') : (!empty($vm['warnings'])?'Есть ограничения':mdbEsc($states[$row['state']]??'')) ?></span></summary><div class="sr-body svc-editor">
<div class="svc-fields">
<div><small>Движок и порт</small><?= $label ?> · <?= $port ?> · TLS</div>
<div><small>База и пользователь</small><?= mdbEsc($item['database'].' / '.$item['login']) ?></div>
<div><small>Приватная сеть</small><?= mdbEsc(isset($nets[$item['network']])?$nets[$item['network']]['name'].' · '.$nets[$item['network']]['node_name']:'Недоступна') ?></div>
</div>
<?php if($live): require __DIR__.'/database_instance.php'; else: ?>
<?php if($vm): ?><p><?= mdbEsc($plans[$row['plan_id']]['title']??'') ?> · <?= (int)$vm['vcpu'] ?> vCPU · <?= (int)$vm['ram_mib'] ?> МиБ RAM · <?= (int)$vm['disk_gib'] ?> ГиБ · <?= mdbEsc($vm['storage']??'Нет хранилища') ?></p>
<?php foreach ($vm['warnings'] as $warning): ?><p role="alert"><?= mdbEsc($warning) ?></p><?php endforeach; endif ?>
<?php if($row['message']): ?><p role="alert"><?= mdbEsc($row['message']) ?></p><?php endif ?>
<?php if(!projectReadOnly() && $vm && !$vm['warnings']): $rate=$plans[$row['plan_id']]; ?>
<?php if((float)$rate['hourly_price']>0): ?>
<form method="post" onsubmit="return confirm('Запустить базу данных с почасовой оплатой из баланса владельца?')"><?php mdbFields($key,$row['revision']) ?>
<input type="hidden" name="quote" value="<?= lbQuote($rate) ?>"><button class="pn-button" name="action" value="deploy">Запустить за <?= number_format($rate['hourly_price'],2,',',' ') ?> ₽/ч</button></form>
<?php else: ?><small>Запуск откроется после назначения цены администратором.</small><?php endif; endif ?>
<footer><?php if($row['state']==='queued'): ?><a class="pn-button pn-secondary" data-pending href="/templates/databases.php">Обновить статус</a><?php endif ?>
<?php if(!projectReadOnly()): ?><a class="pn-button pn-secondary" href="?edit=<?= $key ?>">Изменить и проверить</a>
<form method="post" onsubmit="return confirm('Удалить конфигурацию?')"><?php mdbFields($key,(int)$row['revision']) ?><button class="pn-button pn-danger" name="action" value="delete">Удалить план</button></form><?php endif ?></footer><?php endif ?></div></details>
<?php endforeach ?>
</main></div>
<script src="/js/database.js?v=2"></script>
<script>if(document.querySelector('[data-pending]')) setTimeout(()=>{if(!document.hidden&&!document.querySelector('details[open]'))location.reload()},15000)</script>
</body></html>
