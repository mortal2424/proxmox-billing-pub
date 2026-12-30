<?php
declare(strict_types=1);

require_once __DIR__.'/node_credentials.php';

interface FinanceGateway {
    public function create(array $order): array;
    public function fetch(string $id): array;
}

final class YooCheckout implements FinanceGateway {
    public function __construct(private string $shop, private string $key, private string $origin) {}
    private function request(string $path, ?array $body=null, string $requestId=''): array {
        $curl=curl_init('https://api.yookassa.ru/v3/payments'.$path);
        curl_setopt_array($curl,[CURLOPT_USERPWD=>$this->shop.':'.$this->key,
            CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>12,
            CURLOPT_HTTPHEADER=>['Content-Type: application/json','Idempotence-Key: '.$requestId]]);
        if ($body!==null) curl_setopt($curl,CURLOPT_POSTFIELDS,json_encode($body,JSON_THROW_ON_ERROR));
        $result=curl_exec($curl);
        if (!$result || curl_getinfo($curl,CURLINFO_RESPONSE_CODE)!==200) throw new RuntimeException('Gateway unavailable');
        return json_decode($result,true,32,JSON_THROW_ON_ERROR);
    }
    public function create(array $order): array {
        return $this->request('',[
            'amount'=>['value'=>$order['amount'],'currency'=>'RUB'],'capture'=>true,
            'description'=>'HomeVlad #'.$order['id'],'metadata'=>['order'=>$order['id']],
            'confirmation'=>['type'=>'redirect','return_url'=>$this->origin.'/templates/billing.php?checkout='.$order['id'].'#topup']
        ],$order['id']);
    }
    public function fetch(string $id): array {
        return $this->request('/'.rawurlencode($id));
    }
}

function financeConfig(PDO $db): array {
    return $db->query('SELECT * FROM finance_config WHERE id=1')->fetch(PDO::FETCH_ASSOC);
}
function financeShop(PDO $db,bool $sandbox): array {
    $q=$db->prepare("SELECT merchant,origin,secret FROM finance_shops WHERE provider='yookassa' AND sandbox=?");
    $q->execute([(int)$sandbox]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: [];
}

function financeGateway(PDO $db,string $provider,string $merchant,bool $sandbox): FinanceGateway {
    $prefix=$sandbox?'HV_YOO_TEST_':'HV_YOO_LIVE_';
    $key=(string)getenv($prefix.'KEY');
    $origin=rtrim((string)(getenv('HV_FINANCE_URL') ?: getenv('HOMEVLAD_PUBLIC_URL')),'/');
    $shop=financeShop($db,$sandbox);
    if ($shop) {
        $key=decryptNodePassword($shop['secret']);
        $origin=$shop['origin'];
    }
    if ($provider!=='yookassa' || !ctype_digit($merchant) || $merchant!==($shop['merchant']??getenv($prefix.'SHOP'))
        || !str_starts_with($key,$sandbox?'test_':'live_') || !preg_match('~^https://[a-z0-9.-]+$~iD',$origin)
        || (!$sandbox && getenv('HV_FINANCE_LIVE')!=='1')) throw new RuntimeException('Gateway disabled');
    return new YooCheckout($merchant,$key,$origin);
}

function financeOrder(PDO $db,string $id): array {
    $q=$db->prepare('SELECT * FROM finance_orders WHERE id=?');
    $q->execute([$id]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: [];
}

// Only pass responses retrieved directly from the authenticated gateway.
function financeApply(PDO $db,string $id,array $result): void {
    $db->beginTransaction();
    try {
        $q=$db->prepare('SELECT * FROM finance_orders WHERE id=? FOR UPDATE');
        $q->execute([$id]);
        $o=$q->fetch(PDO::FETCH_ASSOC);
        if (!$o || !in_array($o['state'],['new','pending'],true)) { $db->rollBack(); return; }
        $remote=$result['id']??'';
        if (!is_string($remote) || !preg_match('/^[a-zA-Z0-9-]{1,64}$/D',$remote)
            || ($o['remote_id']!==null && $remote!==$o['remote_id'])
            || ($result['metadata']['order']??null)!==$id || ($result['test']??null)!==(bool)$o['sandbox']
            || ($result['amount']['currency']??null)!=='RUB' || ($result['amount']['value']??null)!==$o['amount']
            || (float)$o['amount']<=0) throw new RuntimeException('Gateway mismatch');
        $state=match ($result['status']??'') {
            'succeeded'=>($result['paid']??false)===true?'paid':'review',
            'canceled'=>'canceled','pending','waiting_for_capture'=>'pending',default=>'review'
        };
        $pid=null;
        if ($state==='paid' && !$o['sandbox']) {
            $user=$db->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');
            $user->execute([$o['user_id']]);
            if (!$user->fetchColumn()) throw new RuntimeException('Missing account');
            $db->prepare("INSERT INTO payments(user_id,amount,description,payment_method,status,paid_at)
                VALUES(?,?,?,?,'completed',NOW())")->execute([$o['user_id'],$o['amount'],'Online #'.$id,$o['provider']]);
            $pid=$db->lastInsertId();
            $db->prepare('SET @hv_finance_source=?')->execute([$o['provider'].':'.$id]);
            $credit=$db->prepare('UPDATE users SET balance=COALESCE(balance,0)+CAST(? AS DECIMAL(10,2)) WHERE id=? AND COALESCE(balance,0)+CAST(? AS DECIMAL(10,2))<=99999999.99');
            $credit->execute([$o['amount'],$o['user_id'],$o['amount']]);
            if ($credit->rowCount()!==1) throw new RuntimeException('Balance overflow');
            $db->prepare("INSERT INTO balance_history(user_id,amount,operation_type,description) VALUES(?,?,'payment',?)")
                ->execute([$o['user_id'],$o['amount'],'Online #'.$id]);
        }
        $db->prepare('UPDATE finance_orders SET remote_id=?,state=?,payment_id=?,checked_at=NOW() WHERE id=?')
            ->execute([$remote,$state,$pid,$id]);
        $db->commit();
    } catch(Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    } finally { $db->exec('SET @hv_finance_source=NULL'); }
}

function financeSync(PDO $db,array $o): ?string {
    if (!in_array($o['state'],['new','pending'],true)) return null;
    if (!$o['remote_id'] && strtotime($o['created_at'])<time()-20*3600) {
        $db->prepare("UPDATE finance_orders SET state='review' WHERE id=? AND state='new'")->execute([$o['id']]);
        return null;
    }
    $gateway=financeGateway($db,$o['provider'],$o['merchant'],(bool)$o['sandbox']);
    $result=$o['remote_id']?$gateway->fetch($o['remote_id']):$gateway->create($o);
    financeApply($db,$o['id'],$result);
    $url=$result['confirmation']['confirmation_url']??'';
    return preg_match('~^https://(?:[a-z0-9-]+[.])*(?:yookassa|yoomoney)[.]ru/~iD',$url)?$url:null;
}

function financeExport(PDO $db,int $after): string {
    $q=$db->prepare('SELECT * FROM finance_journal WHERE id>? ORDER BY id LIMIT 1000');
    $q->execute([$after]);
    $data=$q->fetchAll(PDO::FETCH_ASSOC);
    return json_encode(['schema'=>'homevlad.journal.v1','currency'=>'RUB','after'=>$after,
        'next'=> $data ? end($data)['id'] : $after,'entries'=>$data],JSON_THROW_ON_ERROR);
}
