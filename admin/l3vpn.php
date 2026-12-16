<?php
session_start();
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/l3vpn.php';
if (!isAdmin()) { http_response_code(403); exit; }
$pdo=(new Database())->getConnection();
$ready=l3vpnReady($pdo);
$actor=(int)$_SESSION['user']['id'];
$error='';
$selected=(int)($_GET['id']??0);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    requirePostCsrf();
    $selected=(int)($_POST['id']??0);
    try {
        $action=$_POST['action']??'';
        if ($action==='migrate' && ($_POST['confirmed']??'')==='yes') {
            l3vpnMigrate($pdo);
            $_SESSION['l3vpn_flash']='Схема L3VPN готова';
            header('Location: /admin/l3vpn.php',true,303); exit;
        }
        if (!$ready) throw new DomainException('Сначала примените миграцию');
        if (!in_array($action,['activate','cleanup','release','confirm_connectivity','detach_node'],true) || ($_POST['confirmed']??'')!=='yes') {
            throw new DomainException('Подтвердите выбранное действие');
        }
        if ($action==='confirm_connectivity') l3vpnConfirmConnectivity($pdo,$actor,$selected);
        elseif ($action==='release') l3vpnAdminRelease($pdo,$actor,$selected);
        else l3vpnAdminApply($pdo,$actor,$selected,(int)($_POST['node']??0),$action);
        $_SESSION['l3vpn_flash']='Действие подтверждено';
        header('Location: /admin/l3vpn.php?id='.$selected,true,303); exit;
    } catch (Throwable $e) {
        error_log('L3VPN admin operation id='.$selected.' class='.get_class($e).': '.$e->getMessage());
        $error=$e instanceof DomainException ? $e->getMessage() : 'Операция не подтверждена. Проверьте конфигурацию на ноде и журнал сервера.';
        $pdo=(new Database())->getConnection();
    }
}
$flash=$_SESSION['l3vpn_flash']??null; unset($_SESSION['l3vpn_flash']);
$page=filter_input(INPUT_GET,'page',FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]])?:1;
$rows=[]; $vpn=null; $endpoints=[]; $history=[];
if ($ready) {
    $query=$pdo->prepare('SELECT v.*,u.email FROM l3vpn_networks v LEFT JOIN users u ON u.id=v.user_id ORDER BY v.id DESC LIMIT 31 OFFSET ?');
    $query->bindValue(1,($page-1)*30,PDO::PARAM_INT); $query->execute(); $rows=$query->fetchAll(PDO::FETCH_ASSOC);
    if ($selected) {
        $query=$pdo->prepare('SELECT v.*,u.email FROM l3vpn_networks v LEFT JOIN users u ON u.id=v.user_id WHERE v.id=?');
        $query->execute([$selected]); $vpn=$query->fetch(PDO::FETCH_ASSOC);
        if ($vpn) {
            $endpoints=l3vpnEndpoints($pdo,$selected);
            $query=$pdo->prepare('SELECT * FROM l3vpn_history WHERE vpn_id=? ORDER BY id DESC');
            $query->execute([$selected]); $history=$query->fetchAll(PDO::FETCH_ASSOC);
        }
    }
}
$more=count($rows)>30;
if ($more) array_pop($rows);
$label=['pending'=>'Ожидает настройки нод','provisioned'=>'Ожидает подтверждения связности','active'=>'Связность подтверждена','deleting'=>'На удалении','released'=>'Освобождён','connectivity_confirmed'=>'Администратор подтвердил внешнюю связность',
    'removing'=>'Отключение ноды','remove_error'=>'Ошибка отключения','node_remove_requested'=>'Запрошено отключение ноды','attention'=>'Требует проверки','ready'=>'Готова','removed'=>'Очищена','requested'=>'Выдан резерв',
    'expanded'=>'Запрошено расширение','delete_requested'=>'Запрошено удаление','activation_started'=>'Начата настройка ноды',
    'cleanup_started'=>'Начата очистка ноды','node_removed'=>'Нода очищена','node_ready'=>'Нода настроена'];
$e=static fn(mixed $value): string => htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$title='Межзонные VLAN | HomeVlad Cloud';
require __DIR__.'/admin_header.php';
require __DIR__.'/admin_sidebar.php';
?>
<main class="aw-main aw-service-page">
<header class="aw-titlebar"><h1>Межзонные VLAN</h1></header>
<?php if (!$ready): ?>
<form method="post" class="aw-card aw-service-form">
    <input type="hidden" name="form_csrf" value="<?= $e(formCsrfToken()) ?>">
    <label><input type="checkbox" name="confirmed" value="yes" required> Есть резервная копия базы данных</label>
    <button type="submit" name="action" value="migrate">Применить миграцию L3VPN</button>
