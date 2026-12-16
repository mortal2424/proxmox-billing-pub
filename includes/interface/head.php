<?php
require_once __DIR__ . '/preference.php';
$panelInterfaceRole = panelInterfaceRole();
if ($panelInterfaceRole === null) {
    return;
}
?>
<script src="/js/panel-interface.js?v=2" defer></script>
<link rel="stylesheet" href="/css/panel-interface.css?v=3">
<?php if (panelInterfacePreference($panelInterfaceRole) === 'new'): ?>
<script>
document.documentElement.dataset.panelInterface = 'new';
document.documentElement.dataset.panelRole = '<?= $panelInterfaceRole ?>';
</script>
<?php endif; ?>
