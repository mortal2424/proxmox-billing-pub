<?php
$homevladFaviconVariant = str_starts_with($_SERVER['SCRIPT_NAME'] ?? '', '/admin/') ? 'admin' : 'cabinet';
?>
<link rel="icon" href="/img/favicon-<?= $homevladFaviconVariant ?>.ico?v=1" sizes="16x16 32x32 48x48 64x64" type="image/x-icon">
<link rel="icon" href="/img/favicon-<?= $homevladFaviconVariant ?>.svg?v=1" type="image/svg+xml" sizes="any">
