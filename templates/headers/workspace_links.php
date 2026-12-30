<?php
$workspaceGroups = [
    'Облако' => [
    ['dashboard.php', '/templates/dashboard.php', 'Обзор', 'fa-chart-line'],
    ['projects.php','/templates/projects.php','Проекты','fa-layer-group'],
    ['my_vms.php', '/templates/my_vms.php', 'Мои ресурсы', 'fa-server'],
    ['monitoring.php', '/templates/monitoring.php', 'Мониторинг', 'fa-chart-area'],
    ],
    'Сети' => [
    ['my_networks.php', '/templates/my_networks.php', 'Мои сети', 'fa-network-wired'],
    ['load_balancers.php','/templates/load_balancers.php','Балансировщики','fa-scale-balanced'],
    ['dns.php','/templates/dns.php','Управление DNS','fa-globe'],
    ['network_topology.php', '/templates/network_topology.php', 'Топология сети', 'fa-diagram-project'],
    ],
    'Данные' => [
    ['storage.php','/templates/storage.php','Хранилища','fa-folder-open'],
    ['databases.php','/templates/databases.php','Базы данных','fa-database'],
    ['secrets.php','/templates/secrets.php','Секреты','fa-key'],
    ],
    'Финансы' => [
    ['billing.php', '/templates/billing.php', 'Баланс', 'fa-wallet'],
    ['platform-usage', '/templates/billing.php?view=usage', 'Расходы', 'fa-chart-column'],
    ],
    'Помощь и сервисы' => [
    ['support.php', '/templates/support.php', 'Тикеты', 'fa-ticket'],
    ['docs.php', '/docs/docs.php', 'Документация', 'fa-book'],
    ['telegram.php', '/templates/telegram.php', 'Telegram', 'fa-paper-plane'],
    ['status', '/status/', 'Статус платформы', 'fa-circle-check'],
    ],
];
?>
<nav class="workspace-nav" aria-label="Разделы кабинета">
    <?php foreach ($workspaceGroups as $groupTitle=>$links): ?>
    <section class="portal-nav-group" aria-label="<?= $groupTitle ?>">
        <h2><?= $groupTitle ?></h2>
        <?php foreach ($links as [$linkPage, $url, $label, $icon]): ?>
        <a href="<?= $url ?>" title="<?= $label ?>" data-portal-link data-tooltip="<?= $label ?>"<?= $linkPage === $workspaceCurrent ? ' aria-current="page"' : '' ?>>
            <i class="fas <?= $icon ?>" aria-hidden="true"></i><span class="portal-link-label"><?= $label ?></span>
            <?php if ($portalSummary && in_array($linkPage, ['my_vms.php','support.php'], true)): ?>
            <span class="portal-nav-count" aria-label="<?= $linkPage === 'support.php' ? 'Незакрытых обращений' : 'Ресурсов' ?>"><?= (int)$portalSummary[$linkPage === 'support.php' ? 'tickets' : 'resources'] ?></span>
            <?php endif; ?>
        </a>
        <?php endforeach; ?>
    </section>
    <?php endforeach; ?>
</nav>
