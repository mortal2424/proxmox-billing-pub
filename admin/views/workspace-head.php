<?php
require_once __DIR__ . '/../../includes/panel_appearance.php';
require_once __DIR__ . '/../../includes/version.php';
$h = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $h($workspaceTitle) ?> | <?= panelNameHtml() ?></title>
    <?php require_once __DIR__ . '/../../includes/favicon_head.php'; ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="/admin/css/admin-workspace.css?v=4">
    <link rel="stylesheet" href="/admin/css/admin-background.css?v=1">
    <link rel="stylesheet" href="/admin/css/admin-navigation.css?v=1">
    <link rel="stylesheet" href="/css/shell-header.css?v=2">
    <script src="/admin/js/admin-navigation.js?v=1" defer></script>
    <script>try { document.documentElement.dataset.theme = localStorage.getItem('theme') === 'dark' ? 'dark' : 'light'; } catch {}</script>
    <script src="/admin/js/admin-workspace.js?v=5" defer></script>
    <?php require_once __DIR__.'/../../includes/cloud_background_head.php'; ?>
    <?php require __DIR__ . '/../../includes/interface/head.php'; ?>
</head>
<body class="admin-cloud-background guest-layout<?= $operations ? ' dashboard-workspace' : '' ?>">
<?php require __DIR__ . '/workspace-top.php'; ?>
<?php require __DIR__ . '/workspace-navigation.php'; ?>
