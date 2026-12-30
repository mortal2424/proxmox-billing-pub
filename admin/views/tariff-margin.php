<?php
if (!isset($report,$pdo,$catalog,$common,$esc)) exit;
$target=(float)$pdo->query('SELECT target_margin FROM finance_config WHERE id=1')->fetchColumn();
?>
<section id="tariff-margin">
<style>
#tariff-margin{scroll-margin-top:90px}
#tariff-margin .margin-controls{display:flex;align-items:end;gap:10px;flex-wrap:wrap;margin:12px 0}
#tariff-margin .margin-controls input{display:block;max-width:140px;margin-top:5px}
#tariff-margin .fm-loss{font-weight:700}
#tariff-margin .fm-table td small{display:block;white-space:nowrap}
#tariff-margin .fm-table td{white-space:nowrap}
#tariff-margin .margin-alert{border-inline-start:3px solid var(--danger);padding:6px 10px;margin-top:8px}
</style>
<h2>Прибыльность тарифов</h2>
<form class="margin-controls" method="post">
<?=$common?>
<label title="Маржа — доля прибыли в цене. Минимальная цена равна себестоимости, делённой на 1 минус доля маржи.">Целевая маржа, %
<input type="number" min="0" max="99.99" step="0.01" required name="target_margin" value="<?=$esc($target)?>"></label>
<button name="finance_action" value="margin">Сохранить цель</button>
</form>
<p class="fm-muted">Общая цель · <?=number_format($target,2,","," ")?>% · затраты за <?=$esc($month)?> · цены не меняются автоматически</p>
<?php require __DIR__."/price-review.php"; ?>
<?php foreach($report['rows'] as $id=>$r):
    if(!$id) continue;
    $unit=$r['economics']['unit']??[];
    if(count($unit)!==3): ?>
    <p><b><?=$esc($r['name'])?></b> · Без оценки · <?=empty($r['cost'])?'укажите затраты ноды':'нужны платные выделения CPU, RAM и диска'?></p>
    <?php continue; endif;
    $basis=$report['profiles'][$id];
    if(isset($r['observed'])) $basis['resources']=$r['observed'];
    $groups=['Готовые тарифы · 720 часов'=>[], 'Индивидуальные ставки · за час'=>[]];
    foreach($catalog as $offer) {
        $model=tariffEconomics($unit,$offer,$basis);
        $label=$offer['name'];
        if($offer['vm_type']==='lxc') {
            if(!preg_match('/\bLXC$/i',$label)) $label.=' · LXC';
        } else $label.=' · ВМ';
        $spec=(int)$offer['cpu'].' vCPU · '.round($offer['ram']/1024,3).' ГиБ RAM · '.(int)$offer['disk'].' ГиБ диска';
        $groups['Готовые тарифы · 720 часов'][]=$model+compact('label','spec')+['step'=>10000];
    }
    if($rates) foreach([''=>'ВМ','lxc_'=>'LXC'] as $prefix=>$type) {
        foreach(['cpu'=>'vCPU','ram'=>'ГиБ RAM','disk'=>'ГиБ диска'] as $key=>$resource) {
            $step=$key==='ram'?1024:1;
            $price=round((float)$rates['price_per_hour_'.$prefix.$key]*1000000)*$step;
            $base=$unit[$key];
            $cost=$base+$price*financeFeePercent($basis)/100;
            $profit=$price-$cost;
            $groups['Индивидуальные ставки · за час'][]=compact('base','price','cost','profit','step')+[
                'label'=>$type.' · '.$resource,'spec'=>'','fits'=>true,'margin'=>$price>0?100*$profit/$price:null];
        }
    }
    $losses=[];$below=0;
    foreach($groups as $title=>$items) foreach($items as $index=>$item) {
        if(!$item['fits']) continue;
        $advice=financeAdvice($item['base'],$item['price'],$target,$item['step'],financeFeePercent($basis));
        $groups[$title][$index]+=$advice;
        if($advice['status']==='loss') $losses[]=$item['label'];
        if($advice['status']==='below') $below++;
    }
?>
<details class="fe-node">
<summary><?=$esc($r['name'])?> · <?=$r['source']==='actual'?'по платным ресурсам':'план'?>
<?php if($r['source']==='actual' && $r['coverage']<90): ?><small>Предварительно · покрытие <?=number_format($r['coverage'],2,',',' ')?>%</small><?php endif ?>
<span class="<?=$losses?'fm-loss':'fm-muted'?>">Убыточных позиций · <?=count($losses)?> · Ниже цели без убытка · <?=$below?></span></summary>
<?php if($losses): ?><div class="margin-alert">Убыток · <?=$esc(implode(', ',$losses))?></div><?php endif ?>
<?php foreach($groups as $title=>$items): if(!$items)continue;
usort($items,static fn($a,$b)=>($a['fits']? $a['profit']:INF)<=>($b['fits']?$b['profit']:INF)); ?>
<h3><?=$esc($title)?></h3>
<div class="fe-scroll"><table class="fm-table"><thead><tr><th>Позиция</th><th>Цена</th><th>Себестоимость</th><th>Прибыль</th><th>Маржа</th>
<th title="Минимальная цена для целевой маржи на этой ноде с округлением вверх">Цена для цели</th><th>Рекомендация</th></tr></thead><tbody>
<?php foreach($items as $item): $fmt=$item['step']===10000?$money:$hour; ?>
<tr><td><?=$esc($item['label'])?><small><?=$esc($item['spec'])?></small></td><td><?=$fmt($item['price'])?></td>
<?php if(!$item['fits']): ?><td colspan="5">Превышает ёмкость</td><?php else: ?>
<td><?=$fmt($item['cost'])?></td><td class="<?=$item['profit']<0?'fm-loss':'fm-gain'?>"><?=$fmt($item['profit'])?></td>
<td><?=$percent($item['margin'])?></td><?php if($item['minimum']===null): ?><td colspan="2">Цель недостижима с этими ставками</td><?php else: ?>
<td><?=$fmt($item['minimum'])?>
<?php if($item['step']===1024): ?><small><?=$hour($item['minimum']/1024)?> / МиБ</small><?php endif ?></td>
<td class="<?=$item['status']==='loss'?'fm-loss':''?>"><?=$item['status']==='loss'?'Убыток · ':''?><?=$item['gap']>0?'Поднять на '.$fmt($item['gap']):'Оставить'?></td>
<?php endif; endif ?></tr><?php endforeach ?>
</tbody></table></div>
<?php endforeach ?></details>
<?php endforeach ?></section>
