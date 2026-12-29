<?php
declare(strict_types=1);
require_once __DIR__.'/project_services.php';

function dnsTypeSnapshot(): ?array
{
    $path=dirname(__DIR__).'/logs/dns-types.json';
    if (!is_readable($path) || filemtime($path)<time()-300) return null;
    $types=json_decode((string)@file_get_contents($path),true);
    return is_array($types) && array_is_list($types) ? $types : null;
}

function dnsRecordTypes(): ?array
{
    $types=dnsTypeSnapshot();
    return $types===null ? null : array_values(array_intersect($types,PS_DNS_TYPES));
}

function dnsProof(array $zone): string
{
    return 'hv-'.hash_hmac('sha256','dns-proof:'.$zone['project_id'].':'.$zone['id'].':'.$zone['name'],nodeCredentialKey());
}

function dnsInternal(string $zone): bool
{
    return (bool)preg_match('/\.(test|internal|local)$/iD', $zone);
}

function dnsNeedsTxt(string $zone): bool
{
    $zone = psDomain($zone);
    return !dnsInternal($zone) && substr_count($zone, '.') === 1;
}

function dnsList(string $raw, bool $reverse=false): array
{
    $result=[];
    foreach (preg_split('/[\s,]+/',trim($raw),-1,PREG_SPLIT_NO_EMPTY) as $entry) {
        $entry=psDomain($entry);
        if ($reverse) {
            if (!preg_match('/^(?:(?:[0-9]|[1-9][0-9]|1[0-9]{2}|2[0-4][0-9]|25[0-5])\.){1,3}in-addr\.arpa$|^(?:[0-9a-f]\.){1,31}ip6\.arpa$/D',$entry))
                throw new DomainException('Укажите обратную зону IPv4 или IPv6 в формате ARPA.');
        } elseif (!preg_match('/\.[a-z]{2,}$/D',$entry) || str_ends_with($entry,'.arpa')) {
            throw new DomainException('Укажите полные имена серверов DNS.');
        }
        $result[$entry]=$entry;
    }
    if (count($result)>($reverse?256:8)) throw new DomainException('Слишком много записей.');
    return array_values($result);
}

function dnsConfig(PDO $db): array
{
    return $db->query('SELECT nameservers,reverse_zones FROM dns_config WHERE id=1')->fetch(PDO::FETCH_ASSOC)
        ?: ['nameservers'=>'','reverse_zones'=>''];
}

function dnsGuestZones(PDO $db,int $owner,int $project): array
{

    return array_column(psRows($db,"SELECT s.id,s.name FROM project_services s JOIN proxmox_clusters z ON z.id=s.cluster_id
        WHERE s.owner_id=? AND s.project_id=? AND s.kind='dns' AND s.state='active'
        AND z.is_active=1 AND FIND_IN_SET('dns',z.service_flags)
        AND EXISTS(SELECT 1 FROM proxmox_nodes n WHERE n.cluster_id=z.id AND n.is_active=1 AND n.available_for_users=1 AND n.setup_state='ready' AND (n.service_profile IS NULL OR FIND_IN_SET('dns',n.service_profile))) ORDER BY s.name",[$owner,$project]),'name','id');
}
