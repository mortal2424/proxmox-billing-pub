<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/node_admin_guard.php';
require_once __DIR__.'/../includes/service_runtime.php';
require_once __DIR__.'/../includes/managed_database.php';
require_once __DIR__.'/admin_functions.php';

$pdo=(new Database())->getConnection();
requireNodeAdministrator($pdo);
header('Cache-Control: no-store');
function lbAdminEsc($value): string {return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function lbAdminInt(string $key,int $min,int $max): int
{
    $value=filter_var($_POST[$key]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
    if ($value===false) throw new DomainException('Проверьте числовые параметры тарифа или номер шаблона.');
    return $value;
}
$family=(string)($_GET['family']??'pgsql');
if (!isset(ManagedDatabase::ENGINES[$family])) {http_response_code(404);exit;}
$engineTitle=ManagedDatabase::ENGINES[$family][0];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        $id=lbAdminInt('id',0,2147483647);
        if (isset($_POST['family']) && $_POST['family']!==$family) throw new DomainException('СУБД изменилась. Обновите страницу.');
        if ($_POST['action']==='policy') {
            saveImagePolicy($_POST['states']??[],(string)($_POST['default']??''),(string)($_POST['revision']??''),$family);
            $_SESSION['mdb_ok']='Статусы сохранены. Для новых нод выбрана версия '.$_POST['default'].'.';
        } elseif (in_array($_POST['action'],['publish','discard'],true)) {
            $publish=$_POST['action']==='publish';
            changeImageDraft((string)$_POST['version'],(string)$_POST['sha'],$publish,$family);
            $_SESSION['mdb_ok']=$publish?'Версия опубликована как тестовая. Выберите ноды для установки.':'Черновик удалён.';
        } elseif ($_POST['action']==='fleet') {
            $version=imageVersionId((string)$_POST['version']);
            $pdo->beginTransaction();
            $nodes=serviceRows($pdo,'SELECT id,service_profile FROM proxmox_nodes ORDER BY id FOR UPDATE');
            $count=0;
            foreach ($nodes as $n) {
                if (!in_array($family,nodeFamilies($n),true)) continue;
                queueServiceImage($pdo,(int)$n['id'],$version,$family);
                ++$count;
            }
            $pdo->commit();
            $_SESSION['mdb_ok']="{$engineTitle} $version · нод в очереди — $count. Действующие ВМ не изменятся.";
        } elseif ($_POST['action']==='image') {
            queueServiceImage($pdo,$id,(string)($_POST['version']??''),$family);
            $_SESSION['mdb_ok']='Задание добавлено. Обновите страницу через минуту для проверки статуса.';
        } elseif ($_POST['action']==='plan') {
            $name=trim((string)$_POST['title']);
            if (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N} ._-]{0,39}$/uD',$name)) throw new DomainException('Укажите название тарифа до 40 символов.');
            $price=trim((string)$_POST['price']);
            $cents=$price===''?null:lbCents($price);
            if ($cents===0) throw new DomainException('Укажите положительную цену или оставьте поле пустым.');
            $args=[$name,lbAdminInt('cpu',1,32),lbAdminInt('ram',2048,65536),lbAdminInt('disk',10,512),$cents];
            if ($id) {
                $pdo->prepare("UPDATE managed_service_plans SET title=?,vcpu=?,ram_mib=?,disk_gib=?,hourly_price=?/100 WHERE id=? AND kind='database'")
                    ->execute([...$args,$id]);
            } else {
                $pdo->prepare("INSERT INTO managed_service_plans(title,vcpu,ram_mib,disk_gib,hourly_price,kind,code) VALUES(?,?,?,?,?/100,'database',?)")
                    ->execute([...$args,bin2hex(random_bytes(8))]);
            }
            $_SESSION['mdb_ok']='Тариф сохранён. ';
        } elseif ($_POST['action']==='template') {
            $engine=(string)$_POST['engine'];
            if (!isset(ManagedDatabase::ENGINES[$engine])) throw new DomainException('Выберите СУБД.');
            nodeRequireFamily($pdo,$id,$engine);
            $node=instanceOne($pdo,'SELECT * FROM proxmox_nodes WHERE id=?',[$id]);
            $vmid=lbAdminInt('template',100,999999999);
            $version=imageVersionId((string)($_POST['version']??'v1'));
            $api=new ProxmoxApiClient($node,8);
            ManagedDatabase::checkTemplate($api->request('GET','/nodes/'.rawurlencode($node['node_name']).'/qemu/'.$vmid.'/config'),$engine,$version);
            $pdo->prepare("INSERT INTO managed_database_templates(node_id,engine,template_vmid,version) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE template_vmid=VALUES(template_vmid),version=VALUES(version)")->execute([$id,$engine,$vmid,$version]);
            $pdo->prepare("INSERT INTO database_image_jobs(node_id,engine,desired,installed,installed_vmid,state) VALUES(?,?,?,?,?,'ready') ON DUPLICATE KEY UPDATE desired=VALUES(desired),installed=VALUES(installed),installed_vmid=VALUES(installed_vmid),state='ready'")->execute([$id,$engine,$version,$version,$vmid]);
            $_SESSION['mdb_ok']='Шаблон проверен и привязан.';
        } else throw new DomainException('Неизвестное действие.');
    } catch(Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['mdb_fail']=$e instanceof DomainException?$e->getMessage():'Проверьте данные и доступность шаблона.';
    }
    header('Location: /admin/databases.php?family='.$family.'#image-catalog',true,303);
    exit;
}
$title='Управляемые базы данных';
$rates=servicePlans($pdo,'database');
$rates[]=['id'=>0,'title'=>'','vcpu'=>1,'ram_mib'=>2048,'disk_gib'=>10,'hourly_price'=>null];

