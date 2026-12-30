<?php

function createCustomerTopup(PDO $pdo, int $userId, array $input, array $methods, ?string $fingerprint=null): array
{
    $amount = $input['amount'] ?? null;
    $method = $input['payment_method'] ?? null;
    $request = $input['topup_request'] ?? null;
    if (!is_string($amount) || !preg_match('/^[0-9]{1,5}$/D', $amount) || (int)$amount < 50 || (int)$amount > 50000) {
        throw new InvalidArgumentException('Укажите целую сумму от 50 до 50 000 ₽');
    }
    if (!in_array($method, ['sbp','invoice'],true) || !in_array($method, $methods, true) || !is_string($request) || !preg_match('/^[a-f0-9]{32}$/D', $request)) {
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
            if ($payment['status']!=='pending') throw new DomainException('Эта заявка уже обработана. Обновите страницу.');
            if ((float)$payment['amount'] !== (float)$amount || $payment['payment_method'] !== $method) {
                throw new DomainException('Заявка уже создана с другими параметрами. Обновите страницу для нового платежа');
            }
        } else {
            $invoice = $method === 'invoice' ? 'INV-' . date('Ymd') . '-' . $userId . '-' . substr($request, 0, 8) : null;
            $insert = $pdo->prepare("INSERT INTO payments (user_id,amount,description,status,control_word,payment_method,invoice_number,created_at)
                VALUES (?,?,?,'pending',?,?,?,NOW())");
            $insert->execute([$userId, $amount, $method === 'invoice' ? 'Пополнение по счёту' : 'Пополнение через СБП', $reference, $method, $invoice]);
            $newId=(int)$pdo->lastInsertId();
            if($fingerprint!==null) {
                $pdo->prepare('UPDATE payments SET topup_fingerprint=? WHERE id=?')->execute([$fingerprint,$newId]);
            }
            $payment = ['id'=>$newId, 'amount'=>$amount, 'control_word'=>$reference, 'payment_method'=>$method, 'invoice_number'=>$invoice];
        }
        $pdo->commit();
        return $payment;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function topupFingerprint(string $method,array $settings,array|false $entity): string
{
    $keys=$method==='sbp' ? ['sbp_recipient','sbp_phone','sbp_bank','sbp_url']
        : ['company_name','tax_number','bank_account','bic','bank_name','registration_number','legal_address'];
    $source=$method==='sbp'?$settings:$entity;
    return hash('sha256',json_encode(array_map(static fn($k)=>(string)($source[$k]??''),$keys),JSON_THROW_ON_ERROR));
}

function pendingCustomerTopup(PDO $pdo,int $userId,int $id,bool $lock=false): array
{
    $q=$pdo->prepare("SELECT * FROM payments WHERE id=? AND user_id=? AND status='pending'
        AND paid_at IS NULL AND payment_method IN ('sbp','invoice')".($lock?' FOR UPDATE':''));
    $q->execute([$id,$userId]);
    $row=$q->fetch(PDO::FETCH_ASSOC);
    if(!$row) throw new DomainException('Заявка недоступна или уже обработана.');
    return $row;
}

function cancelCustomerTopup(PDO $pdo,int $userId,int $id): void
{
    $pdo->beginTransaction();
    try {
        $row=pendingCustomerTopup($pdo,$userId,$id,true);
        if(!empty($row['payment_proof'])) throw new DomainException('К заявке приложен чек. Обратитесь в поддержку.');
        $q=$pdo->prepare("UPDATE payments SET status='failed',cancelled_at=NOW(),updated_at=NOW()
            WHERE id=? AND user_id=? AND status='pending' AND paid_at IS NULL");
        $q->execute([$id,$userId]);
        if($q->rowCount()!==1) throw new DomainException('Заявка уже обработана.');
        $pdo->commit();
    } catch(Throwable $e) {
        if($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
