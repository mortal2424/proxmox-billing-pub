<section class="payment-section topup" id="topup" aria-labelledby="topup-title">
    <header><h2 id="topup-title"><?=$success?'Заявка на пополнение':'Пополнить баланс'?></h2><p><?=(!$success && ($online || $topupMethods))?'Выберите сумму и способ оплаты.':''?></p></header>
    <?php if ($checkoutMessage): ?><p role="status"><?= htmlspecialchars($checkoutMessage) ?></p>
    <?php if (!empty($order) && (int)$order['user_id']===(int)$user_id && in_array($order['state'],['pending','new'],true) && $_SERVER['REQUEST_METHOD']==='GET'): ?>
    <script>
    (() => {
        const url = new URL(location.href);
        url.searchParams.set('check_only','1');
        let attempts=0;
        const poll=setInterval(async()=>{
            if (++attempts>=30) clearInterval(poll);
            try {
                const response=await fetch(url,{cache:'no-store'});
                if ((await response.json()).done) {clearInterval(poll);location.reload();}
            } catch {}
        },4000);
    })();
    </script>
    <?php endif ?><?php endif ?>
    <?php if ($online && !$success): ?>
    <form method="post" class="topup-fields" style="display:flex;align-items:end;gap:12px;flex-wrap:wrap;margin-bottom:16px">
        <input type="hidden" name="form_csrf" value="<?= htmlspecialchars(formCsrfToken()) ?>">
        <input type="hidden" name="checkout_start" value="<?= bin2hex(random_bytes(16)) ?>">
        <label><?= $testShop?'Тест ЮKassa · без зачисления':'Онлайн через ЮKassa' ?> · сумма в ₽
            <input type="number" min="50" max="50000" step="1" required name="checkout_sum" placeholder="50–50 000">
        </label>
        <button class="btn btn-primary" type="submit">Перейти к оплате</button>
    </form>
    <?php endif ?>
    <?php if ($success): ?>
    <div class="topup-receipt" role="status">
        <strong>Заявка № <?= (int)$payment_id ?> · <?= number_format($amount, 2, ',', ' ') ?> ₽</strong>
        <p><?=date('d.m.Y H:i',strtotime($receipt['created_at']))?> · Ожидает подтверждения</p>
        <?php if($control_word!==''): ?><p>Контрольное слово<br><code><?=htmlspecialchars($control_word)?></code></p><?php endif ?>
        <?php if(!$canPay): ?>
        <p>Способ оплаты недоступен или реквизиты изменились. Не переводите деньги по старым данным. Если уже оплатили, обратитесь в поддержку.</p>
        <?php else: ?>
        <?php if($legacyReceipt): ?><p>Для этой заявки показаны текущие реквизиты. Сверьте их перед оплатой.</p><?php endif ?>
        <?php if ($payment_method === 'sbp'): ?>
        <p>Оплатите заявку через СБП в приложении банка. Укажите контрольное слово в комментарии и сохраните чек.</p>
        <p><?= htmlspecialchars(implode(' · ',array_filter([$paymentSettings['sbp_recipient'],$paymentSettings['sbp_bank'],$paymentSettings['sbp_phone']]))) ?></p>
        <?php if ($paymentSettings['sbp_url'] !== ''): ?>
        <?php require_once __DIR__ . '/../../includes/qr_lib/qr.php'; ?>
        <div class="topup-qr"><?= accountTotpSvg($paymentSettings['sbp_url'], 'QR-код оплаты через СБП') ?></div>
        <a href="<?= htmlspecialchars($paymentSettings['sbp_url'], ENT_QUOTES) ?>" target="_blank" rel="noopener noreferrer">Открыть оплату в банке</a>
        <?php endif; ?>
        <?php endif; ?>
        <?php if ($payment_method === 'invoice'): ?>
        <p>Скачайте счёт. После оплаты отправьте платёжное поручение в поддержку.</p>
        <a href="?download_invoice=1&amp;invoice_number=<?= urlencode($invoice_number) ?>&amp;amount=<?= urlencode((string)$amount) ?>">Скачать счёт <?= htmlspecialchars($invoice_number) ?></a>
        <?php endif; ?>
        <?php endif ?>
        <a href="/templates/support.php">Написать в поддержку по платежу</a>
        <?php if(empty($receipt['payment_proof'])): ?>
        <details class="topup-cancel">
            <summary>Отменить заявку</summary>
            <form method="post">
                <input type="hidden" name="topup_csrf" value="<?=htmlspecialchars($_SESSION['topup_csrf'],ENT_QUOTES)?>">
                <input type="hidden" name="cancel_topup" value="<?=$payment_id?>">
                <p>Отмена закроет заявку № <?=$payment_id?>. Если вы уже перевели деньги, дождитесь сверки.</p>
                <label><input type="checkbox" required name="unpaid" value="1"> Деньги по этой заявке не переводил(а)</label>
                <button type="submit">Подтвердить отмену</button>
            </form>
        </details>
        <?php endif ?>
        <a href="<?=$history_url()?>">← Вернуться к истории</a>
    </div>
    <?php elseif (!$online && !$topupMethods): ?>
    <p>Пополнение баланса временно недоступно. <a href="/templates/support.php">Запросить реквизиты у поддержки</a>.</p>
    <?php elseif ($topupMethods): ?>
    <form method="post" id="payment-form" class="topup-form">
        <input type="hidden" name="topup_csrf" value="<?= htmlspecialchars($_SESSION['topup_csrf'], ENT_QUOTES) ?>">
        <input type="hidden" name="topup_request" value="<?= htmlspecialchars($topupRequest, ENT_QUOTES) ?>">
        <div class="topup-fields">
            <label for="amount">Сумма пополнения, ₽</label>
            <input type="number" name="amount" id="amount" min="50" max="50000" step="1" required inputmode="numeric" value="<?= $amount >= 50 ? (int)$amount : 1000 ?>" aria-describedby="topup-limits">
            <small id="topup-limits">От 50 до 50 000 ₽</small>
            <div class="topup-presets" aria-label="Выбрать сумму">
                <?php foreach ([500, 1000, 3000, 5000] as $preset): ?><button type="button" data-topup-amount="<?= $preset ?>"><?= number_format($preset, 0, ',', ' ') ?> ₽</button><?php endforeach; ?>
            </div>
            <fieldset><legend>Способ оплаты</legend>
                <?php foreach ($topupMethods as $index=>$method): ?>
                <label><input type="radio" name="payment_method" value="<?= $method ?>"<?= $index === 0 ? ' checked' : '' ?>> <?= ['sbp'=>'СБП', 'invoice'=>'Счёт для организации'][$method] ?><small><?= $method === 'invoice' ? 'PDF с реквизитами' : 'Ручная проверка платежа' ?></small></label>
                <?php endforeach; ?>
            </fieldset>
        </div>
        <aside class="topup-summary"><?php if (!empty($focusView)): ?><div class="focus-total" data-balance="<?= (float)$user['balance'] ?>">Баланс после зачисления <output for="amount"></output></div><?php endif ?><span>К пополнению</span><strong id="topup-total">1 000 ₽</strong><button type="submit" class="btn btn-primary" id="topup-submit">Создать заявку</button><small>Создание заявки не списывает деньги с банковского счёта.</small></aside>
    </form>
    <?php endif; ?>
</section>
<script src="/js/workspace-topup.js?v=4" defer></script>
