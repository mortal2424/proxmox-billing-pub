<?php

function panelPaymentSettings(PDO $pdo): array
{
    $defaults = ['sbp_phone'=>'', 'sbp_recipient'=>'', 'sbp_bank'=>'', 'sbp_url'=>'',
        'card_number'=>'', 'card_recipient'=>'', 'card_bank'=>'', 'invoice_style'=>'classic'];
    try {
        $raw = $pdo->query('SELECT configuration FROM panel_payment_settings WHERE id=1')->fetchColumn();
        return array_replace($defaults, $raw ? json_decode($raw, true, 8, JSON_THROW_ON_ERROR) : []);
    } catch (PDOException $error) {
        if ((int)($error->errorInfo[1] ?? 0) !== 1146) throw $error;
        return $defaults;
    }
}

function savePanelPaymentSettings(PDO $pdo, array $input): void
{
    $settings = [];
    foreach (['sbp_phone', 'sbp_recipient', 'sbp_bank', 'sbp_url', 'card_number', 'card_recipient', 'card_bank', 'invoice_style'] as $key) {
        $value = $input[$key] ?? '';
        if (!is_string($value) || mb_strlen($value) > 255 || preg_match('/[\x00-\x1f]/', $value)) throw new InvalidArgumentException('Проверьте реквизиты оплаты');
        $settings[$key] = trim($value);
    }
    if ($settings['sbp_phone'] !== '' && !preg_match('/^\+?[0-9 ()-]{10,25}$/D', $settings['sbp_phone'])) throw new InvalidArgumentException('Проверьте телефон СБП');
    $url = $settings['sbp_url'];
    if ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null)) {
        throw new InvalidArgumentException('Ссылка СБП должна быть HTTPS-адресом банка без логина и пароля');
    }
    $settings['card_number'] = str_replace(' ', '', $settings['card_number']);
    if ($settings['card_number'] !== '' && !preg_match('/^[0-9]{12,19}$/D', $settings['card_number'])) throw new InvalidArgumentException('Проверьте номер карты');
    if (!in_array($settings['invoice_style'], ['classic', 'modern', 'compact'], true)) throw new InvalidArgumentException('Выберите оформление счёта');
    $pdo->exec('CREATE TABLE IF NOT EXISTS panel_payment_settings (id TINYINT PRIMARY KEY, configuration TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $query = $pdo->prepare('INSERT INTO panel_payment_settings (id,configuration) VALUES (1,?) ON DUPLICATE KEY UPDATE configuration=VALUES(configuration)');
    $query->execute([json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
}

function availableTopupMethods(array $settings, array|false $entity): array
{
    $methods = [];
    if ($settings['sbp_recipient'] !== '' && $settings['sbp_bank'] !== '' && ($settings['sbp_phone'] !== '' || $settings['sbp_url'] !== '')) $methods[] = 'sbp';
    if ($settings['card_number'] !== '' && $settings['card_recipient'] !== '' && $settings['card_bank'] !== '') $methods[] = 'card';
    if ($entity && !empty($entity['company_name']) && !empty($entity['bank_account']) && !empty($entity['bic'])) $methods[] = 'invoice';
    return $methods;
}
