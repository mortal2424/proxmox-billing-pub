<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/node_admin_guard.php';
require_once __DIR__.'/../includes/haproxy_runtime.php';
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
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        $id=lbAdminInt('id',0,2147483647);
        if ($_POST['action']==='policy') {
            saveImagePolicy($_POST['states']??[],(string)($_POST['default']??''),(string)($_POST['revision']??''));
            $_SESSION['lb_ok']='Статусы сохранены. Для новых нод выбрана версия '.$_POST['default'].'.';
        } elseif (in_array($_POST['action'],['publish','discard'],true)) {
            $publish=$_POST['action']==='publish';
            changeImageDraft((string)$_POST['version'],(string)$_POST['sha'],$publish);
            $_SESSION['lb_ok']=$publish?'Версия опубликована как тестовая. Выберите ноды для установки.':'Черновик удалён.';
        } elseif ($_POST['action']==='fleet') {
            $version=imageVersionId((string)$_POST['version']);
            $pdo->beginTransaction();
            $nodes=serviceRows($pdo,'SELECT id,service_profile FROM proxmox_nodes ORDER BY id FOR UPDATE');
            $count=0;
            foreach ($nodes as $n) {
                if (!in_array('haproxy',nodeFamilies($n),true)) continue;
                queueServiceImage($pdo,(int)$n['id'],$version);
                ++$count;
            }
            $pdo->commit();
            $_SESSION['lb_ok']="HAProxy $version · нод в очереди — $count. Действующие ВМ не изменятся.";
        } elseif ($_POST['action']==='image') {
            queueServiceImage($pdo,$id,(string)($_POST['version']??''));
            $_SESSION['lb_ok']='Задание добавлено. Обновите страницу через минуту для проверки статуса.';
        } elseif ($_POST['action']==='plan') {
            $name=trim((string)$_POST['title']);
            if (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N} ._-]{0,39}$/uD',$name)) throw new DomainException('Укажите название тарифа до 40 символов.');
            $price=trim((string)$_POST['price']);
            $cents=$price===''?null:lbCents($price);
            if ($cents===0) throw new DomainException('Укажите положительную цену или оставьте поле пустым.');
            $args=[$name,lbAdminInt('cpu',1,32),lbAdminInt('ram',512,65536),lbAdminInt('disk',3,512),$cents];
            if ($id) {
                $pdo->prepare("UPDATE managed_service_plans SET title=?,vcpu=?,ram_mib=?,disk_gib=?,hourly_price=?/100 WHERE id=? AND kind='load_balancer'")
                    ->execute([...$args,$id]);
            } else {
                $pdo->prepare("INSERT INTO managed_service_plans(title,vcpu,ram_mib,disk_gib,hourly_price,kind,code) VALUES(?,?,?,?,?/100,'load_balancer',?)")
                    ->execute([...$args,bin2hex(random_bytes(8))]);
            }
            $_SESSION['lb_ok']='Тариф сохранён. Действующие подключения сохраняют прежнюю ставку.';
        } elseif ($_POST['action']==='node') {
            nodeRequireFamily($pdo,$id,'haproxy');
            $node=instanceOne($pdo,'SELECT * FROM proxmox_nodes WHERE id=?',[$id]);
            if (isset($_POST['enabled'])) {
                $template=lbAdminInt('template',100,999999999);
                $api=new ProxmoxApiClient($node);
                lbTemplate($api->request('GET','/nodes/'.rawurlencode($node['node_name']).'/qemu/'.$template.'/config'));
                $pdo->prepare('INSERT INTO managed_service_nodes(node_id,template_vmid,enabled) VALUES(?,?,1) ON DUPLICATE KEY UPDATE template_vmid=VALUES(template_vmid),enabled=1')
                    ->execute([$id,$template]);
            } else {
                $pdo->prepare('UPDATE managed_service_nodes SET enabled=0 WHERE node_id=?')->execute([$id]);
            }
            $_SESSION['lb_ok']='Настройки ноды сохранены.';
        } else throw new DomainException('Неизвестное действие.');
    } catch(Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['lb_fail']=$e instanceof DomainException?$e->getMessage():'Проверьте данные и доступность шаблона.';
    }
    header('Location: /admin/load_balancers.php',true,303);
    exit;
}
$title='Балансировщики';
$rates=servicePlans($pdo,'load_balancer');
$rates[]=['id'=>0,'title'=>'','vcpu'=>1,'ram_mib'=>1024,'disk_gib'=>10,'hourly_price'=>null];
$_SESSION['image_upload']??=bin2hex(random_bytes(16));
$versions=imageVersions();
$policy=imagePolicy($versions);
$images=array_column(serviceRows($pdo,'SELECT * FROM service_image_jobs'),null,'node_id');
$hosts=serviceRows($pdo,'SELECT n.id,n.node_name,s.template_vmid,s.enabled FROM proxmox_nodes n LEFT JOIN managed_service_nodes s ON n.id=s.node_id ORDER BY n.node_name');
$running=serviceRows($pdo,'SELECT i.*,s.name,n.node_name FROM managed_instances i JOIN managed_services s ON s.id=i.service_id AND s.kind=\'load_balancer\' JOIN proxmox_nodes n ON n.id=i.node_id ORDER BY i.id DESC');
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
<header class="aw-titlebar"><h1>Балансировщики</h1></header>
<?php foreach(['lb_ok','lb_fail'] as $k) if (isset($_SESSION[$k])): ?><p class="aw-service-notice" role="status"><?= lbAdminEsc($_SESSION[$k]) ?></p><?php unset($_SESSION[$k]);endif ?>
<section class="lb-admin"><h2>Тарифы HAProxy</h2>
<small>Пустая цена закрывает новые запуски. Ставка фиксируется при заказе. Служебная ВМ входит в стоимость.</small>
<?php foreach ($rates as $r): ?>
<form method="post">
<input type="hidden" name="node_csrf" value="<?= lbAdminEsc($_SESSION['node_csrf']) ?>">
<input type="hidden" name="id" value="<?= $r['id'] ?>"><input type="hidden" name="action" value="plan">
<label>Название<input name="title" required placeholder="Новый тариф" maxlength="40" value="<?= lbAdminEsc($r['title']) ?>"></label>
<label>vCPU<input name="cpu" type="number" min="1" max="32" required value="<?= $r['vcpu'] ?>"></label>
<label>RAM, МиБ<input name="ram" type="number" min="512" max="65536" required value="<?= $r['ram_mib'] ?>"></label>
<label>Диск, ГиБ<input name="disk" type="number" min="3" max="512" required value="<?= $r['disk_gib'] ?>"></label>
<label>Цена, ₽/ч<input name="price" inputmode="decimal" placeholder="Не задана" value="<?= $r['hourly_price']===null?'':number_format((float)$r['hourly_price'],2,'.','') ?>"></label>
<button><?= $r['id']?'Сохранить':'Добавить' ?></button>
</form><?php endforeach ?></section>
<section class="lb-admin" id="image-catalog"><h2>Служебные образы · HAProxy</h2>
<?php require __DIR__.'/views/service_image_catalog.php'; ?>
<?php foreach ($hosts as $host):
    $job=$images[$host['id']]??[];
    $status=['ready'=>'Установлен','queued'=>'В очереди','running'=>'Установка','error'=>'Ошибка установки'][$job['state']??'']??'Не проверен';
    $current=($job['installed_vmid']??0)==$host['template_vmid']?($job['installed']??'—'):'Вручную';
