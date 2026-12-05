<?php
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
    'Инфраструктура' => [['Управление ВМ','/admin/proxmox.php','fa-server'],['Ноды и зоны','/admin/nodes.php','fa-layer-group'],['Образы ОС','/admin/image.php','fa-compact-disc'],['Административные ВМ','/admin/vms.php','fa-box']],
    'Клиенты' => [['Пользователи','/admin/users.php','fa-users'],['Квоты','/admin/quotas.php','fa-sliders']],
    'Биллинг' => [['Платежи','/admin/payments.php','fa-wallet']],
    'Поддержка' => [['Тикеты','/admin/ticket.php','fa-ticket'],['Документация','/docs/docs.php','fa-book'],['Категории документации','/admin/docs_categories.php','fa-folder']],
    'Система' => [['Настройки','/admin/settings.php','fa-gear'],['Настройки VNC','/admin/console_settings.php','fa-terminal'],['CAPTCHA','/admin/captcha_settings.php','fa-shield-halved'],['Вход через Google','/admin/google_settings.php','fa-right-to-bracket'],['Лицензия','/admin/license_status.php','fa-key'],['Резервные копии','/admin/backup.php','fa-database'],['Журналы','/admin/logs.php','fa-list'],['Обновления','/admin/update.php','fa-rotate'],['Юридические данные','/admin/legal_info.php','fa-file-contract']],
];
?>
<nav id="aw-navigation" class="aw-nav" aria-label="Разделы админки">
    <?php foreach ($navigation as $group => $links): ?>
        <div class="aw-nav-group">
            <strong><?= $h($group) ?></strong>
            <?php foreach ($links as $i => [$label, $url, $icon]): ?>
                <a href="<?= $h($url) ?>" title="<?= $h($label) ?>" aria-label="<?= $h($label) ?>"<?= $currentNavPath === $url ? ' aria-current="page"' : '' ?><?= $i > 0 ? ' data-secondary' : '' ?>><i class="fas <?= $h($icon) ?>" aria-hidden="true"></i><span><?= $h($label) ?></span></a>
            <?php endforeach ?>
        </div>
    <?php endforeach ?>
</nav>
