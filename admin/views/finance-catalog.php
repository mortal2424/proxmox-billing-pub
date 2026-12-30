<?php
if(!isset($pdo,$tab,$common,$esc)) exit;
$version=static fn($row)=>hash('sha256',serialize($row));
?>
<style>
.fin .fc-fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(215px,100%),1fr));gap:14px;width:100%}
.fin .fc-fields :is(input,textarea,select){width:100%;min-width:0;box-sizing:border-box}
.fin .fc-fields textarea{background:var(--soft);color:var(--ink);border:1px solid var(--line);border-radius:8px;padding:10px}
.fin .fc-item{border-top:1px solid var(--line);padding:12px 0}
.fin .fc-item summary{display:grid;grid-template-columns:1fr 1.4fr 1fr auto;gap:12px;align-items:center;margin:0;font-size:.9rem}
.fin .fc-item summary:after{content:'⌄';font-size:1.2rem}
.fin .fc-item[open] summary:after{transform:rotate(180deg)}
.fin .fc-item summary:hover{color:var(--accent)}
.fin .fc-item summary b{overflow-wrap:anywhere}
.fin .fc-item small{display:block;font-weight:400}
.fin .fc-item label.fc-flag{display:flex;align-items:center}
@media(max-width:700px){.fin .fc-item summary{grid-template-columns:1fr 1fr}.fin .fc-item summary:after{text-align:right}}
</style>
<?php if($tab==='prices'):
$row=$pdo->query("SELECT * FROM resource_prices ORDER BY updated_at DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC); ?>
<section><h2>Базовые цены · ₽ за час</h2>
<form method="post"><?=$common?>
<input type="hidden" name="id" value="<?=(int)($row['id']??0)?>">
<input type="hidden" name="version" value="<?=$version($row)?>">
<?php foreach(['Виртуальные машины'=>['cpu','ram','disk'],'Контейнеры'=>['lxc_cpu','lxc_ram','lxc_disk'],'Сеть'=>['ipv4']] as $heading=>$keys): ?>
<div style="width:100%"><h3><?=$heading?></h3><div class="fc-fields">
<?php foreach($keys as $key): $field='price_per_hour_'.$key; ?>
<?php if(in_array($key,['ram','lxc_ram'],true)): ?>
<label>RAM, ₽ за ГиБ·ч<input required type="number" min="0.001024" max="10239999.998976" step="0.000001" name="<?=$field?>_gib" value="<?=isset($row[$field])?catalogRamGiB($row[$field]):''?>" title="Шаг цены 0,001024 ₽ за ГиБ"><output hidden></output></label>
<?php else: ?>
<label><?=$esc(FINANCE_RATES[$key])?><input required type="number" min="<?=$key==='ipv4'?0:'0.000001'?>" max="9999.999999" step="0.000001" name="<?=$field?>" value="<?=$esc($row[$field]??'')?>"></label>
<?php endif ?>
<?php endforeach ?></div></div>
<?php endforeach ?>
<script>
document.querySelectorAll('.fin input[name$="_gib"]').forEach(input => {
    const hint = input.nextElementSibling;
    input.addEventListener('input', () => {
        const price = input.valueAsNumber;
        const actual = Math.round(price * 1000000 / 1024) * 1024 / 1000000;
        hint.hidden = !input.validity.valid || actual === price;
        hint.textContent = 'После округления ' + actual.toFixed(6).replace('.', ',') + ' ₽ за ГиБ·ч';
    });
});
</script>
<button name="catalog_action" value="rates">Сохранить базовые цены</button>
</form></section>
<?php else: ?>
<section><h2>Тарифы ВМ и контейнеров</h2>
<?php $rows=$pdo->query('SELECT * FROM tariffs ORDER BY is_active DESC,price,id')->fetchAll(PDO::FETCH_ASSOC);
array_unshift($rows,[]);
foreach($rows as $row): $id=(int)($row['id']??0); ?>
<details class="fc-item"><summary>
<?php if($id): ?><b><?=$esc($row['name'])?><small>#<?=$id?> · <?=$row['vm_type']==='lxc'?'LXC':'ВМ'?> · <?=$row['is_active']?'Активен':'Снят с продажи'?></small></b>
<span><?=(int)$row['cpu']?> vCPU · <?=round($row['ram']/1024,3)?> ГиБ · <?=(int)$row['disk']?> ГиБ</span>
<span><?=$row['is_custom']?'Почасовой':$esc($row['price']).' ₽ / мес.'?></span>
<?php else: ?><b>＋ Добавить тариф</b><span></span><span></span><?php endif ?>
</summary>
<form method="post"><?=$common?>
<input type="hidden" name="id" value="<?=$id?>"><input type="hidden" name="version" value="<?=$version($row)?>">
<div class="fc-fields">
<label>Название<input name="name" maxlength="100" required value="<?=$esc($row['name']??'')?>"></label>
<?php foreach(['vm_type'=>['qemu'=>'ВМ','lxc'=>'LXC'],'os_type'=>((($row['os_type']??'')==='' && $id?[''=>'Как в текущем тарифе']:[])+['linux'=>'Linux','windows'=>'Windows'])] as $field=>$options): ?>
<label><?=$field==='vm_type'?'Ресурс':'ОС'?><select name="<?=$field?>"><?php foreach($options as $key=>$caption): ?>
<option value="<?=$key?>" <?=($row[$field]??'')===$key?'selected':''?>><?=$caption?></option><?php endforeach ?></select></label>
<?php endforeach ?>
<?php foreach(['cpu'=>'vCPU','ram'=>'RAM, МиБ','disk'=>'Диск, ГиБ','price'=>'Цена за месяц, ₽'] as $key=>$caption): ?>
<label><?=$caption?><input required type="number" min="<?=$key==='price'?0:1?>" step="<?=$key==='price'?'0.01':1?>" name="<?=$key?>" value="<?=$esc($row[$key]??'')?>"></label>
<?php endforeach ?>
<?php foreach(['traffic'=>'Трафик','backups'=>'Резервные копии','support'=>'Поддержка'] as $key=>$caption): ?>
<label><?=$caption?><input maxlength="50" name="<?=$key?>" value="<?=$esc($row[$key]??'')?>"></label>
<?php endforeach ?>
<label>Описание<textarea name="description"><?=$esc($row['description']??'')?></textarea></label>
</div>
<?php foreach(['is_active'=>'Активен','is_popular'=>'Популярный','is_custom'=>'Почасовая оплата'] as $key=>$caption): ?>
<label class="fc-flag"><input type="checkbox" name="<?=$key?>" <?=($row[$key]??($key==='is_active'))?'checked':''?>><?=$caption?></label>
<?php endforeach ?>
<div class="fc-fields" title="Индивидуальные конфигурации в расчётном задании используют общие базовые цены">
<?php foreach(['cpu','ram','disk'] as $key): $field='price_per_hour_'.$key; ?>
<label><?=$esc(FINANCE_RATES[($row['vm_type']??'')==='lxc'?'lxc_'.$key:$key])?>, ₽/ч<input type="number" min="0" step="0.0001" name="<?=$field?>" value="<?=$esc($row[$field]??0)?>"></label>
<?php endforeach ?></div>
<button name="catalog_action" value="save"><?=$id?'Сохранить изменения':'Создать тариф'?></button>
<?php if($id): ?><button name="catalog_action" value="delete" class="fm-cancel" formnovalidate onclick="return confirm('Удалить тариф #<?=$id?>?')">Удалить</button><?php endif ?>
</form></details>
<?php endforeach ?></section>
<?php endif ?>
