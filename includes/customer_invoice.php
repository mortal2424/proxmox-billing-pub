<?php

function customerInvoiceHtml(array $payment, array $user, array $entity, string $style): string
{
    $escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $style = in_array($style, ['classic', 'modern', 'compact'], true) ? $style : 'classic';
    $amount = number_format((float)$payment['amount'], 2, ',', ' ');
    $date = date('d.m.Y', strtotime($payment['created_at']));
    $company = $escape($entity['company_name'] ?? '');
    $invoice = $escape($payment['invoice_number']);
    $purpose = $escape('Пополнение лицевого счёта #' . $user['id'] . ', заявка #' . $payment['id'] . ', ' . $payment['control_word']);
    $bankRows = '';
    foreach (['bank_name'=>'Банк получателя', 'bic'=>'БИК', 'bank_account'=>'Расчётный счёт', 'tax_number'=>'ИНН', 'registration_number'=>'Регистрационный номер', 'legal_address'=>'Адрес'] as $key=>$label) {
        $bankRows .= '<tr><th>' . $label . '</th><td>' . $escape($entity[$key] ?? '') . '</td></tr>';
    }
    return '<!doctype html><html lang="ru"><meta charset="UTF-8"><style>
        @page { margin: 40px; } body { font-family: "DejaVu Sans", sans-serif; font-size:11px; color:#18333f; line-height:1.5; }
        h1 { font-size:23px; margin:18px 0 8px; } h2 { font-size:15px; } p { margin:7px 0; }
        .brand { font-size:17px; font-weight:bold; padding-bottom:14px; border-bottom:2px solid #477d74; }
        table { border-collapse:collapse; width:100%; margin:18px 0; table-layout:fixed; }
        th,td { border:1px solid #cfdbdf; padding:9px; text-align:left; word-wrap:break-word; }
        th { width:30%; background:#f2f6f6; } .amount { text-align:right; font-size:19px; font-weight:bold; }
        .note { color:#50636b; margin-top:22px; } .modern .hero { background:#e9f3f0; padding:20px; border-left:4px solid #477d74; }
        .compact { font-size:10px; } .compact th,.compact td { padding:6px; } .compact h1 { font-size:19px; }
        .service th { width:auto; } .service .price { text-align:right; width:25%; }
        </style><body class="' . $style . '"><div class="brand">' . $company . '</div>
        <div class="hero"><h1>Счёт на оплату № ' . $invoice . '</h1><p>от ' . $date . '</p></div>
        <h2>Получатель платежа</h2><table>' . $bankRows . '</table>
        <p><b>Плательщик</b> ' . $escape($user['full_name'] ?? $user['email'] ?? '') . '</p>
        <p><b>Лицевой счёт</b> #' . (int)$user['id'] . '</p>
        <table class="service"><tr><th>Назначение</th><th class="price">Сумма</th></tr><tr><td>' . $purpose . '</td><td class="price">' . $amount . ' ₽</td></tr></table>
        <p class="amount">К оплате ' . $amount . ' ₽</p>
        <p>Без НДС. Счёт действителен в течение 5 банковских дней с даты выставления.</p>
        <p class="note">Оплатите по указанным реквизитам. Скопируйте назначение платежа полностью. После перевода приложите платёжное поручение в обращение поддержки. Зачисление выполняется после проверки поступления.</p>
        <p>' . $escape($entity['director_position'] ?? '') . ' __________________ ' . $escape($entity['director_name'] ?? '') . '</p>
        <p class="note">Контакты ' . $escape($entity['contact_phone'] ?? '') . ' ' . $escape($entity['contact_email'] ?? '') . '</p>
        </body></html>';
}
