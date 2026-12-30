<?php
require_once __DIR__ . '/../../includes/version.php';
require_once __DIR__ . '/../../includes/panel_appearance.php';
$h = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$currentNavPath = '/admin/' . basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
$currentNavPath = match (basename($currentNavPath)) {
    'index.php' => '/admin/',
    'user_add.php', 'user_edit.php' => '/admin/users.php',
    'add_node.php', 'edit_node.php', 'add_cluster.php', 'edit_cluster.php', 'node_placement_pools.php' => '/admin/nodes.php',
    'payment_add.php', 'payment_details.php' => '/admin/payments.php',
    'vm_add.php', 'vm_stats.php' => '/admin/vms.php',
    'backup_restore.php' => '/admin/backup.php',
    'docs_editor.php' => '/admin/docs_categories.php',
    default => $currentNavPath,
};
$navigation = [
    'Обзор' => [['Дашборд','/admin/','fa-gauge-high'],['Мониторинг','/admin/monitoring.php','fa-chart-line']],
    'Инфраструктура' => [['Управление ВМ','/admin/proxmox.php','fa-server'],['Ноды и зоны','/admin/nodes.php','fa-layer-group'],['Межзонные VLAN','/admin/l3vpn.php','fa-network-wired'],['Образы ОС','/admin/image.php','fa-compact-disc'],['Административные ВМ','/admin/vms.php','fa-box']],
    'Облачные сервисы' => [['Хранилища','/admin/storage.php','fa-folder-open'],['Базы данных','/admin/databases.php','fa-database'],['Балансировщики','/admin/load_balancers.php','fa-scale-balanced'],['Управление DNS','/admin/dns.php','fa-globe']],
    'Клиенты' => [['Пользователи','/admin/users.php','fa-users'],['Квоты','/admin/quotas.php','fa-sliders']],
    'Биллинг' => [['Финансы','/admin/finance.php','fa-book'],['Платежи','/admin/payments.php','fa-wallet']],
    'Поддержка' => [['Тикеты','/admin/ticket.php','fa-ticket'],['Документация','/docs/docs.php','fa-book'],['Категории документации','/admin/docs_categories.php','fa-folder']],
    'Система' => [['Настройки','/admin/settings.php','fa-gear'],['Настройки VNC','/admin/console_settings.php','fa-terminal'],['CAPTCHA','/admin/captcha_settings.php','fa-shield-halved'],['Вход через Google','/admin/google_settings.php','fa-right-to-bracket'],['Лицензия','/admin/license_status.php','fa-key']],
    'Обслуживание' => [['Резервные копии','/admin/backup.php','fa-database'],['Яндекс Диск','/admin/yandex_disk.php','fa-cloud-arrow-up'],['Журналы','/admin/logs.php','fa-list'],['Обновления','/admin/update.php','fa-rotate'],['Юридические данные','/admin/legal_info.php','fa-file-contract']],
];
?>
<aside id="aw-navigation" class="aw-nav" aria-label="Навигация администратора">
    <div class="an-heading"><span><i class="fas fa-layer-group" aria-hidden="true"></i> Администрирование</span><button id="an-close" type="button" aria-label="Закрыть меню"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
    <a class="an-overview" href="/admin/" aria-label="Открыть обзор платформы" data-tooltip="Обзор платформы">
        <span class="an-overview-label"><?= panelNameHtml() ?></span><strong>Центр управления</strong><small>Инфраструктура · клиенты · биллинг</small>
        <span class="an-summary"><span><i class="fas fa-users" aria-hidden="true"></i> <b data-an-stat="total_users">—</b> клиентов</span><span><i class="fas fa-server" aria-hidden="true"></i> <b data-an-stat="active_vms">—</b> работают</span></span>
    </a>
    <a class="an-create" href="/admin/user_add.php" data-tooltip="Добавить пользователя"><i class="fas fa-user-plus" aria-hidden="true"></i><span>Добавить пользователя</span></a>
    <label class="an-search"><i class="fas fa-search" aria-hidden="true"></i><input id="an-search" type="search" placeholder="Найти раздел…" aria-label="Поиск по меню админки"><kbd>/</kbd></label>
    <div class="an-scroll">
        <nav aria-label="Разделы админки">
        <?php foreach ($navigation as $group => $links): ?>
            <div class="aw-nav-group">
                <strong><?= $h($group) ?></strong>
                <?php foreach ($links as [$label, $url, $icon]): ?>
                    <a href="<?= $h($url) ?>" aria-label="<?= $h($label) ?>" data-tooltip="<?= $h($label) ?>"<?= $currentNavPath === $url ? ' aria-current="page"' : '' ?>><i class="fas <?= $h($icon) ?>" aria-hidden="true"></i><span><?= $h($label) ?></span><?php if ($url === '/admin/ticket.php'): ?><b class="an-count" data-an-stat="open_tickets" hidden></b><?php endif ?></a>
                <?php endforeach ?>
            </div>
        <?php endforeach ?>
        </nav>
        <p id="an-empty" hidden>Раздел не найден. Измените запрос.</p>
    </div>
    <footer class="an-footer"><a href="/templates/dashboard.php" data-tooltip="Личный кабинет"><i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i><span>Личный кабинет</span><i class="fas fa-arrow-right an-arrow" aria-hidden="true"></i></a><a href="/admin/update.php" data-tooltip="Версия <?= $h(HOMEVLAD_VERSION) ?>"><i class="fas fa-code-branch" aria-hidden="true"></i><span class="an-version">Версия <?= $h(HOMEVLAD_VERSION) ?></span></a></footer>
</aside>
<button id="an-backdrop" class="an-backdrop" type="button" aria-label="Закрыть меню" tabindex="-1" hidden></button>
<link rel="stylesheet" href="/css/sidebar-groups.css?v=1">
<script defer src="/js/sidebar-groups.js?v=1"></script>
