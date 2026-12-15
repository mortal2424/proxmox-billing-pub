<?php
session_start();
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/l3vpn.php';
checkAuth();
$pdo=(new Database())->getConnection();
require_once __DIR__.'/headers/workspace_preference.php';
$userId=(int)$_SESSION['user']['id'];
$q=$pdo->prepare('SELECT * FROM users WHERE id=?'); $q->execute([$userId]); $user=$q->fetch(PDO::FETCH_ASSOC);
header('Cache-Control: no-store');
$_SESSION['private_network_csrf']??=bin2hex(random_bytes(32));
$ready=privateNetworksReady($pdo); $error=null;
$vpnReady=$ready && l3vpnReady($pdo);
$vpnConfig=[];
try { $vpnConfig=l3vpnConfig(); }
catch (Throwable $e) { error_log('Invalid L3VPN configuration'); }

if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!is_string($_POST['csrf']??null) || !hash_equals($_SESSION['private_network_csrf'],$_POST['csrf'])) throw new DomainException('Форма устарела. Обновите страницу');
        if (!$ready) throw new DomainException('Раздел ещё не настроен администратором');
        $action=$_POST['action']??'';
        $ticket=0;
        if (in_array($action,['vpn_create','vpn_expand','vpn_delete'],true)) {
            if (!$vpnReady) throw new DomainException('Межзонные сети ещё не настроены');
            $id=(int)($_POST['vpn_id']??0);
            if ($action!=='vpn_create' && $id<1) throw new DomainException('Межзонная сеть не найдена');
            $ticket=$action==='vpn_delete' ? l3vpnRequestDelete($pdo,$userId,$id) :
                l3vpnRequest($pdo,$userId,$action==='vpn_create'?0:$id,$_POST['vpn_nodes']??null,
                    (string)($_POST['name']??''),(string)($_POST['subnet']??''));
        } elseif ($action==='create') createPrivateNetwork($pdo,$userId,(int)($_POST['node_id']??0),(string)($_POST['name']??''),(string)($_POST['subnet']??''));
        elseif ($action==='services') configurePrivateNetworkServices($pdo,$userId,(int)($_POST['network_id']??0),isset($_POST['nat_enabled']),isset($_POST['dhcp_enabled']));
        else privateNetworkMutate($pdo,$userId,(int)($_POST['network_id']??0),(string)$action,(int)($_POST['vm_id']??0));
        $_SESSION['private_network_flash']=$ticket?'Создан технический тикет #'.$ticket:'Изменения сохранены';
        header('Location: /templates/my_networks.php',true,303); exit;
    } catch (Throwable $e) {
        error_log('Customer private network operation failed user='.$userId.' class='.get_class($e));
        $error=$e instanceof DomainException || $e instanceof InvalidArgumentException ? $e->getMessage() : 'Не удалось завершить операцию. Проверьте результат перед повтором';
        $pdo=(new Database())->getConnection();
    }
}
$flash=$_SESSION['private_network_flash']??null; unset($_SESSION['private_network_flash']);
$nodes=customerNetworkNodes($pdo,$userId);
$vpnChoices=$vpnReady?l3vpnCustomerNodes($pdo,$userId,$vpnConfig):[];
$vpns=[]; $vpnEndpoints=[]; $vpnByNetwork=[];
if ($vpnReady) {
    $q=$pdo->prepare('SELECT * FROM l3vpn_networks WHERE user_id=? AND reserved_vlan IS NOT NULL ORDER BY id DESC');
    $q->execute([$userId]);
    $vpns=$q->fetchAll(PDO::FETCH_ASSOC);
    foreach ($vpns as $vpn) {
        $vpnEndpoints[$vpn['id']]=l3vpnEndpoints($pdo,(int)$vpn['id']);
        foreach ($vpnEndpoints[$vpn['id']] as $endpoint) if ($endpoint['network_id']!==null) $vpnByNetwork[$endpoint['network_id']]=$vpn;
    }
}
$networks=[]; $members=[];
if ($ready) {
    $q=$pdo->prepare('SELECT p.*,n.node_name,z.name AS zone FROM private_networks p LEFT JOIN proxmox_nodes n ON n.id=p.node_id LEFT JOIN proxmox_clusters z ON z.id=n.cluster_id WHERE p.user_id=? ORDER BY p.id DESC'); $q->execute([$userId]); $networks=$q->fetchAll(PDO::FETCH_ASSOC);
    $q=$pdo->prepare('SELECT m.*,v.hostname,v.status,v.vm_type,v.vm_id,p.id AS parent_id FROM private_network_members m JOIN private_networks p ON p.id=m.network_id LEFT JOIN vms v ON v.id=m.vm_record_id AND v.user_id=p.user_id WHERE p.user_id=? ORDER BY m.vm_record_id'); $q->execute([$userId]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $m) $members[$m['parent_id']][]=$m;
}
$q=$pdo->prepare("SELECT id,node_id,hostname,vm_type,status FROM vms WHERE user_id=? AND status IN ('running','stopped') ORDER BY hostname"); $q->execute([$userId]); $vms=$q->fetchAll(PDO::FETCH_ASSOC);
$externalPage=filter_input(INPUT_GET,'external_page',FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]])?:1;
$q=$pdo->prepare("SELECT id,hostname,vm_type,network FROM vms WHERE user_id=? AND status IN ('running','stopped','suspended')
    AND vm_type IN ('qemu','lxc')
    ".($ready ? "AND NOT EXISTS (SELECT 1 FROM private_network_members m WHERE m.vm_record_id=vms.id AND m.slot='net0')" : '')."
    ORDER BY hostname,id LIMIT 11 OFFSET ?");
$q->bindValue(1,$userId,PDO::PARAM_INT); $q->bindValue(2,($externalPage-1)*10,PDO::PARAM_INT); $q->execute();
$external=$q->fetchAll(PDO::FETCH_ASSOC);
$externalMore=count($external)>10;
if ($externalMore) array_pop($external);
function pnEscape(mixed $value): string { return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8'); }
function pnFields(string $action, int $networkId=0): void { ?>
<input type="hidden" name="csrf" value="<?= pnEscape($_SESSION['private_network_csrf']) ?>"><input type="hidden" name="action" value="<?= pnEscape($action) ?>"><input type="hidden" name="network_id" value="<?= $networkId ?>">
<?php }
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Мои сети | <?= panelNameHtml() ?></title>
<?php require __DIR__.'/../includes/app_head.php'; ?>
<link rel="stylesheet" href="/css/user-palette.css"><link rel="stylesheet" href="/css/themes.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<?php if ($workspaceLite): ?><link rel="stylesheet" href="/css/workspace.css?v=14"><link rel="stylesheet" href="/css/workspace-navigation.css?v=1"><?php endif; ?>
<link rel="stylesheet" href="/css/private-networks.css?v=4">
</head><body<?= $workspaceLite?' class="workspace"':'' ?>>
<?php if ($workspaceLite): require __DIR__.'/headers/workspace_nav.php'; ?><div class="workspace-layout"><?php require __DIR__.'/headers/workspace_sidebar.php'; else: require __DIR__.'/headers/user_header.php'; require __DIR__.'/headers/user_sidebar.php'; endif; ?>
<main class="private-networks">
<header class="pn-heading"><div><h1>Мои сети</h1><p>Изолированные, межзонные и внешние подключения ваших ресурсов.</p></div><span class="pn-count"><?= count($networks)-count($vpnByNetwork) ?> / 10 локальных сетей</span></header>
<?php if ($error): ?><p class="pn-alert pn-error" role="alert"><?= pnEscape($error) ?></p><?php endif; ?>
<?php if ($flash): ?><p class="pn-alert" role="status"><?= pnEscape($flash) ?></p><?php endif; ?>
<div class="pn-info"><i class="fas fa-shield-halved" aria-hidden="true"></i><div><strong>Приватная сеть на одном хосте</strong><p>По умолчанию сеть связывает только ваши ВМ. Включите NAT для выхода в Интернет через Proxmox и DHCP/DNS для автоматических адресов. Сеть с обоими включёнными сервисами доступна как основная при создании ВМ. Дополнительный адаптер сохраняет существующее подключение гостя.</p></div></div>
<section class="pn-card" id="external-networks"><h2>Внешние сети</h2>
<?php if (!$external): ?><p class="pn-muted">Внешние подключения не найдены.</p><?php endif; ?>
<?php foreach ($external as $guest): ?>
<div class="pn-member" data-external-network="<?= (int)$guest['id'] ?>">
    <div><strong><?= pnEscape($guest['hostname']) ?> · <?= $guest['vm_type']==='lxc'?'LXC':'ВМ' ?></strong>
    <small data-network-name><?= pnEscape($guest['network']) ?></small></div>
    <div><small data-network-mac>MAC: —</small><small data-network-ips>IP: —</small><small data-network-status role="status">Получение данных…</small></div>
</div>
<?php endforeach; ?>
<?php if ($externalPage>1 || $externalMore): ?><nav class="pn-actions" aria-label="Страницы внешних сетей">
    <?php if ($externalPage>1): ?><a class="pn-button pn-secondary" href="?external_page=<?= $externalPage-1 ?>#external-networks">Назад</a><?php endif; ?>
    <?php if ($externalMore): ?><a class="pn-button pn-secondary" href="?external_page=<?= $externalPage+1 ?>#external-networks">Далее</a><?php endif; ?>
</nav><?php endif; ?>
</section>
<?php require __DIR__.'/networks_l3vpn.php'; ?>
<?php if (!$ready): ?><p class="pn-alert">Администратору необходимо выполнить миграцию изолированных сетей.</p><?php else: ?>
<div class="pn-layout"><section aria-label="Ваши сети" class="pn-list">
<?php if (!$networks): ?><div class="pn-card pn-empty"><i class="fas fa-network-wired" aria-hidden="true"></i><h2>Объедините свои серверы</h2><p>Создайте сеть на ноде с вашими ВМ. Для подключения существующей ВМ сначала выключите её.</p></div><?php endif; ?>
<?php foreach ($networks as $network): $vpn=$vpnByNetwork[$network['id']]??null; $connected=$members[$network['id']]??[]; $memberIds=array_column($connected,'vm_record_id'); $isReady=$network['state']==='ready'; ?>
<article class="pn-card"><header class="pn-heading"><div><h2><i class="fas fa-network-wired" aria-hidden="true"></i> <?= pnEscape($network['name']) ?></h2><p><?= pnEscape($network['zone']??'Зона недоступна') ?> · <?= pnEscape($network['node_name']??'Нода недоступна') ?></p></div><span class="pn-badge<?= $isReady?'':' pn-warning' ?>"><?= $isReady?($vpn?'L3VPN · VLAN '.(int)$vpn['vlan']:'Готова'):'Требует проверки' ?></span></header>
<dl class="pn-details"><div><dt>Подсеть</dt><dd><code><?= pnEscape($network['subnet']) ?></code></dd></div><div><dt>Подключений</dt><dd><?= count($connected) ?></dd></div><div><dt>Доступ</dt><dd>Только ваши ВМ</dd></div></dl>
<?php if (!$isReady): ?><p class="pn-alert">Операция на хосте не подтверждена. Обратитесь в поддержку и укажите ID сети <?= (int)$network['id'] ?>. Панель сохранила запись для проверки.</p><?php endif; ?>
<?php if ($isReady && !$vpn): $gateway=substr($network['subnet'],0,strrpos($network['subnet'],'.')).'.1'; ?>
<details class="pn-service-disclosure" <?= ($network['services_state']??'off')==='attention'?'open':null ?>><summary><span>Сетевые сервисы</span><small>NAT <?= !empty($network['nat_enabled'])?'вкл.':'выкл.' ?> · DHCP/DNS <?= !empty($network['dhcp_enabled'])?'вкл.':'выкл.' ?></small><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary><form method="post" class="pn-service-settings"><?php pnFields('services',(int)$network['id']); ?><label><input type="checkbox" name="nat_enabled" <?= !empty($network['nat_enabled'])?'checked':'' ?>><span><strong>NAT на Proxmox</strong><small>Выход в Интернет через адрес хоста. Входящие подключения извне закрыты.</small></span></label><label><input type="checkbox" name="dhcp_enabled" <?= !empty($network['dhcp_enabled'])?'checked':'' ?>><span><strong>DHCP и DNS · dnsmasq</strong><small>Автоматические адреса .10–.250, DNS <?= pnEscape($gateway) ?>. Шлюз выдаётся только при включённом NAT.</small></span></label><p class="pn-muted">При включённых сервисах адрес шлюза — <?= pnEscape($gateway) ?>. Адрес .1 зарезервирован для шлюза, диапазон .10–.250 — для DHCP. Освободите эти адреса в гостях с ручной настройкой. Изменение настроек может прервать текущие соединения.</p><?php if (($network['services_state']??'off')==='attention'): ?><p class="pn-alert" role="alert">Состояние сервисов требует проверки. Повторите применение настроек или обратитесь в поддержку.</p><?php endif; ?><button class="pn-button pn-secondary">Применить сервисы</button></form></details>
<?php endif; ?>
<h3>Подключённые ресурсы</h3>
<?php if (!$connected): ?><p class="pn-muted">Пока нет подключений.</p><?php endif; ?>
<?php foreach ($connected as $m): ?><div class="pn-member"><div><strong><?= pnEscape($m['hostname']??'Ресурс удалён из панели') ?></strong><small><?= pnEscape($m['slot'].($m['slot']==='net0'?' · основной':'')) ?> · <?= pnEscape($m['mac']) ?><?= $m['state']==='ready'?'':' · требуется проверка подключения' ?></small></div><?php if ($m['hostname']!==null && $isReady && $m['slot']!=='net0'): ?><form method="post"><?php pnFields('detach',(int)$network['id']); ?><input type="hidden" name="vm_id" value="<?= (int)$m['vm_record_id'] ?>"><button class="pn-button pn-secondary" <?= $m['status']!=='stopped'?'disabled title="Сначала выключите ВМ"':'' ?>>Отключить</button></form><?php endif; ?></div><?php endforeach; ?>
<?php if ($isReady && (!$vpn || $vpn['state']==='active')): ?>
<form method="post" class="pn-attach"><?php pnFields('attach',(int)$network['id']); ?><label for="pn-vm-<?= (int)$network['id'] ?>">Подключить существующую ВМ</label><div class="pn-inline"><select id="pn-vm-<?= (int)$network['id'] ?>" name="vm_id" required><option value="">Выберите выключенную ВМ</option><?php foreach ($vms as $vm): if ((int)$vm['node_id']!==(int)$network['node_id'] || in_array($vm['id'],$memberIds)) continue; ?><option value="<?= (int)$vm['id'] ?>" <?= $vm['status']!=='stopped'?'disabled':'' ?>><?= pnEscape($vm['hostname'].' · '.strtoupper($vm['vm_type']).($vm['status']==='stopped'?'':' · сначала выключите')) ?></option><?php endforeach; ?></select><button class="pn-button">Подключить</button></div></form>
<footer class="pn-actions"><a class="pn-button pn-secondary" href="/templates/order_vm.php?private_network_id=<?= (int)$network['id'] ?><?= privateNetworkIsPrimaryReady($network)?'&amp;network_pool=private%3A'.(int)$network['id']:'' ?>">Создать ресурс в сети</a><?php if (!$vpn): ?><form method="post" data-confirm="Удалить пустую изолированную сеть? Действие необратимо."><?php pnFields('delete',(int)$network['id']); ?><button class="pn-button pn-danger">Удалить сеть</button></form><?php endif; ?></footer>
<?php endif; ?></article>
<?php endforeach; ?></section>
<aside><section class="pn-card"><h2>Создать сеть</h2><p class="pn-muted">Выберите хост. Подключать можно только свои ресурсы на этом хосте.</p><form method="post" class="pn-create"><?php pnFields('create'); ?><label for="pn-name">Название</label><input id="pn-name" name="name" maxlength="60" placeholder="Например, База данных" required><label for="pn-node">Нода</label><select id="pn-node" name="node_id" required><option value=""><?= $nodes?'Выберите хост':'Нет нод с вашими ресурсами' ?></option><?php foreach ($nodes as $node): ?><option value="<?= (int)$node['id'] ?>"><?= pnEscape($node['zone'].' · '.$node['node_name']) ?></option><?php endforeach; ?></select><label for="pn-subnet">Подсеть для ручной настройки</label><input id="pn-subnet" name="subnet" value="10.42.0.0/24" required><small>Например, 10.42.0.10/24 и 10.42.0.11/24 внутри ВМ. Шлюз не указывайте. Выберите подсеть, не совпадающую с основной сетью ВМ.</small><button class="pn-button" <?= count($networks)-count($vpnByNetwork)>=10 || !$nodes?'disabled':'' ?>>Создать изолированную сеть</button></form></section><section class="pn-card pn-guide"><h3>Как подключиться</h3><ol><li>Создайте сеть на нужной ноде.</li><li>Выключите ВМ и добавьте её в сеть.</li><li>Запустите ВМ и настройте новый адаптер в ОС.</li><li>Проверьте связь с другой ВМ этой сети.</li></ol><p>Для новой ВМ выберите сеть в форме заказа — планировщик закрепит её за нужной нодой. Подключения к сетям не переносятся между хостами.</p></section></aside></div>
<?php endif; ?>
</main><?php if ($workspaceLite): ?></div><?php endif; ?>
<script src="/js/private-networks.js?v=2" defer></script></body></html>