$_SESSION['image_upload']??=bin2hex(random_bytes(16));
$versions=imageVersions($family);
$policy=imagePolicy($versions,$family);
$images=array_column(serviceRows($pdo,'SELECT * FROM database_image_jobs WHERE engine=?',[$family]),null,'node_id');
$hosts=serviceRows($pdo,'SELECT n.id,n.node_name,t.template_vmid FROM proxmox_nodes n LEFT JOIN managed_database_templates t ON t.node_id=n.id AND t.engine=? ORDER BY n.node_name',[$family]);
$bindings=[];
foreach (serviceRows($pdo,'SELECT * FROM managed_database_templates') as $r) $bindings[$r['node_id']][$r['engine']]=$r['template_vmid'];
require __DIR__.'/admin_header.php';
require __DIR__.'/admin_sidebar.php';
?>
<main class="aw-main aw-service-page">
<style>
.lb-admin{background:var(--workspace-surface,var(--card-bg,#fff));border:1px solid var(--workspace-border,#dae2ed);border-radius:12px;padding:18px;margin:14px 0}
.lb-admin h2{font-size:18px;margin:0 0 12px}
.lb-admin form,.lb-admin article{display:flex;flex-wrap:wrap;align-items:end;gap:12px;padding:14px 0;border-top:1px solid var(--workspace-border,#dae2ed)}
.lb-admin label{display:grid;gap:6px;flex:1 1 106px;font-size:13px;min-width:0}
.lb-admin label:first-of-type{flex-grow:2}
.lb-admin label input:not([type=checkbox]){box-sizing:border-box;min-width:0;width:100%;height:38px;border-radius:7px;padding:7px 10px;border:1px solid var(--workspace-border,#dae2ed);background:var(--workspace-surface,transparent);color:inherit}
.lb-admin button{border:0;border-radius:7px;background:#327567;color:white;height:38px;padding:0 16px;cursor:pointer;font-weight:600}
.lb-admin small{display:block;margin-bottom:14px}
.lb-admin .lb-check{display:flex;align-items:center;min-height:38px}
</style>
<header class="aw-titlebar"><h1>Управляемые базы данных</h1></header>
<?php foreach(['mdb_ok','mdb_fail'] as $k) if (isset($_SESSION[$k])): ?><p class="aw-service-notice" role="status"><?= lbAdminEsc($_SESSION[$k]) ?></p><?php unset($_SESSION[$k]);endif ?>
<section class="lb-admin"><h2>Тарифы PostgreSQL и MySQL</h2>
<small>Пустая цена блокирует новые запуски. Ставка фиксируется при заказе и включает ВМ.</small>
<?php foreach ($rates as $r): ?>
<form method="post">
<input type="hidden" name="node_csrf" value="<?= lbAdminEsc($_SESSION['node_csrf']) ?>">
<input type="hidden" name="id" value="<?= $r['id'] ?>"><input type="hidden" name="action" value="plan">
<label>Название<input name="title" required placeholder="Новый тариф" maxlength="40" value="<?= lbAdminEsc($r['title']) ?>"></label>
<label>vCPU<input name="cpu" type="number" min="1" max="32" required value="<?= $r['vcpu'] ?>"></label>
<label>RAM, МиБ<input name="ram" type="number" min="2048" max="65536" required value="<?= $r['ram_mib'] ?>"></label>
<label>Диск, ГиБ<input name="disk" type="number" min="10" max="512" required value="<?= $r['disk_gib'] ?>"></label>
<label>Цена, ₽/ч<input name="price" inputmode="decimal" placeholder="Не задана" value="<?= $r['hourly_price']===null?'':number_format((float)$r['hourly_price'],2,'.','') ?>"></label>
<button><?= $r['id']?'Сохранить':'Добавить' ?></button>
</form><?php endforeach ?></section>

<div id="image-catalog" class="lb-admin">
<nav style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:20px">
<?php foreach (ManagedDatabase::ENGINES as $engineId=>[$engineLabel]): ?>
<a href="?family=<?= $engineId ?>#image-catalog" style="border:1px solid #47867977;border-radius:8px;padding:10px 15px;text-decoration:none;<?= $engineId===$family?'background:#327567;color:white':'color:inherit' ?>" <?= $family===$engineId?'aria-current="page"':'' ?>><i class="fas fa-database"></i> <?= lbAdminEsc($engineLabel) ?></a>
<?php endforeach ?></nav>
<h2>Служебные образы · <?= lbAdminEsc($engineTitle) ?></h2>
<?php require __DIR__.'/views/service_image_catalog.php'; ?>
<?php foreach ($hosts as $host):
    $job=$images[$host['id']]??[];
    $status=['ready'=>'Установлен','queued'=>'В очереди','running'=>'Установка','error'=>'Ошибка установки'][$job['state']??'']??'Не проверен';
    $current=($job['installed_vmid']??0)==$host['template_vmid']?($job['installed']??'—'):'Вручную';
?>
<form method="post">
<input type="hidden" name="node_csrf" value="<?= lbAdminEsc($_SESSION['node_csrf']) ?>">
<input type="hidden" name="action" value="image"><input type="hidden" name="family" value="<?= $family ?>"><input type="hidden" name="id" value="<?= (int)$host['id'] ?>">
<strong><?= lbAdminEsc($host['node_name']) ?></strong>
<span><?= lbAdminEsc($current) ?> · VMID <?= (int)$host['template_vmid'] ?: '—' ?></span>
<span title="<?= lbAdminEsc($job['changed']??'') ?>"><?= $status ?> <?= lbAdminEsc($job['desired']??'') ?></span>
<label>Версия<select name="version" style="padding:8px;border-radius:8px;background:inherit;color:inherit">
<?php foreach ($versions as $version=>$hash): ?><option title="SHA-256 <?= lbAdminEsc($hash) ?>" <?= ($job['desired']??$policy['default'])===$version?'selected':'' ?> value="<?= $version ?>"><?= $version ?> · <?= IMAGE_STATES[$policy['states'][$version]] ?></option><?php endforeach ?>
</select></label>
<button title="Установить выбранную версию или переключиться на ранее установленную. Действующие ВМ сохранят свой образ.">Применить версию</button>
</form><?php endforeach ?></div>

<section class="lb-admin"><details><summary>Ручная привязка шаблонов</summary>
<?php foreach ($hosts as $host): foreach(ManagedDatabase::ENGINES as $engine=>[$name]): ?>
<form method="post">
<input type="hidden" name="node_csrf" value="<?= lbAdminEsc($_SESSION['node_csrf']) ?>">
<input type="hidden" name="action" value="template"><input type="hidden" name="engine" value="<?= $engine ?>">
<input type="hidden" name="id" value="<?= (int)$host['id'] ?>">
<label><?= lbAdminEsc($host['node_name'].' · '.$name) ?><input type="number" name="template" min="100" max="999999999" required placeholder="VMID шаблона" value="<?= lbAdminEsc($bindings[$host['id']][$engine]??'') ?>"></label>
<label>Версия<select name="version"><?php foreach(imageVersions($engine) as $v=>$hash): ?><option <?= ($engine===$family && ($images[$host['id']]['installed']??'')===$v)?'selected':'' ?>><?= $v ?></option><?php endforeach ?></select></label><button>Проверить и сохранить</button></form>
<?php endforeach; endforeach ?></details></section></main>
<?php require __DIR__.'/admin_footer.php'; ?>
