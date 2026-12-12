<?php
require_once __DIR__ . '/../../includes/panel_appearance.php';
$panelAppearance = panelAppearance(($pdo ?? null) instanceof PDO ? $pdo : null);
$workspaceLite = customerUsesNewLayout($panelAppearance, $_COOKIE['homevlad_layout'] ?? null);
