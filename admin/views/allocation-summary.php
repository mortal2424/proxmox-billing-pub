<?php if (!isset($report,$esc)) exit; ?>
<section id="fo-nodes"><header><h2>Загрузка нод</h2>
<small>Техническая / коммерческая · среднее за месяц</small>
<input type="search" placeholder="Поиск по нодам" aria-label="Поиск по нодам" hidden></header>
<?php foreach($report['rows'] as $id=>$r): if(!$id)continue;
$s=$report['samples'][$id]??[]; ?>
<details data-node="<?=$esc($r['name'])?>"><summary><b><?=$esc($r['name'])?></b>
<?php foreach(['cpu'=>'CPU','ram'=>'RAM','disk'=>'Диск'] as $key=>$caption):
$capacity=$s[$key.'_max']??0;
$load=static fn($field)=>isset($s[$field]) && $capacity>0?$percent(100*$s[$field]/$capacity):'—'; ?>
<span><small><?=$caption?></small> <?=$load($key)?> / <em><?=$load('paid_'.$key)?></em></span>
<?php endforeach ?>
<small><?=empty($s['samples'])?'Нет данных':(($s['age']>35 && $month===$currentMonth)?'Устарело':'Покрытие '.$percent($r['coverage']))?></small></summary>
<div class="fe-scroll"><table class="fm-table">
<thead><tr><th>Нода</th><th>Среднее за период</th><th>vCPU</th><th>RAM, ГиБ</th><th>Локальные диски, ГиБ</th>
<th>Замеры</th><th>Покрытие</th></tr></thead><tbody>
<?php
foreach([''=>'Техническая','paid_'=>'Коммерческая'] as $prefix=>$label):
$count=(int)($s[$prefix?'commercial_samples':'samples']??0);
$full=(int)($s[$prefix?'commercial_disks':'disk_samples']??0);
$expected=max(1,(int)($s['expected']??1));
$coverage=min(100,100*$full/$expected);
?>
<tr><td><?=$prefix?'':$esc($r['name'])?></td><td><?=$label?></td>
<?php foreach(ECON_WEIGHTS as $k=>$weight):
$qty=$s[$prefix.$k]??null; $max=$s[$k.'_max']??0; ?>
<td><?php if($qty!==null && $max>0): ?>
<strong class="<?=$qty>$max?'fm-loss':''?>"><?=number_format($qty,2,',',' ')?></strong> <small>/ <?=number_format($max,2,',',' ')?> · <?=$percent(100*$qty/$max)?></small>
<?php else: ?>—<?php endif ?></td>
<?php endforeach ?>
<td title="Последний технический замер <?=$esc($s['latest']??'—')?>"><?=$count?> / <?=$expected?></td>
<td title="Доля интервалов с полными замерами, включая диск" class="<?=$coverage<90?'fm-loss':''?>"><?=number_format($coverage,2,',',' ')?>%<?=$count && $s['age']>35 && $month===$currentMonth?' · устарело':''?></td></tr>
<?php endforeach ?>
<?php if($count): ?><tr><td colspan="7" class="fm-muted">В среднем за замер ·
<?php foreach(['paid_guests'=>'Тарифицируемые','admin_guests'=>'Административные','service_guests'=>'Служебные','other_guests'=>'Прочие и вне биллинга'] as $field=>$label): ?>
<?=$label?> <?=round($s[$field],2)?> &nbsp;
<?php endforeach ?></td></tr><?php endif ?>
</tbody></table></div></details>
<?php endforeach ?>
<footer hidden><button type="button">Назад</button><span aria-live="polite"></span><button type="button">Далее</button></footer></section>
<script src="/admin/js/finance-nodes.js?v=1" defer></script>
