<aside class="workspace-sidebar" id="portal-sidebar">
    <label class="workspace-menu-search"><i class="fas fa-search" aria-hidden="true"></i><input type="search" id="portal-menu-search" placeholder="Найти раздел" aria-label="Найти раздел меню"></label>
    <?php require __DIR__ . '/workspace_links.php'; ?>
    <p id="portal-menu-empty" hidden role="status">Раздел не найден</p>
    <div class="workspace-sidebar-footer">
        <a href="/templates/settings.php" title="Настройки аккаунта"><i class="fas fa-gear" aria-hidden="true"></i><span>Настройки аккаунта</span></a>
        <?php if (function_exists('isAdmin') && isAdmin()): ?><a href="/admin/" title="Администрирование"><i class="fas fa-shield-halved" aria-hidden="true"></i><span>Администрирование</span></a><?php endif; ?>
    </div>
    <small class="workspace-version" title="HomeVlad v<?= htmlspecialchars(HOMEVLAD_VERSION) ?>">v<?= htmlspecialchars(HOMEVLAD_VERSION) ?></small>
</aside>
