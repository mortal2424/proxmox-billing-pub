<?php
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/node_admin_guard.php';
require_once __DIR__.'/../includes/finance.php';
$pdo=(new Database)->getConnection();
requireNodeAdministrator($pdo);
header('Cache-Control: private, no-store');
require_once __DIR__.'/../includes/management.php';
require_once __DIR__.'/../includes/finance_catalog.php';
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['catalog_action'])) {
    $dest=$_POST['catalog_action']==='rates'?'prices':'tariffs';
    try {
        $pdo->beginTransaction();
        financeCatalogSave($pdo,$_POST);
        $pdo->commit();
        $_SESSION['finance_message']=$dest==='prices'?'Базовые цены сохранены.':($_POST['catalog_action']==='delete'?'Тариф удалён.':'Тариф сохранён.');
    } catch(Throwable $e) {
        if($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['finance_message']=$e instanceof DomainException?$e->getMessage():'Проверьте параметры тарифа или цены.';
    }
    header('Location: /admin/finance.php?tab='.$dest,true,303);exit;
}
if ($_SERVER['REQUEST_METHOD']==='GET' && isset($_GET['trends'])) {
    require_once __DIR__.'/../includes/finance_trends.php';
    header('Content-Type: application/json; charset=utf-8');
    try { echo json_encode(financeTrends($pdo,$_GET),JSON_THROW_ON_ERROR); }
    catch (Throwable $e) {
        http_response_code($e instanceof DomainException?400:500);
        echo json_encode(['error'=>$e instanceof DomainException?$e->getMessage():'Не удалось загрузить данные.']);
    }
    exit;
}
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['finance_action'])) {
    if(in_array($_POST['finance_action'],['price_preview','price_apply'],true)) {
        require_once __DIR__.'/../includes/finance_pricing.php';
        financePricePost($pdo,$_POST,(int)$_SESSION['user']['id']);
    }
    managementPost($pdo,$_POST,(int)$_SESSION['user']['id']);
}
$esc=static fn($x)=>htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
require_once __DIR__.'/../includes/payment_settings.php';
$profiles=['individual'=>'Физлицо · ручная сверка СБП','ip'=>'ИП','company'=>'Организация','npd'=>'Самозанятый · НПД'];
$modes=['off'=>'Выключено','test'=>'Тест · только администраторы','live'=>'Приём платежей'];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $selection=$_POST['methods']??[];
    $mode=$_POST['mode']??'';
    $profile=$_POST['recipient']??'';
    $bank=trim($_POST['bank']??'');
    try {
        if(($_POST['methods_form']??'')!=='1' || !is_array($selection)) throw new DomainException('Обновите страницу и повторите сохранение.');
        ensurePaymentTable($pdo);
        if (!isset($profiles[$profile],$modes[$mode]) || mb_strlen($bank)>100) throw new RuntimeException();
        if ($profile==='individual') {
            if (mb_strlen((string)($_POST['sbp_bank']??''))>100) throw new DomainException('Название банка слишком длинное.');
            if ($mode!=='off') throw new DomainException('Для ручной сверки отключите ЮKassa.');

        }
        if ($profile==='npd' && $mode==='live' && empty($_POST['npd_ready'])) {
            throw new DomainException('Подтвердите подключение магазина самозанятого.');
        }
        $pdo->beginTransaction();
        $pdo->query('SELECT id FROM finance_config WHERE id=1 FOR UPDATE');
        if ($profile==='individual') {
            savePanelPaymentSettings($pdo,$_POST,true,!in_array('sbp',$selection,true));
            $bank=trim($_POST['sbp_bank']);
        }
        if (in_array($profile,['ip','company'],true)) {
            if(!is_array($_POST['business']??null) || !isset($_POST['business']['invoice_style'])) {
                throw new DomainException('Обновите страницу для настройки реквизитов.');
            }
            savePanelPaymentSettings($pdo,$_POST['business']);
        }
        if ($profile!=='individual' && !empty($_POST['test_key'])) {
            $shop=trim($_POST['test_shop']);
            $key=trim($_POST['test_key']);
            $origin=rtrim(trim($_POST['origin']),'/');
            if (!preg_match('/^[0-9]{1,32}$/D',$shop) || !preg_match('/^test_[A-Za-z0-9_-]{10,140}$/D',$key)
                || !preg_match('~^https://[a-z0-9.-]+$~iD',$origin)) throw new RuntimeException();
            $check=curl_init('https://api.yookassa.ru/v3/me');
            curl_setopt_array($check,[CURLOPT_USERPWD=>$shop.':'.$key,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10]);
            $info=json_decode((string)curl_exec($check),true);
            if (($info['test']??null)!==true || (string)($info['account_id']??'')!==$shop) throw new RuntimeException();
            $pdo->prepare("INSERT INTO finance_shops(provider,sandbox,merchant,secret,origin)
                VALUES('yookassa',1,?,?,?) ON DUPLICATE KEY UPDATE merchant=VALUES(merchant),secret=VALUES(secret),origin=VALUES(origin)")
                ->execute([$shop,encryptNodePassword($key),$origin]);
        }
        if ($mode!=='off') {
            $test=$mode==='test';
            financeGateway($pdo,'yookassa',financeShop($pdo,$test)['merchant'] ?? (string)getenv($test?'HV_YOO_TEST_SHOP':'HV_YOO_LIVE_SHOP'),$test);
        }
        $details=panelPaymentSettings($pdo,$profile==='individual');
        $entity=$pdo->query('SELECT * FROM legal_entity_info LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        saveTopupSelection($pdo,$profile,topupOptions($profile,$mode,$details,$entity),$selection);
        $pdo->prepare('UPDATE finance_config SET recipient=?,bank=?,mode=? WHERE id=1')->execute([$profile,$bank,$mode]);
        $pdo->commit();
        $_SESSION['finance_message']='Настройки сохранены.';
    } catch(DomainException|InvalidArgumentException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['finance_message']=$e->getMessage();
    } catch(Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $_SESSION['finance_message']='Проверьте настройки получателя, URL и ключи выбранного магазина на сервере.'; }
    header('Location: /admin/finance.php?tab=settings',true,303);exit;
}
if (isset($_GET['report_csv'])) {
    $today=$pdo->query('SELECT CURDATE()')->fetchColumn();
    try { $report=managementReport($pdo,(string)($_GET['month']??''),$today); }
    catch(DomainException $e) { http_response_code(400); exit('Проверьте месяц'); }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="management-'.$_GET['month'].'.csv"');
    managementCsv(fopen('php://output','w'),$report);
    exit;
}
$config=financeConfig($pdo);
$testConfig=financeShop($pdo,true);
$after=max(0,(int)($_GET['after']??0));
if (isset($_GET['export'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="homevlad-journal.json"');
    echo financeExport($pdo,$after);
    exit;
}
$before=max(0,(int)($_GET['before']??0))?:PHP_INT_MAX;
$entries=$pdo->query("SELECT * FROM finance_journal WHERE id<$before ORDER BY id DESC LIMIT 51")->fetchAll(PDO::FETCH_ASSOC);
$orders=$pdo->query('SELECT * FROM finance_orders ORDER BY created_at DESC LIMIT 30')->fetchAll(PDO::FETCH_ASSOC);
$states=['paid'=>'Оплачен','new'=>'Создан','pending'=>'Ожидает','canceled'=>'Отменён','review'=>'Нужна сверка'];
$title='Финансы | HomeVlad Cloud';
require __DIR__.'/admin_header.php';
require __DIR__.'/admin_sidebar.php';
?>
<style>
.fin section{background:var(--surface);color:var(--ink);border:1px solid var(--line);border-radius:12px;margin:14px 0;padding:16px;overflow:auto}
.fin form,.fin header{display:flex;gap:12px;flex-wrap:wrap;align-items:end}
.fin label{display:grid;gap:6px}.fin h2,.fin summary{font-size:1rem;font-weight:700;margin:0 0 12px}
.fin summary{cursor:pointer}.fin input,.fin select,.fin button{border:1px solid var(--line);background:var(--soft);color:var(--ink);padding:9px;border-radius:8px}
.fin button{background:var(--button);color:white;cursor:pointer}.fin table{width:100%;border-collapse:collapse;font-size:.86rem}
.fin td,.fin th{text-align:left;white-space:nowrap;padding:10px;border-bottom:1px solid var(--line)}
.fin small{color:var(--muted)}.fin a{color:var(--accent)}
</style>
<div class="settings-wrapper fin">
<?php if(isset($_SESSION['finance_message'])): ?><section role="status"><?= $esc($_SESSION['finance_message']) ?></section><?php unset($_SESSION['finance_message']);endif ?>
<?php require __DIR__.'/views/management.php'; ?>
<?php if($tab==='settings'): ?><section><details open><summary>Приём платежей · <?= $esc($profiles[$config['recipient']]) ?> · <?= $esc($config['bank']) ?> · ЮKassa · <?= $esc($modes[$config['mode']]) ?></summary>
<form method="post"><input type="hidden" name="node_csrf" value="<?= $esc($_SESSION['node_csrf']) ?>">
<label>Получатель<select id="fn-recipient" name="recipient"><?php foreach($profiles as $k=>$v): ?><option value="<?=$k?>" <?=$config['recipient']===$k?'selected':''?>><?=$v?></option><?php endforeach ?></select></label>
<label title="Для внутреннего учёта. Счёт зачисления меняется у провайдера.">Банк получателя<input name="bank" maxlength="100" value="<?= $esc($config['bank']) ?>"></label>
<label>ЮKassa<select name="mode"><?php foreach($modes as $k=>$v): ?><option value="<?=$k?>" <?=$config['mode']===$k?'selected':''?>><?=$v?></option><?php endforeach ?></select></label>
<?php
$personal=panelPaymentSettings($pdo,true);
$business=panelPaymentSettings($pdo);
$entity=$pdo->query('SELECT * FROM legal_entity_info LIMIT 1')->fetch(PDO::FETCH_ASSOC);
$choices=topupSelections($pdo);
$businessReady=availableTopupMethods($business,$entity);
?>
<input type="hidden" name="methods_form" value="1">
<div class="fn-pay-options">
<h2>Способы пополнения в личном кабинете</h2>
<?php foreach($profiles as $kind=>$name):
    $ready=topupOptions($kind,$kind===$config['recipient']?$config['mode']:'off',$kind==='individual'?$personal:$business,$entity);
    $checked=selectedTopupOptions($choices,$kind,$ready);
?>
<div data-profile="<?=$kind?>" <?=$kind!==$config['recipient']?'hidden':''?>>
<?php foreach(['sbp'=>'СБП · ручная сверка','invoice'=>'Счёт на оплату · PDF','yookassa'=>'Онлайн · ЮKassa'] as $method=>$label):
    if(($kind==='individual' && $method!=='sbp') || ($kind==='npd' && $method!=='yookassa'))continue;
    $missing=$method==='invoice' && !in_array($method,$businessReady,true);
?>
<label><input type="checkbox" name="methods[]" value="<?=$method?>" <?=$missing?'data-missing':''?> <?=$kind!==$config['recipient'] || $missing || ($method==='yookassa' && $config['mode']==='off')?'disabled':''?> <?=in_array($method,$checked,true)?'checked':''?>>
<?=$label?><?php if($missing): ?><small>Нет реквизитов</small><?php endif ?></label>
<?php endforeach ?>
</div><?php endforeach ?>
<small id="fn-method-status" role="status"></small>
<a id="fn-bank-link" href="/admin/legal_info.php">Реквизиты для счёта →</a>
</div>
<style>
.fin .fn-pay-options{flex:1 0 100%;min-width:0}
.fin .fn-pay-options [data-profile]:not([hidden]){display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px}
.fin .fn-pay-options label{display:flex;align-items:center;background:var(--soft);border:1px solid var(--line);padding:10px;border-radius:9px;flex-wrap:wrap;cursor:pointer}
.fin .fn-pay-options label:has(:checked){background:var(--tint);border-color:var(--accent)}
.fin .fn-pay-options input{accent-color:var(--accent);width:18px;height:18px;margin:0}
.fin #fn-bank-link{font-size:.86rem;margin-left:8px}
</style>
<?php require __DIR__.'/views/payment-settings.php'; ?>
<div id="fn-npd" hidden><label style="display:flex"><input type="checkbox" name="npd_ready" value="1">Подтверждаю, что рабочий магазин ЮKassa подключён к нужному получателю на НПД. Порядок выдачи чеков настроен отдельно.</label></div>
<details id="fn-test-shop" style="flex-basis:100%"><summary>Тестовый магазин <?= $testConfig?'· ключ сохранён':'' ?></summary>
<label>shopId<input name="test_shop" value="<?= $esc($testConfig['merchant']??'') ?>"></label>
<label>Тестовый ключ<input type="password" name="test_key" autocomplete="new-password" placeholder="test_…"></label>
<label>Адрес панели<input type="url" name="origin" value="<?= $esc($testConfig['origin']??(getenv('HOMEVLAD_PUBLIC_URL')?:'https://'.($_SERVER['HTTP_HOST']??''))) ?>"></label>
<small>Для изменения магазина введите ключ заново. Ключ проверяется через API ЮKassa.</small></details>
<button>Сохранить</button></form>
<script>
(()=>{
 const recipient=document.getElementById('fn-recipient'), form=recipient.form, mode=form.elements.mode;
 function sync(event){
    let visible=0, testing=false;
    const oldProfile=form.dataset.currentProfile;
    if(oldProfile && oldProfile!==recipient.value){
        if(oldProfile!=='individual') form.dataset.lastMode=mode.value;
        else mode.value=form.dataset.lastMode || 'off';
    }
    form.dataset.currentProfile=recipient.value;
    for(const group of form.querySelectorAll('[data-profile]')){
        group.hidden=group.dataset.profile!==recipient.value;
        for(const field of group.querySelectorAll('input')){
            const online=field.value==='yookassa';
            field.disabled=group.hidden || field.hasAttribute('data-missing') || (online && mode.value==='off');
            if(online && !group.hidden && (mode.value==='off' || event?.target===mode)) field.checked=mode.value!=='off';
            if(!field.disabled && field.checked){
                if(online && mode.value==='test') testing=true;
                else visible++;
            }
        }
    }
    document.getElementById('fn-method-status').textContent=(visible?'Выбрано способов для клиентов · '+visible:'Пополнение для клиентов отключено.')+(testing?' Тест ЮKassa доступен только администраторам.':'');
    document.getElementById('fn-bank-link').hidden=!['ip','company'].includes(recipient.value);
    const personal=recipient.value==='individual';
    const box=document.getElementById('fn-sbp');
    box.hidden=!personal;
    for(const input of box.querySelectorAll('input')) input.disabled=!personal;
    const businessBox=document.getElementById('fn-business');
    businessBox.hidden=!['ip','company'].includes(recipient.value);
    businessBox.disabled=businessBox.hidden;
    if(personal) mode.value='off';
    for(const option of mode.options) option.disabled=personal && option.value!=='off';
    form.elements.bank.parentElement.hidden=personal;
    form.elements.bank.parentElement.style.display=personal?'none':'';
    const shop=document.getElementById('fn-test-shop');
    for(const el of shop.querySelectorAll('input')) el.disabled=personal;
    shop.hidden=personal;
    const required=recipient.value==='npd' && mode.value==='live';
    document.getElementById('fn-npd').hidden=!required;
    form.elements.npd_ready.required=required;
 }
 document.getElementById('fn-copy-sbp')?.addEventListener('click',()=>{
    for(const input of document.querySelectorAll('#fn-sbp input')){
        input.value=form.elements['business['+input.name+']'].value;
    }
    document.getElementById('fn-copy-confirm').hidden=false;
 });
 form.addEventListener('change',sync);sync();
})();
</script>
<p>Уведомления ЮKassa · <code>/api/yookassa.php</code> · payment.succeeded, payment.canceled</p>
<small>Тестовые оплаты не изменяют баланс. Боевые ключи задаются на сервере. Снимите все галочки, чтобы временно закрыть новые пополнения.</small></details></section>
<?php elseif($tab==='payments'): ?><section><h2>Онлайн-платежи</h2>
<?php if (!$orders): ?>Платежей пока нет.<?php else: ?><table><tr><th>Создан</th><th>Заказ</th><th>Клиент</th><th>Сумма</th><th>Статус</th><th>Проверка</th></tr>
<?php foreach($orders as $o): ?><tr><td><?=$esc($o['created_at'])?></td><td title="<?=$esc($o['remote_id'])?>"><?=$esc($o['id'])?></td><td>#<?=$o['user_id']?></td><td><?=$o['amount']?> ₽</td><td><?=$o['sandbox']?'Тест · ':''?><?=$states[$o['state']]?></td><td><?=$esc($o['checked_at']??'—')?></td></tr><?php endforeach ?></table><?php endif ?></section>
<section><h2>Журнал балансов · ₽</h2>
<form><label>После №<input name="after" type="number" min="0" value="<?=$after?>"></label><button name="export" title="До 1000 операций. Для обработки обмена 1С используйте поле next.">Выгрузить JSON для обмена</button></form>
<table><tr><th>№</th><th>Дата</th><th>Клиент</th><th>Изменение</th><th>Бонусы ±</th><th>Остаток</th><th>Бонусы</th><th>Источник</th></tr>
<?php foreach(array_slice($entries,0,50) as $r): ?><tr><?php foreach(['id','created_at','user_id','main_delta','bonus_delta','main_after','bonus_after','source'] as $key): ?><td><?=$esc($r[$key])?></td><?php endforeach ?></tr><?php endforeach ?></table>
<?php if(count($entries)>50): ?><a href="?tab=payments&amp;before=<?=$entries[49]['id']?>">Ранее →</a><?php endif ?>
<?php if(!$entries): ?>С момента подключения изменений нет.<?php endif ?></section><?php endif ?></div>
<?php require __DIR__.'/admin_footer.php'; ?>
