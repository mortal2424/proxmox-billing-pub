<?php
require_once __DIR__ . '/../../includes/panel_appearance.php';
require_once __DIR__ . '/../../includes/interface/preference.php';
$focusRole = panelInterfaceRole();
$focusView = $focusRole !== null && panelInterfacePreference($focusRole) !== 'new'
    && panelAppearance()['allow_layout_switch']
    && ($_COOKIE['homevlad_view_' . (int)($_SESSION['user']['id'] ?? 0)] ?? '') === 'focus';
if ($focusView): ?>
<link rel="stylesheet" href="/css/focus.css?v=1">
<script src="/js/focus.js?v=1" defer></script>
<?php endif ?>
