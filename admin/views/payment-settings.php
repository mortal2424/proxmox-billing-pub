<section class="settings-panel" role="tabpanel" id="settings-panel-payments" aria-labelledby="settings-tab-payments">
<div class="setting-card aw-card"><div class="card-header"><h3>Приём платежей</h3></div><div class="card-body">
<p class="payment-settings-intro">Заполните реквизиты нужных способов оплаты. Они появятся в форме пополнения кабинета. Платёжную ссылку СБП выдаёт ваш банк.</p>
<form method="post" class="setting-form payment-settings-form">
    <input type="hidden" name="form_csrf" value="<?= htmlspecialchars(formCsrfToken()) ?>">
    <div class="payment-settings-layout">
    <fieldset class="payment-settings-block"><legend><i class="fas fa-qrcode" aria-hidden="true"></i> СБП</legend><div class="payment-settings-fields">
    <?php foreach (['sbp_phone'=>'Телефон получателя', 'sbp_recipient'=>'Получатель', 'sbp_bank'=>'Банк', 'sbp_url'=>'Платёжная ссылка банка (HTTPS)'] as $key=>$label): ?>
    <div class="payment-settings-field<?= $key === 'sbp_url' ? ' payment-settings-wide' : '' ?>"><label for="payment-<?= $key ?>"><?= $label ?></label><input id="payment-<?= $key ?>" class="form-input" name="<?= $key ?>" value="<?= htmlspecialchars($paymentSettings[$key], ENT_QUOTES) ?>" maxlength="255"<?= $key === 'sbp_url' ? ' type="url" placeholder="https://…"' : '' ?>></div>
    <?php endforeach; ?></div></fieldset>
    <fieldset class="payment-settings-block"><legend><i class="fas fa-credit-card" aria-hidden="true"></i> Перевод на карту</legend><div class="payment-settings-fields">
    <?php foreach (['card_number'=>'Номер карты', 'card_recipient'=>'Получатель', 'card_bank'=>'Банк'] as $key=>$label): ?>
    <div class="payment-settings-field<?= $key === 'card_number' ? ' payment-settings-wide' : '' ?>"><label for="payment-<?= $key ?>"><?= $label ?></label><input id="payment-<?= $key ?>" class="form-input" name="<?= $key ?>" value="<?= htmlspecialchars($paymentSettings[$key], ENT_QUOTES) ?>" maxlength="100"<?= $key === 'card_number' ? ' inputmode="numeric" autocomplete="off"' : '' ?>></div>
    <?php endforeach; ?></div></fieldset>
    </div>
    <fieldset class="payment-settings-block"><legend><i class="fas fa-file-invoice" aria-hidden="true"></i> Счёт для организации</legend>
    <p><a href="/admin/legal_info.php">Реквизиты юридического лица</a> используются при формировании PDF.</p>
    <div class="payment-settings-field"><label for="payment-invoice-style">Оформление счёта</label><select id="payment-invoice-style" name="invoice_style" class="form-input">
    <?php foreach (['classic'=>'Классический — банковские реквизиты и таблица услуг', 'modern'=>'Современный — акцент на сумме и назначении', 'compact'=>'Компактный — плотная одностраничная форма'] as $value=>$label): ?>
    <option value="<?= $value ?>"<?= $paymentSettings['invoice_style'] === $value ? ' selected' : '' ?>><?= $label ?></option>
    <?php endforeach; ?></select></div>
    </fieldset>
    <div class="payment-settings-previews"><span>Предпросмотр PDF</span><nav aria-label="Варианты счёта">
        <a href="/admin/invoice_preview.php?style=classic" target="_blank" rel="noopener">Классический</a>
        <a href="/admin/invoice_preview.php?style=modern" target="_blank" rel="noopener">Современный</a>
        <a href="/admin/invoice_preview.php?style=compact" target="_blank" rel="noopener">Компактный</a>
    </nav></div>
    <button type="submit" name="save_payment_settings" class="btn btn-primary">Сохранить реквизиты</button>
</form></div></div></section>
