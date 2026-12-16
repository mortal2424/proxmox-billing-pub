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
        if ($action==='switch') {header('Location: /templates/dashboard.php',true,303);exit;}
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
<header class="pn-heading"><div><h1>Проекты</h1><p>Управляйте доступом к ВМ, контейнерам и сетям.</p></div><a class="pn-button" href="/templates/my_vms.php">Мои ресурсы</a></header>
<?php foreach(['project_flash','project_error'] as $flash) if (isset($_SESSION[$flash])): ?>
<p class="pn-alert <?= $flash==='project_error'?'pn-error':'' ?>" role="status"><?= projEsc($_SESSION[$flash]) ?></p><?php unset($_SESSION[$flash]);endif ?>
<?php if (isset($_SESSION['invite_code'])): ?>
<section class="pn-card"><h2>Код приглашения</h2><p>Передайте пользователю этот одноразовый код. Он виден только сейчас. Для замены повторите приглашение.</p>
<input type="text" readonly onclick="this.select()" aria-label="Одноразовый код приглашения" value="<?= projEsc($_SESSION['invite_code']) ?>"></section>
<?php unset($_SESSION['invite_code']);endif ?>
<?php foreach($incoming as $invite): ?>
<form method="post" class="pn-alert project-line"><?php projectFields('accept',0,$invite['id']) ?><strong>Приглашение · <?= projEsc($invite['name']) ?> · <?= PROJECT_ROLES[$invite['role']] ?></strong><input type="text" name="code" required autocomplete="off" maxlength="32" placeholder="Код приглашения" aria-label="Код приглашения"><button class="pn-button">Принять</button></form>
<?php endforeach ?>
<div class="project-grid"><div>
<section class="pn-card"><header class="pn-heading"><h2><i class="fas fa-layer-group"></i> <?= projEsc($current['name']) ?></h2><span class="pn-badge"><?= $owner===$actor?'Владелец':PROJECT_ROLES[$current['role']] ?></span></header>
<?php if (!$id || $canManage): ?>
<details class="pn-service-disclosure">
<summary><i class="fas fa-pen" aria-hidden="true"></i> Переименовать проект</summary>
<form class="project-line" method="post">
<?php projectFields('rename',$id) ?>
<label for="project-name">Название</label>
<input id="project-name" name="name" value="<?= projEsc($current['name']) ?>" required maxlength="80">
<button class="pn-button">Сохранить</button>
</form>
</details>
<?php endif ?>
<p class="pn-muted">Баланс и квоты общие для всех проектов владельца. Расходы за созданные ресурсы несёт владелец.</p>
<?php if (!$id): ?><p>Личный проект доступен только вам. Для совместной работы создайте проект и перенесите в него нужные ресурсы.</p>
<?php elseif ($canManage): ?>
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
<?php endforeach; else: ?><p>Состав участников меняет администратор проекта.</p><?php endif ?>
</section>
<?php if ($owner===$actor && $targets): ?>
<section class="pn-card"><h2>Перенос ресурсов</h2><p>Отметьте ВМ и все связанные с ними приватные сети и L3VPN. Проект назначения получит доступ к этим ресурсам, включая консоль. Перенос не меняет размещение на хосте. Административные ВМ и ресурсы с незавершёнными операциями недоступны для переноса.</p>
<?php if ($inventory): ?><form method="post" onsubmit="return confirm('Перенести выбранные ресурсы и изменить доступ к ним?')"><?php projectFields('transfer',$id) ?>
<?php foreach($inventory as $key=>$name): ?><label class="project-check"><input type="checkbox" name="resources[]" value="<?= projEsc($key) ?>"><?= projEsc($name) ?></label><?php endforeach ?>
<div class="project-line"><select name="target" aria-label="Проект назначения" required><option value="">Выберите проект</option><?php foreach($targets as $p): ?><option value="<?= (int)$p['id'] ?>"><?= projEsc($p['name']) ?></option><?php endforeach ?></select><button class="pn-button">Перенести</button></div></form>
<?php else: ?><p class="pn-muted">Нет доступных ресурсов. Для переноса откройте исходный проект.</p><?php endif ?></section><?php endif ?>
</div><aside><section class="pn-card"><h2>Доступные проекты</h2>
<?php foreach($items as $p): ?><form method="post" class="project-line"><?php projectFields('switch',$p['id']) ?><strong><?= projEsc($p['name']) ?><br><small><?= PROJECT_ROLES[$p['role']] ?><?= $p['id']?' · #'.$p['id']:' · Личный' ?></small></strong>
<?php if ($id==$p['id']): ?><span class="pn-badge">Открыт</span><?php else: ?><button class="pn-button pn-secondary">Открыть</button><?php endif ?></form><?php endforeach ?>
<form method="post" class="project-line"><?php projectFields('create',0) ?><input name="name" placeholder="Название проекта" aria-label="Название проекта" required maxlength="80"><button class="pn-button">Создать проект</button></form></section>
<section class="pn-card"><h2>Роли проекта</h2><p><strong>Администратор</strong> управляет ресурсами, участниками и ролями.</p><p><strong>Редактор</strong> создаёт, изменяет и удаляет ресурсы, работает с консолью.</p><p><strong>Только просмотр</strong> видит конфигурации и мониторинг без консоли и паролей.</p></section>
</aside></div></main></div></body></html>
