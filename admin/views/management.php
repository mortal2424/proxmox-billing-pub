<?php
if (!isset($pdo,$esc)) exit;
$today=$pdo->query('SELECT CURDATE()')->fetchColumn();
$currentMonth=substr($today,0,7);
$month=$_GET['month']??'';
if (!is_string($month) || !preg_match('/^20[0-9]{2}-(0[1-9]|1[012])$/D',$month) || $month>$currentMonth) $month=$currentMonth;
$report=managementReport($pdo,$month,$today);
$tot=$report['totals'];
$money=static fn($n)=>number_format($n/1000000,2,',',' ').' ₽';
$common='<input type="hidden" name="node_csrf" value="'.$esc($_SESSION['node_csrf']).'"><input type="hidden" name="month" value="'.$month.'">';
$nonce=static fn()=>'<input type="hidden" name="request_id" value="'.bin2hex(random_bytes(16)).'">';
$peak=max(1,...array_merge([0],array_column($report['rows'],'revenue'),array_column($report['rows'],'total')));
?>
<style>
.fin .fm-kpi,.fin .fm-pair {display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(min(215px,100%),1fr));margin:12px 0}
.fin .fm-kpi article{padding:16px;background:var(--surface);border:1px solid var(--line);border-radius:12px;overflow-wrap:anywhere}
.fin .fm-kpi strong{display:block;font-size:1.38rem;margin:8px 0;font-variant-numeric:tabular-nums}