</form>
<?php endif; ?>
<?php if ($error): ?><p class="aw-service-notice" role="alert"><?= $e($error) ?></p><?php endif; ?>
<?php if ($flash): ?><p class="aw-service-notice" role="status"><?= $e($flash) ?></p><?php endif; ?>
<?php if ($ready): ?><p class="aw-service-notice">Схема L3VPN готова.</p><?php endif; ?>
<section class="aw-card"><header class="aw-card-head"><h2>Резервы и история владельцев</h2></header>
<div class="aw-table-scroll"><table class="aw-table">
<thead><tr><th>Сеть</th><th>VLAN</th><th>Пользователь</th><th>Состояние</th><th>Дата</th></tr></thead>
<tbody><?php foreach ($rows as $row): ?><tr data-vpn-state="<?= $e($row['state']) ?>">
<td><a href="?id=<?= (int)$row['id'] ?>#vpn"><?= $e($row['name']) ?> #<?= (int)$row['id'] ?></a></td>
<td><?= (int)$row['vlan'] ?></td><td>#<?= (int)$row['user_id'] ?> <?= $e($row['email']) ?></td>
<td><?= $e($label[$row['state']]??$row['state']) ?></td><td><?= $e($row['created_at']) ?></td>
</tr><?php endforeach; ?></tbody></table></div>
<?php if (!$rows): ?><p>Записей пока нет.</p><?php endif; ?>
<?php if ($page>1): ?><a href="?page=<?= $page-1 ?>">Назад</a><?php endif; ?>
<?php if ($more): ?><a href="?page=<?= $page+1 ?>">Далее</a><?php endif; ?>
</section>
<?php if ($vpn): ?>
<section class="aw-card" id="vpn"><header class="aw-card-head"><h2><?= $e($vpn['name']) ?> · VLAN <?= (int)$vpn['vlan'] ?></h2>
<?php if ($vpn['ticket_id']): ?><a href="/admin/ticket.php?ticket_id=<?= (int)$vpn['ticket_id'] ?>">Тикет #<?= (int)$vpn['ticket_id'] ?></a><?php endif; ?></header>
<?php if($vpn['state']==='provisioned'): ?>
<form method="post" class="aw-service-form">
    <input type="hidden" name="form_csrf" value="<?= $e(formCsrfToken()) ?>"><input type="hidden" name="id" value="<?= (int)$vpn['id'] ?>">
    <p>VLAN создан на нодах. Настройте общую трассу на коммутаторах/маршрутизаторах и проверьте передачу трафика между выбранными хостами. Панель повторно проверит интерфейсы Proxmox; проверку внешней трассы подтверждает администратор.</p>
    <label><input type="checkbox" name="confirmed" value="yes" required> VLAN соединён и изолирован на внешнем оборудовании, связность между хостами проверена</label>
    <button type="submit" name="action" value="confirm_connectivity">Подтвердить связность и разрешить подключение ВМ</button>
</form>
<?php elseif($vpn['state']==='active'): ?><p role="status">Связность подтверждена администратором. Пользователь может подключать ВМ к сети. Дата и исполнитель записаны в истории ниже.</p><?php endif; ?>
<div class="aw-table-scroll"><table class="aw-table"><thead><tr><th>Зона</th><th>Нода</th><th>Транк</th><th>Состояние</th><th>Действие</th></tr></thead><tbody>
<?php foreach ($endpoints as $node): $singleRemoval=in_array($node['state'],['removing','remove_error'],true); $deleting=$singleRemoval || $vpn['state']==='deleting'; ?>
<tr><td><?= $e($node['zone_name']) ?></td><td><?= $e($node['node_name']) ?> #<?= (int)$node['node_id'] ?></td>
<td><code><?= $e($node['trunk']) ?></code></td><td><?= $e($label[$node['state']]??$node['state']) ?></td>
<td><?php if ($vpn['state']!=='released' && $node['state']!==($deleting?'removed':'ready')): ?>
<form method="post" class="aw-service-form">
    <input type="hidden" name="form_csrf" value="<?= $e(formCsrfToken()) ?>">
    <input type="hidden" name="id" value="<?= (int)$vpn['id'] ?>">
    <input type="hidden" name="node" value="<?= (int)$node['node_id'] ?>">
    <label><input type="checkbox" name="confirmed" value="yes" required> <?= $deleting?'Подтверждаю очистку ноды':'Подтверждаю создание VLAN на ноде' ?></label>
    <button type="submit" name="action" value="<?= $singleRemoval?'detach_node':($deleting?'cleanup':'activate') ?>"><?= $deleting?'Удалить VLAN с ноды':'Настроить VLAN на ноде' ?></button>
</form>
<?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php if ($vpn['state']==='deleting' && $endpoints && count(array_filter($endpoints,static fn(array $node): bool => $node['state']==='removed'))===count($endpoints)): ?>
<form method="post" class="aw-service-form">
    <input type="hidden" name="form_csrf" value="<?= $e(formCsrfToken()) ?>">
    <input type="hidden" name="id" value="<?= (int)$vpn['id'] ?>">
    <label><input type="checkbox" name="confirmed" value="yes" required> На коммутаторах и маршрутизаторах удалены привязки прежнего владельца и его маршруты</label>
    <button type="submit" name="action" value="release">Освободить номер VLAN</button>
</form>
<?php endif; ?>
</section>
<section class="aw-card"><header class="aw-card-head"><h2>История действий</h2></header>
<ul><?php foreach ($history as $item): $detail=json_decode($item['detail'],true); ?>
<li><?= $e($item['created_at']) ?> · <?= $e($label[$item['event']]??$item['event']) ?> · исполнитель <?= (int)$item['actor_id'] ? '#'.(int)$item['actor_id'] : 'фоновое задание' ?>
<?php if (isset($detail['node_id'])): ?> · нода #<?= (int)$detail['node_id'] ?><?php endif; ?>
<?php if (isset($detail['ticket'])): ?> · тикет #<?= (int)$detail['ticket'] ?><?php endif; ?></li>
<?php endforeach; ?></ul></section>
<?php endif; ?>
</main>
</body></html>
