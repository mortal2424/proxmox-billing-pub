<?php
require_once __DIR__.'/../../includes/projects.php';
require_once __DIR__.'/../../includes/db.php';
$projectDb=($pdo??null) instanceof PDO?$pdo:(new Database())->getConnection();
$projectOptions=projectList($projectDb,(int)$_SESSION['user']['id']);
$activeProject=(int)($_SESSION['active_project']??0);
?>
<link rel="stylesheet" href="/css/projects.css?v=1">
<?php if (isset($projectOptions[$activeProject]) && $projectOptions[$activeProject]['role']==='reader'): ?>
<style>
body.workspace :is(.vm-console,.container-console,.vm-start,.vm-stop,.vm-reboot,.container-start,.container-stop,.container-reboot,.guest-power-switch,.portal-create-resource,.btn-order,.net-new,.net-fast,.vpn-edit,.vpn-attach,.vpn-create,.pn-attach,.pn-vpn-actions form,.volume-actions,.pn-service-settings button,.settings-card button[type=submit],.settings-card form button,.cloud-main a[href*="order_vm.php"],a[href*="#guest-password"],.pn-member-actions button,.pn-actions form,.pn-actions a[href*="order_vm.php"]){display:none!important}
</style>
<?php endif ?>
<details class="project-picker">
    <summary aria-label="Выбрать проект"><i class="fas fa-layer-group" aria-hidden="true"></i><span><?= htmlspecialchars($projectOptions[$activeProject]['name']??'Выберите проект',ENT_QUOTES) ?></span><i class="fas fa-chevron-down" aria-hidden="true"></i></summary>
    <div>
        <strong>Проекты</strong>
        <?php if (isset($projectOptions[$activeProject])): ?><small><?= PROJECT_ROLES[$projectOptions[$activeProject]['role']] ?></small><?php endif ?>
        <form action="/templates/projects.php" method="post">
            <input type="hidden" name="form_csrf" value="<?= htmlspecialchars(formCsrfToken(),ENT_QUOTES) ?>">
            <input type="hidden" name="action" value="switch">
            <?php foreach ($projectOptions as $key=>$item): ?>
            <button name="project" value="<?= $key ?>" aria-pressed="<?= $activeProject===$key?'true':'false' ?>">
                <span><?= htmlspecialchars($item['name'],ENT_QUOTES) ?></span>
                <small><?= PROJECT_ROLES[$item['role']] ?><?= $key?' · #'.$key:' · Личный' ?></small>
            </button>
            <?php endforeach ?>
        </form>
        <a href="/templates/projects.php"><i class="fas fa-gear"></i> Управление проектами</a>
    </div>
</details>
<script>
document.addEventListener('click',event=>{
    const picker=document.querySelector('.project-picker');
    if(picker && !picker.contains(event.target)) picker.open=false;
});
</script>
