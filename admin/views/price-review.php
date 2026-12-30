<?php
if(!isset($target,$report,$catalog,$common,$esc)) exit;
require_once __DIR__.'/../../includes/finance_pricing.php';
$offers=financeOffers($report,$catalog,$rates,$target);
[$token,$owner,$expiry,$review]=$_SESSION['price_preview']??[null,null,0,null];
$confirm=$token && ($_GET['review']??null)===$token && $owner===(int)($_SESSION['user']['id']??0)
    && $expiry>=time() && $review['month']===$month;
$choices=$confirm?$review['items']:$offers;
?>
<div id="price-review" style="scroll-margin-top:90px;margin:14px 0">
<?php if(isset($_SESSION['price_notice'])): ?><p role="status"><?=$esc($_SESSION['price_notice'])?></p><?php unset($_SESSION['price_notice']); endif ?>
<?php if(isset($_GET['review'])&&!$confirm): ?><p>Предпросмотр устарел. Повторите выбор.</p><?php endif ?>
<?php if($choices): ?>
<?php if(!$confirm && !isset($_GET['review']) && !isset($_GET['choose'])): ?>
<form method="get" action="#price-review"><input type="hidden" name="tab" value="plans"><input type="hidden" name="month" value="<?=$esc($month)?>">
<button name="choose" value="1">Применить рекомендуемые цены</button></form>
<?php else: ?>
<h3><?=$confirm?'Проверьте изменения':'Выберите позиции'?> · <?=count($choices)?></h3>
<p>Расчёт за <?=$esc($month)?> · цель <?=$esc($confirm?$review['target']:$target)?>% · максимальная рекомендация по нодам с расчётом</p>
<?php foreach($report['rows'] as $pr) if($pr['source']==='actual' && !empty($pr['economics']['unit']) && $pr['coverage']<90): ?>
<p class="margin-alert">Покрытие коммерческих замеров ниже 90%. Рекомендации предварительные.</p>
<?php break; endif ?>
<form method="post" style="display:block">
<?=$common?>
<div class="fe-scroll"><table class="fm-table"><thead><tr><th>Позиция</th><th>Нода</th><th>Старая цена</th><th>Новая цена</th></tr></thead>
<tbody><?php foreach($choices as $key=>$choice): ?>
<tr><td><label style="display:inline-flex;align-items:center;gap:8px">
<?php if(!$confirm): ?><input style="width:17px;height:17px;flex:none" type="checkbox" name="offers[]" value="<?=$esc($key)?>" <?=$choice['available']?'':'disabled'?>><?php endif ?>
<?=$esc($choice['label'])?></label></td>
<td><?=$esc($choice['node'])?></td><td><?=$esc(str_replace('.',',',$choice['old']))?> ₽</td>
<td><strong><?=$choice['available']?$esc(str_replace('.',',',$choice['new'])).' ₽':'Выше лимита'?></strong></td></tr>
<?php endforeach ?></tbody></table></div>
<p>Цены общие для всех нод. Изменения повлияют на следующие списания, в том числе за действующие ресурсы.</p>
<div class="margin-controls">
<?php if($confirm): ?>
<input type="hidden" name="token" value="<?=$esc($token)?>">
<button name="finance_action" value="price_apply">Подтвердить и применить · <?=count($choices)?></button>
<a href="?month=<?=$esc($month)?>&amp;choose=1#price-review">Вернуться к выбору</a>
<?php else: ?>
<button name="finance_action" value="price_preview">Проверить выбранные цены</button>
<?php endif ?>
</div>
</form>
<?php endif ?>
<?php else: ?><p class="fm-muted">Нет доступных рекомендаций по повышению цен.</p><?php endif ?>
</div>
