<?php
require_once __DIR__ . '/preference.php';
$panelInterfaceRole = panelInterfaceRole();
if ($panelInterfaceRole === null) {
    return;
}
?>
<script src="/js/panel-interface.js?v=4" defer></script>
<link rel="stylesheet" href="/css/panel-interface.css?v=7">
<?php if (panelInterfacePreference($panelInterfaceRole) === 'new'): ?>
<script>
document.documentElement.dataset.panelInterface = 'new';
document.documentElement.dataset.panelRole = '<?= $panelInterfaceRole ?>';
document.documentElement.dataset.panelPalette = '<?= panelInterfacePalette($panelInterfaceRole) ?>';
document.documentElement.dataset.theme = document.documentElement.dataset.panelPalette === 'midnight' ? 'dark' : 'light';
</script>
<?php endif; ?>
