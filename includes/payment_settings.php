<?php

function panelPaymentSettings(PDO $pdo, bool $personal=false): array
{
    $defaults = ['sbp_phone'=>'', 'sbp_recipient'=>'', 'sbp_bank'=>'', 'sbp_url'=>'',
        'invoice_style'=>'classic'];
    try {
        $raw = $pdo->query('SELECT configuration FROM panel_payment_settings WHERE id='.($personal?2:1))->fetchColumn();
        return array_replace($defaults, $raw ? json_decode($raw, true, 8, JSON_THROW_ON_ERROR) : []);
    } catch (PDOException $error) {
        if ((int)($error->errorInfo[1] ?? 0) !== 1146) throw $error;
        return $defaults;
    }
}

function validatedPaymentSettings(array $input): array
{
    $settings = [];
    foreach (['sbp_phone', 'sbp_recipient', 'sbp_bank', 'sbp_url', 'invoice_style'] as $key) {
        $value = $input[$key] ?? ($key==='invoice_style'?'classic':'');
        if (!is_string($value) || mb_strlen($value) > 255 || preg_match('/[\x00-\x1f]/', $value)) throw new InvalidArgumentException('Проверьте реквизиты оплаты');
        $settings[$key] = trim($value);
    }
    if ($settings['sbp_phone'] !== '' && !preg_match('/^\+?[0-9 ()-]{10,25}$/D', $settings['sbp_phone'])) throw new InvalidArgumentException('Проверьте телефон СБП');
    $url = $settings['sbp_url'];
    if ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null)) {
        throw new InvalidArgumentException('Ссылка СБП должна быть HTTPS-адресом банка без логина и пароля');
    }
    if (!in_array($settings['invoice_style'], ['classic', 'modern', 'compact'], true)) throw new InvalidArgumentException('Выберите оформление счёта');
    return $settings;
}

function ensurePaymentTable(PDO $pdo): void {
    $pdo->exec('CREATE TABLE IF NOT EXISTS panel_payment_settings (id TINYINT PRIMARY KEY, configuration TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}

function savePanelPaymentSettings(PDO $pdo,array $input,bool $personal=false,bool $allowIncomplete=false): void {
    $settings=validatedPaymentSettings($input);
    if($personal && !$allowIncomplete && !availableTopupMethods($settings,false)) throw new InvalidArgumentException('Укажите получателя, банк и телефон или HTTPS-ссылку СБП.');
    if(!$pdo->inTransaction()) ensurePaymentTable($pdo);
    $query = $pdo->prepare('INSERT INTO panel_payment_settings (id,configuration) VALUES (?,?) ON DUPLICATE KEY UPDATE configuration=VALUES(configuration)');
    $query->execute([$personal?2:1,json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
}

function availableTopupMethods(array $settings, array|false $entity): array
{
    $methods = [];
    if ($settings['sbp_recipient'] !== '' && $settings['sbp_bank'] !== '' && ($settings['sbp_phone'] !== '' || $settings['sbp_url'] !== '')) $methods[] = 'sbp';
    if ($entity && !empty($entity['company_name']) && !empty($entity['bank_account']) && !empty($entity['bic'])) $methods[] = 'invoice';
    return $methods;
}

// Rows 1 and 2 hold business and personal details. Row 3 only stores allowlists.
function topupSelections(PDO $pdo): array
{
    try {
        $raw=$pdo->query('SELECT configuration FROM panel_payment_settings WHERE id=3')->fetchColumn();
        return $raw===false ? [] : json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    } catch(PDOException $e) {
        if((int)($e->errorInfo[1]??0)!==1146) throw $e;
        return [];
    }
}

function topupOptions(string $profile,string $mode,array $details,array|false $entity): array
{
    $manual=match($profile) {
        'individual'=>availableTopupMethods($details,false),
        'ip','company'=>availableTopupMethods($details,$entity),
        default=>[]
    };
    if(in_array($profile,['ip','company','npd'],true) && in_array($mode,['test','live'],true)) {
        $manual[]='yookassa';
    }
    return $manual;
}

function selectedTopupOptions(array $choices,string $profile,array $ready): array
{
    if(!array_key_exists($profile,$choices)) return $ready;
    return array_values(array_intersect($ready,$choices[$profile]));
}

function saveTopupSelection(PDO $pdo,string $profile,array $ready,mixed $selection): void
{
    if(!is_array($selection)) throw new DomainException('Проверьте способы оплаты.');
    foreach($selection as $method) {
        if(!in_array($method,$ready,true)) throw new DomainException('Проверьте реквизиты и режим выбранных способов оплаты.');
    }
    $choices=topupSelections($pdo);
    $choices[$profile]=array_values(array_unique($selection));
    $pdo->prepare('INSERT INTO panel_payment_settings (id,configuration) VALUES (3,?) ON DUPLICATE KEY UPDATE configuration=VALUES(configuration)')
        ->execute([json_encode($choices,JSON_THROW_ON_ERROR)]);
}
