<?php
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/node_admin_guard.php';
require_once __DIR__.'/../includes/finance.php';
$pdo=(new Database)->getConnection();
requireNodeAdministrator($pdo);
header('Cache-Control: private, no-store');
require_once __DIR__.'/../includes/management.php';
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
$profiles=['ip'=>'ИП','company'=>'Организация','npd'=>'Самозанятый'];
$modes=['off'=>'Выключено','test'=>'Тест · только администраторы','live'=>'Приём платежей'];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $mode=$_POST['mode']??'';
    $profile=$_POST['recipient']??'';
    $bank=trim($_POST['bank']??'');
    try {
        if (!isset($profiles[$profile],$modes[$mode]) || mb_strlen($bank)>100) throw new RuntimeException();
        $pdo->beginTransaction();
        $pdo->query('SELECT id FROM finance_config WHERE id=1 FOR UPDATE');
        if (!empty($_POST['test_key'])) {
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
        $pdo->prepare('UPDATE finance_config SET recipient=?,bank=?,mode=? WHERE id=1')->execute([$profile,$bank,$mode]);
        $pdo->commit();
        $_SESSION['finance_message']='Настройки сохранены.';
    } catch(Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $_SESSION['finance_message']='Проверьте настройки получателя, URL и ключи выбранного магазина на сервере.'; }
    header('Location: /admin/finance.php',true,303);exit;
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
<header><h1>Финансы</h1><a href="/admin/payments.php">Платежи и заявки →</a></header>
<?php if(isset($_SESSION['finance_message'])): ?><section role="status"><?= $esc($_SESSION['finance_message']) ?></section><?php unset($_SESSION['finance_message']);endif ?>
<?php require __DIR__.'/views/management.php'; ?>
<section><details><summary>Приём платежей · <?= $esc($profiles[$config['recipient']]) ?> · <?= $esc($config['bank']) ?> · ЮKassa · <?= $esc($modes[$config['mode']]) ?></summary>
<form method="post"><input type="hidden" name="node_csrf" value="<?= $esc($_SESSION['node_csrf']) ?>">
<label>Получатель<select name="recipient"><?php foreach($profiles as $k=>$v): ?><option value="<?=$k?>" <?=$config['recipient']===$k?'selected':''?>><?=$v?></option><?php endforeach ?></select></label>
<label title="Для внутреннего учёта. Счёт зачисления меняется у провайдера.">Банк получателя<input name="bank" maxlength="100" value="<?= $esc($config['bank']) ?>"></label>
<label>ЮKassa<select name="mode"><?php foreach($modes as $k=>$v): ?><option value="<?=$k?>" <?=$config['mode']===$k?'selected':''?>><?=$v?></option><?php endforeach ?></select></label>
<details style="flex-basis:100%"><summary>Тестовый магазин <?= $testConfig?'· ключ сохранён':'' ?></summary>
<label>shopId<input name="test_shop" value="<?= $esc($testConfig['merchant']??'') ?>"></label>
<label>Тестовый ключ<input type="password" name="test_key" autocomplete="new-password" placeholder="test_…"></label>
<label>Адрес панели<input type="url" name="origin" value="<?= $esc($testConfig['origin']??(getenv('HOMEVLAD_PUBLIC_URL')?:'https://'.($_SERVER['HTTP_HOST']??''))) ?>"></label>
<small>Для изменения магазина введите ключ заново. Ключ проверяется через API ЮKassa.</small></details>
<button>Сохранить</button></form>
<p>Уведомления ЮKassa · <code>/api/yookassa.php</code> · payment.succeeded, payment.canceled</p>
<small>Тестовые оплаты не изменяют баланс. Боевые ключи задаются на сервере. Ручные способы доступны в системных настройках.</small></details></section>
<section><h2>Онлайн-платежи</h2>
<?php if (!$orders): ?>Платежей пока нет.<?php else: ?><table><tr><th>Создан</th><th>Заказ</th><th>Клиент</th><th>Сумма</th><th>Статус</th><th>Проверка</th></tr>
<?php foreach($orders as $o): ?><tr><td><?=$esc($o['created_at'])?></td><td title="<?=$esc($o['remote_id'])?>"><?=$esc($o['id'])?></td><td>#<?=$o['user_id']?></td><td><?=$o['amount']?> ₽</td><td><?=$o['sandbox']?'Тест · ':''?><?=$states[$o['state']]?></td><td><?=$esc($o['checked_at']??'—')?></td></tr><?php endforeach ?></table><?php endif ?></section>
<section><h2>Журнал балансов · ₽</h2>
<form><label>После №<input name="after" type="number" min="0" value="<?=$after?>"></label><button name="export" title="До 1000 операций. Для обработки обмена 1С используйте поле next.">Выгрузить JSON для обмена</button></form>
<table><tr><th>№</th><th>Дата</th><th>Клиент</th><th>Изменение</th><th>Бонусы ±</th><th>Остаток</th><th>Бонусы</th><th>Источник</th></tr>
<?php foreach(array_slice($entries,0,50) as $r): ?><tr><?php foreach(['id','created_at','user_id','main_delta','bonus_delta','main_after','bonus_after','source'] as $key): ?><td><?=$esc($r[$key])?></td><?php endforeach ?></tr><?php endforeach ?></table>
<?php if(count($entries)>50): ?><a href="?before=<?=$entries[49]['id']?>">Ранее →</a><?php endif ?>
<?php if(!$entries): ?>С момента подключения изменений нет.<?php endif ?></section></div>
<?php require __DIR__.'/admin_footer.php'; ?>
