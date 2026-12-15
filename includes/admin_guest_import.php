<?php
require_once __DIR__.'/guest_operation_lock.php';
require_once __DIR__.'/ProxmoxApiClient.php';

function assertGuestCanBeDeleted(array $vm): void
{
    if (!empty($vm['admin_managed'])) throw new DomainException('Административную ВМ нельзя удалить из личного кабинета. Управляйте её регистрацией в разделе «Административные ВМ»');
}

function removeAdministrativeGuestRegistration(PDO $pdo, int $id): void
{
    $query=$pdo->prepare('DELETE FROM vms_admin WHERE id=?'); $query->execute([$id]);
    if ($query->rowCount()!==1) throw new DomainException('Запись административной ВМ не найдена');
}

function addAdministrativeGuestToCabinet(PDO $pdo, int $recordId, int $administratorId, ?callable $clientFactory=null): int
{
    $q=$pdo->prepare('SELECT * FROM vms_admin WHERE id=?'); $q->execute([$recordId]); $source=$q->fetch(PDO::FETCH_ASSOC);
    if (!$source) throw new DomainException('Административная ВМ не найдена');
    return withGuestOperationLocks(['user:'.$administratorId,'guest:'.$source['node_id'].':qemu:'.$source['vm_id']],function()use($pdo,$source,$recordId,$administratorId,$clientFactory){
        $q=$pdo->prepare('SELECT * FROM proxmox_nodes WHERE id=? AND is_active=1'); $q->execute([$source['node_id']]); $node=$q->fetch(PDO::FETCH_ASSOC);
        if (!$node) throw new DomainException('Нода недоступна');
        $api=$clientFactory?$clientFactory($node):new ProxmoxApiClient($node); $base='/nodes/'.rawurlencode($node['node_name']).'/qemu/'.(int)$source['vm_id'];
        $config=$api->request('GET',$base.'/config'); $status=$api->request('GET',$base.'/status/current');
        if (!is_array($config) || !empty($config['template']) || !in_array($status['status']??'', ['running','stopped'],true)) throw new DomainException('ВМ является шаблоном или недоступна');
        $cpu=max(1,(int)($config['cores']??1)*(int)($config['sockets']??1)); $ram=max(1,(int)($config['memory']??$source['ram']));
        $pdo->beginTransaction();
        try {
            $q=$pdo->prepare('SELECT is_admin,is_active FROM users WHERE id=? FOR UPDATE'); $q->execute([$administratorId]); $account=$q->fetch(PDO::FETCH_ASSOC);
            if (!$account || !$account['is_admin'] || !$account['is_active']) throw new DomainException('Доступ запрещён');
            $q=$pdo->prepare('SELECT * FROM vms_admin WHERE id=? FOR UPDATE'); $q->execute([$recordId]); $current=$q->fetch(PDO::FETCH_ASSOC);
            if (!$current || $current['node_id']!=$source['node_id'] || $current['vm_id']!=$source['vm_id']) throw new DomainException('Регистрация ВМ изменилась');
            $q=$pdo->prepare('SELECT id,user_id,admin_managed FROM vms WHERE node_id=? AND vm_id=? FOR UPDATE'); $q->execute([$source['node_id'],$source['vm_id']]); $existing=$q->fetchAll(PDO::FETCH_ASSOC);
            if ($existing) {
                if (count($existing)!==1 || (int)$existing[0]['user_id']!==$administratorId || empty($existing[0]['admin_managed'])) throw new DomainException('ВМ уже зарегистрирована в личном кабинете другого владельца или как обычный ресурс');
                $pdo->commit(); return (int)$existing[0]['id'];
            }
            // A dedicated inactive zero-price tariff preserves the previous non-billable administrative status.
            $q=$pdo->prepare("INSERT INTO tariffs(name,cpu,ram,disk,price,is_active,is_custom,vm_type) VALUES(?,?,?,?,0,0,0,'qemu')");
            $q->execute(['Административная ВМ',$cpu,$ram,max(1,(int)$source['disk'])]); $tariffId=(int)$pdo->lastInsertId();
            $q=$pdo->prepare("INSERT INTO vms(user_id,vm_id,node_id,tariff_id,hostname,cpu,ram,disk,network,storage,status,vm_type,is_custom,admin_managed,source_admin_vm_id) VALUES(?,?,?,?,?,?,?,?,?,?,?,'qemu',0,1,?)");
            $q->execute([$administratorId,$source['vm_id'],$source['node_id'],$tariffId,$config['name']??$source['hostname'],$cpu,$ram,max(1,(int)$source['disk']),$source['network'],$source['storage'],$status['status'],$recordId]);
            $id=(int)$pdo->lastInsertId(); $pdo->commit(); return $id;
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    });
}
