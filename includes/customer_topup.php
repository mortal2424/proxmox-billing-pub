<?php

function createCustomerTopup(PDO $pdo, int $userId, array $input, array $methods): array
{
    $amount = $input['amount'] ?? null;
    $method = $input['payment_method'] ?? null;
    $request = $input['topup_request'] ?? null;
    if (!is_string($amount) || !preg_match('/^[0-9]{1,5}$/D', $amount) || (int)$amount < 50 || (int)$amount > 50000) {
        throw new InvalidArgumentException('Укажите целую сумму от 50 до 50 000 ₽');
    }
    if (!in_array($method, $methods, true) || !is_string($request) || !preg_match('/^[a-f0-9]{32}$/D', $request)) {
        throw new InvalidArgumentException('Обновите форму и выберите способ оплаты');
    }
    $reference = 'HV-' . $request;
    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');
        $lock->execute([$userId]);
        if (!$lock->fetchColumn()) throw new RuntimeException('Аккаунт не найден');
        $find = $pdo->prepare('SELECT * FROM payments WHERE user_id=? AND control_word=?');
        $find->execute([$userId, $reference]);
        $payment = $find->fetch(PDO::FETCH_ASSOC);
        if ($payment) {
            if ((float)$payment['amount'] !== (float)$amount || $payment['payment_method'] !== $method) {
                throw new DomainException('Заявка уже создана с другими параметрами. Обновите страницу для нового платежа');
            }
        } else {
            $invoice = $method === 'invoice' ? 'INV-' . date('Ymd') . '-' . $userId . '-' . substr($request, 0, 8) : null;
            $insert = $pdo->prepare("INSERT INTO payments (user_id,amount,description,status,control_word,payment_method,invoice_number,created_at)
                VALUES (?,?,?,'pending',?,?,?,NOW())");
            $insert->execute([$userId, $amount, $method === 'invoice' ? 'Пополнение по счёту' : ($method === 'sbp' ? 'Пополнение через СБП' : 'Пополнение переводом на карту'), $reference, $method, $invoice]);
            $payment = ['id'=>(int)$pdo->lastInsertId(), 'amount'=>$amount, 'control_word'=>$reference, 'payment_method'=>$method, 'invoice_number'=>$invoice];
        }
        $pdo->commit();
        return $payment;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
