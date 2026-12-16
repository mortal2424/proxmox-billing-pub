<?php
require_once __DIR__ . '/../../includes/panel_appearance.php';
require_once __DIR__ . '/../../includes/interface/preference.php';
$panelAppearance = panelAppearance(($pdo ?? null) instanceof PDO ? $pdo : null);
$viewPreference = $_COOKIE['homevlad_view_' . (int)($_SESSION['user']['id'] ?? 0)] ?? null;
$workspaceLite = !empty($_SESSION['active_project'])
    || panelInterfacePreference('customer') === 'new'
    || customerUsesNewLayout($panelAppearance, in_array($viewPreference, ['lite', 'classic', 'focus'], true)
        ? $viewPreference : ($_COOKIE['homevlad_layout'] ?? null));
