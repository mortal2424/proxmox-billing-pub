<?php
if(!isset($report,$esc,$selectedNode)) exit;
$nodeRows=array_filter($report['rows'],static fn($row)=>!empty($row['active']));
if(!$nodeRows){echo '<section>Нет нод</section>';return;}
$selectedNode=isset($nodeRows[$selectedNode])?$selectedNode:array_key_first($nodeRows);
$selected=$nodeRows[$selectedNode];
$sample=$report['samples'][$selectedNode]??[];
$units=$selected['economics']['unit']??[];
?>
<div class="fn-layout">
<section class="fn-list" aria-label="Выбор ноды">
<?php foreach($nodeRows as $key=>$node): ?>
<a href="?tab=cost&amp;month=<?=$month?>&amp;node=<?=(int)$key?>" <?=$key===$selectedNode?'aria-current="page"':''?>>
<i class="fas fa-server" aria-hidden="true"></i><b><?=$esc($node['name'])?></b>
<span class="<?=$node['profit']<0?'fm-loss':'fm-gain'?>"><?=isset($node['parts'])?$money($node['profit']):'—'?></span></a>
<?php endforeach ?>
</section>
<section class="fn-detail">
<header><h2><i class="fas fa-server" aria-hidden="true"></i> <?=$esc($selected['name'])?></h2>
<button type="button" onclick="const d=document.getElementById('node-profile');d.open=!d.open;if(d.open)d.scrollIntoView({block:'nearest'})">Настроить затраты</button></header>
<div class="fn-key"><span>Техническая</span><span>Коммерческая</span>
<small title="Полные коммерческие замеры за период"><?=$sample['commercial_disks']??0?> / <?=$sample['expected']??0?> замеров</small></div>
<?php foreach(['cpu'=>'vCPU','ram'=>'RAM','disk'=>'Диски'] as $k=>$label):
    $max=(float)($sample[$k.'_max']??0);
    $scale=max($max,(float)($sample[$k]??0),(float)($sample['paid_'.$k]??0),1);
    $suffix=$k==='cpu'?'':' ГиБ';
?>
<div class="fn-row"><div><b><?=$label?></b><small><?=$max?round($max,2).$suffix:'—'?></small></div>
<div><?php foreach([''=>'Техническая','paid_'=>'Коммерческая'] as $prefix=>$description):
    $qty=$sample[$prefix.$k]??null;
    $value=$qty!==null&&$max>0?round($qty,2).$suffix.' · '.round(100*$qty/$max,1).'%':'Нет замера';
?>
<div class="fn-bar" title="<?=$description?> · <?=$value?>"><div><i style="width:<?=round(100*($qty??0)/$scale,3)?>%"></i></div><span><?=$value?></span></div>
<?php endforeach ?></div></div>
<?php endforeach ?>
<h3>Себестоимость за час · <?=$selected['source']==='plan'?'план':'по платным ресурсам'?></h3>
<?php if(!$units): ?><p>Нет расчёта. Проверьте профиль затрат и коммерческие выделения.</p><?php endif ?>
<table><tbody><?php foreach(['cpu'=>'1 vCPU','ram'=>'1 ГиБ RAM','disk'=>'1 ГиБ диска'] as $k=>$label): ?>
<tr><td><?=$label?></td><td><?=isset($units[$k])?number_format($units[$k]/1e6,6,',',' ').' ₽':'—'?></td></tr>
<?php endforeach ?></tbody></table>
</section></div>