.fin details[open]>summary{margin-bottom:12px}
.fin .fm-pair{align-items:start;grid-template-columns:repeat(auto-fit,minmax(min(425px,100%),1fr))}
.fin .fm-pair section{margin:0;padding:6px;min-width:0}
.fin .fm-pair summary{display:flex;align-items:center;gap:10px;list-style:none;border-radius:8px;padding:8px 10px;margin:0;overflow-wrap:anywhere}
.fin .fm-pair summary::-webkit-details-marker{display:none}
.fin .fm-pair summary:hover,.fin .fm-pair details[open]>summary{background:var(--soft)}
.fin .fm-pair summary:focus-visible{outline:2px solid currentColor}
.fin .fm-pair summary::after{content:'';width:7px;height:7px;flex:none;border-right:2px solid;border-bottom:2px solid;transform:rotate(45deg);margin:-4px 5px 0 auto;opacity:.75}
.fin .fm-pair details[open]>summary::after{transform:rotate(225deg);margin-top:4px}
.fin .fm-pair details[open]>summary{margin-bottom:5px}
.fin .fm-pair svg{width:18px;height:18px;padding:7px;box-sizing:content-box;border-radius:9px;background:rgba(60,161,142,.15);color:var(--ok);flex:none;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
.fin .fm-pair details details{border-top:1px solid var(--line);margin:0 6px;padding:4px 0}
.fin .fm-pair details details summary{font-size:.91rem;flex-wrap:wrap;gap:8px}
.fin .fm-pair details details summary::after{margin-left:6px}
.fin .fm-pair details details svg{width:16px;height:16px;padding:0;background:none;color:var(--muted)}
.fin .fm-pair small{font-weight:500;font-size:.8rem;color:var(--muted)}
.fin .fm-pair .fm-spec{margin-left:auto;border-radius:6px;background:var(--soft);padding:4px 8px}
.fin .fm-pair .fm-form{padding:10px}
@media(max-width:540px){.fin .fm-pair .fm-date{display:none}.fin .fm-pair summary{font-size:.87rem;padding:7px 5px}}

.fin .fm-form label{flex:1 1 140px;min-width:0}.fin .fm-form :is(select,input){width:100%;min-width:0;box-sizing:border-box}
.fin .fm-form .wide{flex-basis:100%}
.fin .fm-loss{color:var(--danger)}.fin .fm-gain{color:var(--ok)}
.fin .fm-bars{width:116px;display:grid;gap:4px}.fin .fm-bars span{height:6px;border-radius:6px;background:#39aa91}
.fin .fm-bars span+span{background:#de9850}.fin .fm-table :is(td,th):not(:first-child){text-align:right;font-variant-numeric:tabular-nums}
.fin .fm-period{justify-content:space-between;align-items:center;gap:10px;margin:16px 0}
.fin .fm-period h2{margin:0}.fin .fm-period form{align-items:center}
.fin button.fm-cancel{background:var(--soft);color:var(--danger)}
.fin .fm-muted{color:var(--muted);font-size:.85rem}
</style>
<header class="fm-period"><h2>Управленческий отчёт · <?= $report['days'] ?> дн.</h2>
<form><input type="month" aria-label="Отчётный месяц" name="month" min="2000-01" max="<?=$currentMonth?>" value="<?=$month?>" required><button>Показать</button><button name="report_csv" value="1">Скачать CSV</button></form></header>
<div class="fm-kpi">
<article>Доходы<strong><?=$money($tot['revenue'])?></strong><small>Услуги <?=$money($tot['sales'])?> · прочие <?=$money($tot['income'])?></small></article>
<article>Расходы<strong><?=$money($tot['total'])?></strong><small>Ноды <?=$money($tot['cost'])?> · разовые <?=$money($tot['expense'])?></small></article>
<article><?=$report['missing']?'Предварительный результат':'Результат до налогов'?><strong class="<?=$tot['profit']<0?'fm-loss':'fm-gain'?>"><?=$money($tot['profit'])?></strong><small><?=$report['missing']?'Без расчёта затрат для нод: '.$report['missing']:($tot['revenue']?'Маржа '.number_format(100*$tot['profit']/$tot['revenue'],1,',',' ').'%':'Нет доходов')?></small></article>
<article title="Пополнения и списания бонусов не входят в доходы">Пополнения<strong><?=$money($tot['receipts'])?></strong><small>Списано бонусов <?=$money($tot['bonus'])?></small></article>
</div>
<?php require __DIR__.'/finance-trends.php'; ?>
<div class="fm-pair"><section><details><summary><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M12 4v16M4 12h16"/></svg>Добавить доход или расход</summary>
<form method="post" class="fm-form"><?=$common.$nonce()?>
<label>Операция<select name="finance_action"><option value="expense">Расход</option><option value="income">Прочий доход</option></select></label>
<label>Дата<input type="date" name="booked" min="<?=$month?>-01" max="<?=min($today,date('Y-m-t',strtotime($month.'-01')))?>" value="<?=min($today,date('Y-m-t',strtotime($month.'-01')))?>" required></label>
<label>Сумма, ₽<input type="number" name="amount" min="0.01" max="999999999.99" step="0.01" required></label>
<label>Нода<select name="node"><option value="0">Общее</option>
<?php foreach($report['rows'] as $id=>$r): if(empty($r['active'])) continue; ?><option value="<?=$id?>"><?=$esc($r['name'])?></option><?php endforeach ?></select></label>
<label class="wide">Описание<input name="note" maxlength="180" placeholder="Например, замена блока питания" required></label>
<button>Добавить операцию</button></form></details></section>
<section><details><summary><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M3 7h3m5 0h10M3 17h10m5 0h3"/><circle cx="8.5" cy="7" r="2.5"/><circle cx="15.5" cy="17" r="2.5"/></svg>Себестоимость нод</summary>
<?php
$draftPath=dirname(__DIR__,3).'/finance-estimates.json';
$drafts=is_readable($draftPath)?json_decode(file_get_contents($draftPath),true):[];
foreach($report['rows'] as $id=>$r):
    if(empty($r['active'])) continue;
    $cp=$report['profiles'][$id]??[];
    $draft=$drafts[$id]??null;
    $estimated=!$cp && isset($draft['name'],$draft['watts'],$draft['life']) && $draft['name']===$r['name'];
    if ($estimated) $cp=['watts'=>$draft['watts'],'life'=>$draft['life']];
?>
<details><summary>
<svg aria-hidden="true" viewBox="0 0 24 24"><rect x="2" y="3" width="20" height="7" rx="2"/><rect x="2" y="14" width="20" height="7" rx="2"/><path d="M6 6.5h1M6 17.5h1"/></svg>
<?=$esc($r['name'])?>
<small class="fm-date"><?=$estimated?'Черновик':($cp?'с '.$esc(substr($cp['start'],5,2).'.'.substr($cp['start'],0,4)):'')?></small>
<small class="fm-spec"><?=$cp?($estimated?'≈ ':'').$esc((float)$cp['watts']).' Вт · '.(int)$cp['life'].' мес.':'Настроить'?></small>
</summary>
<form method="post" class="fm-form"><?=$common.$nonce()?>
<input type="hidden" name="finance_action" value="profile"><input type="hidden" name="node" value="<?=$id?>">
<?php foreach(COST_FIELDS as $field=>$label): ?>
<label><?=$label?><input type="number" required name="<?=$field?>" step="<?=$field==='life'?1:'0.01'?>" min="<?=$field==='life'?1:0?>" value="<?=$esc($cp[$field]??($estimated && in_array($field,['kwh','hardware'],true)?'':($field==='life'?36:0)))?>"></label>
<?php endforeach ?>
<label>Ввод в эксплуатацию<input type="month" name="commissioned" max="<?=$month?>" value="<?=$esc($cp['commissioned']??($estimated?'':$month))?>" required></label>
<fieldset class="wide fe-settings" data-node="<?=$id?>">
<legend>Ресурсы и распределение затрат</legend>
<label style="display:flex;align-items:center;margin-bottom:10px" title="По умолчанию используются средние выделения Proxmox. При отсутствии замеров используются заполненные плановые значения."><input style="width:auto" type="checkbox" name="manual_load" value="1" <?=!empty($cp['manual_load'])?'checked':''?>>Использовать план вместо замеров</label>
<button type="button" data-fetch>Подставить из Proxmox</button>
<span role="status"></span>
<div data-stores></div>
<?php foreach(ECON_RESOURCES as $key=>$label): $resource=$cp['resources'][$key]??[]; ?>
<div class="fe-fields">
<label><?=$label?><input name="capacity_<?=$key?>" type="number" min="0" step="<?=$key==='cpu'?1:'0.01'?>" value="<?=$esc($resource['capacity']??'')?>" placeholder="Авто"></label>
<label title="Часть затрат ноды, относимая на этот ресурс">Доля, %<input type="number" name="weight_<?=$key?>" min="0.01" step="0.01" max="100" required value="<?=$esc($resource['weight']??ECON_WEIGHTS[$key])?>"></label>
<label title="Доля ёмкости, которую планируете продавать">План, %<input type="number" name="load_<?=$key?>" min="0.01" step="0.01" max="100" required value="<?=$esc($resource['load']??70)?>"></label>
</div>
<?php endforeach ?>
</fieldset>
<button title="Действует с первого числа выбранного месяца до следующей версии">Сохранить с <?=$month?></button></form></details>
<?php endforeach ?></details></section></div>
<section><h2>Экономика нод</h2>
<small>Зелёный — доходы · оранжевый — расходы · ≈ привязка части списаний по текущему размещению</small>
<table class="fm-table"><thead><tr><th>Нода</th><th>Доходы / расходы</th><th>Доходы</th><th>Энергия</th><th title="Аренда, связь, обслуживание">Постоянные</th><th>Амортизация</th><th>Разовые</th><th title="Расходы за период, включая разовые, делённые на календарные часы">₽ / час</th><th>Всего затрат</th><th>Результат</th></tr></thead><tbody>
<?php foreach($report['rows'] as $id=>$r): ?>
<tr><td><?=$esc($r['name'])?><?=$r['estimated']?' ≈':''?></td>
<td><div class="fm-bars" aria-hidden="true"><span style="width:<?=round(100*$r['revenue']/$peak,2)?>%"></span><span style="width:<?=round(100*$r['total']/$peak,2)?>%"></span></div></td>
<td title="Услуги <?=$money($r['sales'])?> · прочие <?=$money($r['income'])?> · бонусы <?=$money($r['bonus'])?>"><?=$money($r['revenue'])?></td>
<?php foreach(['power','fixed','depreciation'] as $part): ?><td><?=isset($r['parts'])?$money($r['parts'][$part]):'—'?></td><?php endforeach ?>
<td><?=$money($r['expense'])?></td><td><?=isset($r['parts'])?$money($r['total']/($report['days']*24)):'—'?></td><td><?=$money($r['total'])?></td>
<td class="<?=$r['profit']<0?'fm-loss':'fm-gain'?>"><?=$id && !isset($r['parts'])?'Нет расчёта':$money($r['profit'])?></td></tr>
<?php endforeach ?></tbody></table></section>
<?php require __DIR__.'/node-economics.php'; ?>
<section><details><summary>Ручные операции · <?=count($report['events'])?></summary>
<table><tr><th>Дата</th><th>Нода</th><th>Описание</th><th>Сумма</th><th>Администратор</th><th>Действие</th></tr>
<?php foreach($report['events'] as $e): ?><tr><td><?=$esc($e['booked'])?></td><td><?=$esc($report['rows'][$e['node_id']]['name']??'#'.$e['node_id'])?></td>
<td><?=$esc($e['note'])?></td><td><?=$e['kind']==='expense'?'−':'+'?><?=$money(round($e['amount']*1000000))?></td><td>#<?=$e['actor']?></td>
<td><?php if ($e['void_at']): ?>Отменено · #<?=$e['void_actor']?><?php else: ?><form method="post" onsubmit="return confirm('Исключить операцию из отчёта?')"><?=$common?><input type="hidden" name="entry" value="<?=$e['id']?>"><button class="fm-cancel" name="finance_action" value="void">Отменить</button></form><?php endif ?></td></tr><?php endforeach ?></table>
</details></section>
