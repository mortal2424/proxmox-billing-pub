<?php
require_once __DIR__ . '/../../includes/version.php';
require_once __DIR__.'/../../includes/auth.php';
require_once __DIR__ . '/../../includes/cloud_background_head.php';
require_once __DIR__ . '/../../includes/panel_appearance.php';
$workspaceCurrent = str_starts_with($_SERVER['SCRIPT_NAME'] ?? '', '/status/') ? 'status' : basename($_SERVER['SCRIPT_NAME'] ?? '');
if ($workspaceCurrent === 'resource_usage.php' || ($workspaceCurrent === 'billing.php' && ($_GET['view'] ?? '') === 'usage')) {
    $workspaceCurrent = 'platform-usage';
}
if ($workspaceCurrent === 'vm_settings.php') {
    $workspaceCurrent = 'my_vms.php';
}
?>
<link rel="stylesheet" href="/css/shell-header.css?v=2">
<link rel="stylesheet" href="/css/workspace-shell.css?v=1">
<?php require __DIR__ . '/focus.php'; ?>
<link rel="stylesheet" href="/css/cabinet-header.css?v=1">
<script defer src="/js/cabinet-search.js?v=1"></script>
<header class="portal-header">
    <div class="portal-top">
        <button class="portal-sidebar-toggle" id="portal-sidebar-toggle" type="button" aria-expanded="true"
                aria-controls="portal-sidebar" aria-label="Свернуть меню" title="Свернуть меню">
            <i class="fas fa-bars" aria-hidden="true"></i>
        </button>
        <a class="portal-brand" href="/templates/dashboard.php">
            <span class="portal-mark" aria-hidden="true"><i class="fas fa-cloud"></i></span>
            <span class="panel-brand-name" title="<?= panelNameHtml() ?>"><?= panelAppearance()['name'] === DEFAULT_PANEL_NAME ? 'HomeVlad <small>Cloud</small>' : panelNameHtml() ?></span>
        </a>
        <?php require __DIR__.'/project_picker.php'; ?>
        <div class="cabinet-search" role="search" hidden>
            <i class="fas fa-search" aria-hidden="true"></i>
            <input type="search" placeholder="Найти раздел кабинета…" aria-label="Найти раздел кабинета" aria-controls="cabinet-results" autocomplete="off">
            <kbd>Ctrl K</kbd>
            <div id="cabinet-results" hidden></div>
        </div>
        <div class="portal-account">
            <button id="portal-theme" type="button" aria-pressed="false" aria-label="Тёмная тема"><i class="fas fa-moon" aria-hidden="true"></i></button>
            <a class="portal-notifications" href="/templates/settings.php#notifications" aria-label="Настройки уведомлений" title="Уведомления"><i class="far fa-bell" aria-hidden="true"></i></a>
            <details>
                <summary aria-label="Личный кабинет"><i class="fas fa-circle-user" aria-hidden="true"></i> <span>Личный кабинет</span></summary>
                <div class="portal-account-menu">
                    <?php require __DIR__ . '/workspace_switch.php'; ?>
                    <a href="/templates/settings.php">Настройки</a>
                    <a href="/templates/settings.php#notifications">Уведомления</a>
                    <?php if (function_exists('isAdmin') && isAdmin()): ?><a href="/admin/">Администрирование</a><?php endif; ?>
                    <a href="/login/logout.php">Выйти</a>
                    <small class="portal-version">HomeVlad · v<?= htmlspecialchars(HOMEVLAD_VERSION) ?></small>
                </div>
            </details>
        </div>
    </div>

</header>
<?php require __DIR__ . '/../../includes/interface/workspace-bar.php'; ?>
<script src="/js/cabinet-dialogs.js?v=3" defer></script>
<script src="/js/workspace-navigation.js?v=2" defer></script>
<script>
(() => {
    const menus = document.querySelectorAll('.portal-account details');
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
    if (document.documentElement.dataset.panelInterface === 'new') return;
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
