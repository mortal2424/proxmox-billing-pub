<?php
require_once __DIR__.'/l3vpn.php';

/** Only segments on this guest's node. The mutation also checks live Proxmox state. */
function guestNetworkChoices(PDO $pdo, array $vm, bool $includeConnected = false): array
{
    if (!privateNetworksReady($pdo)) return [];
    $vpn = l3vpnReady($pdo);
    $name = $vpn ? 'COALESCE(v.name,p.name)' : 'p.name';
    $kind = $vpn ? "IF(v.id IS NULL,'private','vpn')" : "'private'";
    $join = $vpn ? 'LEFT JOIN l3vpn_nodes n ON n.network_id=p.id AND n.node_id=p.node_id
        LEFT JOIN l3vpn_networks v ON v.id=n.vpn_id AND v.user_id=p.user_id' : '';
    $ready = $vpn ? "AND (p.transport_port IS NULL OR (v.state='active' AND n.state='ready'))"
        : (l3vpnTransportColumnExists($pdo) ? 'AND p.transport_port IS NULL' : '');
    $filter = $includeConnected ? '' : 'AND m.network_id IS NULL';
    if (isset($GLOBALS['hv_project_scope'])) $filter.=' AND p.project_id='.projectId();
    $stmt = $pdo->prepare("SELECT p.id, $name AS name, $kind AS kind, p.subnet, p.bridge, m.slot
        FROM private_networks p $join
        LEFT JOIN private_network_members m ON m.network_id=p.id AND m.vm_record_id=?
        WHERE p.user_id=? AND p.node_id=? AND p.state='ready' $ready
        $filter
        ORDER BY name,p.id");
    $stmt->execute([$vm['id'],$vm['user_id'],$vm['node_id']]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function guestManagedNetwork(PDO $pdo, array $vm, string $slot): int
{
    if (!privateNetworksReady($pdo)) return 0;
    $stmt=$pdo->prepare('SELECT p.id FROM private_network_members m JOIN private_networks p ON p.id=m.network_id
        WHERE m.vm_record_id=? AND m.slot=? AND p.user_id=? AND p.node_id=?');
    $stmt->execute([$vm['id'],$slot,$vm['user_id'],$vm['node_id']]);
    return (int)$stmt->fetchColumn();
}
