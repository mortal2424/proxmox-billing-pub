<?php
require_once __DIR__ . '/preference.php';
$barRole = panelInterfaceRole();
if ($barRole === null || panelInterfacePreference($barRole) !== 'new') {
    return;
}

$barPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$barSections = $barRole === 'admin' ? [
    ['/admin/', 'Обзор', ['index.php','monitoring.php']],
    ['/admin/proxmox.php', 'Управление ВМ', ['proxmox.php','vms.php','vm_add.php','vm_stats.php']],
    ['/admin/nodes.php', 'Ноды и зоны', ['nodes.php','add_node.php','edit_node.php','add_cluster.php','edit_cluster.php','node_placement_pools.php','setup_node.php','l3vpn.php']],
    ['/admin/users.php', 'Пользователи', ['users.php','user_add.php','user_edit.php','quotas.php']],
    ['/admin/payments.php', 'Платежи', ['payments.php','payment_add.php','payment_details.php']],
    ['/admin/ticket.php', 'Тикеты', ['ticket.php']],
] : [
    ['/templates/dashboard.php', 'Обзор', ['dashboard.php']],
    ['/templates/my_vms.php', 'Мои ресурсы', ['my_vms.php','vm_settings.php','order_vm.php','monitoring.php']],
    ['/templates/my_networks.php', 'Мои сети', ['my_networks.php','network_topology.php']],
    ['/templates/billing.php', 'Баланс и расходы', ['billing.php','resource_usage.php']],
    ['/templates/support.php', 'Поддержка', ['support.php','docs.php']],
];
?>
<nav class="interface-workspace-bar" aria-label="Рабочая навигация">
    <div class="interface-workspace-links">
        <?php foreach ($barSections as [$barUrl, $barLabel, $barRoutes]): ?>
            <a href="<?= $barUrl ?>"<?= in_array($barPage, $barRoutes, true) ? ' aria-current="page"' : '' ?>><?= $barLabel ?></a>
        <?php endforeach ?>
    </div>
    <button type="button" data-open-interface-sections aria-haspopup="dialog" aria-controls="interface-all-sections">
        <i class="fas fa-grip" aria-hidden="true"></i> Все разделы
    </button>
</nav>
