<?php
declare(strict_types=1);

function accountPublicKey(string $line): array
{
    $line=trim($line);
    $invalid=new DomainException('Нужна одна строка публичного ключа OpenSSH из файла .pub (Ed25519, RSA или ECDSA).');
    if (strlen($line)>4096 || preg_match('/[\x00-\x08\x0a-\x1f]|PRIVATE KEY/',$line)) throw $invalid;
    $parts=preg_split('/[ \t]+/',$line,3);
    if (count($parts)<2 || strlen($parts[1])>1900) throw $invalid;
    [$type,$encoded]=$parts;
    $blob=base64_decode($encoded,true);
    if (!$blob || base64_encode($blob)!==$encoded) throw $invalid;
    $offset=0;
    $read=static function() use ($blob,&$offset,$invalid) {
        if ($offset+4>strlen($blob)) throw $invalid;
        $len=unpack('N',substr($blob,$offset,4))[1];
        $offset+=4;
        if (!$len || $offset+$len>strlen($blob)) throw $invalid;
        $value=substr($blob,$offset,$len);
        $offset+=$len;
        return $value;
    };
    if ($read()!==$type) throw $invalid;
    if ($type==='ssh-ed25519') {
        $point=$read();
        if (strlen($point)!==32 || trim($point,"\0")==='') throw $invalid;
        if (function_exists('sodium_crypto_sign_ed25519_pk_to_curve25519')) {
            try { sodium_crypto_sign_ed25519_pk_to_curve25519($point); }
            catch (Throwable $e) { throw $invalid; }
        }
    } elseif ($type==='ssh-rsa') {
        $e=$read(); $n=$read();
        if (strlen($e)>4 || ord($e[0])>127 || !(ord(substr($e,-1))&1) ||
            (strlen($e)===1 && ord($e)<3) || $n[0]!=="\0" || strlen($n)<257 ||
            strlen($n)>1025 || ord($n[1])<128 || !(ord(substr($n,-1))&1)) {
            throw new DomainException('Используйте RSA от 2048 до 8192 бит или Ed25519.');
        }
    } elseif (preg_match('/^ecdsa-sha2-(nistp256|nistp384|nistp521)$/D',$type,$match)) {
        $curve=$read(); $point=$read();
        if ($curve!==$match[1] || $point[0]!=="\x04" ||
            strlen($point)!==['nistp256'=>65,'nistp384'=>97,'nistp521'=>133][$curve]) throw $invalid;
        $prefix=['nistp256'=>'3059301306072a8648ce3d020106082a8648ce3d030107034200',
            'nistp384'=>'3076301006072a8648ce3d020106052b81040022036200',
            'nistp521'=>'30819b301006072a8648ce3d020106052b8104002303818600'][$curve];
        $der=base64_encode(hex2bin($prefix).$point);
        if (!openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n$der\n-----END PUBLIC KEY-----\n")) throw $invalid;
    } else throw $invalid;
    if ($offset!==strlen($blob)) throw $invalid;
    return ['key'=>$type.' '.$encoded,'fingerprint'=>'SHA256:'.rtrim(base64_encode(hash('sha256',$blob,true)),'=')];
}

function accountSshKeys(PDO $pdo,int $owner): array
{
    $q=$pdo->prepare('SELECT id,name,public_key,fingerprint,created_at FROM account_ssh_keys WHERE user_id=? ORDER BY id DESC');
    $q->execute([$owner]);
    return $q->fetchAll(PDO::FETCH_ASSOC);
}

function changeAccountSshKey(PDO $pdo,int $owner,array $input): void
{
    if ($input['ssh_action']==='remove') {
        $id=filter_var($input['key_id']??null,FILTER_VALIDATE_INT);
        if (!$id) throw new DomainException('Выберите ключ.');
        $q=$pdo->prepare('DELETE FROM account_ssh_keys WHERE user_id=? AND id=?');
        $q->execute([$owner,$id]);
        if (!$q->rowCount()) throw new DomainException('Ключ не найден.');
        return;
    }
    if ($input['ssh_action']!=='add' || !is_string($input['key_name']??null) || !is_string($input['public_key']??null)) {
        throw new DomainException('Проверьте название и ключ.');
    }
    $name=trim($input['key_name']);
    if (!preg_match('/^[^\p{C}]{1,80}$/uD',$name)) throw new DomainException('Введите название до 80 символов.');
    $key=accountPublicKey($input['public_key']);
    try {
        $q=$pdo->prepare('INSERT INTO account_ssh_keys(user_id,name,public_key,fingerprint) VALUES(?,?,?,?)');
        $q->execute([$owner,$name,$key['key'],$key['fingerprint']]);
    } catch (PDOException $e) {
        if (($e->errorInfo[1]??0)==1062) throw new DomainException('Такой ключ уже сохранён.');
        throw $e;
    }
}

function orderSshKeys(PDO $pdo,int $owner,array $input,bool $linuxCloud): array
{
    $mode=$input['access_method']??'password';
    if ($mode==='password' && !isset($input['ssh_key_ids'])) return [];
    $ids=$input['ssh_key_ids']??[];
    if ($mode!=='ssh' || !$linuxCloud || !is_array($ids) || !$ids) {
        throw new DomainException('Выберите SSH-ключи для Linux Cloud или переключитесь на пароль.');
    }
    $keys=[];
    $own=array_column(accountSshKeys($pdo,$owner),null,'id');
    foreach ($ids as $id) {
        if (!is_string($id) || !ctype_digit($id) || !isset($own[$id])) {
            throw new DomainException('Ключ недоступен. Обновите список и выберите заново.');
        }
        $keys[$id]=accountPublicKey($own[$id]['public_key'])['key'];
    }
    return array_values($keys);
}
