<?php
session_start();
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/customer_network_view.php';
checkAuth();
$pdo=(new Database())->getConnection();
require __DIR__.'/headers/workspace_preference.php';
$userId=(int)$_SESSION['user']['id'];
$ready=privateNetworksReady($pdo);
$networkPage=filter_input(INPUT_GET,'network_page',FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]])?:1;
$networkView=customerNetworkView($pdo,$userId,$networkPage,$ready,$ready&&l3vpnReady($pdo));
header('Cache-Control: no-store');
?><!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Топология сети | <?= panelNameHtml() ?></title>
<?php require __DIR__.'/../includes/app_head.php'; ?>
<link rel="stylesheet" href="/css/user-palette.css"><link rel="stylesheet" href="/css/themes.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<?php if ($workspaceLite): ?><link rel="stylesheet" href="/css/workspace.css?v=15"><link rel="stylesheet" href="/css/workspace-navigation.css?v=1"><?php endif; ?>
<link rel="stylesheet" href="/css/private-networks.css?v=5">
<link rel="stylesheet" href="/css/customer-network.css?v=2">
</head>
<body<?= $workspaceLite?' class="workspace"':'' ?>>
<?php if ($workspaceLite): require __DIR__.'/headers/workspace_nav.php'; ?><div class="workspace-layout"><?php require __DIR__.'/headers/workspace_sidebar.php'; else: require __DIR__.'/headers/user_header.php'; require __DIR__.'/headers/user_sidebar.php'; endif; ?>
<main class="private-networks" id="network-topology">
<header class="pn-heading"><div><h1>Топология сети</h1></div><a class="pn-button pn-secondary" href="/templates/my_networks.php">Мои сети</a></header>
<section class="pn-card customer-topology" aria-label="Схема подключений">
    <div class="customer-network-views" role="group" aria-label="Вид топологии">
        <button type="button" data-network-view="tree" aria-controls="network-tree" aria-pressed="true">Схема</button>
        <button type="button" data-network-view="map" aria-controls="network-map" aria-pressed="false">Граф</button>
    </div>
    <div class="customer-network-toolbar">
        <label>Тип сети <select data-network-kind><option value="">Все сети</option><option value="external">Внешние</option><option value="private">Изолированные</option><option value="vpn">L3VPN</option></select></label>
        <label>Поиск по сети или ресурсу <input type="search" data-network-search></label>
    </div>
    <ul class="customer-network-legend">
        <li class="network-external">Внешняя сеть</li><li class="network-private">Изолированная сеть</li><li class="network-vpn">L3VPN</li><li class="network-unconfirmed">Подключение не подтверждено</li>
    </ul>
    <p class="pn-muted">Одинаковое название внешнего пула на разных нодах обозначает группу размещения. Связь между её сегментами на схеме не подразумевается.</p>
    <p data-network-progress class="pn-muted" role="status">Проверяем адаптеры ресурсов…</p>
    <div id="network-tree" data-network-graph></div>
    <div id="network-map" hidden>
        <div class="customer-map-toolbar" role="group" aria-label="Управление графом">
            <button type="button" data-map-zoom="out" aria-label="Уменьшить масштаб">−</button>
            <button type="button" data-map-zoom="in" aria-label="Увеличить масштаб">+</button>
            <button type="button" data-map-zoom="fit">Вместить граф</button>
            <button type="button" data-map-labels aria-pressed="true">Подписи</button>
        </div>
        <p id="network-map-help" class="pn-muted">Перетащите поле или используйте клавиши со стрелками. Выберите узел, чтобы увидеть подключения.</p>
        <div class="customer-map-viewport" tabindex="0" role="region" aria-label="Граф сети" aria-describedby="network-map-help">
            <svg data-map-canvas aria-label="Связи сетей и ресурсов"></svg>
        </div>
        <section class="customer-map-details" data-map-details hidden aria-label="Сведения об узле" aria-live="polite"></section>
    </div>
    <noscript>Для отображения схемы включите JavaScript.</noscript>
    <?php require __DIR__.'/network_view_pagination.php'; ?>
</section>
<script type="application/json" id="customer-network-data"><?= json_encode($networkView,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR) ?></script>
</main>
<?php if ($workspaceLite): ?></div><?php endif; ?>
<script src="/js/customer-network.js?v=2" defer></script>
</body>
</html>
