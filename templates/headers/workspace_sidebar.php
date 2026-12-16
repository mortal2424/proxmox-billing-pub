<?php
require_once __DIR__ . '/../../includes/workspace_summary.php';
require_once __DIR__ . '/../../includes/license_guard.php';
$portalSummary = null;
if (isset($pdo) && $pdo instanceof PDO && isset($_SESSION['user']['id'])) {
    try {
        $portalSummary = workspaceAccountSummary($pdo, (int)$_SESSION['user']['id']);
    } catch (Throwable $error) {
        error_log('Cabinet sidebar summary unavailable');
    }
}
$workspaceOrderBlock = isset($pdo) && $pdo instanceof PDO
    ? homevladLicenseBlockReason($pdo, ['vms_created'=>1,'vcpu'=>1,'ram_mib'=>1]) : null;
?>
<?php require __DIR__ . '/../../includes/interface/sections-start.php'; ?>
<aside class="workspace-sidebar" id="portal-sidebar" aria-label="Навигация личного кабинета">
    <div class="portal-sidebar-heading"><span><i class="fas fa-layer-group" aria-hidden="true"></i> Моё облако</span><button type="button" id="portal-sidebar-close" aria-label="Закрыть меню"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
    <section class="portal-balance" aria-label="Баланс аккаунта">
        <div><span><?= !empty($activeProject)?'Личный баланс':'Доступно на балансе' ?></span><a href="/templates/billing.php#topup" title="Пополнить баланс" aria-label="Пополнить баланс"><i class="fas fa-plus" aria-hidden="true"></i></a></div>
        <a href="/templates/billing.php" class="portal-balance-amount"><?= $portalSummary ? number_format((float)$portalSummary['balance'], 2, ',', ' ') . ' ₽' : '—' ?></a>
        <?php if ($portalSummary && (float)$portalSummary['bonus_balance'] > 0): ?><small>+ <?= number_format((float)$portalSummary['bonus_balance'], 2, ',', ' ') ?> ₽ бонусами</small><?php endif; ?>
        <a href="/templates/my_vms.php" class="portal-resource-summary"><span><i class="fas fa-server" aria-hidden="true"></i> <?= $portalSummary ? (int)$portalSummary['resources'] : '—' ?> ресурсов</span><span><i class="portal-running-dot" aria-hidden="true"></i><?= $portalSummary ? (int)$portalSummary['running'] : '—' ?> работают</span></a>
    </section>
    <?php if (!projectReadOnly() && ($projectOptions[$activeProject]['role']??'admin')!=='reader'): ?><?= homevladLicenseAction('/templates/order_vm.php', 'portal-create-resource', '<i class="fas fa-plus" aria-hidden="true"></i><span>Создать ресурсы</span>', $workspaceOrderBlock) ?><?php endif ?>
    <label class="workspace-menu-search"><i class="fas fa-search" aria-hidden="true"></i><input type="search" id="portal-menu-search" placeholder="Поиск раздела" aria-label="Найти раздел меню"><kbd>/</kbd></label>
    <div class="portal-sidebar-scroll">
        <?php require __DIR__ . '/workspace_links.php'; ?>
        <p id="portal-menu-empty" hidden role="status">Раздел не найден</p>
    </div>
    <div class="workspace-sidebar-footer">
        <a href="/templates/settings.php" title="Настройки аккаунта" data-portal-link data-tooltip="Настройки аккаунта"><i class="fas fa-gear" aria-hidden="true"></i><span>Настройки аккаунта</span></a>
        <?php if (function_exists('isAdmin') && isAdmin()): ?><a href="/admin/" title="Администрирование" data-portal-link data-tooltip="Администрирование"><i class="fas fa-shield-halved" aria-hidden="true"></i><span>Администрирование</span><i class="fas fa-arrow-up-right-from-square portal-link-arrow" aria-hidden="true"></i></a><?php endif; ?>
        <small class="workspace-version" title="HomeVlad v<?= htmlspecialchars(HOMEVLAD_VERSION) ?>">v<?= htmlspecialchars(HOMEVLAD_VERSION) ?></small>
    </div>
</aside>
<?php if ($useSectionsDialog): ?></dialog><?php endif ?>
<button type="button" id="portal-sidebar-backdrop" class="portal-sidebar-backdrop" aria-label="Закрыть меню" tabindex="-1" hidden></button>
