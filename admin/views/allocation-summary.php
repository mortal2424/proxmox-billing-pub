<?php if (!isset($report,$esc)) exit; ?>
<section><h2>Выделено в среднем · <?=$esc($month)?></h2>
<div class="fe-scroll"><table class="fm-table">
<thead><tr><th>Нода</th><th>vCPU</th><th>RAM, ГиБ</th><th>Локальные диски, ГиБ</th>
<th title="Успешные замеры / интервалы по 15 минут с начала месяца">Замеры</th><th>Последний замер</th><th>Расчёт</th></tr></thead>
<tbody>
<?php foreach($report['rows'] as $id=>$r): if(!$id)continue;
$sample=$report['samples'][$id]??null;
$metrics=$sample?observedResources($report['profiles'][$id]??[],$sample):[];
?>
<tr><td><?=$esc($r['name'])?></td>
<?php foreach(ECON_RESOURCES as $k=>$label): $metric=$metrics[$k]??null; ?>
<td><?php if($metric): ?>
<span class="<?=$metric['load']>100?'fm-loss':''?>"><?=$percent($metric['load'])?></span>
<small><?=number_format($sample[$k],2,',',' ')?> / <?=number_format($metric['capacity'],2,',',' ')?></small>
<?php if ($k==='disk' && $sample['disk_samples']<$sample['samples']): ?><small> · <?=(int)$sample['disk_samples']?> зам.</small><?php endif ?>
<?php else: ?>—<?php endif ?></td>
<?php endforeach ?>
<td title="Считаются только полученные замеры. Пропуски не равны нулю."><?=$sample?(int)$sample['samples'].' / '.max(1,(int)$sample['expected']):'—'?></td>
<td><?=$sample?$esc($sample['latest']):'Нет данных'?><?=$sample && $month===$currentMonth && $sample['age']>35?' · устарел':''?></td>
<td><?=$r['source']==='actual'?'По замерам':(!empty($report['profiles'][$id]['resources']['cpu']['capacity'])?'План':'—')?></td></tr>
<?php endforeach ?>
</tbody></table></div></section>
