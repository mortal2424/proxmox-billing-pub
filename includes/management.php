<?php
declare(strict_types=1);

require_once __DIR__.'/node_economics.php';

require_once __DIR__.'/finance_allocations.php';

const COST_FIELDS = [
    'watts'=>'Средняя мощность, Вт','kwh'=>'Цена кВт·ч, ₽','rent'=>'Аренда, ₽/мес.',
    'network'=>'Связь, ₽/мес.','maintenance'=>'Обслуживание, ₽/мес.',
    'hardware'=>'Стоимость оборудования, ₽','life'=>'Амортизация, мес.'
];

function managementNumber($value): string {
    $s=is_string($value)?str_replace(',','.',trim($value)):'';
    if (!preg_match('/^[0-9]{1,9}(?:[.][0-9]{1,2})?$/D',$s)) throw new DomainException('Укажите неотрицательную сумму с точностью до копейки.');
    return $s;
}

function managementPost(PDO $db,array $data,int $actor): never {
    $month=(string)($data['month']??'');
    if (!preg_match('/^20[0-9]{2}-(0[1-9]|1[012])$/D',$month)) { http_response_code(400); exit; }
    try {
        $kind=$data['finance_action'];
        if ($kind==='margin') {
            $target=financeMarginInput($data['target_margin']??null);
            $db->prepare('UPDATE finance_config SET target_margin=? WHERE id=1')->execute([$target]);
        } elseif ($kind==='void') {
            $q=$db->prepare("UPDATE finance_events SET void_actor=?,void_at=NOW() WHERE id=? AND void_at IS NULL AND kind<>'profile' AND DATE_FORMAT(booked,'%Y-%m')=?");
            $q->execute([$actor,(int)$data['entry'],$month]);
            if (!$q->rowCount()) throw new DomainException('Операция уже отменена или не найдена.');
        } else {
            $node=filter_var($data['node']??null,FILTER_VALIDATE_INT);
            $key=$data['request_id']??'';
            if (!in_array($kind,['income','expense','profile'],true) || !is_string($key) || !preg_match('/^[a-f0-9]{32}$/D',$key)
                || $node===false || $node<0 || (!$node && $kind==='profile')) throw new DomainException('Проверьте параметры формы.');
            if ($node && !$db->query("SELECT id FROM proxmox_nodes WHERE id=$node")->fetchColumn()) throw new DomainException('Нода не найдена.');
            $params=null;
            if ($kind==='profile') {
                $values=[];
                foreach(COST_FIELDS as $field=>$label) $values[$field]=managementNumber($data[$field]??null);
                if (!ctype_digit($values['life']) || (int)$values['life']<1 || (int)$values['life']>600
                    || (float)$values['watts']>1000000 || (float)$values['kwh']>10000)
                    throw new DomainException('Проверьте мощность, тариф и срок амортизации от 1 до 600 месяцев.');
                $values['commissioned']=(string)($data['commissioned']??$month);
                if (!preg_match('/^(19|20)[0-9]{2}-(0[1-9]|1[012])$/D',$values['commissioned']) || $values['commissioned']>$month) throw new DomainException('Проверьте месяц ввода оборудования.');
                foreach(['tax','commission','reserve_pct'] as $field) {
                    $values[$field]=managementNumber($data[$field]??($field==='reserve_pct'?'100':'0'));
                }
                if(financeFeePercent($values)>=100 || $values['reserve_pct']>100) throw new DomainException('Сумма налога и комиссии должна быть меньше 100%, резерв — до 100%.');
                $values['resources']=economicsInputs($data);
                $values['manual_load']=isset($data['manual_load']);
                $params=json_encode($values,JSON_THROW_ON_ERROR);
                $date=$month.'-01'; $amount='0'; $note='Параметры ноды';
            } else {
                $amount=managementNumber($data['amount']??null);
                $note=trim((string)($data['note']??''));
                $date=(string)($data['booked']??'');
                if ((float)$amount<=0 || !$note || mb_strlen($note)>180 || !str_starts_with($date,$month.'-')
                    || DateTimeImmutable::createFromFormat('!Y-m-d',$date)?->format('Y-m-d')!==$date
                    || $date>$db->query('SELECT CURDATE()')->fetchColumn()) throw new DomainException('Проверьте дату, сумму и описание операции.');
            }
            $db->prepare('INSERT INTO finance_events(request_id,node_id,booked,kind,amount,note,parameters,actor)
                VALUES(?,?,?,?,?,?,?,?)')->execute([$key,$node,$date,$kind,$amount,$note,$params,$actor]);
        }
        $_SESSION['finance_message']=match($kind) {
            'margin'=>'Целевая маржа сохранена. Цены не изменены.',
            'void'=>'Операция отменена.',
            default=>'Данные сохранены.'
        };
    } catch(Throwable $e) {
        $_SESSION['finance_message']=$e instanceof DomainException?$e->getMessage():'Запись не добавлена. Проверьте, не была ли она сохранена ранее.';
    }
    $dest=match($kind??'') {
        'margin'=>'plans#tariff-margin',
        'profile'=>'cost&node='.(int)($data['node']??0),
        default=>'operations'
    };
    header('Location: /admin/finance.php?month='.$month.'&tab='.$dest,true,303);exit;
}

// All report amounts are in millionths of a ruble, like transactions.amount.
function managementCosts(array $p,string $start,string $period,int $days): array {
    $age=((int)substr($period,0,4)-(int)substr($start,0,4))*12+(int)substr($period,5,2)-(int)substr($start,5,2);
    $fraction=$days/(int)(new DateTimeImmutable($period))->format('t');
    $fixed=($p['rent']+$p['network']+$p['maintenance'])*$fraction;
    $depreciation=$age>=0 && $age<(int)$p['life']?$p['hardware']/$p['life']*$fraction:0;
    return ['power'=>(int)round($p['watts']*24*$days*$p['kwh']*1000),
        'fixed'=>(int)round($fixed*1000000),'depreciation'=>(int)round($depreciation*1000000)];
}

function managementReport(PDO $db,string $month,string $today): array {
    if (!preg_match('/^20[0-9]{2}-(0[1-9]|1[012])$/D',$month) || $month>substr($today,0,7)) throw new DomainException('Проверьте месяц');
    $start=$month.'-01';
    $end=(new DateTimeImmutable($start))->modify('+1 month')->format('Y-m-d');
    $until=min($end,(new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d'));
    $days=(int)(new DateTimeImmutable($start))->diff(new DateTimeImmutable($until))->format('%a');
    $rows=[]; $profiles=[]; $events=[];
    $init=static function(int $id)use(&$rows){
        $rows[$id]??=['name'=>$id?'Нода #'.$id:'Без привязки','sales'=>0,'bonus'=>0,'income'=>0,'expense'=>0,'estimated'=>false,'cost'=>0];
    };
    foreach($db->query('SELECT id,node_name FROM proxmox_nodes ORDER BY node_name') as $n) {
        $init((int)$n['id']); $rows[$n['id']]['name']=$n['node_name']; $rows[$n['id']]['active']=true;
    }
    $q=$db->prepare("SELECT * FROM finance_events WHERE kind='profile' AND booked<=? AND void_at IS NULL ORDER BY booked DESC,id DESC");
    $q->execute([$start]);
    foreach($q as $e) {
        $id=(int)$e['node_id'];
        if (isset($profiles[$id])) continue;
        $p=json_decode($e['parameters'],true,16,JSON_THROW_ON_ERROR);
        $profiles[$id]=$p+['start'=>$e['booked']];
    }
    $q=$db->prepare("SELECT * FROM finance_events WHERE kind<>'profile' AND booked>=? AND booked<? ORDER BY booked DESC,id DESC");
    $q->execute([$start,$until]);
    foreach($q as $e) {
        $events[]=$e;
        if ($e['void_at']) continue;
        $id=(int)$e['node_id']; $init($id);
        $rows[$id][$e['kind']]+=(int)round($e['amount']*1000000);
    }
    $q=$db->prepare("SELECT COALESCE(NULLIF(x.node,0),v.node_id,m.node_id,0) host_id,
        MAX(IF(x.node IS NULL AND COALESCE(v.node_id,m.node_id) IS NOT NULL,1,0)) estimated,
        SUM(IF(x.balance_type='main',x.amount,0))*1000000 sales,
        SUM(IF(x.balance_type='bonus',x.amount,0))*1000000 bonuses
        FROM (SELECT user_id,balance_type,amount,
        JSON_VALUE(IF(JSON_VALID(metadata),metadata,NULL),'$.node_id') node, JSON_VALUE(IF(JSON_VALID(metadata),metadata,NULL),'$.guest_id') guest,
        JSON_VALUE(IF(JSON_VALID(metadata),metadata,NULL),'$.instance') instance_id FROM transactions
        WHERE type='debit' AND created_at>=? AND created_at<?) x
        LEFT JOIN vms v ON v.id=x.guest AND v.user_id=x.user_id
        LEFT JOIN managed_instances m ON m.id=x.instance_id AND m.user_id=x.user_id
        GROUP BY host_id");
    $q->execute([$start,$until]);
    foreach($q as $charge) {
        $id=(int)$charge['host_id']; $init($id);
        $rows[$id]['sales']=(int)$charge['sales']; $rows[$id]['bonus']=(int)$charge['bonuses'];
        $rows[$id]['estimated']=(bool)$charge['estimated'];
    }
    $samples=financeAllocationHistory($db,$start,$until);
    $missing=0;
    foreach($rows as $id=>&$r) {
        if (isset($profiles[$id])) {
            $p=$profiles[$id];
            $r['parts']=managementCosts($p,$p['commissioned'],$start,$days);
            $r['parts']['fees']=(int)round($r['sales']*financeFeePercent($p)/100);
            $r['cost']=array_sum($r['parts']);
            $r['reserve']=financeReserve($p,$start,$days);
        } elseif($id) $missing++;
        $r['revenue']=$r['sales']+$r['income'];
        $r['total']=$r['cost']+$r['expense'];
        $r['profit']=$r['revenue']-$r['total'];
        $model=$profiles[$id]??[];
        $r['source']=empty($model['manual_load'])?'actual':'plan';
        $sample=$samples[$id]??null;
        $r['coverage']=$sample?min(100,100*$sample['commercial_disks']/max(1,$sample['expected'])):0;
        $r['margin']=$r['revenue']>0?100*$r['profit']/$r['revenue']:null;
        if ($r['source']==='actual') {
            $r['observed']=$sample?commercialResources($model,$sample):[];
            if ($model) $model['resources']=$r['observed'];
        }
        // Do not distribute revenue-based charges twice. Apply them to the offer's own price.
        $pricing=$r;
        $pricing['total']+=($r['reserve']??0)-($r['parts']['fees']??0);
        $r['economics']=nodeEconomics($pricing,$model,$days,(int)(new DateTimeImmutable($start))->format('t'));
    }
    unset($r);
    $totals=[];
    foreach(['revenue','total','profit','bonus','sales','income','expense','cost'] as $k) $totals[$k]=array_sum(array_column($rows,$k));
    $q=$db->prepare("SELECT COALESCE(SUM(amount),0)*1000000 FROM payments WHERE status='completed' AND COALESCE(paid_at,created_at)>=? AND COALESCE(paid_at,created_at)<?");
    $q->execute([$start,$until]);
    $totals['receipts']=(int)$q->fetchColumn();
    return compact('days','rows','totals','profiles','missing','events','samples');
}

function managementCsv($out,array $report): void {
    fwrite($out,"\xEF\xBB\xBF");
    fputcsv($out,['Нода','Дни','Привязка','Услуги','Прочие доходы','Бонусы','Энергия','Постоянные','Амортизация','Разовые','Итого затрат','Результат','Профиль затрат','vCPU ₽/ч','ГиБ RAM ₽/ч','ГиБ диска ₽/ч','Поток без амортизации','Прогноз окупаемости мес.','База расчёта','CPU %','RAM %','Диск %','Коммерческие замеры','Покрытие %','Резерв для цены','Налог и комиссия','Маржа ноды %'],';','"','');
    $rub=static fn($n)=>number_format($n/1000000,6,',','');
    foreach($report['rows'] as $id=>$r) {
        $name=$r['name'];
        if (preg_match('/^[[:space:]]*[=+@-]/',$name)) $name="'".$name;
        fputcsv($out,[$name,$report['days'],$r['estimated']?'Оценка':($id?'Записано':'Нет'),
            $rub($r['sales']),$rub($r['income']),$rub($r['bonus']),
            ...array_map(static fn($k)=>isset($r['parts'])?$rub($r['parts'][$k]):'', ['power','fixed','depreciation']),
            $rub($r['expense']),$rub($r['total']),$id&&!isset($r['parts'])?'':$rub($r['profit']),
            isset($r['parts'])?'Есть':'Нет',
            ...array_map(static fn($key)=>isset($r['economics']['unit'][$key])?$rub($r['economics']['unit'][$key]):'',array_keys(ECON_RESOURCES)),
            isset($r['economics']['cash'])?$rub($r['economics']['cash']):'',
            isset($r['economics']['months'])?number_format($r['economics']['months'],2,',',''):'',
            $id?($r['source']==='actual'?'Коммерческая':'План'):'',
            ...array_map(static fn($k)=>isset($r['observed'][$k])?number_format($r['observed'][$k]['load'],2,',',''):'',array_keys(ECON_RESOURCES)),
            $report['samples'][$id]['commercial_samples']??'',round($r['coverage'],2),$rub($r['reserve']??0),$rub($r['parts']['fees']??0),
            isset($r['margin'])?round($r['margin'],2):''],';','"','');
    }
}
