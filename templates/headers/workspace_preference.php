<?php
require_once __DIR__ . '/../../includes/panel_appearance.php';
require_once __DIR__ . '/../../includes/interface/preference.php';
$panelAppearance = panelAppearance(($pdo ?? null) instanceof PDO ? $pdo : null);
$workspaceLite = true;
