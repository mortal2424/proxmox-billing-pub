<?php
require_once __DIR__ . '/preference.php';
require_once __DIR__ . '/../panel_appearance.php';

$interfaceRole = panelInterfaceRole();
$interfaceCookie = $interfaceRole !== null
    ? panelInterfaceCookieName($interfaceRole, (int) ($_SESSION['user']['id'] ?? 0))
    : null;
if ($interfaceCookie === null || !panelAppearance()['allow_layout_switch']) {
    return;
}
$interfaceSelected = panelInterfacePreference($interfaceRole);
?>
<div class="panel-interface-choice" role="group" aria-label="Интерфейс панели" data-interface-cookie="<?= $interfaceCookie ?>">
    <button type="button" data-interface-choice="classic" aria-pressed="<?= $interfaceSelected === 'classic' ? 'true' : 'false' ?>">Классический</button>
    <button type="button" data-interface-choice="new" aria-pressed="<?= $interfaceSelected === 'new' ? 'true' : 'false' ?>">Новый</button>
    <span class="panel-interface-status" role="status"></span>
</div>
