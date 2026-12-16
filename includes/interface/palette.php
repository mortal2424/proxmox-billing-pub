<?php
require_once __DIR__ . '/preference.php';
$paletteRole = panelInterfaceRole();
if ($paletteRole === null || panelInterfacePreference($paletteRole) !== 'new') {
    return;
}
$paletteCookie = panelInterfaceCookieName($paletteRole, (int) $_SESSION['user']['id']) . '_palette';
$paletteSelected = panelInterfacePalette($paletteRole);
?>
<div class="panel-palette" role="group" aria-label="Цветовая тема" data-palette-cookie="<?= $paletteCookie ?>">
    <strong aria-hidden="true">Цветовая тема</strong>
    <?php foreach (PANEL_INTERFACE_PALETTES as $key => $label): ?>
        <button type="button" data-palette-choice="<?= $key ?>" aria-pressed="<?= $paletteSelected === $key ? 'true' : 'false' ?>">
            <span aria-hidden="true"></span><?= $label ?>
        </button>
    <?php endforeach ?>
    <div role="status"></div>
</div>
