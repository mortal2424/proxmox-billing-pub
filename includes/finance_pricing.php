<?php
declare(strict_types=1);
require_once __DIR__.'/management.php';

function financeOffers(array $report,array $catalog,array|false $rates,float $target): array {
    $offers=[];
    foreach($report['rows'] as $id=>$r) {
        $unit=$r['economics']['unit']??[];
        if(empty($r['active']) || count($unit)!==3) continue;
        $basis=$report['profiles'][$id];
        if(isset($r['observed'])) $basis['resources']=$r['observed'];
        $add=static function(string $key,string $label,string $old,float $cost,int $digits,array $identity)
            use(&$offers,$target,$r,$basis) {
            $step=$digits===2?10000:1;
            $advice=financeAdvice($cost,round((float)$old*1e6),$target,$step,financeFeePercent($basis));
            if(!$advice['gap'] || ($offers[$key]['minimum']??0)>=$advice['minimum']) return;
            $minimum=$advice['minimum'];
            $new=number_format($minimum/1e6,$digits,'.','');
            $node=$r['name'];
            $available=$minimum/$step<=9999999999;
            $offers[$key]=compact('label','old','new','minimum','node','available','identity');
        };
        foreach($catalog as $t) {
            $m=tariffEconomics($unit,$t,$basis);
            if($m['fits']) $add('plan_'.$t['id'],$t['name'].' · #'.$t['id'].' · 720 ч',(string)$t['price'],$m['base'],2,
                [$t['id'],$t['vm_type'],$t['cpu'],$t['ram'],$t['disk']]);
        }
        if($rates) foreach([''=>'ВМ','lxc_'=>'LXC'] as $prefix=>$type) {
            foreach(['cpu'=>'vCPU','ram'=>'МиБ RAM','disk'=>'ГиБ диска'] as $k=>$name) {
                $field='price_per_hour_'.$prefix.$k;
                $add($field,$type.' · '.$name.' / ч',(string)$rates[$field],$unit[$k]/($k==='ram'?1024:1),6,[$rates['id']]);
            }
        }
    }
    return $offers;
}

function financeSelection(array $offers,mixed $keys): array {
    if(!is_array($keys)||!$keys) throw new DomainException('Выберите хотя бы одну позицию.');
    $selected=[];
    foreach($keys as $key) {
        if(!is_string($key)||empty($offers[$key]['available'])) throw new DomainException('Список изменился. Повторите выбор.');
        $selected[$key]=$offers[$key];
    }
    return $selected;
}

function financeReview(PDO $db,string $month,mixed $keys,?array $previous=null): array {
    $lock=$previous===null?'':' FOR UPDATE';
    $today=$db->query('SELECT CURDATE()')->fetchColumn();
    $target=(float)$db->query('SELECT target_margin FROM finance_config WHERE id=1'.$lock)->fetchColumn();
    $catalog=$db->query('SELECT id,name,vm_type,cpu,ram,disk,price FROM tariffs WHERE is_active=1 AND is_custom=0 ORDER BY id'.$lock)->fetchAll(PDO::FETCH_ASSOC);
    $rates=$db->query('SELECT * FROM resource_prices ORDER BY updated_at DESC LIMIT 1'.$lock)->fetch(PDO::FETCH_ASSOC);
    $offers=financeOffers(managementReport($db,$month,$today),$catalog,$rates,$target);
    $items=financeSelection($offers,$keys);
    $review=compact('month','target','items');
    if($previous!==null && $review!==$previous) throw new DomainException('Расчёт изменился. Снова проверьте цены.');
    return $review;
}

function financeApplyPrices(PDO $db,array $previous): void {
    $db->beginTransaction();
    try {
        $review=financeReview($db,$previous['month'],array_keys($previous['items']),$previous);
        foreach($review['items'] as $key=>$item) {
            // Keys are generated exclusively from the server-side catalogue above.
            if(str_starts_with($key,'plan_')) {
                $q=$db->prepare('UPDATE tariffs SET price=? WHERE id=? AND price=? AND is_active=1 AND is_custom=0');
            } else {
                $q=$db->prepare("UPDATE resource_prices SET $key=? WHERE id=? AND $key=?");
            }
            $q->execute([$item['new'],$item['identity'][0],$item['old']]);
            if($q->rowCount()!==1) throw new DomainException('Цены изменились. Повторите проверку.');
        }
        $db->commit();
    } catch(Throwable $e) {
        if($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

function financePricePost(PDO $db,array $input,int $actor): never {
    $month=(string)($input['month']??'');
    $url='/admin/finance.php?tab=plans&month='.rawurlencode($month);
    try {
        if($input['finance_action']==='price_preview') {
            $review=financeReview($db,$month,$input['offers']??[]);
            $token=bin2hex(random_bytes(20));
            $_SESSION['price_preview']=[$token,$actor,time()+600,$review];
            $url.='&review='.$token;
        } else {
            [$token,$owner,$expiry,$review]=$_SESSION['price_preview']??[null,null,0,null];
            unset($_SESSION['price_preview']);
            if(!$token || ($input['token']??null)!==$token || $owner!==$actor || time()>$expiry || $review['month']!==$month)
                throw new DomainException('Подтверждение истекло. Снова выберите позиции.');
            financeApplyPrices($db,$review);
            $_SESSION['price_notice']='Цены обновлены. Позиций — '.count($review['items']).'.';
        }
    } catch(Throwable $e) {
        $_SESSION['price_notice']=$e instanceof DomainException?$e->getMessage():'Не удалось применить расчёт. Проверьте цены.';
    }
    header('Location: '.$url.'#price-review',true,303);
    exit;
}