?>
<form method="post">
<input type="hidden" name="node_csrf" value="<?= lbAdminEsc($_SESSION['node_csrf']) ?>">
<input type="hidden" name="action" value="image"><input type="hidden" name="id" value="<?= (int)$host['id'] ?>">
<strong><?= lbAdminEsc($host['node_name']) ?></strong>
<span><?= lbAdminEsc($current) ?> · VMID <?= (int)$host['template_vmid'] ?: '—' ?></span>
<span title="<?= lbAdminEsc($job['changed']??'') ?>"><?= $status ?> <?= lbAdminEsc($job['desired']??'') ?></span>
<label>Версия<select name="version" style="padding:8px;border-radius:8px;background:inherit;color:inherit">
<?php foreach ($versions as $version=>$hash): ?><option title="SHA-256 <?= lbAdminEsc($hash) ?>" <?= ($job['desired']??$policy['default'])===$version?'selected':'' ?> value="<?= $version ?>"><?= $version ?> · <?= IMAGE_STATES[$policy['states'][$version]] ?></option><?php endforeach ?>
</select></label>
<button title="Установить выбранную версию или переключиться на ранее установленную. Действующие ВМ сохранят свой образ.">Применить версию</button>
</form><?php endforeach ?></section>
<section class="lb-admin"><h2>Шаблоны на нодах</h2>
<?php foreach($hosts as $host): ?>
<form method="post">
<input type="hidden" name="node_csrf" value="<?= lbAdminEsc($_SESSION['node_csrf']) ?>"><input type="hidden" name="action" value="node">
<input type="hidden" name="id" value="<?= $host['id'] ?>">
<label><?= lbAdminEsc($host['node_name']) ?> · VMID шаблона<input name="template" type="number" min="100" max="999999999" placeholder="Не настроен" value="<?= lbAdminEsc($host['template_vmid']) ?>"></label>
<label class="lb-check"><input type="checkbox" name="enabled" <?= $host['enabled']?'checked':'' ?>>Разрешить запуск</label>
<button>Сохранить</button>
</form><?php endforeach ?></section>
<section class="lb-admin"><h2>Служебные ВМ · <?= count($running) ?></h2>
<?php if (!$running): ?><small>Нет развёрнутых балансировщиков.</small><?php endif ?>
<?php foreach ($running as $item): ?><article><strong><?= lbAdminEsc($item['name']) ?></strong>
<span>Владелец №<?= $item['user_id'] ?> · Проект №<?= $item['project_id'] ?></span>
<span><?= lbAdminEsc($item['node_name']) ?> · VMID <?= (int)$item['vmid'] ?> · <?= lbAdminEsc($item['address']) ?></span>
<span><?= number_format($item['hourly_cents']/100,2,',',' ') ?> ₽/ч</span>
<span><?= lbAdminEsc($item['state'].' '.$item['message']) ?></span></article><?php endforeach ?></section>
</main>
<?php require __DIR__.'/admin_footer.php'; ?>
