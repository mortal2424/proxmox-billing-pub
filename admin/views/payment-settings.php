<section class="settings-panel" role="tabpanel" id="settings-panel-payments" aria-labelledby="settings-tab-payments">
<div class="setting-card aw-card"><div class="card-header"><h3>Приём платежей</h3></div><div class="card-body">
<p>Заполненные реквизиты включают способ оплаты в новом кабинете. Ссылку СБП получите в своём банке. Клиент переводит сумму из заявки.</p>
<form method="post" class="setting-form">
    <input type="hidden" name="form_csrf" value="<?= htmlspecialchars(formCsrfToken()) ?>">
    <fieldset><legend>СБП</legend><div class="form-row">
    <?php foreach (['sbp_phone'=>'Телефон получателя', 'sbp_recipient'=>'Получатель', 'sbp_bank'=>'Банк', 'sbp_url'=>'Платёжная ссылка банка (HTTPS)'] as $key=>$label): ?>
    <label class="form-group"><?= $label ?><input class="form-input" name="<?= $key ?>" value="<?= htmlspecialchars($paymentSettings[$key], ENT_QUOTES) ?>" maxlength="255"<?= $key === 'sbp_url' ? ' type="url"' : '' ?>></label>
    <?php endforeach; ?></div></fieldset>
    <fieldset><legend>Перевод на карту</legend><div class="form-row">
    <?php foreach (['card_number'=>'Номер карты', 'card_recipient'=>'Получатель', 'card_bank'=>'Банк'] as $key=>$label): ?>
    <label class="form-group"><?= $label ?><input class="form-input" name="<?= $key ?>" value="<?= htmlspecialchars($paymentSettings[$key], ENT_QUOTES) ?>" maxlength="100"></label>
    <?php endforeach; ?></div></fieldset>
    <fieldset><legend>Счёт для организации</legend>
    <p><a href="/admin/legal_info.php">Реквизиты юридического лица</a> используются при формировании PDF.</p>
    <label>Оформление<select name="invoice_style" class="form-input">
    <?php foreach (['classic'=>'Классический — банковские реквизиты и таблица услуг', 'modern'=>'Современный — акцент на сумме и назначении', 'compact'=>'Компактный — плотная одностраничная форма'] as $value=>$label): ?>
    <option value="<?= $value ?>"<?= $paymentSettings['invoice_style'] === $value ? ' selected' : '' ?>><?= $label ?></option>
    <?php endforeach; ?></select></label>
    </fieldset>
    <p>Предпросмотр PDF
        <a href="/admin/invoice_preview.php?style=classic" target="_blank" rel="noopener">Классический</a> ·
        <a href="/admin/invoice_preview.php?style=modern" target="_blank" rel="noopener">Современный</a> ·
        <a href="/admin/invoice_preview.php?style=compact" target="_blank" rel="noopener">Компактный</a>
    </p>
    <button type="submit" name="save_payment_settings" class="btn btn-primary">Сохранить реквизиты</button>
</form></div></div></section>
