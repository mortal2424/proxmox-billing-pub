<?php
declare(strict_types=1);
require_once __DIR__.'/service_images.php';
require_once __DIR__.'/node_credentials.php';

function yvDir(): string
{
    $dir=imageStore(true).'/yandex';
    if (is_link($dir)||(!is_dir($dir)&&!@mkdir($dir,0700)&&!is_dir($dir))||(fileperms($dir)&0077)) throw new RuntimeException('Private vault unavailable');
    return $dir;
}

function yvWrite(string $name,string $bytes): void
{
    $path=yvDir().'/'.$name;
    $tmp=tempnam(yvDir(),'.write-');
    if (!$tmp || file_put_contents($tmp,$bytes)!==strlen($bytes) || !rename($tmp,$path)) throw new RuntimeException('Vault write failed');
}

function yvLoad(): array
{
    $file=yvDir().'/access.bin';
    if (!is_file($file)) return [];
    $raw=file_get_contents($file);
    $data=sodium_crypto_secretbox_open(substr($raw,24),substr($raw,0,24),hash_hkdf('sha256',nodeCredentialKey(),32,'homevlad-yandex-access-v1'));
    if ($data===false) throw new RuntimeException('Vault decryption failed');
    return json_decode($data,true,8,JSON_THROW_ON_ERROR);
}

function yvSave(array $cfg): void
{
    $nonce=random_bytes(24);
    yvWrite('access.bin',$nonce.sodium_crypto_secretbox(json_encode($cfg,JSON_THROW_ON_ERROR),$nonce,hash_hkdf('sha256',nodeCredentialKey(),32,'homevlad-yandex-access-v1')));
}

function yvState(): array
{
    $file=yvDir().'/status.json';
    return is_file($file)?json_decode(file_get_contents($file),true,16,JSON_THROW_ON_ERROR):[];
}

function yvRequest(string $token,string $method,string $url,?string $body=null,int $limit=1048576,int $redirects=3): array
{
    $api=$token!=='';
    if ($api && !str_starts_with($url,'https://cloud-api.yandex.net/v1/disk/resources')) throw new RuntimeException('Invalid Disk API endpoint');
    $parts=parse_url($url);
    if (($parts['scheme']??'')!=='https' || !preg_match('/^(?:[a-z0-9-]+\.)+yandex\.(?:ru|net|com)$/iD',$parts['host']??'') ||
        isset($parts['user']) || ($parts['port']??443)!==443) throw new RuntimeException('Invalid Disk endpoint');
    $response='';
    $c=curl_init($url);
    $headers=$api?['Authorization: OAuth '.$token,'Accept: application/json']:['Content-Type: application/octet-stream','Expect:'];
    curl_setopt_array($c,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
        CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>12,CURLOPT_TIMEOUT=>$api?30:600,
        CURLOPT_WRITEFUNCTION=>static function($c,$chunk)use(&$response,$limit){
            if (strlen($response)+strlen($chunk)>$limit) return 0;
            $response.=$chunk;return strlen($chunk);
        }]);
    if ($body!==null) curl_setopt($c,CURLOPT_POSTFIELDS,$body);
    if (curl_exec($c)===false) throw new RuntimeException('Disk network error',curl_errno($c));
    $status=curl_getinfo($c,CURLINFO_RESPONSE_CODE);
    // Only signed downloads can redirect. Never forward the OAuth header.
    if (!$api && $method==='GET' && $body===null && in_array($status,[301,302,303,307,308],true)) {
        $next=curl_getinfo($c,CURLINFO_REDIRECT_URL);
        if (!$next || $redirects<=0) throw new RuntimeException('Disk download redirect failed',$status);
        return yvRequest('','GET',$next,null,$limit,$redirects-1);
    }
    if ($status===401 || $status===403) throw new DomainException('Проверьте OAuth-токен и доступ к папке приложения.');
    if ($status===507) throw new DomainException('На Яндекс Диске недостаточно места.');
    return [$status,$response];
}

function yvApiUrl(string $endpoint,string $file,array $options=[]): string
{
    if (!in_array($endpoint,['/','/upload','/download'],true)) throw new InvalidArgumentException('Invalid Disk resource');
    $path='app:/HomeVlad'.($file!==''?'/'.$file:'');
    return 'https://cloud-api.yandex.net/v1/disk/resources'.rtrim($endpoint,'/').'?'
        .http_build_query(['path'=>$path]+$options,'','&',PHP_QUERY_RFC3986);
}

function yvApi(string $token,string $method,string $endpoint,string $file,array $options=[],array $allowed=[200]): array
{
    $url=yvApiUrl($endpoint,$file,$options);
    [$code,$raw]=yvRequest($token,$method,$url);
    if (!in_array($code,$allowed,true)) throw new RuntimeException('Disk API HTTP '.$code,$code);
    return [$code,$raw===''?[]:json_decode($raw,true,24,JSON_THROW_ON_ERROR)];
}

function yvConnect(string $token): void
{
    if (!preg_match('/^[a-zA-Z0-9._~-]{16,2048}$/D',$token)) throw new DomainException('Проверьте формат токена.');
    yvApi($token,'PUT','/','',[],[201,409]);
    [, $info]=yvApi($token,'GET','/','',['limit'=>1]);
    if (($info['type']??'')!=='dir') throw new DomainException('Нужна папка приложения HomeVlad.');
}

function yvGet(string $token,string $file): string
{
    [, $link]=yvApi($token,'GET','/download',$file);
    [$code,$data]=yvRequest('','GET',$link['href']??'',null,16777216+128);
    if ($code!==200) throw new RuntimeException('Disk download failed',$code);
    return $data;
}

function yvPut(string $token,string $file,string $blob): void
{
    [, $link]=yvApi($token,'GET','/upload',$file,['overwrite'=>'false']);
    [$status]=yvRequest('','PUT',$link['href']??'',$blob);
    if (!in_array($status,[200,201],true)) throw new RuntimeException('Disk upload failed',$status);
}

function yvSeal(string $key,string $context,string $plain): string
{
    $nonce=random_bytes(24);
    return $nonce.sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plain,$context,$nonce,$key);
}

function yvOpen(string $key,string $context,string $blob): string
{
    if (strlen($blob)<40) throw new RuntimeException('Incomplete part');
    $data=sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($blob,24),$context,substr($blob,0,24),$key);
    if ($data===false) throw new RuntimeException('Invalid part');
    return $data;
}
