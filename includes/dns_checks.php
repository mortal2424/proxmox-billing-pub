<?php
declare(strict_types=1);

const DNS_CHECK_ENDPOINTS = [
    'Google' => 'https://dns.google/resolve',
    'Cloudflare' => 'https://cloudflare-dns.com/dns-query',
];

function hvDnsQuery(string $provider, string $name, string $type, float $deadline): array
{
    $ms = min(2600, (int)(1000 * ($deadline - microtime(true))));
    if ($ms < 100) return [];
    $c = curl_init(DNS_CHECK_ENDPOINTS[$provider].'?'.http_build_query(compact('name','type')));
    curl_setopt_array($c, [
        CURLOPT_HTTPHEADER => ['Accept: application/dns-json'],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT_MS => 1400,
        CURLOPT_TIMEOUT_MS => $ms, CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
    ]);
    $body = curl_exec($c);
    $response = curl_getinfo($c, CURLINFO_RESPONSE_CODE) === 200 ? json_decode((string)$body,true) : null;
    return is_array($response) ? $response : [];
}

function hvDnsPublic(string $name, string $type, float $deadline): array
{
    foreach (DNS_CHECK_ENDPOINTS as $provider => $_) {
        $reply = hvDnsQuery($provider,$name,$type,$deadline);
        if (in_array($reply['Status'] ?? null,[0,3],true)) return $reply;
    }
    return [];
}

function hvDnsRecords(array $reply, string $name, int $type): array
{
    $results = [];
    foreach ($reply['Answer'] ?? [] as $r) {
        if ($r['type'] === $type && strtolower(rtrim($r['name'],'.')) === $name)
            $results[] = strtolower(rtrim($r['data'],'.'));
    }
    return array_values(array_unique($results));
}

function hvDnsSoa(array $reply, string $zone): array
{
    $status = $reply['Status'] ?? null;
    if ($status === null) return ['unknown','Нет ответа по HTTPS'];
    if ($status !== 0) return ['bad',[2=>'SERVFAIL',3=>'NXDOMAIN',5=>'REFUSED'][$status] ?? "Код DNS $status"];
    $soa = hvDnsRecords($reply,$zone,6);
    if (!$soa) return ['bad','NOERROR · SOA зоны не найдена'];
    $parts = preg_split('/\s+/', $soa[0]);
    return ['ok','NOERROR · '.rtrim($parts[0],'.').' · SOA №'.($parts[2] ?? '—')];
}

// Read a DNS name, allowing only backward compression pointers.
function hvDnsName(string $packet, int &$offset): string
{
    $pos = $offset;
    $end = null;
    $labels = [];
    for ($step=0; $step<128 && isset($packet[$pos]); $step++) {
        $size = ord($packet[$pos++]);
        if ($size === 0) {
            $offset = $end ?? $pos;
            return strtolower(implode('.', $labels));
        }
        if (($size & 192) === 192 && isset($packet[$pos])) {
            $ptr = (($size & 63) << 8) | ord($packet[$pos]);
            if ($ptr < 12 || $ptr >= $pos-1) break;
            $end ??= $pos+1;
            $pos = $ptr;
            continue;
        }
        if ($size > 63 || $pos+$size > strlen($packet)) break;
        $label = substr($packet,$pos,$size);
        if (!preg_match('/^[a-z0-9_-]+$/iD',$label)) break;
        $labels[] = $label;
        $pos += $size;
    }
    throw new UnexpectedValueException('Invalid DNS name');
}

function hvDnsReferral(string $zone, array $expected, string $packet, int $id): ?array
{
    if (strlen($packet)<12) return null;
    $h = unpack('nid/nflags/nqd/nan/nns/nar',$packet);
    if ($h['id']!==$id || $h['qd']!==1 || ($h['flags'] & 0xfa00)!==0x8000 ||
        !in_array($h['flags'] & 15,[0,3],true)) return null;
    $pos = 12;
    $actual = [];
    try {
        if (hvDnsName($packet,$pos)!==$zone || substr($packet,$pos,4)!==pack('nn',2,1)) return null;
        $pos += 4;
        for ($i=0;$i<$h['an']+$h['ns'];$i++) {
            $owner = hvDnsName($packet,$pos);
            if ($pos+10>strlen($packet)) return null;
            $rr = unpack('ntype/nclass/Nttl/nlen',$packet,$pos);
            $pos += 10;
            $end = $pos+$rr['len'];
            if ($end>strlen($packet)) return null;
            if ($owner===$zone && $rr['type']===2 && $rr['class']===1) {
                $actual[] = hvDnsName($packet,$pos);
                if ($pos!==$end) return null;
            }
            $pos = $end;
        }
    } catch (UnexpectedValueException $e) { return null; }
    if (!$actual) return ($h['flags'] & 1024) ? ['bad','Родительская зона не вернула NS'] : null;
    $actual = array_unique($actual);
    sort($actual);
    sort($expected);
    $match = $actual === $expected;
    return [$match?'ok':'bad', ($match?'NS совпадают':'NS отличаются').' · '.implode(', ',$actual)];
}

