<?php
$title ??= 'Админ панель | HomeVlad Cloud';
require_once __DIR__ . '/../includes/functions.php';
$sharedAdminShell = true;
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php require __DIR__ . '/../includes/app_head.php'; ?>
    <title><?= htmlspecialchars($title) ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <link rel="icon" href="/img/cloud.png" type="image/png">
    <link rel="stylesheet" href="/admin/css/admin_style.css">
    <link rel="stylesheet" href="/css/themes.css">
    <?= $adminHeadContent ?? '' ?>
    <link rel="stylesheet" href="/admin/css/customer-palette.css?v=1">
    <link rel="stylesheet" href="/admin/css/admin-workspace.css?v=2">
    <link rel="stylesheet" href="/admin/css/admin-shared.css?v=2">
    <script>try { document.documentElement.dataset.theme = localStorage.getItem('theme') === 'dark' ? 'dark' : 'light'; } catch {}</script>
    <script src="/admin/js/admin-workspace.js?v=3" defer></script>
</head>
<body class="admin-workspace-shell guest-layout">
<?php require __DIR__ . '/views/workspace-top.php'; ?>
