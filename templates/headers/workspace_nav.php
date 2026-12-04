<?php
$workspaceLinks = [
    'dashboard.php' => ['/templates/dashboard.php', 'Обзор', 'fa-chart-line'],
    'monitoring.php' => ['/templates/monitoring.php', 'Мониторинг', 'fa-chart-area'],
    'my_vms.php' => ['/templates/my_vms.php', 'Мои ВМ', 'fa-server'],
    'billing.php' => ['/templates/billing.php', 'Баланс', 'fa-wallet'],
    'platform-usage' => ['/templates/billing.php?view=usage', 'Расходы', 'fa-chart-line'],
];
$workspaceCurrent = basename($_SERVER['SCRIPT_NAME'] ?? '');
if ($workspaceCurrent === 'billing.php' && ($_GET['view'] ?? '') === 'usage') {
    $workspaceCurrent = 'platform-usage';
}
if (in_array($workspaceCurrent, ['vm_settings.php', 'order_vm.php'], true)) {
    $workspaceCurrent = 'my_vms.php';
}
?>
<header class="portal-header">
    <div class="portal-top">
        <a class="portal-brand" href="/templates/dashboard.php">
            <span class="portal-mark" aria-hidden="true"><i class="fas fa-cloud"></i></span>
            <span>HomeVlad <small>Cloud</small></span>
        </a>
        <nav class="workspace-nav" aria-label="Разделы кабинета">
            <?php foreach (['dashboard.php', 'my_vms.php', 'billing.php', 'monitoring.php', 'platform-usage'] as $page):
                [$url, $label, $icon] = $workspaceLinks[$page];
            ?>
                <a href="<?= $url ?>"<?php if (in_array($page, ['monitoring.php', 'platform-usage'], true)): ?> data-cabinet-dialog="<?= $label ?>"<?php endif; ?><?= $page === $workspaceCurrent ? ' aria-current="page"' : '' ?>>
                    <i class="fas <?= $icon ?>" aria-hidden="true"></i><span><?= $label ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <details class="portal-more">
            <summary><i class="fas fa-ellipsis" aria-hidden="true"></i> Ещё</summary>
            <div class="portal-account-menu">
                    <a href="/templates/support.php">Поддержка</a>
                    <a href="/templates/telegram.php">Telegram</a>
                    <a href="/docs/docs.php">Документация</a>
                    <a href="/templates/my_networks.php">Мои сети</a>
                    <a href="/status/" data-cabinet-dialog="Статус платформы">Статус платформы</a>
            </div>
        </details>
        <div class="portal-account">
            <button id="portal-theme" type="button" aria-pressed="false" aria-label="Тёмная тема"><i class="fas fa-moon" aria-hidden="true"></i></button>
            <a class="portal-notifications" href="/templates/settings.php#notifications" aria-label="Настройки уведомлений" title="Уведомления"><i class="far fa-bell" aria-hidden="true"></i></a>
            <details>
                <summary aria-label="Личный кабинет"><i class="fas fa-circle-user" aria-hidden="true"></i> Личный кабинет</summary>
                <div class="portal-account-menu">
                    <?php require __DIR__ . '/workspace_switch.php'; ?>
                    <a href="/templates/settings.php">Настройки</a>
                    <a href="/templates/settings.php#notifications">Уведомления</a>
                    <?php if (function_exists('isAdmin') && isAdmin()): ?><a href="/admin/">Администрирование</a><?php endif; ?>
                    <a href="/login/logout.php">Выйти</a>
                </div>
            </details>
        </div>
    </div>

</header>
<script src="/js/cabinet-dialogs.js?v=2" defer></script>
<script>
(() => {
    const menus = document.querySelectorAll('.portal-account details, .portal-more');
    menus.forEach(menu => {
        document.addEventListener('click', event => {
            if (!menu.contains(event.target)) menu.open = false;
        });
        menu.addEventListener('keydown', event => {
            if (event.key === 'Escape' && menu.open) {
                menu.open = false;
                menu.querySelector('summary').focus();
            }
        });
    });
    const button = document.getElementById('portal-theme');
    const key = 'homevlad-theme-choice';
    const apply = dark => {
        document.body.classList.toggle('dark-theme', dark);
        button.setAttribute('aria-pressed', String(dark));
    };
    let dark = (localStorage.getItem(key) ?? localStorage.getItem('homevlad-portal-theme')
        ?? localStorage.getItem('theme')) === 'dark';
    apply(dark);
    button.addEventListener('click', () => {
        dark = !dark;
        localStorage.setItem(key, dark ? 'dark' : 'light');
        apply(dark);
    });
})();
</script>
