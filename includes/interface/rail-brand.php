<?php
require_once __DIR__ . '/preference.php';
$railRole = panelInterfaceRole();
if ($railRole === null || panelInterfacePreference($railRole) !== 'new') {
    return;
}
?>
<a class="interface-rail-brand" href="<?= $railRole === 'admin' ? '/admin/' : '/templates/dashboard.php' ?>">
    <i class="fas fa-cloud" aria-hidden="true"></i>
    <span><?= panelNameHtml() ?></span>
</a>
