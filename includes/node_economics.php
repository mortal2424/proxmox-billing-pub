<?php
declare(strict_types=1);

const ECON_RESOURCES=['cpu'=>'vCPU','ram'=>'RAM, ГиБ','disk'=>'Диск, ГиБ'];
const ECON_WEIGHTS=['cpu'=>40,'ram'=>35,'disk'=>25];

function economicsInputs(array $input): array {
    $values=[];
    $total=0;
    $specified=0;
    foreach(ECON_RESOURCES as $key=>$label) {
        $capacity=managementNumber(($input['capacity_'.$key]??'')===''?'0':$input['capacity_'.$key]);
        $weight=managementNumber($input['weight_'.$key]??'');
        $load=managementNumber($input['load_'.$key]??'');
        if ((float)$capacity>0) $specified++;
        if ((float)$load<=0 || (float)$load>100 || (float)$weight<=0 || (float)$weight>100
            || ($key==='cpu' && (float)$capacity!=floor((float)$capacity)))
            throw new DomainException('Укажите целое число vCPU, доли и загрузку больше 0 и до 100%.');
        $total+=(int)round((float)$weight*100);
        $values[$key]=['capacity'=>(float)$capacity,'weight'=>(float)$weight,'load'=>(float)$load];
    }
    if ($total!==10000) throw new DomainException('Сумма долей CPU, RAM и диска должна составлять 100%.');
    if ($specified===0 && !empty($input['manual_load'])) throw new DomainException('Для плана укажите ёмкости.');
    if ($specified===0) return $values;
    if ($specified!==3) throw new DomainException('Для расчёта заполните ёмкость всех трёх ресурсов.');
    return $values;
}

// Monetary quantities use the same millionths of RUB as managementReport.
function nodeEconomics(array $row,array $profile,int $days,int $monthDays): array {
    if (!$profile || $days<1) return [];
    $cash=$row['profit']+$row['parts']['depreciation'];
    $capital=(float)$profile['hardware']*1000000;
    $out=['cash'=>$cash,'capital'=>$capital,
        'months'=>$capital>0 && $cash>0 ? $capital/($cash*$monthDays/$days) : null];
    if (empty($profile['resources']) || $row['total']<=0) return $out;
    foreach($profile['resources'] as $key=>$p) {
        if ($p['load']<=0 || $p['capacity']<=0) continue;
        $out['unit'][$key]=$row['total']*$p['weight']/($p['capacity']*$p['load']*24*$days);
    }
    return $out;
}

function financeFeePercent(array $profile): float {
    return round((float)($profile['tax']??0)+(float)($profile['commission']??0),2);
}

function financeReserve(array $profile,string $date,int $days): int {
    $start=new DateTimeImmutable($profile['commissioned'].'-01');
    $period=new DateTimeImmutable($date);
    if ($period<$start->modify('+'.(int)$profile['life'].' months')) return 0;
    return (int)round($profile['hardware']/$profile['life']*$days/(int)$period->format('t')*10000*($profile['reserve_pct']??100));
}

function tariffEconomics(array $unit,array $tariff,array $profile): array {
    $need=['cpu'=>(float)$tariff['cpu'],'ram'=>$tariff['ram']/1024,'disk'=>(float)$tariff['disk']];
    $cost=0;
    $fits=true;
    foreach($need as $key=>$qty) {
        if ($qty>$profile['resources'][$key]['capacity']) $fits=false;
        $cost+=$unit[$key]*$qty;
    }
    $price=(int)round((float)$tariff['price']*1000000);
    $amount=(int)round($cost*720);
    $base=$amount;
    $amount+=(int)round($price*financeFeePercent($profile)/100);
    $profit=$price-$amount;
    return ['base'=>$base,'price'=>$price,'cost'=>$amount,'profit'=>$profit,
        'margin'=>$price>0?100*$profit/$price:null,'fits'=>$fits];
}

function financeMarginInput(mixed $input): string {
    if (!is_string($input) || !preg_match('/^[0-9]{1,2}([.,][0-9]{1,2})?$/D',trim($input))) {
        throw new DomainException('Укажите маржу от 0 до 99,99 %.');
    }
    return str_replace(',','.',trim($input));
}

// Amounts are in millionths of a ruble. Round up in units accepted by the price editor.
function financeAdvice(float $cost,float $price,float $target,int $step=10000,float $fee=0): array {
    if ($target<0 || $target>=100 || $step<1 || $cost<0) throw new DomainException('Проверьте параметры расчёта.');
    $denominator=10000-(int)round(($target+$fee)*100);
    $loss=$price-$price*$fee/100<$cost;
    if($denominator<=0) return ['minimum'=>null,'gap'=>null,'status'=>$loss?'loss':'below'];
    $minimum=ceil(($cost/$step)*10000/$denominator-1e-10)*$step;
    $gap=max(0,$minimum-$price);
    return ['minimum'=>$minimum,'gap'=>$gap,'status'=>$loss?'loss':($gap>0?'below':'ok')];
}
