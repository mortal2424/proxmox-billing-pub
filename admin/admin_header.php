<?php
require_once __DIR__ . '/../includes/panel_appearance.php';
$title ??= 'Админ панель | HomeVlad Cloud';
$title = str_replace(DEFAULT_PANEL_NAME, panelAppearance(($pdo ?? null) instanceof PDO ? $pdo : null)['name'], $title);
require_once __DIR__ . '/../includes/functions.php';
$sharedAdminShell = true;
$adminWorkspacePage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$finishingPage = in_array($adminWorkspacePage, [
    'vms.php', 'vm_add.php', 'vm_stats.php', 'docs_categories.php', 'docs_editor.php',
    'legal_info.php', 'monitoring.php', 'node_placement_pools.php', 'backup_restore.php',
], true);
$integrationPage = in_array($adminWorkspacePage, ['captcha_settings.php','google_settings.php','yandex_disk.php'], true);
if ($integrationPage) {
    $integrationNonce = base64_encode(random_bytes(18));
    header("Content-Security-Policy: default-src 'none'; script-src 'self' 'nonce-$integrationNonce'; style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; font-src 'self' https://cdnjs.cloudflare.com; img-src 'self' data:; manifest-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
}
$managedPage = in_array($adminWorkspacePage, ['load_balancers.php','databases.php','storage.php'], true);
$servicePage = $managedPage || $integrationPage || in_array($adminWorkspacePage, ['logs.php', 'update.php', 'license_status.php', 'console_settings.php', 'setup_node.php'], true);
$maintenancePage = in_array($adminWorkspacePage, ['settings.php', 'image.php', 'quotas.php', 'backup.php'], true);
$recordListPage = in_array($adminWorkspacePage, [
    'users.php', 'nodes.php', 'payments.php', 'ticket.php',
], true);
$recordFormPage = in_array($adminWorkspacePage, [
    'user_add.php', 'user_edit.php', 'add_node.php', 'edit_node.php',
    'add_cluster.php', 'edit_cluster.php', 'payment_add.php', 'payment_details.php',
], true);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php require __DIR__ . '/../includes/app_head.php'; ?>
    <title><?= htmlspecialchars($title) ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <?php if (!$integrationPage): ?><script src="https://code.jquery.com/jquery-3.6.0.min.js"></script><?php endif; ?>

    <link rel="stylesheet" href="/admin/css/admin_style.css">
    <link rel="stylesheet" href="/css/themes.css">
    <?= $adminHeadContent ?? '' ?>
    <link rel="stylesheet" href="/admin/css/customer-palette.css?v=1">
    <link rel="stylesheet" href="/admin/css/admin-workspace.css?v=4">
    <link rel="stylesheet" href="/admin/css/admin-shared.css?v=2">
    <?php if ($recordListPage || $recordFormPage || $maintenancePage): ?>
        <link rel="stylesheet" href="/admin/css/admin-records.css?v=2">
    <?php endif; ?>
    <?php if ($maintenancePage): ?>
        <link rel="stylesheet" href="/admin/css/admin-maintenance.css?v=2">
    <?php endif; ?>
    <?php if ($servicePage || $finishingPage): ?>
        <link rel="stylesheet" href="/admin/css/admin-services.css?v=1">
    <?php endif; ?>
    <?php if ($finishingPage): ?>
        <link rel="stylesheet" href="/admin/css/admin-finish.css?v=1">
    <?php endif; ?>
    <?php if ($recordListPage || $maintenancePage || $finishingPage || $adminWorkspacePage === 'logs.php'): ?>
        <script src="/admin/js/admin-records.js?v=1" defer></script>
    <?php endif; ?>
    <script<?= isset($integrationNonce) ? ' nonce="'.$integrationNonce.'"' : '' ?>>try { document.documentElement.dataset.theme = localStorage.getItem('theme') === 'dark' ? 'dark' : 'light'; } catch {}</script>
    <script src="/admin/js/admin-workspace.js?v=5" defer></script>
    <?php require_once __DIR__.'/../includes/cloud_background_head.php'; ?>
    <link rel="stylesheet" href="/admin/css/admin-background.css?v=1">
    <link rel="stylesheet" href="/admin/css/admin-navigation.css?v=1">
    <link rel="stylesheet" href="/css/shell-header.css?v=2">
    <script src="/admin/js/admin-navigation.js?v=1" defer></script>
    <?php if ($managedPage): ?>
        <link rel="stylesheet" href="/admin/css/managed-services.css?v=3">
    <?php endif ?>
</head>
<body class="admin-workspace-shell admin-cloud-background guest-layout<?= ($recordListPage || $maintenancePage) ? ' aw-record-list-page' : '' ?><?= $recordFormPage ? ' aw-record-form-page' : '' ?><?= $maintenancePage ? ' aw-maintenance-page' : '' ?><?= $finishingPage ? ' aw-finish-page' : '' ?>">
<?php require __DIR__ . '/views/workspace-top.php'; ?>
