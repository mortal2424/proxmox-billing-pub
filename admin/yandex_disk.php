<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/node_admin_guard.php';
require_once __DIR__.'/../includes/yandex_vault.php';
$pdo=(new Database())->getConnection();
requireNodeAdministrator($pdo);
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
function ydEsc($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function ydProgress(): array
{
    $state=yvState();
    $bytes=max(0,(int)($state['bytes']??0));
    $total=max(0,(int)($state['total']??0));
    $size=static fn(int $value)=>number_format($value/1048576,0,',',' ');
    return [
        'message'=>$state['message']??'Ещё не запускалась',
        'bytes'=>$bytes,'total'=>$total,
        'percent'=>$total?number_format(100*$bytes/$total,2,',',' ').' %':'',
        'details'=>$total?$size($bytes).' / '.$size($total).' МиБ'.(empty($state['file'])?'':' · '.$state['file']):'',
        'updated'=>$state['updated']??'',
    ];
}
if ($_SERVER['REQUEST_METHOD']==='GET' && ($_GET['view']??'')==='progress') {
    session_write_close();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(ydProgress(),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    exit;
}
$cfg=yvLoad();
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        $action=$_POST['action']??'';
        if ($action==='key' && $cfg) {
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="homevlad-recovery.key"');
            echo $cfg['key'].PHP_EOL;
            exit;
        }
        if ($action==='connect') {
            $token=trim((string)($_POST['token']??''));
            $checkingDisk=true;
            yvConnect($token);
            $checkingDisk=false;
            $cfg=['token'=>$token,'key'=>$cfg['key']??bin2hex(random_bytes(32)),'enabled'=>false,'generation'=>bin2hex(random_bytes(16))];
            yvSave($cfg);
            yvWrite('status.json','{}');
            $_SESSION['yd_note']='Доступ проверен. Сохраните ключ восстановления перед запуском.';
        } elseif ($cfg && in_array($action,['start','stop','disconnect'],true)) {
            if ($action==='start' && empty($_POST['saved'])) throw new DomainException('Сохраните ключ восстановления.');
            $cfg['enabled']=$action==='start';
            if ($action==='disconnect') $cfg['token']='';
            if ($cfg['enabled']&&!$cfg['token']) throw new DomainException('Сначала подключите Яндекс Диск.');
            yvSave($cfg);
            if ($cfg['enabled']) yvWrite('run','1');
            $_SESSION['yd_note']=$cfg['enabled']?'Задание добавлено в очередь.':($action==='stop'?'Копирование приостановлено.':'Токен удалён. Ключ восстановления сохранён.');
        }
    } catch(Throwable $e) {
        if ($e instanceof DomainException) {
            $_SESSION['yd_note']=$e->getMessage();
        } else {
            $checking=!empty($checkingDisk);
            error_log('Yandex Disk '.($checking?'connect':'settings').' '.get_class($e).' code='.(int)$e->getCode());
            $_SESSION['yd_note']=$checking
                ? (str_starts_with($e->getMessage(),'Disk API HTTP ') ? 'Яндекс Диск вернул HTTP '.(int)$e->getCode().'. Проверьте доступ приложения к Диску.' : 'Не удалось проверить папку приложения на Яндекс Диске. Повторите позже.')
                : 'Ошибка сохранения настроек на сервере панели. Проверьте доступ к хранилищу настроек.';
        }
    }
    header('Location: /admin/yandex_disk.php',true,303);exit;
}
$state=ydProgress();
$connected=!empty($cfg['token']);
$title='Яндекс Диск | HomeVlad Cloud';
require __DIR__.'/admin_header.php';
require __DIR__.'/admin_sidebar.php';
?>
<main class="aw-main aw-service-page yd-page">
<style>
.yd-page .yd-row{display:flex;flex-wrap:wrap;align-items:center;gap:10px}
.yd-page .aw-card{padding:18px;overflow-wrap:anywhere}
.yd-page .yd-layout{display:grid;grid-template-columns:minmax(0,3fr) minmax(0,2fr);gap:16px}
.yd-page .yd-layout>section:first-child{grid-column:1/-1}
.yd-page h2{font-size:1.1rem;margin:0 0 14px}
.yd-page :is(p,small){color:var(--muted);margin:8px 0;line-height:1.55}
.yd-page label{display:block;margin-bottom:10px}
.yd-page #token{flex:1 1 260px;min-height:40px;padding:9px 12px}
.yd-page :is(button,.aw-button){padding:9px 14px;border-radius:8px}
.yd-page .warn{color:var(--danger);background:var(--danger-bg)}
.yd-page strong{background:var(--soft);padding:5px 10px;border-radius:8px}
.yd-page progress{display:block;width:100%;margin-top:14px;accent-color:var(--button)}
@media(max-width:980px){.yd-page .yd-layout{grid-template-columns:minmax(0,1fr)}}
</style>
<header class="aw-titlebar"><div><h1>Яндекс Диск</h1><p>Внешние резервные копии · <code>app:/HomeVlad</code></p></div>
<div class="yd-row"><strong><?= !$connected?'Не подключён':($cfg['enabled']?'Включено':'На паузе') ?></strong>
<a id="yd-refresh" class="aw-button" href="/admin/yandex_disk.php"><i class="fas fa-rotate" aria-hidden="true"></i> Обновить статус</a></div></header>
<?php if(isset($_SESSION['yd_note'])): ?><aside class="aw-service-notice" role="status"><?= ydEsc($_SESSION['yd_note']) ?></aside><?php unset($_SESSION['yd_note']);endif ?>
<div class="yd-layout"><section class="aw-card"><h2>Подключение</h2><form method="post" autocomplete="off">
<input type="hidden" name="node_csrf" value="<?= ydEsc($_SESSION['node_csrf']) ?>">
<label for="token">OAuth-токен с доступом к папке приложения</label>
<div class="yd-row"><input type="password" id="token" name="token" required maxlength="2048" autocomplete="new-password" placeholder="<?= $connected?'Новый токен для замены':'Вставьте токен' ?>"><button class="aw-primary" name="action" value="connect">Проверить и сохранить</button></div></form></section>
<section class="aw-card"><h2>Состав копии</h2><p>Эталоны HAProxy, PostgreSQL, MySQL и Windows Server 2022/2025 · около 15,4 ГиБ для первой передачи.</p>
<p>Зашифрованные копии управляемых баз PostgreSQL и MySQL. Новые файлы проверяются ежедневно. Удаление локальных файлов не удаляет внешние копии.</p>
<?php if ($cfg): ?><form method="post"><input type="hidden" name="node_csrf" value="<?= ydEsc($_SESSION['node_csrf']) ?>">
<button class="secondary" name="action" value="key">Скачать ключ восстановления</button>
<p>Храните ключ отдельно от панели и Диска. Для расшифровки внутренних копий БД также нужны ключ панели и идентификатор экземпляра.</p>
<?php if($connected): ?>
<label><input type="checkbox" name="saved" value="1"> Ключ сохранён в надёжном месте</label>
<div class="yd-row"><button class="aw-primary" name="action" value="start"><?= $cfg['enabled']?'Проверить сейчас':'Включить и запустить копирование' ?></button>
<?php if ($cfg['enabled']): ?><button class="secondary" name="action" value="stop">Приостановить</button><?php endif ?>
<button class="warn" name="action" value="disconnect">Отключить токен</button></div><?php endif ?></form><?php endif ?></section>
<section class="aw-card" id="yd-status">
<div class="yd-row" style="justify-content:space-between"><h2>Последняя проверка</h2><b id="yd-percent"><?= ydEsc($state['percent']) ?></b></div>
<div id="yd-message" role="status"><?= ydEsc($state['message']) ?></div>
<div id="yd-transfer" <?= $state['total']?'':'hidden' ?>>
<progress id="yd-progress" aria-label="Прогресс резервного копирования" value="<?= $state['bytes'] ?>" max="<?= max(1,$state['total']) ?>"></progress>
<p id="yd-details"><?= ydEsc($state['details']) ?></p>
</div>
<small id="yd-updated"><?= ydEsc($state['updated']) ?></small>
<p id="yd-warning" role="alert" hidden></p>
</section>
<script src="/admin/js/yandex-progress.js?v=1" defer></script>
</div></main>
<?php require __DIR__.'/admin_footer.php'; ?>
