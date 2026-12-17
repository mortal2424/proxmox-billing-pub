<?php
if (!isset($versions,$hosts,$_SESSION['node_csrf'])) exit;
$family=$family??'haproxy';
$csrf=lbAdminEsc($_SESSION['node_csrf']);
?>
<style>
#image-catalog select{padding:8px;border:1px solid #8796a866;border-radius:8px;background:var(--workspace-surface,var(--card-bg,#fff));color:inherit;min-height:38px}
#image-catalog .secondary{color:inherit;background:transparent;border:1px solid #8796a866}
#image-catalog .image-meta{display:flex;gap:10px;align-items:center;flex-wrap:wrap;padding:8px 0}
#image-catalog code{word-break:break-all;font-size:12px}
#image-catalog button:disabled{opacity:.55;cursor:wait}
#image-catalog progress{accent-color:#327567;width:min(320px,100%)}
</style>
<div class="image-meta" title="После публикации фоновое задание сверяет SHA-256 архива."><i class="fas fa-hard-drive"></i> Хранилище эталонов · <?= imageRepositoryConfigured()?'NAS · hv-img':'Сервер панели' ?></div>
<details><summary style="cursor:pointer;padding:12px 0;font-weight:600">Загрузить новую версию</summary>
<form id="image-upload" method="post" enctype="multipart/form-data" action="/admin/upload_service_image.php">
<input type="hidden" name="family" value="<?= lbAdminEsc($family) ?>"><input type="hidden" name="node_csrf" value="<?= $csrf ?>">
<input type="hidden" name="token" value="<?= lbAdminEsc($_SESSION['image_upload']) ?>">
<label>Версия<input name="version" required pattern="v[1-9][0-9]{0,6}" placeholder="v<?= (int)substr(array_key_first($versions),1)+1 ?>"></label>
<label style="flex-basis:260px">RAW · GPT · <?= in_array($family,['storage','haproxy'],true)?'3':'3,5' ?> ГиБ · Zstandard<input type="file" required accept=".zst" id="image-file"></label>
<label style="flex-basis:220px">SHA-256 архива (необязательно)<input name="sha" pattern="[a-fA-F0-9]{64}" autocomplete="off"></label>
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
<div style="flex:1 1 100%;display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr));gap:12px">
<?php foreach ($policy['states'] as $v=>$state): ?>
<label title="SHA-256 <?= lbAdminEsc($versions[$v]) ?>">HAProxy <?= $v ?>
<select name="states[<?= $v ?>]" data-release="<?= $v ?>">
<?php foreach (IMAGE_STATES as $key=>$label): ?><option value="<?= $key ?>" <?= $key===$state?'selected':'' ?>><?= $label ?></option><?php endforeach ?>
</select></label>
<?php endforeach ?>
</div>
<label title="Только стабильные версии. Существующие ноды сохраняют выбранный образ.">По умолчанию для новых нод
<select name="default" required>
<?php foreach ($policy['states'] as $v=>$state): ?><option value="<?= $v ?>" <?= $v===$policy['default']?'selected':'' ?> <?= $state!=='stable'?'disabled':'' ?>><?= $v ?></option><?php endforeach ?>
</select></label>
<button>Сохранить статусы и выбор</button>
</form>
<form method="post" id="fleet-images">
<input type="hidden" name="family" value="<?= lbAdminEsc($family) ?>"><input type="hidden" name="node_csrf" value="<?= $csrf ?>"><input type="hidden" name="id" value="0">
<input type="hidden" name="action" value="fleet">
<label>Опубликованные версии<select name="version">
<?php foreach ($versions as $v=>$hash): ?><option value="<?= $v ?>" <?= $v===$policy['default']?'selected':'' ?> title="SHA-256 <?= lbAdminEsc($hash) ?>"><?= $v ?> · <?= IMAGE_STATES[$policy['states'][$v]] ?></option><?php endforeach ?>
</select></label>
<button data-title="<?= lbAdminEsc($engineTitle??'HAProxy') ?>" data-count="<?= count($hosts) ?>" <?= !$hosts?'disabled':'' ?>>Обновить шаблон на всех нодах</button>
<a href="#image-catalog" id="image-refresh">Обновить статусы</a>
</form>
<script defer src="/js/service-images.js?policy=2"></script>
