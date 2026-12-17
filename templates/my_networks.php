<?php
session_start();
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/customer_network_view.php';
checkAuth();
$pdo=(new Database())->getConnection();
require_once __DIR__.'/headers/workspace_preference.php';
$userId=projectBind($pdo,$_SERVER['REQUEST_METHOD']==='POST');
$pid=projectId();
require_once __DIR__.'/../includes/l3vpn_jobs.php';
require_once __DIR__.'/../includes/l3vpn_guest_ip.php';
$ipReady=vpnIpReady($pdo);
if ($_SERVER['REQUEST_METHOD']==='GET' && isset($_GET['vpn_jobs'])) {
    session_write_close();
    header('Cache-Control: no-store');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(vpnJobList($pdo,$userId),JSON_THROW_ON_ERROR);
    exit;
}
$q=$pdo->prepare('SELECT * FROM users WHERE id=?'); $q->execute([$_SESSION['user']['id']]); $user=$q->fetch(PDO::FETCH_ASSOC);
header('Cache-Control: no-store');
$_SESSION['private_network_csrf']??=bin2hex(random_bytes(32));
$ready=privateNetworksReady($pdo); $error=null;
$vpnReady=$ready && l3vpnReady($pdo);
$vpnConfig=[];
try { $vpnConfig=l3vpnConfig($pdo); }
catch (Throwable $e) { error_log('Invalid L3VPN configuration'); }

if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!is_string($_POST['csrf']??null) || !hash_equals($_SESSION['private_network_csrf'],$_POST['csrf'])) throw new DomainException('Форма устарела. Обновите страницу');
        if (!$ready) throw new DomainException('Раздел ещё не настроен администратором');
        $action=$_POST['action']??'';
        $ticket=0;
        if ($action==='configure_ip') {
            projectCheckResource($pdo,'net',(int)($_POST['network_id']??0),$userId);
            projectCheckResource($pdo,'vm',(int)($_POST['vm_id']??0),$userId);
        }
        if (in_array($action,['vpn_create','vpn_expand','vpn_delete','vpn_remove_node'],true)) {
            @set_time_limit(300);
            if (!$vpnReady) throw new DomainException('Межзонные сети ещё не настроены');
            $id=(int)($_POST['vpn_id']??0);
            if ($action!=='vpn_create' && $id<1) throw new DomainException('Межзонная сеть не найдена');
            if ($action==='vpn_remove_node') {
                $ticket=l3vpnRequestNodeRemoval($pdo,$userId,$id,(int)($_POST['node_id']??0),(int)($_POST['network_id']??0));
            }
            elseif ($action==='vpn_delete') $ticket=l3vpnRequestDelete($pdo,$userId,$id);
            else {
                $job=enqueueVpn($pdo,$userId,$action==='vpn_create'?0:$id,$_POST['vpn_nodes']??null,
                    (string)($_POST['name']??''),(string)($_POST['subnet']??''));
                $_SESSION['private_network_flash']='Задание №'.$job.' принято. Можно закрыть страницу.';
                header('Location: /templates/my_networks.php#vpn-jobs',true,303);
                exit;
            }
        } elseif ($action==='vpn_attach') {
            $q=$pdo->prepare("SELECT p.id FROM l3vpn_networks l JOIN l3vpn_nodes n ON n.vpn_id=l.id
                JOIN private_networks p ON p.id=n.network_id AND p.node_id=n.node_id AND p.user_id=l.user_id
                JOIN vms v ON v.node_id=n.node_id AND v.user_id=l.user_id
                WHERE l.project_id=$pid AND p.project_id=$pid AND v.project_id=$pid AND l.id=? AND l.user_id=? AND v.id=? AND l.state='active' AND n.state='ready' AND p.state='ready'");
            $q->execute([(int)($_POST['vpn_id']??0),$userId,(int)($_POST['vm_id']??0)]);
            $segment=$q->fetchColumn();
            if (!$segment) throw new DomainException('Нет активного сегмента на ноде этого ресурса.');
            privateNetworkMutate($pdo,$userId,(int)$segment,'attach',(int)$_POST['vm_id']);
        } elseif ($action==='create') createPrivateNetwork($pdo,$userId,(int)($_POST['node_id']??0),(string)($_POST['name']??''),(string)($_POST['subnet']??''));
        elseif ($action==='configure_ip' && $ipReady) {
            vpnIpQueue($pdo,$userId,(int)($_POST['network_id']??0),(int)($_POST['vm_id']??0));
            $_SESSION['private_network_flash']='Настройка IP поставлена в очередь. Шлюз и DNS не изменятся.';
            header('Location: /templates/my_networks.php#vpn-member-'.(int)$_POST['network_id'].'-'.(int)$_POST['vm_id'],true,303);
            exit;
        }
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
    $q=$pdo->prepare('SELECT * FROM l3vpn_networks WHERE project_id='.(int)$pid.' AND user_id=? AND reserved_vlan IS NOT NULL ORDER BY id DESC');
    $q->execute([$userId]);
    $vpns=$q->fetchAll(PDO::FETCH_ASSOC);
    foreach ($vpns as $vpn) {
        $vpnEndpoints[$vpn['id']]=l3vpnEndpoints($pdo,(int)$vpn['id']);
        foreach ($vpnEndpoints[$vpn['id']] as $endpoint) if ($endpoint['network_id']!==null) $vpnByNetwork[$endpoint['network_id']]=$vpn;
    }
}
$networks=[]; $members=[];
if ($ready) {
    $q=$pdo->prepare('SELECT p.*,n.node_name,z.name AS zone FROM private_networks p LEFT JOIN proxmox_nodes n ON n.id=p.node_id LEFT JOIN proxmox_clusters z ON z.id=n.cluster_id WHERE p.project_id='.(int)$pid.' AND p.user_id=? ORDER BY p.id DESC'); $q->execute([$userId]); $networks=$q->fetchAll(PDO::FETCH_ASSOC);
    $q=$pdo->prepare('SELECT m.*,v.hostname,v.status,v.vm_type,v.vm_id,p.id AS parent_id FROM private_network_members m JOIN private_networks p ON p.id=m.network_id LEFT JOIN vms v ON v.id=m.vm_record_id AND v.user_id=p.user_id WHERE p.project_id='.(int)$pid.' AND p.user_id=? ORDER BY m.vm_record_id'); $q->execute([$userId]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $m) $members[$m['parent_id']][]=$m;
}
$q=$pdo->prepare("SELECT id,node_id,hostname,vm_type,status FROM vms WHERE project_id=$pid AND user_id=? AND status IN ('running','stopped') ORDER BY hostname"); $q->execute([$userId]); $vms=$q->fetchAll(PDO::FETCH_ASSOC);
$networkPage=filter_input(INPUT_GET,'network_page',FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]])
    ?:filter_input(INPUT_GET,'external_page',FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]])?:1;
