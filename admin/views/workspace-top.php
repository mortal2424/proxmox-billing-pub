<?php require_once __DIR__ . '/../../includes/panel_appearance.php'; ?>
<?php require __DIR__ . '/../../templates/headers/focus.php'; ?>
<header class="aw-top">
    <button id="aw-navigation-toggle" type="button" aria-controls="aw-navigation" aria-expanded="false" aria-label="Разделы"><i class="fas fa-bars" aria-hidden="true"></i></button>
    <a href="/admin/" class="aw-brand"><i class="fas fa-cloud" aria-hidden="true"></i> <?= panelAppearance()['name'] === DEFAULT_PANEL_NAME ? 'HomeVlad <span>Cloud</span>' : '<span class="panel-brand-name" title="' . panelNameHtml() . '">' . panelNameHtml() . '</span>' ?></a>
    <span class="aw-mode"><i class="fas fa-layer-group" aria-hidden="true"></i> Рабочая консоль</span>

    <button type="button" id="aw-open-search" aria-label="Открыть поиск" aria-controls="aw-search" aria-expanded="false"><i class="fas fa-search" aria-hidden="true"></i></button>
    <label class="aw-search"><i class="fas fa-search" aria-hidden="true"></i><input id="aw-search" type="search" placeholder="<?= !empty($sharedAdminShell) ? 'Найти раздел админки…' : ($operations ? 'Поиск по ресурсам и событиям…' : 'Поиск по ВМ, VMID, IP, владельцу…') ?>" aria-label="Поиск"><kbd>⌘ K</kbd></label>
    <button id="aw-theme" type="button" aria-label="Тёмная тема" aria-pressed="false"><i class="fas fa-moon" aria-hidden="true"></i></button>
    <a class="aw-icon-link" href="/admin/ticket.php" aria-label="Тикеты"><i class="far fa-bell" aria-hidden="true"></i></a>
    <details class="aw-account">
        <summary><i class="fas fa-circle-user" aria-hidden="true"></i><span>Администратор</span></summary>
        <div>
            <?php $adminLayoutPicker = true; require __DIR__ . '/../../templates/headers/workspace_switch.php'; unset($adminLayoutPicker); ?>
            <a href="/templates/dashboard.php">Личный кабинет</a>
            <a href="/admin/update.php">Обновления</a>
            <?php if (empty($sharedAdminShell)): ?><a href="<?= $operations ? '/admin/?view=classic' : '/admin/proxmox.php?view=nodes' ?>">Классический вид</a><?php endif ?>
            <a href="/login/logout.php">Выйти</a>
        </div>
    </details>
</header>
<?php require __DIR__ . '/../../includes/interface/workspace-bar.php'; ?>
