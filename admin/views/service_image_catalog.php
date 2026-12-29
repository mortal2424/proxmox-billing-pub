<?php
if (!isset($versions,$hosts,$_SESSION['node_csrf'])) exit;
$family=$family??'haproxy';
$csrf=lbAdminEsc($_SESSION['node_csrf']);
?>

<div class="image-meta" title="После публикации фоновое задание сверяет SHA-256 архива."><i class="fas fa-hard-drive"></i> Хранилище эталонов · <?= imageRepositoryConfigured()?'NAS · hv-img':'Сервер панели' ?></div>
<details><summary>Загрузить новую версию</summary>
<form id="image-upload" method="post" enctype="multipart/form-data" action="/admin/upload_service_image.php">
<input type="hidden" name="family" value="<?= lbAdminEsc($family) ?>"><input type="hidden" name="node_csrf" value="<?= $csrf ?>">
<input type="hidden" name="token" value="<?= lbAdminEsc($_SESSION['image_upload']) ?>">
<label>Версия<input name="version" required pattern="v[1-9][0-9]{0,6}" placeholder="v<?= (int)substr(array_key_first($versions),1)+1 ?>"></label>
<label>RAW · GPT · <?= in_array($family,['storage','haproxy'],true)?'3':'3,5' ?> ГиБ · Zstandard<input type="file" required accept=".zst" id="image-file"></label>
<label>SHA-256 архива (необязательно)<input name="sha" pattern="[a-fA-F0-9]{64}" autocomplete="off"></label>
<button>Загрузить черновик</button>
</form>
<progress id="image-progress" hidden max="100"></progress> <output role="status" id="image-result"></output>
</details>
<?php foreach (glob(imageStore(false,$family).'/*.pending') ?: [] as $file): ?>
<p role="status"><?= lbAdminEsc(explode('.',basename($file))[0]) ?> · Проверка диска в очереди или выполняется. Обновите статусы через минуту.</p>
<?php endforeach ?>
<?php foreach (glob(imageStore(false,$family).'/*.failed') ?: [] as $file): ?>
<p role="alert"><?= lbAdminEsc(basename($file,'.failed').' · '.file_get_contents($file)) ?></p>
<?php endforeach ?>
<?php foreach (glob(imageStore(false,$family).'/*.draft') ?: [] as $draft):
    $v=imageVersionId(basename($draft,'.draft'));
    $sha=hash_file('sha256',$draft);
