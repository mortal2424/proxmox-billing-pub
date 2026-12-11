<?php
if (!isset($databaseAvailable,$monitoringAvailable,$nodes,$consoleAvailable,$freshNodes,$statusCabinet)) { http_response_code(404); return; }
$escape = static fn($value) => htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$allChecksOk = $databaseAvailable && $consoleAvailable && count($nodes)>0 && $freshNodes===count($nodes);
$checkedAt = new DateTimeImmutable('now',new DateTimeZone('Asia/Vladivostok'));
$checks = [
    ['fa-database','Данные и кабинет',$databaseAvailable,'Доступны','Проверка не пройдена','Доступ к основным данным платформы.'],
    ['fa-terminal','Веб-консоль',$consoleAvailable,'Принимает подключения','Нет ответа','Подключение к консоли виртуальных машин и контейнеров.'],
    ['fa-chart-line','Мониторинг ресурсов',$monitoringAvailable && count($nodes)>0 && $freshNodes===count($nodes),'Данные актуальны', $monitoringAvailable ? 'Данные требуют проверки' : 'Нет данных','Свежесть замеров публичных узлов инфраструктуры.'],
];
$ageLabel = static function($age): string {
    if ($age===null || (int)$age<0) return 'Замер не получен';
    $age=(int)$age;
    if ($age<60) return 'Меньше минуты назад';
    if ($age<3600) return intdiv($age,60).' мин. назад';
    if ($age<86400) return intdiv($age,3600).' ч. назад';
    return intdiv($age,86400).' дн. назад';
};
?><!doctype html>
<html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Статус платформы | HomeVlad Cloud</title>
<?php require __DIR__.'/../includes/app_head.php'; ?>
<link rel="icon" href="/img/cloud.png"><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="/css/workspace.css?v=15"><link rel="stylesheet" href="/css/workspace-navigation.css?v=1"><link rel="stylesheet" href="/css/platform-status.css?v=1">
</head><body class="workspace platform-status<?= $statusCabinet ? '' : ' status-public' ?>">
<?php if ($statusCabinet): ?>
<?php require __DIR__.'/../templates/headers/workspace_nav.php'; ?>
<div class="workspace-layout"><?php require __DIR__.'/../templates/headers/workspace_sidebar.php'; ?>
<?php else: ?>
<header class="status-public-header"><a class="portal-brand" href="/"><i class="fas fa-cloud" aria-hidden="true"></i> HomeVlad <small>Cloud</small></a><a class="ps-button" href="/templates/dashboard.php">Личный кабинет <i class="fas fa-arrow-right" aria-hidden="true"></i></a></header>
<?php endif ?>
<main class="ps-page<?= $statusCabinet ? ' main-content' : '' ?>">
<header class="ps-heading"><div><span class="ps-eyebrow">HomeVlad Cloud · состояние сервисов</span><h1>Статус платформы</h1><p>Результаты текущих проверок доступности и мониторинга.</p></div><a class="ps-button" href="/status/"><i class="fas fa-rotate" aria-hidden="true"></i> Обновить</a></header>
<section class="ps-banner <?= $allChecksOk ? 'positive' : 'attention' ?>" aria-label="Общий результат проверок"><span class="ps-banner-icon"><i class="fas <?= $allChecksOk ? 'fa-circle-check' : 'fa-circle-exclamation' ?>" aria-hidden="true"></i></span><div><h2><?= $allChecksOk ? 'Все проверки пройдены' : 'Есть отклонения в проверках' ?></h2><p><?= $allChecksOk ? 'Сервисы отвечают, по всем публичным узлам есть свежие данные.' : 'Подробности по сервисам и узлам приведены ниже. Отсутствие свежих данных не означает остановку ресурса.' ?></p><small>Проверено <?= $checkedAt->format('d.m.Y · H:i:s') ?> · Владивосток (UTC+10)</small></div></section>
<div class="ps-summary"><div><i class="fas fa-layer-group" aria-hidden="true"></i><span>Проверки сервисов</span><strong><?= count(array_filter($checks,static fn($check)=>$check[2])) ?> / <?= count($checks) ?></strong></div><div><i class="fas fa-server" aria-hidden="true"></i><span>Публичные узлы</span><strong><?= count($nodes) ?></strong></div><div><i class="fas fa-clock" aria-hidden="true"></i><span>Со свежими данными</span><strong><?= $freshNodes ?> / <?= count($nodes) ?></strong></div></div>
<section class="ps-services" aria-labelledby="ps-services-title"><header class="ps-section-heading"><h2 id="ps-services-title">Сервисы платформы</h2><span>Проверяются при открытии страницы</span></header><div class="ps-service-grid"><?php foreach ($checks as [$icon,$label,$ok,$yes,$no,$description]): ?><article class="ps-card ps-service"><span class="ps-service-icon"><i class="fas <?= $icon ?>" aria-hidden="true"></i></span><h3><?= $escape($label) ?></h3><p><?= $escape($description) ?></p><span class="ps-state <?= $ok ? 'positive' : 'attention' ?>"><i class="fas <?= $ok ? 'fa-circle-check' : 'fa-circle-exclamation' ?>" aria-hidden="true"></i><?= $escape($ok ? $yes : $no) ?></span></article><?php endforeach ?></div></section>
<div class="ps-detail-grid"><section class="ps-card ps-nodes"><header class="ps-section-heading"><div><h2>Узлы инфраструктуры</h2><p>Свежим считается замер не старше 15 минут.</p></div><label class="ps-search"><i class="fas fa-search" aria-hidden="true"></i><input type="search" id="ps-search" placeholder="Найти узел" aria-label="Поиск публичного узла"></label></header><div class="ps-node-list"><?php foreach ($nodes as $node): $fresh=recentMeasurement($node); ?><article class="ps-node" data-ps-node><span class="ps-node-icon"><i class="fas fa-server" aria-hidden="true"></i></span><div><h3>Узел <?= (int)$node['id'] ?></h3><small><?= $escape($ageLabel($node['age_seconds'])) ?></small></div><span class="ps-state <?= $fresh ? 'positive' : 'attention' ?>"><?= $fresh ? 'Данные актуальны' : 'Нет свежих данных' ?></span></article><?php endforeach ?></div><p class="ps-empty" id="ps-empty"<?= $nodes ? ' hidden' : '' ?>><?= $nodes ? 'Узел не найден.' : 'Данные о публичных узлах пока недоступны.' ?></p></section>
<aside class="ps-card ps-observations"><h2>Что требует внимания</h2><?php if ($allChecksOk): ?><div class="ps-all-clear"><i class="fas fa-check-double" aria-hidden="true"></i><h3>Отклонений нет</h3><p>Все текущие проверки завершились успешно.</p></div><?php else: ?><ul><?php foreach ($checks as [$icon,$label,$ok,$yes,$no,$description]): if (!$ok): ?><li><strong><?= $escape($label) ?></strong><p><?= $escape($no) ?>.</p></li><?php endif; endforeach ?><?php if ($nodes && $freshNodes<count($nodes)): ?><li><strong>Свежесть замеров</strong><p>Без актуального замера: <?= count($nodes)-$freshNodes ?> узл. Их текущее состояние неизвестно.</p></li><?php endif ?></ul><?php endif ?><a class="ps-button" href="/templates/support.php"><i class="fas fa-headset" aria-hidden="true"></i> Обратиться в поддержку</a></aside></div>
<footer class="ps-note"><i class="fas fa-circle-info" aria-hidden="true"></i><p>Показаны результаты последних проверок платформы. Состояние ваших ресурсов и графики нагрузки доступны в <a href="/templates/monitoring.php">мониторинге</a>.</p></footer>
</main><?php if ($statusCabinet): ?></div><?php endif ?>
<script src="/js/platform-status.js?v=1" defer></script>
</body></html>
