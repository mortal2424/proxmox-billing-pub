<?php
require_once __DIR__ . '/../../includes/panel_appearance.php';
if (!panelAppearance()['allow_layout_switch']) {
    return;
}
$layoutAdmin = !empty($adminLayoutPicker);
$layoutKey = 'homevlad_view_' . (int)($_SESSION['user']['id'] ?? 0);
$layoutSelected = $_COOKIE[$layoutKey] ?? null;
if (!in_array($layoutSelected, ['lite','classic','focus'], true)) {
    $layoutSelected = ($layoutAdmin || !isset($workspaceLite) || $workspaceLite) ? 'lite' : 'classic';
}
$layoutChoices = ['lite'=>'Стандартный', 'focus'=>'Фокус'];
if (!$layoutAdmin) {
    $layoutChoices['classic'] = 'Классический';
}
?>
<label style="display:grid;gap:6px;padding:10px;font-size:14px;text-align:left">
    <?= $layoutAdmin ? 'Вид панели и кабинета' : 'Вид интерфейса' ?>
    <select data-portal-layout style="display:block;width:100%;min-height:38px;padding:6px;border:1px solid #879ba980;border-radius:8px;color:inherit;background:var(--workspace-surface,Canvas)">
        <?php foreach ($layoutChoices as $key=>$label): ?>
            <option style="color:CanvasText;background:Canvas" value="<?= $key ?>" <?= $key === $layoutSelected ? 'selected' : '' ?>><?= $label ?></option>
        <?php endforeach ?>
    </select>
</label>
<script<?= isset($integrationNonce) ? ' nonce="'.$integrationNonce.'"' : '' ?>>
(() => {
    const picker = document.currentScript.previousElementSibling.querySelector('select');
    picker.addEventListener('change', () => {
        const key = <?= json_encode($layoutKey) ?>;
        document.cookie = key + '=' + picker.value + '; Path=/; Max-Age=31536000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
        if (document.cookie.split(/;\s*/).includes(key + '=' + picker.value)) location.replace(location.pathname + location.search);
        else alert('Разрешите cookie для сохранения вида интерфейса.');
    });
})();
</script>