?>
<form method="post" class="image-meta">
<input type="hidden" name="family" value="<?= lbAdminEsc($family) ?>"><input type="hidden" name="node_csrf" value="<?= $csrf ?>"><input type="hidden" name="id" value="0">
<input type="hidden" name="sha" value="<?= $sha ?>"><input type="hidden" name="version" value="<?= $v ?>">
<strong>Черновик <?= $v ?></strong><code><?= $sha ?></code>
<button name="action" value="publish" data-ask="Опубликовать <?= $v ?> как тестовую версию? Изменить опубликованный диск нельзя.">Опубликовать</button>
<button class="secondary" name="action" value="discard" data-ask="Удалить черновик <?= $v ?>?">Удалить</button>
</form>
<?php endforeach ?>
<form method="post" id="image-policy">
<input type="hidden" name="family" value="<?= lbAdminEsc($family) ?>"><input type="hidden" name="node_csrf" value="<?= $csrf ?>"><input type="hidden" name="id" value="0">
<input type="hidden" name="action" value="policy">
<input type="hidden" name="revision" value="<?= hash('sha256',json_encode($policy)) ?>">
<div class="ms-versions">
<?php foreach ($policy['states'] as $v=>$state): ?>
<label title="SHA-256 <?= lbAdminEsc($versions[$v]) ?>"><?= lbAdminEsc($engineTitle??"HAProxy") ?> · <?= $v ?>
<select name="states[<?= $v ?>]" data-release="<?= $v ?>">
<?php foreach (IMAGE_STATES as $key=>$label): ?><option value="<?= $key ?>" <?= $key===$state?'selected':'' ?>><?= $label ?></option><?php endforeach ?>
</select></label>
<?php endforeach ?>
</div>
<label title="Только стабильные версии. Существующие ноды сохраняют выбранный образ.">По умолчанию для новых нод
<select name="default" required>
<?php foreach ($policy['states'] as $v=>$state): ?><option value="<?= $v ?>" <?= $v===$policy['default']?'selected':'' ?> <?= $state!=='stable'?'disabled':'' ?>><?= $v ?></option><?php endforeach ?>
</select></label>
<button>Сохранить настройки</button>
</form>
<form method="post" id="fleet-images">
<input type="hidden" name="family" value="<?= lbAdminEsc($family) ?>"><input type="hidden" name="node_csrf" value="<?= $csrf ?>"><input type="hidden" name="id" value="0">
<input type="hidden" name="action" value="fleet">
<label>Опубликованные версии<select name="version">
<?php foreach ($versions as $v=>$hash): ?><option value="<?= $v ?>" <?= $v===$policy['default']?'selected':'' ?> title="SHA-256 <?= lbAdminEsc($hash) ?>"><?= $v ?> · <?= IMAGE_STATES[$policy['states'][$v]] ?></option><?php endforeach ?>
</select></label>
<button data-title="<?= lbAdminEsc($engineTitle??'HAProxy') ?>" data-count="<?= count($hosts) ?>" <?= !$hosts?'disabled':'' ?>>Обновить все ноды</button>
<a href="#image-catalog" id="image-refresh"><i class="fas fa-sync"></i> Обновить статусы</a>
</form>
<script defer src="/js/service-images.js?policy=2"></script>

<h3 id="ms-nodes"><i class="fas fa-server"></i> Шаблоны на нодах <small><?= count($hosts) ?></small></h3>
<?php if(!$hosts): ?><p class="aw-empty">Нет подготовленных нод.</p><?php endif ?>
<?php foreach ($hosts as $host):
    $job=$images[$host['id']]??[];
    $state=$job['state']??'';
    $status=['ready'=>'Установлен','queued'=>'В очереди','running'=>'Установка','error'=>'Ошибка установки'][$state]??'Не проверен';
    $vmid=(int)($family==='storage'?($job['installed_vmid']??0):$host['template_vmid']);
    $current=$vmid && ($job['installed_vmid']??0)!=$vmid?'Вручную':($job['installed']??'—');
?>
<form method="post" class="ms-node">
    <input type="hidden" name="node_csrf" value="<?= $csrf ?>">
    <input type="hidden" name="action" value="image">
    <input type="hidden" name="family" value="<?= lbAdminEsc($family) ?>">
    <input type="hidden" name="id" value="<?= (int)$host['id'] ?>">
    <div><strong><?= lbAdminEsc($host['node_name']) ?></strong>
    <?php if($family==='storage'): ?><small><?= array_intersect(['shares','objects'],nodeFamilies($host))?'В профиле ноды':'Услуги выключены' ?></small><?php endif ?></div>
    <div><?= lbAdminEsc($current) ?><small>VMID <?= $vmid ?: '—' ?></small></div>
    <span class="ms-state" data-state="<?= lbAdminEsc($state) ?>" title="<?= lbAdminEsc($job['changed']??'') ?>"><?= $status ?> <?= lbAdminEsc($job['desired']??'') ?></span>
    <label>Версия<select name="version">
    <?php foreach ($versions as $version=>$hash): ?><option title="SHA-256 <?= lbAdminEsc($hash) ?>" <?= ($job['desired']??$policy['default'])===$version?'selected':'' ?> value="<?= $version ?>"><?= $version ?> · <?= IMAGE_STATES[$policy['states'][$version]] ?></option><?php endforeach ?>
    </select></label>
    <button class="secondary" title="Действующие ВМ сохранят свой образ">Применить версию</button>
</form>
<?php endforeach ?>
