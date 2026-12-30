<?php
declare(strict_types=1);
require_once __DIR__.'/management.php';

function financeSnapshotTariffs(PDO $db,string $slot): void {
    $db->prepare("INSERT INTO finance_tariff_samples(slot,tariff_id,name,vm_type,cpu,ram,disk,price)
        SELECT ?,id,name,vm_type,cpu,ram,disk,price FROM tariffs WHERE is_active=1 AND is_custom=0
        ON DUPLICATE KEY UPDATE name=VALUES(name),vm_type=VALUES(vm_type),cpu=VALUES(cpu),
        ram=VALUES(ram),disk=VALUES(disk),price=VALUES(price)")->execute([$slot]);
}

function financeTrendPeriod(array $args,string $now): array {
    $zone=new DateTimeZone('UTC'); // wall-clock slots from the database
    $clock=new DateTimeImmutable($now,$zone);
    $end=$clock->setTime((int)$clock->format('H'),intdiv((int)$clock->format('i'),15)*15)->modify('+15 minutes');
    $period=$args['period']??'24h';
    if ($period==='custom') {
        $parse=static function($s) use($zone) {
            $date=is_string($s)?DateTimeImmutable::createFromFormat('!Y-m-d',$s,$zone):false;
            if (!$date || $date->format('Y-m-d')!==$s || $s<'2000-01-01') throw new DomainException('Проверьте даты.');
            return $date;
        };
        $start=$parse($args['from']??null);
        $last=$parse($args['to']??null);
        if($last>$clock || $last<$start || $start->diff($last)->days>=366) throw new DomainException('Выберите до 366 дней, не позднее сегодняшнего дня.');
        $end=min($end,$last->modify('+1 day'));
    } elseif ($period==='24h') $start=$end->modify('-24 hours');
    elseif (in_array($period,['7','30','90','365'],true)) {
        $start=$clock->setTime(0,0)->modify('-'.((int)$period-1).' days');
    } else throw new DomainException('Неизвестный период.');
    $duration=$end->getTimestamp()-$start->getTimestamp();
    return [$start,$end,$duration<=86400?900:($duration<=604800?3600:86400)];
}

function financeTrends(PDO $db,array $args): array {
    [$start,$end,$step]=financeTrendPeriod($args,$db->query('SELECT NOW()')->fetchColumn());
    $node=(int)($args['node']??0);
    $tariff=(int)($args['tariff']??0);
    if ($node<1) throw new DomainException('Выберите ноду.');
    $a=$start->format('Y-m-d H:i:s'); $b=$end->format('Y-m-d H:i:s');
    $bucket=match($step){900=>'slot',3600=>"DATE_FORMAT(slot,'%Y-%m-%d %H:00:00')",default=>"DATE_FORMAT(slot,'%Y-%m-%d 00:00:00')"};
    $q=$db->prepare("SELECT $bucket stamp,MAX(slot) last_slot,COUNT(*) samples,COUNT(disk) disk_samples,
        COUNT(paid_cpu) commercial_samples,COUNT(paid_disk) commercial_disks,
        AVG(paid_cpu) paid_cpu,AVG(paid_ram)/1073741824 paid_ram,AVG(paid_disk)/1073741824 paid_disk,
        AVG(paid_guests) paid_guests,AVG(admin_guests) admin_guests,AVG(service_guests) service_guests,AVG(other_guests) other_guests,
        AVG(cpu) cpu,AVG(cpu_max) cpu_max,AVG(ram)/1073741824 ram,AVG(ram_max)/1073741824 ram_max,
        AVG(disk)/1073741824 disk,AVG(disk_max)/1073741824 disk_max
        FROM finance_allocations WHERE node_id=? AND slot>=? AND slot<? GROUP BY stamp");
    $q->execute([$node,$a,$b]);
    $samples=$q->fetchAll(PDO::FETCH_UNIQUE|PDO::FETCH_ASSOC);
    $q=$db->prepare('SELECT slot,cpu,ram,disk,price FROM finance_tariff_samples WHERE tariff_id=? AND slot>=? AND slot<?');
    $q->execute([$tariff,$a,$b]);
    $plans=$q->fetchAll(PDO::FETCH_UNIQUE|PDO::FETCH_ASSOC);
    $q=$db->prepare("SELECT booked,parameters FROM finance_events WHERE node_id=? AND kind='profile' AND void_at IS NULL AND booked<? ORDER BY booked,id");
    $q->execute([$node,$b]);
    $versions=$q->fetchAll(PDO::FETCH_ASSOC);
    $q=$db->prepare("SELECT booked,SUM(amount) FROM finance_events WHERE node_id=? AND kind='expense' AND void_at IS NULL AND booked>=? AND booked<? GROUP BY booked");
    $q->execute([$node,$start->format('Y-m-d'),$b]);
    $expenses=$q->fetchAll(PDO::FETCH_KEY_PAIR);
    $points=[];$profile=[];$i=0;$priced=0;$configured=0;
    for($time=$start;$time<$end;$time=$time->modify("+$step seconds")) {
        $stamp=$time->format('Y-m-d H:i:s');
        $row=['time'=>$stamp];
        $date=substr($stamp,0,10);
        while(isset($versions[$i]) && $versions[$i]['booked']<=$date) {
            $profile=json_decode($versions[$i++]['parameters'],true,16,JSON_THROW_ON_ERROR);
        }
        $s=$samples[$stamp]??null;
        if (!$s) { $points[]=$row;continue; }
        $row['samples']=(int)$s['samples'];
        $row['disk_samples']=(int)$s['disk_samples'];
        $observed=observedResources($profile,$s);
        foreach($observed as $key=>$info) $row[$key]=$info['load'];
        $commercial=commercialResources($profile,$s);
        foreach($commercial as $key=>$info) $row['paid_'.$key]=$info['load'];
        $plan=$plans[$s['last_slot']]??null;
        if ($plan) { $priced++;$row['price']=(float)$plan['price']; }
        if ($profile) {
            $configured++;
            $model=$profile;
            $row['manual']=!empty($profile['manual_load']);
            if (!$row['manual']) $model['resources']=$commercial;
            $parts=managementCosts($profile,$profile['commissioned'],$date,1);
            $total=array_sum($parts)+financeReserve($profile,$date,1)+(int)round(($expenses[$date]??0)*1000000);
            $econ=nodeEconomics(['parts'=>$parts,'profit'=>-$total,'total'=>$total],$model,1,(int)$time->format('t'));
            $units=$econ['unit']??[];
            foreach ($units as $key=>$v) $row[$key.'Cost']=$v/1000000;
            if ($plan && count($units)===3) {
                $projection=tariffEconomics($units,$plan,$model);
                if ($projection['fits']) {
                    $row['cost']=$projection['cost']/1000000;
                    $row['profit']=$projection['profit']/1000000;
                    $row['margin']=$projection['margin'];
                }
            }
        }
        $points[]=$row;
    }
    return compact('points','step','priced','configured');
}
