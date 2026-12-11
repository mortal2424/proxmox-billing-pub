<?php
require_once __DIR__ . '/../../includes/version.php';
$workspaceCurrent = basename($_SERVER['SCRIPT_NAME'] ?? '');
if ($workspaceCurrent === 'resource_usage.php' || ($workspaceCurrent === 'billing.php' && ($_GET['view'] ?? '') === 'usage')) {
    $workspaceCurrent = 'platform-usage';
}
if ($workspaceCurrent === 'vm_settings.php') {
    $workspaceCurrent = 'my_vms.php';
}
?>
<header class="portal-header">
    <div class="portal-top">
        <button class="portal-sidebar-toggle" id="portal-sidebar-toggle" type="button" aria-expanded="true"
                aria-controls="portal-sidebar" aria-label="Свернуть меню" title="Свернуть меню">
            <i class="fas fa-bars" aria-hidden="true"></i>
        </button>
        <a class="portal-brand" href="/templates/dashboard.php">
            <span class="portal-mark" aria-hidden="true"><i class="fas fa-cloud"></i></span>
            <span>HomeVlad <small>Cloud</small></span>
        </a>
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
                    <small class="portal-version">HomeVlad · v<?= htmlspecialchars(HOMEVLAD_VERSION) ?></small>
                </div>
            </details>
        </div>
    </div>

</header>
<script src="/js/cabinet-dialogs.js?v=2" defer></script>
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
    const toggle = document.getElementById('portal-sidebar-toggle');
    const narrow = matchMedia('(max-width: 960px)');
    const sidebarKey = 'homevlad-portal-sidebar';
    let compact = false;
    let mobileOpen = false;
    try { compact = localStorage.getItem(sidebarKey) === 'compact'; } catch {}
    function renderMenu() {
        const expanded = narrow.matches ? mobileOpen : !compact;
        const label = narrow.matches ? (expanded ? 'Закрыть меню' : 'Открыть меню')
            : (expanded ? 'Свернуть меню' : 'Развернуть меню');
        document.body.dataset.portalSidebar = narrow.matches ? (mobileOpen ? 'open' : 'closed') : (compact ? 'compact' : 'full');
        toggle.setAttribute('aria-expanded', String(expanded));
        toggle.setAttribute('aria-label', label);
        toggle.title = label;
    }
    renderMenu();
    document.addEventListener('DOMContentLoaded', () => {
        const sidebar = document.getElementById('portal-sidebar');
        const menuSearch = document.getElementById('portal-menu-search');
        if (!menuSearch) return;
        menuSearch.addEventListener('input', () => {
            const query = menuSearch.value.trim().toLocaleLowerCase('ru-RU');
            const links = [...sidebar.querySelectorAll('.workspace-nav > a, .workspace-nav > span')];
            links.forEach(link => { link.hidden = !link.textContent.toLocaleLowerCase('ru-RU').includes(query); });
            document.getElementById('portal-menu-empty').hidden = links.some(link => !link.hidden);
        });
    });
    document.addEventListener('click', event => {
        if (narrow.matches && mobileOpen && !document.getElementById('portal-sidebar')?.contains(event.target) && !toggle.contains(event.target)) {
            mobileOpen = false;
            renderMenu();
        }
    });
    narrow.addEventListener('change', () => { mobileOpen = false; renderMenu(); });
    toggle.addEventListener('click', () => {
        const menuSearch = document.getElementById('portal-menu-search');
        if (menuSearch?.value) { menuSearch.value = ''; menuSearch.dispatchEvent(new Event('input')); }
        if (narrow.matches) {
            mobileOpen = !mobileOpen;
        } else {
            compact = !compact;
            try { localStorage.setItem(sidebarKey, compact ? 'compact' : 'full'); } catch {}
        }
        renderMenu();
    });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || event.defaultPrevented || !narrow.matches || !mobileOpen) return;
        mobileOpen = false;
        renderMenu();
        toggle.focus();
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
