<?php
require_once __DIR__ . '/../../includes/version.php';
$h = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$navigation = [
    'Обзор' => [['Дашборд','/admin/','fa-gauge-high']],
    'Инфраструктура' => [['Управление ВМ','/admin/proxmox.php','fa-server'],['Ноды и зоны','/admin/nodes.php','fa-layer-group'],['Образы ОС','/admin/image.php','fa-compact-disc'],['Административные ВМ','/admin/vms.php','fa-box']],
    'Клиенты' => [['Пользователи','/admin/users.php','fa-users'],['Квоты','/admin/quotas.php','fa-sliders']],
    'Биллинг' => [['Платежи','/admin/payments.php','fa-wallet']],
    'Поддержка' => [['Тикеты','/admin/ticket.php','fa-ticket'],['Документация','/docs/docs.php','fa-book']],
    'Система' => [['Настройки','/admin/settings.php','fa-gear'],['Настройки VNC','/admin/console_settings.php','fa-terminal'],['Лицензия','/admin/license_status.php','fa-key'],['Резервные копии','/admin/backup.php','fa-database'],['Журналы','/admin/logs.php','fa-list'],['Обновления','/admin/update.php','fa-rotate'],['Юридические данные','/admin/legal_info.php','fa-file-contract']],
];
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $h($workspaceTitle) ?> | HomeVlad Cloud</title>
    <link rel="icon" href="/img/cloud.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="/admin/css/admin-workspace.css?v=1">
    <script>try { document.documentElement.dataset.theme = localStorage.getItem('theme') === 'dark' ? 'dark' : 'light'; } catch {}</script>
    <script src="/admin/js/admin-workspace.js?v=1" defer></script>
</head>
<body class="<?= $operations ? 'operations-layout' : 'guest-layout' ?>">
<header class="aw-top">
    <button id="aw-navigation-toggle" type="button" aria-controls="aw-navigation" aria-expanded="false" aria-label="Разделы"><i class="fas fa-bars" aria-hidden="true"></i></button>
    <a href="/admin/" class="aw-brand"><i class="fas fa-cloud" aria-hidden="true"></i> HomeVlad <span>Cloud</span></a>
    <span class="aw-mode"><i class="fas fa-layer-group" aria-hidden="true"></i> <?= $operations ? 'Операционный центр' : 'Рабочая консоль' ?></span>
    <?php if ($operations): ?><span class="aw-breadcrumb">› &nbsp; Дашборд</span><?php endif ?>
    <label class="aw-search"><i class="fas fa-search" aria-hidden="true"></i><input id="aw-search" type="search" placeholder="<?= $operations ? 'Поиск по ресурсам и событиям…' : 'Поиск по ВМ, VMID, IP, владельцу…' ?>" aria-label="Поиск"><kbd>⌘ K</kbd></label>
    <button id="aw-theme" type="button" aria-label="Тёмная тема" aria-pressed="false"><i class="fas fa-moon" aria-hidden="true"></i></button>
    <a class="aw-icon-link" href="/admin/ticket.php" aria-label="Тикеты"><i class="far fa-bell" aria-hidden="true"></i></a>
    <details class="aw-account">
        <summary><i class="fas fa-circle-user" aria-hidden="true"></i><span>Администратор</span></summary>
        <div>
            <a href="/templates/dashboard.php">Личный кабинет</a>
            <a href="/admin/update.php">Обновления</a>
            <a href="<?= $operations ? '/admin/?view=classic' : '/admin/proxmox.php?view=nodes' ?>">Классический вид</a>
            <a href="/login/logout.php">Выйти</a>
        </div>
    </details>
</header>
<nav id="aw-navigation" class="aw-nav" aria-label="Разделы админки">
    <?php foreach ($navigation as $group => $links): ?>
        <div class="aw-nav-group">
            <strong><?= $h($group) ?></strong>
            <?php foreach ($links as $i => [$label, $url, $icon]): ?>
                <a href="<?= $h($url) ?>" title="<?= $h($label) ?>" aria-label="<?= $h($label) ?>"<?= $workspaceTitle === $label ? ' aria-current="page"' : '' ?><?= $i > 0 ? ' data-secondary' : '' ?>><i class="fas <?= $h($icon) ?>" aria-hidden="true"></i><span><?= $h($label) ?></span></a>
            <?php endforeach ?>
        </div>
    <?php endforeach ?>
</nav>
