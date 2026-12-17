<?php
declare(strict_types=1);

function serviceRuntimeReady(PDO $db): bool
{
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql') return false;
    return (bool)$db->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='managed_instances'")->fetchColumn();
}

function assertNotServiceTarget(PDO $db,int $guestId,?int $network=null): void
{
    if (!serviceRuntimeReady($db)) return;
    $q=$db->prepare('SELECT spec FROM managed_instances WHERE network_id IN (SELECT network_id FROM private_network_members WHERE vm_record_id=?) AND (? IS NULL OR network_id=?)');
    $q->execute([$guestId,$network,$network]);
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $json) {
        $spec=json_decode($json,true,32,JSON_THROW_ON_ERROR);
        if (isset($spec['targets'][$guestId])) throw new DomainException('Сервер используется балансировщиком. Сначала удалите его служебную ВМ.');
    }
}

function addServiceUsage(PDO $db,int $owner,array $usage): array
{
    if (!serviceRuntimeReady($db)) return $usage;
    $q=$db->prepare('SELECT COUNT(*) vm_count,SUM(vcpu) total_cpu,SUM(ram_mib) total_ram,SUM(disk_gib) total_disk FROM managed_instances WHERE user_id=?');
    $q->execute([$owner]);
    foreach ($q->fetch(PDO::FETCH_ASSOC) as $key=>$value) $usage[$key]=(int)$usage[$key]+(int)$value;
    return $usage;
}
