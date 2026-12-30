<?php
if (!isset($report,$pdo,$esc)) exit;
$days=$report['days'];
$priorStart=(new DateTimeImmutable($month.'-01'))->modify('-1 month');
$priorMonth=$priorStart->format('Y-m');
$priorDays=$month===$currentMonth?min($days,(int)$priorStart->format('t')):(int)$priorStart->format('t');
$prior=$priorMonth<'2000-01'?null:managementReport($pdo,$priorMonth,$priorMonth.'-'.sprintf('%02d',$priorDays));
$months=['январь','февраль','март','апрель','май','июнь','июль','август','сентябрь','октябрь','ноябрь','декабрь'];
$periodLabel=$months[(int)substr($month,5)-1].' '.substr($month,0,4);
$daily=array_fill(1,$days,0);
$expenses=$daily;
$until=(new DateTimeImmutable($month.'-01'))->modify("+$days days")->format('Y-m-d');
$query=$pdo->prepare("SELECT DAY(created_at) d,SUM(amount)*1000000 amount FROM transactions WHERE type='debit' AND balance_type='main' AND created_at>=? AND created_at<? GROUP BY DAY(created_at)");
$query->execute([$month.'-01',$until]);
foreach($query as $charge) $daily[$charge['d']]=(float)$charge['amount'];
foreach($report['events'] as $event){
    if($event['void_at']) continue;
    $day=(int)substr($event['booked'],8,2);
    if($event['kind']==='income') $daily[$day]+=$event['amount']*1000000;
    else $expenses[$day]+=$event['amount']*1000000;
}
$distribution=['Амортизация'=>0,'Электроэнергия'=>0,'Постоянные'=>0,'Налоги и комиссии'=>0,'Разовые'=>$tot['expense']];
$rank=[];
$alerts=['Нет профиля затрат'=>[],'Нет платных ВМ и контейнеров'=>[],'Покрытие замеров ниже 90%'=>[],'Убыточные ноды'=>[]];
foreach($report['rows'] as $id=>$row){
    if(!$id) continue;
    foreach(['depreciation','power','fixed','fees'] as $i=>$part) $distribution[array_keys($distribution)[$i]]+=$row['parts'][$part]??0;
    if(!isset($row['parts'])) $alerts['Нет профиля затрат'][]=$row['name'];
    else {
        $rank[$id]=$row;
        if($row['profit']<0) $alerts['Убыточные ноды'][]=$row['name'];
    }
    if($row['coverage']<90) $alerts['Покрытие замеров ниже 90%'][]=$row['name'];
    if(!empty($report['samples'][$id]['commercial_samples']) && (float)($report['samples'][$id]['paid_guests']??-1)===0.0) $alerts['Нет платных ВМ и контейнеров'][]=$row['name'];
}
uasort($rank,fn($a,$b)=>$a['profit']<=>$b['profit']);
$maxResult=max([1,...array_map('abs',array_column($rank,'profit'))]);
foreach($expenses as &$value) $value+=$tot['cost']/$days;
unset($value);
$top=max(1000000,max($expenses),max($daily));
$unit=10**floor(log10($top/4));
$top=4*ceil($top/4/$unit)*$unit;
$colors=['#149c80','#4187e0','#9572dc','#d89029','#da5864'];
$offset=0;$stops=[];
foreach(array_values($distribution) as $i=>$amount){
    $end=$offset+100*$amount/max(1,$tot['total']);
    if($amount) $stops[]=$colors[$i]." ".$offset."% ".$end."%";
    $offset=$end;
}
$series=[$daily,$expenses,array_map(fn($a,$b)=>$a-$b,$daily,$expenses)];
$points=static function($values,$low,$high)use($days){
    $coords=[];
    if($days===1)$values[]=reset($values);
    foreach(array_values($values) as $i=>$v) $coords[]=round(600*$i/max(1,$days-1),2).','.round(154-148*($v-$low)/max(1,$high-$low),2);
    return implode(' ',$coords);
};
?>
<div class="fo-grid">
<section class="fo-main"><h2 title="Расчётные затраты нод распределены равномерно по дням. Разовые расходы учтены на дату операции."><i class="fas fa-chart-column"></i> Динамика доходов и расходов</h2>
<small>Ежедневные значения за <?=$periodLabel?></small>
<div class="fo-plot">
<div><?php foreach([1,.75,.5,.25,0] as $tick): ?><small><?=number_format($top*$tick/1000000,$top<10000000?2:0,',',' ')?> ₽</small><?php endforeach ?></div>
<svg viewBox="0 0 600 160" preserveAspectRatio="none" role="img" aria-label="Доходы и расходы по дням">
<?php foreach([0,1] as $i): $color=$i?'#ec6266':'#12a580';$path=$points($series[$i],0,$top); ?>
<defs><linearGradient id="area<?=$i?>" x2="0" y2="1"><stop stop-color="<?=$color?>" stop-opacity=".25"/><stop offset="100%" stop-color="<?=$color?>" stop-opacity=".02"/></linearGradient></defs>
<polygon points="0,154 <?=$path?> 600,154" fill="url(#area<?=$i?>)"/>
<polyline points="<?=$path?>" fill="none" stroke="<?=$color?>" stroke-width="2.5" vector-effect="non-scaling-stroke"/>
<?php foreach(explode(' ',$path) as $xy): [$cx,$cy]=explode(',',$xy); ?>
<circle cx="<?=$cx?>" cy="<?=$cy?>" r="2.6" fill="var(--surface)" stroke="<?=$color?>" stroke-width="1.8"/>
<?php endforeach ?>
<?php endforeach ?>
<?php foreach($daily as $day=>$amount): $step=600/max(1,$days-1); ?>
<rect x="<?=max(0,($day-1.5)*$step)?>" width="<?=$days===1?600:($day===1 || $day===$days?$step/2:$step)?>" height="160" fill="transparent"><title><?=$day?>.<?=substr($month,5)?> · Доходы <?=$money($amount)?> · Расходы <?=$money($expenses[$day])?></title></rect>
<?php endforeach ?></svg></div>
<div class="fo-axis"><?php for($i=0;$i<=min(6,$days-1);$i++): ?><small><?=sprintf('%02d',1+round($i*($days-1)/min(6,max(1,$days-1))))?>.<?=substr($month,5)?></small><?php endfor ?></div>
<div class="fo-legend"><span>Доходы　<b><?=$money($tot['revenue'])?></b></span><span>Расходы　<b><?=$money($tot['total'])?></b></span></div></section>
<section class="fo-main"><h2><i class="fas fa-chart-pie"></i> Структура расходов</h2><small>Распределение за <?=$periodLabel?></small><div class="fo-split">
<div class="fo-ring" style="background:<?=$stops?'conic-gradient('.implode(',',$stops).')':'var(--soft)'?>"><b><?=$money($tot['total'])?></b></div>
<div><?php foreach(array_keys($distribution) as $i=>$label): $amount=$distribution[$label]; if(!$amount)continue; ?>
<p><i style="background:<?=$colors[$i]?>"></i><?=$label?><br><b><?=$money($amount)?></b> <small><?=$percent(100*$amount/$tot['total'])?></small></p>
<?php endforeach; if(!$stops) echo 'Нет расходов'; ?></div></div></section>
<section><h2>Результат по нодам</h2>
<?php foreach(array_slice($rank,0,5,true) as $id=>$row): ?>
<a class="fo-rank" href="?tab=cost&amp;node=<?=$id?>&amp;month=<?=$month?>"><?=$esc($row['name'])?><span><i style="width:<?=100*abs($row['profit'])/$maxResult?>%;background:<?=$row['profit']<0?'#e76569':'#149c80'?>"></i></span><b class="<?=$row['profit']<0?'fm-loss':'fm-gain'?>"><?=$money($row['profit'])?></b></a>
<?php endforeach; if(!$rank) echo 'Нет расчётов'; if(count($rank)>5) echo '<small>Пять нод с наименьшим результатом</small>'; ?></section>
<section><h2>Требуют внимания</h2>
<?php foreach(array_filter($alerts) as $label=>$names): ?>
<a class="fo-alert" href="?tab=<?=$label==='Убыточные ноды'?'plans':'cost'?>&amp;month=<?=$month?>" title="<?=$esc(implode(', ',$names))?>"><?=$label?><b><?=count($names)?>　›</b></a>
<?php endforeach; if(!array_filter($alerts))echo 'Предупреждений нет'; ?></section>
</div>
