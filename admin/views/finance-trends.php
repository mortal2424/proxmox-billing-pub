<?php
if (!isset($report,$pdo,$esc)) exit;
$trendTariffs=$pdo->query("SELECT t.tariff_id,t.name,t.vm_type FROM finance_tariff_samples t
    JOIN (SELECT tariff_id,MAX(slot) stamp FROM finance_tariff_samples GROUP BY tariff_id) last_version
    ON t.tariff_id=last_version.tariff_id AND t.slot=last_version.stamp ORDER BY t.vm_type,t.name")->fetchAll(PDO::FETCH_ASSOC);
?>
<link rel="stylesheet" href="/admin/css/finance-trends.css?v=1">
<section id="fin-trends">
<header><h2>Динамика ноды</h2><small role="status"></small></header>
<form>
<input type="hidden" name="node" value="<?=(int)$selectedNode?>">
<label>Период графиков<select name="period">
<option value="24h" <?=$month===$currentMonth?'selected':''?>>24 часа</option><option value="7">7 дней</option><option value="30">30 дней</option>
<option value="90">90 дней</option><option value="365">Год</option><option value="custom" <?=$month!==$currentMonth?'selected':''?>>Свои даты</option>
</select></label>
<label hidden>С<input type="date" name="from" min="2000-01-01" max="<?=$today?>" value="<?=$month?>-01"></label>
<label hidden>По<input type="date" name="to" min="2000-01-01" max="<?=$today?>" value="<?=min($today,date('Y-m-t',strtotime($month.'-01')))?>"></label>
<label>Готовый тариф<select name="tariff"><?php foreach($trendTariffs as $t): ?>
<option value="<?=(int)$t['tariff_id']?>"><?=$esc($t['name'])?> · <?=$t['vm_type']==='lxc'?'LXC':'ВМ'?> #<?=(int)$t['tariff_id']?></option>
<?php endforeach ?></select></label><button type="submit">Обновить</button>
</form>
<nav aria-label="Показатели ноды">
<button type="button" aria-pressed="true">Техническая</button>
<button type="button" aria-pressed="false">Коммерческая</button>
<button type="button" aria-pressed="false">Себестоимость</button>
<button type="button" aria-pressed="false" title="Прогноз за 720 часов по конфигурации и цене тарифа на конец интервала">Прибыльность</button>
</nav>
<div class="ft-grid"></div>
</section>
<script src="/admin/js/finance-trends.js?v=2" defer></script>