$networkView=customerNetworkView($pdo,$userId,$networkPage,$ready,$vpnReady);
$networkAnchor='#external-networks';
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
<link rel="stylesheet" href="/css/private-networks.css?v=7"><link rel="stylesheet" href="/css/customer-network.css?v=1">
<link rel="stylesheet" href="/css/network-list.css?v=2">
</head><body<?= $workspaceLite?' class="workspace"':'' ?>>
<?php if ($workspaceLite): require __DIR__.'/headers/workspace_nav.php'; ?><div class="workspace-layout"><?php require __DIR__.'/headers/workspace_sidebar.php'; else: require __DIR__.'/headers/user_header.php'; require __DIR__.'/headers/user_sidebar.php'; endif; ?>
<main class="private-networks">
<?php
$networkIndex=array_column($networks,null,'id');
$networks=array_diff_key($networkIndex,$vpnByNetwork);
?>
<header class="pn-heading net-top"><h1>Мои сети</h1>
<a class="pn-button pn-secondary" href="/templates/network_topology.php"><i class="fas fa-project-diagram"></i> Топология</a>
<?php $createNode=(int)($_GET['create_node']??0); if (!isset($nodes[$createNode])) $createNode=0; ?>
<details class="net-new" <?= $createNode?'open':'' ?>><summary class="pn-button"><i class="fas fa-plus"></i> Создать сеть</summary>
<div class="pn-card net-picker">
<?php if ($ready): ?>
<details name="network-create-type" class="pn-service-disclosure" <?= $createNode?'open':'' ?>><summary><i class="fas fa-lock" aria-hidden="true"></i> Приватная сеть на одной ноде</summary><div class="net-inner"><p class="pn-muted">Выберите хост. Подключать можно только свои ресурсы на этом хосте.</p><div class="pn-info"><i class="fas fa-shield-halved" aria-hidden="true"></i><div><strong>Приватная сеть на одном хосте</strong><p>По умолчанию сеть связывает только ваши ВМ. Включите NAT для выхода в Интернет через Proxmox и DHCP/DNS для автоматических адресов. Без DHCP адрес в основной сети настройте вручную. Дополнительный адаптер сохраняет существующее подключение гостя.</p></div></div><form method="post" class="pn-create"><?php pnFields('create'); ?><label for="pn-name">Название</label><input id="pn-name" name="name" maxlength="60" placeholder="Например, База данных" required><label for="pn-node">Нода</label><select id="pn-node" name="node_id" required><option value=""><?= $nodes?'Выберите хост':'Нет нод с вашими ресурсами' ?></option><?php foreach ($nodes as $node): ?><option value="<?= (int)$node['id'] ?>" <?= $createNode===(int)$node['id']?'selected':'' ?>><?= pnEscape($node['zone'].' · '.$node['node_name']) ?></option><?php endforeach; ?></select><label for="pn-subnet">Подсеть для ручной настройки</label><input id="pn-subnet" name="subnet" value="10.42.0.0/24" required><small>Например, 10.42.0.10/24 и 10.42.0.11/24 внутри ВМ. Шлюз не указывайте. Выберите подсеть, не совпадающую с основной сетью ВМ.</small><button class="pn-button" <?= count($networks)>=10 || !$nodes?'disabled':'' ?>>Создать изолированную сеть</button></form></div></details>
<?php endif ?>
    <?php $creationNodes=array_intersect_key($vpnChoices,$nodes);
       $canRequestVpn=count($creationNodes)>=2; ?>
    <details name="network-create-type" class="pn-service-disclosure pn-vpn-create">
        <summary><i class="fas fa-plus" aria-hidden="true"></i><span>Межзонная сеть L3VPN</span></summary>
        <form method="post" class="pn-service-settings" data-vpn-create>
            <?php pnFields('vpn_create'); ?>
            <label for="vpn-name">Название</label><input id="vpn-name" name="name" maxlength="60" required>
            <label for="vpn-subnet">Подсеть /24</label><input id="vpn-subnet" name="subnet" placeholder="10.42.0.0/24" required>
            <fieldset>
                <legend>Минимум две ноды одной или разных зон</legend>
                <?php foreach ($nodes as $node): $eligible=isset($vpnChoices[$node['id']]); ?>
                    <label class="pn-vpn-node">
                        <input type="checkbox" name="vpn_nodes[]" value="<?= (int)$node['id'] ?>"
                               data-zone="<?= (int)$node['cluster_id'] ?>"<?= $eligible?'':' disabled' ?>>
                        <span><?= pnEscape($node['zone'].' · '.$node['node_name']) ?>
                            <?php if (!$eligible): ?><small>Администратор не выбрал внешний мост или нода не подготовлена</small><?php endif; ?></span>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <?php if (!$vpnReady || !$vpnConfig): ?>
                <p class="pn-muted" id="vpn-request-help">Администратору нужно выбрать внешний vmbr-мост в настройках нод. После настройки здесь можно создать сеть.</p>
            <?php elseif (!$canRequestVpn): ?>
                <p class="pn-muted" id="vpn-request-help">Доступно нод в проекте — <?= count($creationNodes) ?>. Для L3VPN нужны ВМ или контейнеры проекта минимум на двух подготовленных нодах.</p>
            <?php else: ?>
                <p hidden id="vpn-request-help">Панель выберет первый общий свободный VLAN (кроме VLAN 1), создаст его на выбранных нодах и откроет тикет для соединения на внешнем оборудовании.</p>
            <?php endif; ?>
            <button class="pn-button" title="Панель выберет общий свободный VLAN, создаст интерфейсы и откроет тикет для настройки связи." aria-describedby="vpn-request-help"<?= $canRequestVpn?'':' disabled' ?>>Создать VLAN и открыть тикет</button>
        </form>
    </details>

