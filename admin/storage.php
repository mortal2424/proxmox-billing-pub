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
$types=['shares'=>'Файловое · NFS / SMB','objects'=>'Объектное · S3 / Swift'];
function lbAdminEsc($s):string{return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
$_SESSION['image_upload']??=bin2hex(random_bytes(16));
$family='storage';
$engineTitle='NFS, SMB, S3 и Swift';
$hosts=serviceRows($pdo,"SELECT id,node_name,service_profile FROM proxmox_nodes WHERE setup_state='ready' ORDER BY node_name");
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['action'])){
 try{
    if(($_POST['family']??'')!==$family)throw new DomainException('Обновите страницу.');
    $action=$_POST['action'];
    if($action==='policy'){
        saveImagePolicy($_POST['states']??[],(string)($_POST['default']??''),(string)($_POST['revision']??''),$family);
        $msg='Статусы и версия по умолчанию сохранены.';
    }elseif(in_array($action,['publish','discard'],true)){
        changeImageDraft((string)$_POST['version'],(string)$_POST['sha'],$action==='publish',$family);
        $msg=$action==='publish'?'Версия опубликована.':'Черновик удалён.';
    }elseif(in_array($action,['image','fleet'],true)){
        $version=imageVersionId((string)$_POST['version']);
        $ids=$action==='fleet'?array_column($hosts,'id'):[(int)$_POST['id']];
        if(!$ids || array_diff($ids,array_column($hosts,'id')))throw new DomainException('Нет подготовленных нод.');
        $pdo->beginTransaction();
        foreach($ids as $id)queueServiceImage($pdo,(int)$id,$version,$family);
        $pdo->commit();
        $msg='Установка '.$version.' поставлена в очередь. Нод: '.count($ids);
    }else throw new DomainException('Неизвестное действие.');
 }catch(Throwable $e){
    if($pdo->inTransaction())$pdo->rollBack();
    $msg=$e instanceof DomainException?$e->getMessage():'Проверьте каталог образов и доступность нод.';
 }
}elseif($_SERVER['REQUEST_METHOD']==='POST'){
 try{
    $pdo->beginTransaction();
    foreach($types as $kind=>$title){
        $price=str_replace(',','.',trim($_POST[$kind]??throw new DomainException('Заполните форму.')));
        if($price!=='')storagePrice($price,1);
        $pdo->prepare("UPDATE managed_service_plans SET hourly_price=? WHERE kind=? AND code='nas'")->execute([$price===''?null:$price,$kind]);
    }
    $pdo->commit();
    $msg='Тарифы сохранены.';
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$msg='Проверьте цены. Допустимо от 0,000001 до 999,999999 ₽ или пустое поле.';}
}
$versions=imageVersions($family);
$policy=imagePolicy($versions,$family);
$images=array_column(serviceRows($pdo,'SELECT * FROM database_image_jobs WHERE engine=?',[$family]),null,'node_id');
$title='Хранилища';
require __DIR__.'/admin_header.php';
require __DIR__.'/admin_sidebar.php';?>
<main class="aw-main aw-service-page ms"><header class="aw-titlebar"><h1>Хранилища</h1><nav aria-label="Разделы страницы"><a class="aw-button" href="#image-catalog">Образы</a> <a class="aw-button" href="#ms-nodes">Ноды</a></nav></header>
<?php if(isset($msg)):?><p class="aw-service-notice" role="status"><?=lbAdminEsc($msg)?></p><?php endif?>
<details class="aw-card ms-rates"><summary><span title="Стоимость шлюза включена. Почасовая сумма округляется вверх до копейки. Пустая цена закрывает новые заказы, действующие сохраняют ставку."><i class="fas fa-tags"></i> Тарифы хранилищ</span><i class="fas fa-chevron-down" aria-hidden="true"></i></summary>
<form method="post" class="ms-storage">
<input type="hidden" name="node_csrf" value="<?=htmlspecialchars($_SESSION['node_csrf'])?>">
<?php foreach($types as $kind=>$title):$p=instanceOne($pdo,"SELECT hourly_price FROM managed_service_plans WHERE kind=? AND code='nas'",[$kind]);?>
<label><?=$title?> · ₽/ГиБ в час<input type="number" name="<?=$kind?>" min="0.000001" max="999.999999" step="0.000001" placeholder="Заказы закрыты" value="<?=htmlspecialchars($p['hourly_price']??'')?>"></label>
<?php endforeach?><button class="aw-primary">Сохранить тарифы</button></form></details>

<section class="aw-card" id="image-catalog">
<h2><i class="fas fa-layer-group"></i> Служебные образы · <?= lbAdminEsc($engineTitle) ?></h2>
<?php require __DIR__.'/views/service_image_catalog.php'; ?>
</section>
</main>
<?php require __DIR__.'/admin_footer.php';
