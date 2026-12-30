<?php
if(!isset($personal,$business,$esc)) exit;
$sbpFields=['sbp_recipient'=>'Получатель СБП','sbp_bank'=>'Банк СБП','sbp_phone'=>'Телефон','sbp_url'=>'Платёжная ссылка банка (HTTPS)'];
?>
<style>
.fin .fn-details{flex:1 1 100%;min-width:0;padding:14px;margin:0;border-radius:10px;border:1px solid var(--line)}
.fin .fn-details legend{font-weight:700;padding:0 6px}
.fin .fn-details[hidden]{display:none}
.fin .fn-details input{width:100%}
.fin .fn-invoice{display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin-top:14px}
.fin .fn-invoice a{font-weight:600}
</style>
<?php foreach(['personal'=>$personal,'business'=>$business] as $scope=>$settings):
$isPersonal=$scope==='personal'; ?>
<fieldset class="fn-details" id="<?=$isPersonal?'fn-sbp':'fn-business'?>" hidden>
<legend><?=$isPersonal?'СБП для физлица':'СБП для ИП и организации'?></legend>
<div class="fn-personal">
<?php foreach($sbpFields as $field=>$caption): ?>
<label><?=$caption?><input name="<?=$isPersonal?$field:'business['.$field.']'?>" type="<?=$field==='sbp_url'?'url':'text'?>" maxlength="<?=$isPersonal && $field==='sbp_bank'?100:255?>" value="<?=$esc($settings[$field])?>"></label>
<?php endforeach ?>
</div>
<?php if($isPersonal): ?>
<?php if(availableTopupMethods($business,false)): ?>
<div class="fn-invoice">
<button type="button" id="fn-copy-sbp">Подставить реквизиты из прежней вкладки «Оплата»</button>
<small id="fn-copy-confirm" role="status" hidden>Проверьте получателя и банк перед сохранением.</small>
</div>
<?php endif ?>
<?php else: ?>
<div class="fn-invoice">
<label>Оформление счёта PDF<select name="business[invoice_style]">
<?php $styles=['classic'=>'Классический','modern'=>'Современный','compact'=>'Компактный'];
foreach($styles as $value=>$label): ?>
<option value="<?=$value?>" <?=$settings['invoice_style']===$value?'selected':''?>><?=$label?></option>
<?php endforeach ?>
</select></label>
<small>Предпросмотр PDF</small>
<?php foreach($styles as $value=>$label): ?>
<a href="/admin/invoice_preview.php?style=<?=$value?>"><?=$label?></a>
<?php endforeach ?>
</div>
<?php endif ?>
<p><small>Для СБП укажите получателя, банк и телефон или ссылку банка. Подтверждайте заявку в разделе «Платежи» после сверки поступления.</small></p>
</fieldset>
<?php endforeach ?>
