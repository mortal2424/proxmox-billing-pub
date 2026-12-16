<?php
require_once __DIR__ . '/preference.php';
$sectionRole = panelInterfaceRole();
$useSectionsDialog = $sectionRole !== null && panelInterfacePreference($sectionRole) === 'new';
if ($useSectionsDialog): ?>
<dialog id="interface-all-sections" class="interface-sections" aria-labelledby="interface-sections-title">
    <header class="interface-sections-header">
        <h2 id="interface-sections-title">Все разделы</h2>
        <form method="dialog">
            <button type="submit" aria-label="Закрыть меню"><i class="fas fa-xmark" aria-hidden="true"></i><span aria-hidden="true">Закрыть</span></button>
        </form>
    </header>
<?php endif ?>
