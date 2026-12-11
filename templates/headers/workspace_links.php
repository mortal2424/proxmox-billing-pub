<?php
require_once __DIR__ . '/../../includes/license_guard.php';
$workspaceOrderBlock = isset($pdo) && $pdo instanceof PDO
    ? homevladLicenseBlockReason($pdo, ['vms_created'=>1,'vcpu'=>1,'ram_mib'=>1]) : null;
$workspaceLinks = [
    ['dashboard.php', '/templates/dashboard.php', 'Обзор', 'fa-chart-line'],
    ['my_vms.php', '/templates/my_vms.php', 'Мои ресурсы', 'fa-server'],
    ['order_vm.php', '/templates/order_vm.php', 'Создать ресурсы', 'fa-plus'],
    ['billing.php', '/templates/billing.php', 'Баланс', 'fa-wallet'],
    ['platform-usage', '/templates/billing.php?view=usage', 'Расходы', 'fa-chart-column'],
    ['monitoring.php', '/templates/monitoring.php', 'Мониторинг', 'fa-chart-area'],
    ['support.php', '/templates/support.php', 'Тикеты', 'fa-ticket'],
    ['docs.php', '/docs/docs.php', 'Документация', 'fa-book'],
    ['telegram.php', '/templates/telegram.php', 'Telegram', 'fa-paper-plane'],
    ['status', '/status/', 'Статус платформы', 'fa-circle-check'],
];
?>
<nav class="workspace-nav" aria-label="Разделы кабинета">
    <?php foreach ($workspaceLinks as [$page, $url, $label, $icon]): ?>
        <?php if ($page === 'order_vm.php' && $workspaceOrderBlock): ?>
            <?= homevladLicenseAction($url, 'workspace-link', '<i class="fas fa-plus" aria-hidden="true"></i><span>Создать ресурсы</span>', $workspaceOrderBlock) ?>
            <?php continue; ?>
        <?php endif; ?>
        <a href="<?= $url ?>" title="<?= $label ?>"<?= $page === 'status' ? ' data-cabinet-dialog="Статус платформы"' : '' ?><?= $page === $workspaceCurrent ? ' aria-current="page"' : '' ?>>
            <i class="fas <?= $icon ?>" aria-hidden="true"></i><span><?= $label ?></span>
        </a>
    <?php endforeach; ?>
</nav>