function hvDnsAskParent(string $zone, array $expected, string $ip): ?array
{
    $socket = @stream_socket_client("udp://$ip:53",$errno,$error,2);
    if (!$socket) return null;
    try {
        stream_set_timeout($socket,2);
        $id = random_int(0,65535);
        $query = pack('n6',$id,0,1,0,0,0);
        foreach (explode('.',$zone) as $label) $query .= chr(strlen($label)).$label;
        $query .= pack('Cnn',0,2,1);
        if (@fwrite($socket,$query)!==strlen($query)) return null;
        return hvDnsReferral($zone,$expected,(string)@fread($socket,4096),$id);
    } finally { fclose($socket); }
}

function hvDnsDelegation(string $zone, array $expected, float $deadline): array
{
    if (!$expected) return ['unknown','Не заданы NS панели'];
    $parent = explode('.', $zone,2)[1];
    $reply = hvDnsPublic($parent,'NS',$deadline);
    $hosts = hvDnsRecords($reply,$parent,2);
    // An intermediate label need not be a zone, e.g. cloud.z8.dvcloud.ru.
    if (!$hosts) {
        foreach ($reply['Authority'] ?? [] as $rr) {
            $apex = strtolower(rtrim($rr['name'],'.'));
            if ($rr['type'] === 6 && $apex !== '' && str_ends_with($parent,'.'.$apex)) {
                $hosts = hvDnsRecords(hvDnsPublic($apex,'NS',$deadline),$apex,2);
                break;
            }
        }
    }
    foreach (array_slice($hosts,0,2) as $host) {
        $ips = hvDnsRecords(hvDnsPublic($host,'A',$deadline),$host,1);
        foreach ($ips as $ip) {
            if (!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) continue;
            if (microtime(true) >= $deadline) break 2;
            $result = hvDnsAskParent($zone,$expected,$ip);
            if ($result) return $result;
            break;
        }
    }
    return ['unknown','Нет ответа от NS родительской зоны по IPv4'];
}

function hvDnsCheck(string $zone, array $expected): array
{
    $deadline = microtime(true)+14;
    $results = [];
    foreach (DNS_CHECK_ENDPOINTS as $provider => $_) {
        $results[$provider] = hvDnsSoa(hvDnsQuery($provider,$zone,'SOA',$deadline),$zone);
    }
    return ['Делегирование'=>hvDnsDelegation($zone,$expected,$deadline)] + $results;
}

function hvDnsCheckPtr(string $ip,string $expected): array
{
    if (!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_GLOBAL_RANGE)) return [];
    $reverse=str_contains($ip,':')
        ? implode('.',array_reverse(str_split(bin2hex(inet_pton($ip))))).'.ip6.arpa'
        : implode('.',array_reverse(explode('.',$ip))).'.in-addr.arpa';
    $report=[];
    foreach(DNS_CHECK_ENDPOINTS as $provider=>$_){
        $reply=hvDnsQuery($provider,$reverse,'PTR',microtime(true)+3);
        $targets=hvDnsRecords($reply,$reverse,12);
        $soa='';
        foreach($reply['Authority']??[] as $rr){
            if(($rr['type']??0)===6){ $soa=' · SOA '.rtrim(explode(' ',trim($rr['data']))[0],'.'); break; }
        }
        $report[$provider]=match($reply['Status']??null){
            0=>$targets ? [in_array(strtolower($expected),$targets,true)?'ok':'bad',implode(', ',$targets)]
                        : ['bad','Нет PTR'.$soa],
            3=>['bad','Имя не найдено (NXDOMAIN)'.$soa],
            2=>['warn','Ошибка DNS (SERVFAIL)'],
            default=>['warn','Нет ответа или запрос отклонён']
        };
    }
    return $report;
}
