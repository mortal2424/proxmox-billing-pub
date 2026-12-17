<?php
const ZONE_SERVICES=[
 'load_balancer'=>'Балансировщики','database'=>'Управляемые БД',
 'dns'=>'DNS · Designate','secrets'=>'Секреты · Barbican',
 'shares'=>'Файловые ресурсы · Manila','objects'=>'Объектное хранилище · S3 / Swift'
];

function zoneServiceInput(array $input): string
{
    if (($input['zone_services_form']??'')!=='1') throw new DomainException('Обновите форму настроек зоны.');
    return implode(',',array_keys(array_intersect_key(ZONE_SERVICES,(array)($input['services']??[]))));
}

function zoneServiceFields(string $flags): void
{
    $enabled=explode(',',$flags);
    echo '<fieldset style="border:1px solid #899bb455;border-radius:12px;padding:16px;margin:16px 0"><legend>Доступные услуги</legend><input type="hidden" name="zone_services_form" value="1"><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,215px),1fr));gap:16px">';
    foreach(ZONE_SERVICES as $k=>$title){
        $future=!in_array($k,['load_balancer','database','dns','secrets','shares','objects'],true);
        echo '<label style="display:flex;align-items:center;gap:9px;margin:0" title="'.($future?'Настройка на будущее. Сервис ещё не запущен.':'Доступность для новых заказов. Существующие ресурсы сохраняются.').'"><input type="checkbox" style="width:17px;height:17px;accent-color:#327567" name="services['.$k.']" value="1" '.(in_array($k,$enabled,true)?'checked':'').'>'.$title.($future?' · в планах':'').'</label>';
    }
    echo '</div></fieldset>';
}
