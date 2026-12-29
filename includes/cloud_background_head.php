<?php
require_once __DIR__.'/account_background.php';
$cloudPreset = accountBackground((int)($_SESSION['user']['id'] ?? 0), ($pdo ?? null) instanceof PDO ? $pdo : null);
?>
<link rel="stylesheet" href="/css/cloud-backgrounds.css?v=8" data-cloud-bg="<?= $cloudPreset ?>">
<link rel="stylesheet" href="/css/workspace-contrast.css?v=3">
<link rel="stylesheet" href="/css/service-layout.css?v=2">