</div></details></header>
<?php if ($error): ?><p class="pn-alert pn-error" role="alert"><?= pnEscape($error) ?></p><?php endif; ?>
<?php if ($flash): ?><p class="pn-alert" role="status"><?= pnEscape($flash) ?></p><?php endif; ?>
<div class="pn-card net-book">
<section id="external-networks">
    <h2>Внешние сети</h2>
    <p data-network-progress class="pn-muted" role="status">Проверяем адаптеры ресурсов…</p>
    <div data-network-list></div>
    <noscript>Для просмотра MAC и адресов портов включите JavaScript.</noscript>
    <?php require __DIR__.'/network_view_pagination.php'; ?>
</section>
<script type="application/json" id="customer-network-data"><?= json_encode($networkView,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR) ?></script>

<?php if (!$ready): ?><p class="pn-alert">Администратору необходимо выполнить миграцию изолированных сетей.</p><?php else: ?>
<section class="net-local"><h2>Приватные сети <small><?= count($networks) ?> / 10</small></h2>
<?php if (!$networks): ?><p class="pn-muted">Пока нет приватных сетей. Добавьте первую через «Создать сеть».</p><?php endif ?>
<?php foreach ($networks as $network): $vpn=$vpnByNetwork[$network['id']]??null; $connected=$members[$network['id']]??[]; $memberIds=array_column($connected,'vm_record_id'); $isReady=$network['state']==='ready'; ?>
<details class="net-item" id="local-<?= (int)$network['id'] ?>" <?= (!$isReady || ($network['services_state']??'')==='attention')?'open':'' ?>>
<summary><i class="fas fa-network-wired"></i><strong><?= pnEscape($network['name']) ?></strong>
<span><?= pnEscape($network['subnet']) ?></span>
<span><?= pnEscape($network['node_name']??'Нода недоступна') ?></span>
<?php foreach (['nat_enabled'=>'NAT','dhcp_enabled'=>'DHCP'] as $key=>$label): ?>
<span class="net-tag <?= !empty($network[$key])?'net-on':'' ?>"><?= $label ?> <?= !empty($network[$key])?'вкл.':'выкл.' ?></span>
<?php endforeach ?>
<span>Подключений · <?= count($connected) ?></span>
<?php if (!$isReady || ($network['services_state']??'')==='attention'): ?><span class="pn-badge pn-warning">Требует проверки</span><?php endif ?>
</summary><div class="net-inner"><p class="pn-muted"><?= pnEscape($network['zone']??'Зона недоступна') ?></p>
<?php if (!$isReady): ?><p class="pn-alert">Операция на хосте не подтверждена. Обратитесь в поддержку и укажите ID сети <?= (int)$network['id'] ?>. Панель сохранила запись для проверки.</p><?php endif; ?>
<?php if ($isReady && !$vpn): $gateway=substr($network['subnet'],0,strrpos($network['subnet'],'.')).'.1'; ?>
<details class="pn-service-disclosure" <?= ($network['services_state']??'off')==='attention'?'open':null ?>><summary><span>Сетевые сервисы</span><small>NAT <?= !empty($network['nat_enabled'])?'вкл.':'выкл.' ?> · DHCP/DNS <?= !empty($network['dhcp_enabled'])?'вкл.':'выкл.' ?></small><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary><form method="post" class="pn-service-settings"><?php pnFields('services',(int)$network['id']); ?><label><input type="checkbox" name="nat_enabled" <?= !empty($network['nat_enabled'])?'checked':'' ?>><span><strong>NAT на Proxmox</strong><small>Выход в Интернет через адрес хоста. Входящие подключения извне закрыты.</small></span></label><label><input type="checkbox" name="dhcp_enabled" <?= !empty($network['dhcp_enabled'])?'checked':'' ?>><span><strong>DHCP и DNS · dnsmasq</strong><small>Автоматические адреса .10–.250, DNS <?= pnEscape($gateway) ?>. Шлюз выдаётся только при включённом NAT.</small></span></label><p class="pn-muted">При включённых сервисах адрес шлюза — <?= pnEscape($gateway) ?>. Адрес .1 зарезервирован для шлюза, диапазон .10–.250 — для DHCP. Освободите эти адреса в гостях с ручной настройкой. Изменение настроек может прервать текущие соединения.</p><?php if (($network['services_state']??'off')==='attention'): ?><p class="pn-alert" role="alert">Состояние сервисов требует проверки. Повторите применение настроек или обратитесь в поддержку.</p><?php endif; ?><button class="pn-button pn-secondary">Применить сервисы</button></form></details>
<?php endif; ?>
<h3>Подключённые ресурсы</h3>
<?php if (!$connected): ?><p class="pn-muted">Пока нет подключений.</p><?php endif; ?>
<?php require __DIR__.'/network_members.php'; ?>
<?php if ($isReady && (!$vpn || $vpn['state']==='active')): ?>
<?php if ($ipReady && $vpn): ?><p class="pn-muted">Для новых подключений ВМ с QEMU Guest Agent панель подберёт свободный IPv4 /24 без шлюза. Существующие адреса сохранятся. Для выключенной ВМ настройка начнётся после запуска.</p><?php endif; ?>
<form method="post" class="pn-attach"><?php pnFields('attach',(int)$network['id']); ?><label for="pn-vm-<?= (int)$network['id'] ?>">Подключить существующую ВМ</label><div class="pn-inline"><select id="pn-vm-<?= (int)$network['id'] ?>" name="vm_id" required><option value="">Выберите ВМ или контейнер</option><?php foreach ($vms as $vm): if ((int)$vm['node_id']!==(int)$network['node_id'] || in_array($vm['id'],$memberIds)) continue; ?><option value="<?= (int)$vm['id'] ?>"><?= pnEscape($vm['hostname'].' · '.strtoupper($vm['vm_type']).($vm['status']==='stopped'?' · остановлен':' · работает')) ?></option><?php endforeach; ?></select><button class="pn-button">Подключить</button></div></form>
<footer class="pn-actions"><a class="pn-button pn-secondary" href="/templates/order_vm.php?private_network_id=<?= (int)$network['id'] ?><?= privateNetworkIsPrimaryReady($network)?'&amp;network_pool=private%3A'.(int)$network['id']:'' ?>">Создать ресурс в сети</a><?php if (!$vpn): ?><form method="post" data-confirm="Удалить пустую изолированную сеть? Действие необратимо."><?php pnFields('delete',(int)$network['id']); ?><button class="pn-button pn-danger">Удалить сеть</button></form><?php endif; ?></footer>
<?php endif; ?></div></details>
<?php endforeach; ?></section>
<?php endif; ?>
<?php require __DIR__.'/networks_l3vpn.php'; ?>
</div>
</main><?php if ($workspaceLite): ?></div><?php endif; ?>
<style>
.vpn-summary,.vpn-row {display:flex;align-items:center;gap:10px 18px;flex-wrap:wrap;padding:12px 0}
.vpn-edit {flex:1 1 220px;min-width:0}
.vpn-edit[open] {flex-basis:100%}
.vpn-edit summary {cursor:pointer;font-weight:600;color:var(--mint-text,#38726a);width:fit-content;margin-left:auto;padding:9px 13px;border:1px solid #8396aa55;border-radius:8px}
.vpn-location {background:var(--bg-secondary,#8599ae12);padding:12px 16px;border-radius:10px;margin-top:8px}
.vpn-row .vpn-create,.vpn-row form {margin-left:auto}
.vpn-row a.vpn-create {gap:8px;color:#fff;background:#387268;text-decoration:none}
.vpn-row a.vpn-create:hover {background:#295b53}
.vpn-row a.vpn-create:focus-visible {outline:2px solid currentColor;outline-offset:-4px}
.vpn-row small {font-size:13px}
.vpn-summary + .vpn-row {margin-top:0}
.pn-member-actions,.pn-member-actions form[data-vpn-ip]{display:flex;flex-wrap:wrap;align-items:center;gap:10px;min-width:0;scroll-margin-top:100px}
.pn-member-actions form{margin:0}
.pn-member-actions small{max-width:310px;overflow-wrap:anywhere}
.pn-member-actions .pn-button[hidden]{display:none!important}
.pn-member-actions .pn-button i{margin-right:7px}
</style>
<script src="/js/l3vpn-guest-ip.js?v=1" defer></script><script src="/js/private-networks.js?v=5" defer></script><script src="/js/customer-network.js?v=7" defer></script><script src="/js/network-list.js?v=2" defer></script></body></html>
