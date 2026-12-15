<?php
require_once __DIR__.'/guest_ip.php';

function externalNetworkFields(string $value): array
{
    $fields=[];
    foreach (explode(',',$value) as $part) {
        $pair=explode('=',$part,2);
        if (count($pair)===2) $fields[$pair[0]]=$pair[1];
    }
    return $fields;
}

function externalNetworkDetails(array $config,array $interfaces,string $slot='net0'): ?array
{
    $nic=externalNetworkFields((string)($config[$slot]??''));
    $bridge=$nic['bridge']??'';
    if (!preg_match('/^[A-Za-z0-9_.-]{1,15}$/D',$bridge)) return null;
    $mac='';
    foreach ($nic as $value) {
        if (preg_match('/^(?:[0-9a-f]{2}:){5}[0-9a-f]{2}$/iD',$value)) {
            $mac=strtoupper($value);
            break;
        }
    }
    $static=externalNetworkFields((string)($config['ipconfig'.substr($slot,3)]??''))+$nic;
    $assigned=guestIpAddresses([['inet'=>$static['ip']??'', 'inet6'=>$static['ip6']??'']]);
    foreach ($interfaces as $interface) {
        if (!is_array($interface)) continue;
        $address=strtoupper((string)($interface['hardware-address']??$interface['hwaddr']??''));
        if (($mac!=='' && $address===$mac) ||
            ($address==='' && isset($nic['name']) && ($interface['name']??null)===$nic['name'])) {
            $assigned=guestIpAddresses([$interface])??$assigned;
        }
    }
    return ['name'=>$bridge,'mac'=>$mac,'ip'=>$assigned,'vlan'=>(int)($nic['tag']??0)];
}
