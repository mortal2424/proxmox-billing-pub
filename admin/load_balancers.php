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
<main class="aw-main aw-service-page ms">

<header class="aw-titlebar"><h1>Балансировщики</h1><nav aria-label="Разделы страницы"><a class="aw-button" href="#image-catalog">Образы</a> <a class="aw-button" href="#ms-nodes">Ноды</a></nav></header>
<?php foreach(['lb_ok','lb_fail'] as $k) if (isset($_SESSION[$k])): ?><p class="aw-service-notice" role="status"><?= lbAdminEsc($_SESSION[$k]) ?></p><?php unset($_SESSION[$k]);endif ?>
<details class="aw-card ms-rates"><summary><span title="Пустая цена закрывает новые запуски. Ставка фиксируется при заказе. Служебная ВМ входит в стоимость."><i class="fas fa-tags"></i> Тарифы HAProxy</span><i class="fas fa-chevron-down" aria-hidden="true"></i></summary>
<?php foreach ($rates as $r): ?>
<form method="post" class="ms-plan">
<input type="hidden" name="node_csrf" value="<?= lbAdminEsc($_SESSION['node_csrf']) ?>">
<input type="hidden" name="id" value="<?= $r['id'] ?>"><input type="hidden" name="action" value="plan">
<label>Название<input name="title" required placeholder="Новый тариф" maxlength="40" value="<?= lbAdminEsc($r['title']) ?>"></label>
<label>vCPU<input name="cpu" type="number" min="1" max="32" required value="<?= $r['vcpu'] ?>"></label>
<label>RAM, МиБ<input name="ram" type="number" min="512" max="65536" required value="<?= $r['ram_mib'] ?>"></label>
<label>Диск, ГиБ<input name="disk" type="number" min="3" max="512" required value="<?= $r['disk_gib'] ?>"></label>
<label>Цена, ₽/ч<input name="price" inputmode="decimal" placeholder="Не задана" value="<?= $r['hourly_price']===null?'':number_format((float)$r['hourly_price'],2,'.','') ?>"></label>
<button><?= $r['id']?'Сохранить':'Добавить' ?></button>
</form><?php endforeach ?></details>
<section class="aw-card" id="image-catalog"><h2><i class="fas fa-layer-group"></i> Служебные образы · HAProxy</h2>
<?php require __DIR__.'/views/service_image_catalog.php'; ?>
</section>
<section class="aw-card"><h2><i class="fas fa-sliders"></i> Привязка шаблонов и запуск</h2>
<?php foreach($hosts as $host): ?>
<form method="post">
<input type="hidden" name="node_csrf" value="<?= lbAdminEsc($_SESSION['node_csrf']) ?>"><input type="hidden" name="action" value="node">
<input type="hidden" name="id" value="<?= $host['id'] ?>">
<label><?= lbAdminEsc($host['node_name']) ?> · VMID шаблона<input name="template" type="number" min="100" max="999999999" placeholder="Не настроен" value="<?= lbAdminEsc($host['template_vmid']) ?>"></label>
<label class="lb-check"><input type="checkbox" name="enabled" <?= $host['enabled']?'checked':'' ?>>Разрешить запуск</label>
<button>Сохранить</button>
</form><?php endforeach ?></section>
<section class="aw-card"><h2>Служебные ВМ · <?= count($running) ?></h2>
<?php if (!$running): ?><small>Нет развёрнутых балансировщиков.</small><?php endif ?>
<?php foreach ($running as $item): ?><article><strong><?= lbAdminEsc($item['name']) ?></strong>
<span>Владелец №<?= $item['user_id'] ?> · Проект №<?= $item['project_id'] ?></span>
<span><?= lbAdminEsc($item['node_name']) ?> · VMID <?= (int)$item['vmid'] ?> · <?= lbAdminEsc($item['address']) ?></span>
<span><?= number_format($item['hourly_cents']/100,2,',',' ') ?> ₽/ч</span>
<span><?= lbAdminEsc($item['state'].' '.$item['message']) ?></span></article><?php endforeach ?></section>
</main>
<?php require __DIR__.'/admin_footer.php'; ?>
