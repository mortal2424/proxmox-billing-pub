<?php
declare(strict_types=1);
require_once __DIR__.'/dns_config.php';
require_once __DIR__.'/dns_checks.php';

const HV_RDNS_CACHE=__DIR__.'/../logs/reverse-dns.json';
const HV_RDNS_REFRESH=__DIR__.'/../logs/reverse-dns.refresh';

function hvReversePrefix(string $zone): array
{
    $v6=str_ends_with($zone,'.ip6.arpa');
    $labels=array_reverse(explode('.',substr($zone,0,-strlen($v6?'.ip6.arpa':'.in-addr.arpa'))));
    $bits=count($labels)*($v6?4:8);
    $ip=$v6 ? inet_ntop(hex2bin(str_pad(implode('',$labels),32,'0')))
            : implode('.',array_pad($labels,4,'0'));
    return [$ip.'/'.$bits, (bool)filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_GLOBAL_RANGE)];
}

function hvReverseCache(array $ns): array
{
    $data=json_decode((string)@file_get_contents(HV_RDNS_CACHE),true);
    return ($data['ns']??null)===$ns ? $data['results'] : [];
}

function hvReverseReply(array $reply,string $zone,array $expected): array
{
    $code=$reply['Status']??null;
    if($code===3) return ['bad','NXDOMAIN'];
    if($code!==0) return ['unknown',match($code){
        2=>'SERVFAIL',5=>'REFUSED',null=>'Нет ответа',default=>'Ошибка DNS '.$code
    }];
    $hosts=hvDnsRecords($reply,$zone,2);
    if(!$hosts) return ['bad','Нет NS для зоны'];
    sort($hosts);
    sort($expected);
    return [$hosts===$expected?'ok':'bad',implode(', ',$hosts)];
}

function hvReverseRun(PDO $db): void
{
    if(!(int)$db->query("SELECT GET_LOCK('hv_reverse_dns',0)")->fetchColumn()) return;
    try {
        $config=dnsConfig($db);
        $ns=dnsList($config['nameservers']);
        if(!$ns) return;
        $zones=dnsList($config['reverse_zones'],true);
        $results=array_intersect_key(hvReverseCache($ns),array_flip($zones));
        $requested=(int)@filemtime(HV_RDNS_REFRESH);
        $due=max(time()-900,$requested);
        usort($zones,fn($a,$b)=>($results[$a]['at']??0)<=>($results[$b]['at']??0));
        $stop=microtime(true)+32;
        foreach($zones as $zone){
            if(microtime(true)>=$stop) break;
            if(!hvReversePrefix($zone)[1] || ($results[$zone]['at']??0)>$due) continue;
            $checks=[];
            foreach(DNS_CHECK_ENDPOINTS as $provider=>$_){
                $checks[$provider]=hvReverseReply(hvDnsQuery($provider,$zone,'NS',microtime(true)+3),$zone,$ns);
            }
            $checks['parent']=hvDnsDelegation($zone,$ns,microtime(true)+8);
            $results[$zone]=['at'=>time(),'checks'=>$checks];
            $json=json_encode(compact('ns','results'),JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
            if(file_put_contents(HV_RDNS_CACHE.'.tmp',$json)===false || !rename(HV_RDNS_CACHE.'.tmp',HV_RDNS_CACHE))
                throw new RuntimeException('Cannot save reverse DNS checks');
        }
    } finally {
        $db->query("SELECT RELEASE_LOCK('hv_reverse_dns')");
    }
}
