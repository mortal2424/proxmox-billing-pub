<?php
declare(strict_types=1);

const FINANCE_RATES=[
    'cpu'=>'ВМ · vCPU','ram'=>'ВМ · МиБ RAM','disk'=>'ВМ · ГиБ диска',
    'lxc_cpu'=>'LXC · vCPU','lxc_ram'=>'LXC · МиБ RAM','lxc_disk'=>'LXC · ГиБ диска','ipv4'=>'IPv4'
];

function catalogDecimal(mixed $input,int $digits,bool $zero=true): string {
    $s=is_string($input)?str_replace(',','.',trim($input)):'';
    $whole=10-$digits;
    if(!preg_match('/^[0-9]{1,'.$whole.'}(?:[.][0-9]{1,'.$digits.'})?$/D',$s) || (!$zero && (float)$s<=0))
        throw new DomainException('Проверьте цену и число знаков после запятой.');
    return $s;
}

function catalogRamGiB(string $price): string {
    return number_format((float)$price*1024,6,'.','');
}

function catalogRamMiB(mixed $price): string {
    $value=is_string($price)?str_replace(',','.',trim($price)):'';
    if(!preg_match('/^[0-9]{1,8}(?:[.][0-9]{1,6})?$/D',$value))
        throw new DomainException('Проверьте стоимость ГиБ RAM.');
    return catalogDecimal(number_format((float)$value/1024,6,'.',''),6,false);
}

function financeCatalogSave(PDO $db,array $data): void {
    $action=$data['catalog_action']??'';
    $id=filter_var($data['id']??0,FILTER_VALIDATE_INT);
    if($id===false || $id<0) throw new DomainException('Проверьте идентификатор.');
    if($action==='rates') {
        $fields=[];
        foreach(FINANCE_RATES as $suffix=>$label) {
            $key='price_per_hour_'.$suffix;
            $fields[$key]=in_array($suffix,['ram','lxc_ram'],true)
                ? catalogRamMiB($data[$key.'_gib']??null)
                : catalogDecimal($data[$key]??null,6,$suffix==='ipv4');
        }
        $current=$db->query('SELECT * FROM resource_prices ORDER BY updated_at DESC LIMIT 1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC);
        if((int)($current['id']??0)!==$id || ($current && ($data['version']??'')!==hash('sha256',serialize($current))))
            throw new DomainException('Цены изменились. Проверьте актуальные значения.');
        $table='resource_prices';
    } else {
        if(!in_array($action,['save','delete'],true)) throw new DomainException('Неизвестная операция.');
        if($id) {
            $q=$db->prepare('SELECT * FROM tariffs WHERE id=? FOR UPDATE');
            $q->execute([$id]);
            $current=$q->fetch(PDO::FETCH_ASSOC);
            if(!$current || ($data['version']??'')!==hash('sha256',serialize($current))) throw new DomainException('Тариф изменился. Откройте его заново.');
        }
        if($action==='delete') {
            if(!$id) throw new DomainException('Выберите тариф.');
            $q=$db->prepare('SELECT 1 FROM vms WHERE tariff_id=? LIMIT 1 FOR UPDATE');
            $q->execute([$id]);
            if($q->fetchColumn()) throw new DomainException('У тарифа есть ресурсы. Можно снять его с продажи.');
            $db->prepare('DELETE FROM tariffs WHERE id=?')->execute([$id]);
            return;
        }
        $table='tariffs';
        $fields=['name'=>trim($data['name']??''),'vm_type'=>$data['vm_type']??'','os_type'=>($data['os_type']??'linux')?:null];
        if(!$fields['name'] || mb_strlen($fields['name'])>100 || !in_array($fields['vm_type'],['qemu','lxc'],true)
            || !in_array($fields['os_type'],[null,'linux','windows'],true)) throw new DomainException('Проверьте название и тип ресурса.');
        if($id && !$current['os_type'] && $fields['os_type']===null) unset($fields['os_type']);
        foreach(['cpu','ram','disk'] as $key) {
            $fields[$key]=filter_var($data[$key]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
            if(!$fields[$key]) throw new DomainException('Проверьте ресурсы тарифа.');
            $hourly='price_per_hour_'.$key;
            $fields[$hourly]=catalogDecimal($data[$hourly]??'0',4);
        }
        $fields['price']=catalogDecimal($data['price']??null,2,isset($data['is_custom']) || ($id && (float)$current['price']===0.0));
        foreach(['traffic','backups','support','description'] as $key) $fields[$key]=trim($data[$key]??'');
        foreach(['is_active','is_popular','is_custom'] as $key) $fields[$key]=(int)isset($data[$key]);
    }
    $set=implode('=?,',array_keys($fields)).'=?';
    $params=array_values($fields);
    if($id) $params[]=$id;
    $db->prepare($id?"UPDATE $table SET $set WHERE id=?":"INSERT INTO $table SET $set")->execute($params);
}
