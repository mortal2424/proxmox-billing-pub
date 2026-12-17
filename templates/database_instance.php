<?php
if (!isset($live,$scope,$pdo,$key,$row)) exit;
$instanceId=(int)$live['id'];
$inputFields=static function(?array $account=null)use($instanceId,$key,$row){
    mdbFields((int)$key,(int)$row['revision']); ?>
    <input type="hidden" name="instance" value="<?= $instanceId ?>">
    <?php if($account): ?>
    <input type="hidden" name="login" value="<?= mdbEsc($account['login']) ?>">
    <input type="hidden" name="database" value="<?= mdbEsc($account['db_name']) ?>">
    <?php endif;
};
$metrics=json_decode($live['sample']??'{}',true);
$archives=json_decode($live['backups']??'{}',true);
$task=serviceRows($pdo,'SELECT operation,state FROM managed_db_tasks WHERE instance_id=? ORDER BY id DESC LIMIT 1',[$instanceId])[0]??null;
$waiting=in_array($live['state'],['requested','starting','cloning','removing','stopping'],true)||in_array($task['state']??'',['running','queued'],true);
?>
<p><code><?= mdbEsc($live['address']).':'.$port ?></code> · <?= number_format($live['hourly_cents']/100,2,',',' ') ?> ₽/ч · <?= (int)$live['vcpu'] ?> vCPU · <?= (int)$live['ram_mib'] ?> МиБ · <?= (int)$live['disk_gib'] ?> ГиБ</p>
<?php if($live['message']): ?><p role="alert"><?= mdbEsc($live['message']) ?></p><?php endif ?>
<?php if($waiting): ?><a data-pending href="/templates/databases.php">Выполняется операция · обновить</a><?php endif ?>
<?php if($metrics): ?>
<div class="svc-fields">
<div><small>Соединения · <?= $item['engine']==='pgsql'?'транзакций':'запросов' ?>/с</small><?= (int)$metrics['connections'] ?> · <?= mdbEsc($metrics['rate']??'—') ?></div>
<div><small>CPU · память</small><?= (float)$metrics['cpu'] ?>% · <?= (int)$metrics['ram'] ?> МиБ</div>
<div><small>Данные · свободно на диске</small><?= round($metrics['bytes']/1048576,1) ?> МиБ · <?= round($metrics['free']/1073741824,1) ?> ГиБ</div>
</div><p><small>Замер <?= mdbEsc($live['checked_at']) ?> · Автокопия <?= mdbEsc($live['last_backup']??'ещё не создана') ?></small></p>
<?php if($live['last_attempt'] && $live['last_attempt']>$live['last_backup']): ?><p>Последняя автокопия пока не подтверждена.</p><?php endif; endif ?>
<?php if(!projectReadOnly()): ?>
<?php if(($task['state']??'')==='error'): ?><p role="alert">Последняя операция не подтверждена. Проверьте результат перед повтором.</p><?php endif ?>
<?php if($live['state']==='active'): ?>
<?php foreach(serviceRows($pdo,'SELECT db_name,login FROM managed_db_accounts WHERE instance_id=? ORDER BY db_name',[$instanceId]) as $account): ?>
<details><summary><?= mdbEsc($account['db_name'].' · '.$account['login']) ?></summary>
<form method="post"><?php $inputFields($account) ?>
<footer>
<button type="button" class="pn-button pn-secondary" data-db-copy>Копировать пароль</button>
<button class="pn-button pn-secondary" name="action" value="rotate" onclick="return confirm('Заменить пароль? Обновите настройки приложений после смены.')">Сменить пароль</button>
<button class="pn-button" name="action" value="backup" title="До 64 МиБ на выгрузку. Хранятся семь последних копий каждой базы.">Создать копию</button>
<?php if($account['login']!==$item['login']): ?><button class="pn-button pn-danger" name="action" value="remove" onclick="return confirm('Удалить эту базу со всеми данными и её пользователя?')">Удалить базу и пользователя</button><?php endif ?>
</footer></form></details>
<?php endforeach ?>
<?php foreach(['add'=>'Добавить базу и пользователя','restore'=>'Восстановить в новую базу'] as $op=>$caption): if($op==='restore'&&!$archives)continue; ?>
<details><summary><?= $caption ?></summary><form method="post"><?php $inputFields() ?>
<div class="svc-fields">
<?php if($op==='restore'): ?><label>Резервная копия<select name="ref" required>
<?php foreach($archives as $dbTitle=>$list): foreach(array_reverse($list) as $ref): ?><option value="<?= mdbEsc($ref) ?>"><?= mdbEsc($dbTitle.' · '.date('d.m.Y H:i',(int)explode('-',$ref)[1])) ?></option><?php endforeach; endforeach ?>
</select></label><?php endif ?>
<label>Новая база<input name="database" pattern="[a-z][a-z0-9_]{0,31}" required></label>
<label>Новый пользователь<input name="login" pattern="[a-z][a-z0-9_]{0,31}" required></label>
</div><footer><button class="pn-button" name="action" value="<?= $op ?>"><?= $caption ?></button></footer>
</form></details>
<?php endforeach; endif ?>
<?php if(!$waiting): ?><form method="post"><?php $inputFields() ?><footer>
<?php if(in_array($live['state'],['paused','error'],true)): ?><button class="pn-button" name="action" value="resume" onclick="return confirm('Возобновить работу с почасовой оплатой?')">Возобновить</button><?php endif ?>
<button class="pn-button pn-danger" name="action" value="destroy" onclick="return confirm('Удалить экземпляр, его базы и пользователей? Копии из панели станут недоступны.')">Удалить экземпляр</button>
</footer></form><?php endif; endif ?>
