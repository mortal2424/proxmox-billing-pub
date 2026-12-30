<?php
if (!isset($report,$pdo,$esc)) exit;
$catalog=$pdo->query("SELECT id,name,vm_type,cpu,ram,disk,price FROM tariffs WHERE is_active=1 AND is_custom=0 ORDER BY vm_type,price,id")->fetchAll(PDO::FETCH_ASSOC);
$rates=$pdo->query('SELECT * FROM resource_prices ORDER BY updated_at DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
$hour=static fn($n)=>number_format($n/1000000,6,',',' ').' ₽';
$percent=static fn($n)=>$n===null?'—':number_format($n,1,',',' ').'%';
?>
<style>
.fin .fe-settings{min-width:0;max-width:100%;padding:12px;box-sizing:border-box;border:1px solid var(--line);border-radius:10px}
.fin .fe-fields{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-top:10px}
.fin .fe-settings [role=status]{font-size:.85rem;color:var(--muted)}
.fin .fe-settings [data-stores]{display:flex;flex-wrap:wrap;gap:5px;margin-top:8px}
.fin .fe-settings [data-stores] button{background:var(--soft);color:var(--ink);font-size:.8rem;overflow-wrap:anywhere}
.fin .fe-node{border-top:1px solid var(--line);padding:12px 0}
.fin .fe-node summary{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:0}
.fin .fe-node summary::before{content:'▸'}.fin .fe-node[open] summary::before{content:'▾'}
.fin .fe-node summary span{margin-left:auto;font-size:.85rem}
.fin .fe-scroll{overflow:auto}
@media(max-width:620px){.fin .fe-fields{grid-template-columns:1fr 1fr}.fin .fe-fields label:first-child{grid-column:1/-1}}
</style>
<script defer src="/admin/js/node-economics.js?v=1"></script>
<?php if($tab==='cost'): ?>
<section><h2>Себестоимость единицы в час и окупаемость</h2>
<div class="fe-scroll"><table class="fm-table"><thead><tr><th>Нода</th><th>1 vCPU</th><th>1 ГиБ RAM</th><th>1 ГиБ диска</th>
<th>Оборудование</th><th title="Доходы ноды минус её расходы без амортизации за выбранный период">До амортизации</th>
<th title="Стоимость оборудования / результат до амортизации, приведённый к полному месяцу. Прогноз с начала эксплуатации.">Прогноз окупаемости</th></tr></thead><tbody>
<?php foreach($report['rows'] as $id=>$r): if(!$id)continue; $econ=$r['economics']; ?>
<tr><td><?=$esc($r['name'])?><?=$r['estimated']?' ≈':''?></td>
<?php if (!$econ): ?><td colspan="6">Заполните настройки ноды</td>
<?php else: ?>
<?php if (isset($econ['unit'])): foreach(ECON_RESOURCES as $k=>$name):
if (!isset($econ['unit'][$k])) { echo '<td>—</td>';continue; }
$u=$econ['unit'][$k]; $p=$r['observed'][$k]??$report['profiles'][$id]['resources'][$k]; ?>
<td title="Ёмкость <?=$esc($p['capacity'])?> · доля <?=$esc($p['weight'])?>% · загрузка <?=$esc($p['load'])?>%"><?=$hour($u)?></td>
<?php endforeach; else: ?><td colspan="3"><?=$r['total']?($r['source']==='actual'?'Нет коммерческих выделений':'Укажите ёмкости'):'Укажите затраты'?></td><?php endif ?>
<td><?=$money($econ['capital'])?></td><td><?=$money($econ['cash'])?></td>
<td><?=$econ['months']!==null?number_format($econ['months'],1,',',' ').' мес.':($econ['capital']>0?'Нет окупаемости':'Нет стоимости')?></td>
<?php endif ?></tr><?php endforeach ?></tbody></table></div></section>
<?php else: require __DIR__.'/tariff-margin.php'; endif ?>
