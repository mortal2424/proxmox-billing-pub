<?php
if (!isset($authTitle)) return;
require_once __DIR__ . '/../../includes/panel_appearance.php';
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php require __DIR__ . '/../../includes/app_head.php'; ?>
    <title><?= htmlspecialchars($authTitle, ENT_QUOTES, 'UTF-8') ?> | <?= panelNameHtml() ?></title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="/css/workspace.css?v=14">
    <link rel="stylesheet" href="/css/workspace-navigation.css?v=1">
    <link rel="stylesheet" href="/css/auth-workspace.css?v=2">
    <link rel="stylesheet" href="/css/shell-header.css?v=2">
</head>
<body class="workspace auth-workspace">
<script>
(() => {
    try {
        const theme = localStorage.getItem('homevlad-theme-choice') ?? localStorage.getItem('homevlad-portal-theme')
            ?? localStorage.getItem('theme');
        document.body.classList.toggle('dark-theme', theme === 'dark' || (theme === null && matchMedia('(prefers-color-scheme: dark)').matches));
    } catch {}
})();
</script>
<header class="portal-header">
    <div class="portal-top">
        <a class="portal-brand" href="/">
            <span class="portal-mark" aria-hidden="true"><i class="fas fa-cloud"></i></span>
            <span class="panel-brand-name" title="<?= panelNameHtml() ?>"><?= panelAppearance()['name'] === DEFAULT_PANEL_NAME ? 'HomeVlad <small>Cloud</small>' : panelNameHtml() ?></span>
        </a>
        <a class="auth-home" href="/">На главную</a>
    </div>
</header>
