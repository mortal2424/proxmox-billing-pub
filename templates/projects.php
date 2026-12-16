<?php
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/project_management.php';
require_once __DIR__.'/../includes/panel_appearance.php';
checkAuth();
header('Cache-Control: no-store');
$pdo=(new Database())->getConnection();
$actor=(int)$_SESSION['user']['id'];
$workspaceLite=true;
function projEsc($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function projectFields(string $action,int $id,int $target=0): void {
    echo '<input type="hidden" name="form_csrf" value="'.projEsc(formCsrfToken()).'"><input type="hidden" name="action" value="'.projEsc($action).'"><input type="hidden" name="project" value="'.$id.'">';
    if ($target) echo '<input type="hidden" name="target" value="'.$target.'">';
}
function projectRoles(string $current='reader'):void {
    echo '<select aria-label="Роль участника" name="role">';
    foreach(PROJECT_ROLES as $key=>$label) echo '<option value="'.$key.'" '.($current===$key?'selected':'').'>'.$label.'</option>';
    echo '</select>';
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    requirePostCsrf();
    try {
        $id=(int)($_POST['project']??-1);
        $action=$_POST['action']??'';
        if ($action==='transfer') {
            $id=withGuestOperationLocks(['user:'.$actor,'l3vpn-registry'],fn()=>projectManage($pdo,$actor,$id,$_POST));
        } else $id=projectManage($pdo,$actor,$id,$_POST);
        projectSwitch($id);
        if ($action==='switch' && !isset($_POST['manage'])) {header('Location: /templates/dashboard.php',true,303);exit;}
        $_SESSION['project_flash']=match($action){
            'rename'=>'Название проекта изменено.',
            'invite'=>'Приглашение создано. Участник увидит его в разделе «Проекты» после подтверждения почты.',
            'transfer'=>'Ресурсы перенесены. Баланс и квоты владельца не изменились.',
            'create'=>'Проект создан. Теперь можно добавить участников или перенести ресурсы из другого проекта.',
            default=>'Изменения сохранены.'
        };
    } catch(Throwable $e) {
        $_SESSION['project_error']=$e instanceof DomainException?$e->getMessage():'Не удалось сохранить изменения. Проверьте название и состав проекта.';
        if (!$e instanceof DomainException) error_log('Project action failed '.$e::class.' '.$e->getCode());
    }
    header('Location: /templates/projects.php',true,303);exit;
}
$items=projectList($pdo,$actor);
$id=(int)($_SESSION['active_project']??0);
if (!isset($items[$id])) {projectSwitch(0);$id=0;}
$current=$items[$id];
$owner=(int)$current['owner_id'];
$canManage=$id && $current['role']==='admin';
$targets=array_filter($items,fn($p)=>(int)$p['owner_id']===$actor && $p['id']!=$id);
$inventory=projectInventory($pdo,$owner,$id);
$q=$pdo->prepare('SELECT i.id,p.name,i.role FROM project_invites i JOIN cloud_projects p ON p.id=i.project_id JOIN users u ON i.email=u.email WHERE u.id=? AND u.email_verified=1 AND i.expires_at>NOW()');
$q->execute([$actor]);$incoming=$q->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<?php require __DIR__.'/../includes/app_head.php'; ?>
<title>Проекты | <?= panelNameHtml() ?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="/css/workspace.css?v=15"><link rel="stylesheet" href="/css/workspace-navigation.css?v=1"><link rel="stylesheet" href="/css/private-networks.css?v=7">
</head><body class="workspace">
<?php require __DIR__.'/headers/workspace_nav.php'; ?>
<div class="workspace-layout"><?php require __DIR__.'/headers/workspace_sidebar.php'; ?>
<main class="private-networks project-page">
<header class="pn-heading"><div><h1>Проекты</h1><p>Ресурсы, участники и права доступа</p></div><a class="pn-button" href="/templates/my_vms.php">Мои ресурсы</a></header>
<?php foreach(['project_flash','project_error'] as $flash) if (isset($_SESSION[$flash])): ?>
<p class="pn-alert <?= $flash==='project_error'?'pn-error':'' ?>" role="status"><?= projEsc($_SESSION[$flash]) ?><button type="button" aria-label="Закрыть" onclick="this.parentElement.remove()">×</button></p><?php unset($_SESSION[$flash]);endif ?>
<?php if (isset($_SESSION['invite_code'])): ?>
<section class="pn-card"><h2>Код приглашения</h2><p>Передайте пользователю этот одноразовый код. Он виден только сейчас. Для замены повторите приглашение.</p>
<input type="text" readonly onclick="this.select()" aria-label="Одноразовый код приглашения" value="<?= projEsc($_SESSION['invite_code']) ?>"></section>
<?php unset($_SESSION['invite_code']);endif ?>
<?php foreach($incoming as $invite): ?>
<form method="post" class="pn-alert project-line"><?php projectFields('accept',0,$invite['id']) ?><strong>Приглашение · <?= projEsc($invite['name']) ?> · <?= PROJECT_ROLES[$invite['role']] ?></strong><input type="text" name="code" required autocomplete="off" maxlength="32" placeholder="Код приглашения" aria-label="Код приглашения"><button class="pn-button">Принять</button></form>
<?php endforeach ?>
<section class="pn-card project-hub">
<nav aria-label="Доступные проекты" class="hub-list">
<h2>Мои проекты <small><?= count($items) ?></small></h2>
<form method="post" class="hub-create"><?php projectFields('create',0) ?>
<input name="name" required maxlength="80" aria-label="Название нового проекта" placeholder="Новый проект">
<button class="pn-button" title="Создать проект" aria-label="Создать проект"><i class="fas fa-plus"></i> Создать</button></form>
<?php if(count($items)>1): ?><input type="search" id="hub-search" placeholder="Поиск по проектам" aria-label="Поиск по проектам"><?php endif ?>
<form method="post" id="hub-options">
<input type="hidden" name="form_csrf" value="<?= projEsc(formCsrfToken()) ?>">
<input type="hidden" name="action" value="switch"><input type="hidden" name="manage" value="1">
<?php foreach($items as $p): ?>
<button name="project" value="<?= (int)$p['id'] ?>" <?= $id==$p['id']?'aria-current="true" disabled':'' ?>>
<i class="fas <?= $p['id']?'fa-layer-group':'fa-user' ?>"></i>
<span><?= projEsc($p['name']) ?><small><?= $p['id']?'№'.(int)$p['id']:'Личный' ?> · <?= $actor==$p['owner_id']?'Владелец':PROJECT_ROLES[$p['role']] ?></small></span>
<i class="fas <?= $id==$p['id']?'fa-check':'fa-chevron-right' ?>"></i></button>
<?php endforeach ?>
<p hidden>Проекты не найдены</p></form>
<details class="hub-help"><summary>Права участников</summary>
<p><b>Администратор</b> управляет ресурсами, названием проекта, участниками и ролями.</p>
<p><b>Редактор</b> управляет ресурсами, включая удаление, и работает с консолью.</p>
<p><b>Только просмотр</b> открывает конфигурацию и мониторинг без доступа к консоли и паролям.</p></details>
</nav>
<div class="hub-content">
<header><h2><?= projEsc($current['name']) ?></h2><span class="pn-badge"><?= !$id?'Личный проект':($owner===$actor?'Владелец':PROJECT_ROLES[$current['role']]) ?></span>
<?php if (!$id || $canManage): ?><button class="pn-button pn-secondary" id="hub-edit" type="button" aria-expanded="false" aria-controls="hub-rename"><i class="fas fa-pen"></i> Переименовать</button><?php endif ?></header>
<?php if (!$id || $canManage): ?>
<form class="project-line" id="hub-rename" method="post" hidden>
<?php projectFields('rename',$id) ?><input aria-label="Новое название проекта" name="name" value="<?= projEsc($current['name']) ?>" required maxlength="80">
<button class="pn-button">Сохранить</button><button class="pn-button pn-secondary" type="button" onclick="document.getElementById('hub-edit').click()">Отмена</button></form>
<?php endif ?>
<p class="pn-muted"><?= !$id?'Доступ есть только у вас. Для совместной работы создайте отдельный проект.':'Баланс и квоты общие для всех проектов владельца.' ?></p>
<?php
$canTransfer=$owner===$actor && $targets && $inventory;
$groups=['vm'=>['Серверы','fa-server','my_vms'],'net'=>['Приватные сети','fa-network-wired','my_networks'],'vpn'=>['L3VPN','fa-globe','my_networks']];
?>
<div class="hub-stats">
<?php foreach($groups as $kind=>[$label,$icon,$path]): ?>
<a href="/templates/<?= $path ?>.php"><i class="fas <?= $icon ?>"></i><span><?= $label ?></span><b><?= count(array_filter(array_keys($inventory),fn($k)=>str_starts_with($k,$kind.':'))) ?></b></a>
<?php endforeach ?></div>
<h3>Доступные ресурсы</h3>
<?php if(!$inventory): ?><p class="pn-muted">Нет доступных ресурсов. Здесь появятся готовые ВМ, контейнеры и сети.</p>
<?php else: ?>
<?php if($canTransfer): ?><form method="post" id="hub-transfer" onsubmit="return confirm('Перенести выбранные ресурсы и предоставить участникам проекта назначения доступ к ним?')"><?php projectFields('transfer',$id) ?><?php endif ?>
<div class="hub-rows">
<?php foreach($inventory as $key=>$name):
$kind=explode(':',$key)[0];[$type,$title]=explode(' · ',$name,2); ?>
<label><?php if($canTransfer): ?><input type="checkbox" name="resources[]" value="<?= projEsc($key) ?>"><?php endif ?>
<i class="fas <?= $groups[$kind][1] ?>"></i><strong><?= projEsc($title) ?></strong><small><?= projEsc($type) ?></small></label>
<?php endforeach ?></div>
<?php if($canTransfer): ?><p class="pn-muted">Для переноса выберите серверы вместе со связанными сетями. Участники проекта назначения получат доступ согласно своей роли.</p>
<div class="project-line"><select name="target" aria-label="Проект назначения" required><option value="">Выберите проект</option><?php foreach($targets as $p): ?><option value="<?= (int)$p['id'] ?>"><?= projEsc($p['name']) ?></option><?php endforeach ?></select><button class="pn-button" id="hub-move">Перенести</button></div></form>

<?php endif; endif ?>
<?php if ($canManage): ?>
<h3>Участники</h3>
<?php $q=$pdo->prepare('SELECT m.user_id,m.role,u.email FROM project_members m JOIN users u ON u.id=m.user_id WHERE m.project_id=? ORDER BY u.email');$q->execute([$id]); ?>
<div class="project-line"><strong>Владелец проекта · #<?= $owner ?></strong><span class="pn-badge">Администратор</span></div>
<?php foreach($q->fetchAll(PDO::FETCH_ASSOC) as $m): ?>
<form class="project-line" method="post"><?php projectFields('role',$id,$m['user_id']) ?><strong><?= projEsc($m['email']) ?></strong>
<?php if ($m['user_id']==$actor): ?>Вы · <?= PROJECT_ROLES[$m['role']] ?>
<?php else: projectRoles($m['role']); ?><button class="pn-button pn-secondary">Сохранить</button><button class="pn-button pn-danger" name="action" value="remove" onclick="return confirm('Закрыть доступ к проекту?')">Исключить</button><?php endif ?></form>
<?php endforeach ?>
<h3>Добавить пользователя</h3>
<p class="pn-muted">Укажите почту и роль. Новый пользователь вводит код при регистрации по указанной почте и сам задаёт пароль. Если аккаунт уже есть, код вводится в «Проектах». Ссылка на регистрацию — <a href="/login/register.php">/login/register.php</a>. Приглашение действует 7 дней, письмо не отправляется.</p>
<form class="project-line" method="post"><?php projectFields('invite',$id) ?><input name="email" type="email" placeholder="name@example.com" aria-label="Почта участника" required><?php projectRoles() ?><button class="pn-button">Создать приглашение</button></form>
<?php $q=$pdo->prepare('SELECT * FROM project_invites WHERE project_id=? AND expires_at>NOW()');$q->execute([$id]);foreach($q as $i): ?>
<form class="project-line" method="post"><?php projectFields('cancel',$id,$i['id']) ?><strong><?= projEsc($i['email']) ?></strong><small><?= PROJECT_ROLES[$i['role']] ?> · Ожидает</small><button class="pn-button pn-secondary">Отменить</button></form>

<?php endforeach; endif ?>
</div></section></main></div>
<script>
const hubSearch=document.querySelector('#hub-search');
hubSearch?.addEventListener('input',()=>{
    const options=document.querySelector('#hub-options');
    const search=hubSearch.value.trim().toLocaleLowerCase();
    for(const row of options.querySelectorAll('button')) row.hidden=!row.textContent.toLocaleLowerCase().includes(search);
    options.querySelector('p').hidden=!!options.querySelector('button:not([hidden])');
});
const editProject=document.querySelector('#hub-edit');
editProject?.addEventListener('click',()=>{
    const form=document.querySelector('#hub-rename');
    form.hidden=!form.hidden;
    editProject.setAttribute('aria-expanded',String(!form.hidden));
    if(!form.hidden) form.elements.name.select();
});
const moveProject=document.querySelector('#hub-transfer');
if(moveProject){
    const updateMove=()=>{
        const count=moveProject.querySelectorAll('input:checked').length;
        const btn=document.querySelector('#hub-move');
        btn.disabled=!count;
        btn.textContent=count?'Перенести ('+count+')':'Перенести';
    };
    moveProject.addEventListener('change',updateMove);
    updateMove();
}
</script></body></html>
