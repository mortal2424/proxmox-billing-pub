<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/private_networks.php';


// Read-only fixed probe. The caller supplies neither a command nor a destination.
function probeGuestRoute(PDO $pdo,int $id,int $owner): array
{
    $q=$pdo->prepare("SELECT v.vm_id,v.node_id,v.vm_type FROM vms v JOIN users u ON u.id=v.user_id
        WHERE v.id=? AND v.user_id=? AND u.is_active=1 AND v.vm_type IN ('qemu','lxc') AND v.status='running'
        AND NOT EXISTS (SELECT 1 FROM vms x WHERE x.node_id=v.node_id AND x.vm_id=v.vm_id
        AND x.id<>v.id AND x.status<>'deleted')");
    $q->execute([$id,$owner]);
    $vm=$q->fetch(PDO::FETCH_ASSOC);
    if (!$vm) throw new DomainException('Unavailable guest');
    $node=privateNetworkNode($pdo,(int)$vm['node_id'],$owner);
    $api=new ProxmoxApiClient($node,5);
    $vmid=(int)$vm['vm_id'];
    $base='/nodes/'.rawurlencode($node['node_name']).'/'.$vm['vm_type'].'/'.$vmid;
    $config=$api->request('GET',$base.'/config',['current'=>1]);
    $marker=trim($config['description']??'');
    $lxc=$vm['vm_type']==='lxc';
    if (($lxc ? empty($config['unprivileged']) : empty($config['agent'])) || !preg_match('/^HomeVlad provisioning [a-f0-9]{32}$/D',$marker)) return ['reason'=>'agent'];
    $cmd=nodeSetupCommand($node,nodeSetupPaths());
    $cmd[count($cmd)-1]='homevlad-ip '.$node['node_name'].' '.$vmid;
    $proc=proc_open($cmd,[['pipe','r'],['pipe','w'],['file','/dev/null','a']],$pipes);
    if (!$proc) throw new RuntimeException('SSH unavailable');
    fwrite($pipes[0],json_encode(['mode'=>($lxc?'probe_lxc':'probe'),'marker'=>$marker],JSON_THROW_ON_ERROR));
    fclose($pipes[0]);
    $raw=stream_get_contents($pipes[1],1024);
    fclose($pipes[1]);
    if (proc_close($proc)!==0) throw new RuntimeException('Node unavailable');
    $samples=json_decode($raw,true);
    if (!is_array($samples) || count($samples)!==2) return ['reason'=>'agent'];
    foreach ($samples as $sample) {
        if (!in_array($sample['state']??null,['online','no_route','failed','unknown'],true)) throw new RuntimeException('Invalid probe');
    }
    return ['samples'=>$samples,'time'=>time()];
}

// The web caller holds the user and node locks. Resolve the target only from the database.
try {
    stream_set_timeout(STDIN,5);
    $request=json_decode((string)fgets(STDIN,1024),true,8,JSON_THROW_ON_ERROR);
    $action=$request['action']??'';
    if ($action==='probe' && is_int($request['id']??null) && is_int($request['owner']??null)) {
        echo json_encode(probeGuestRoute((new Database())->getConnection(),$request['id'],$request['owner']),JSON_THROW_ON_ERROR)."\n";
        exit;
    }
    if (!in_array($action,['configure','status','remove'],true)
        || !is_int($request['id']??null) || !is_int($request['owner']??null)
        || !is_bool($request['nat']??null) || !is_bool($request['dhcp']??null)) throw new DomainException('Invalid request');
    $pdo=(new Database())->getConnection();
    $owner=$request['owner'];
    $network=privateNetworkOwned($pdo,$request['id'],$owner);
    if (!empty($network['transport_port']) || !hash_equals($network['marker'],$request['marker']??'')
        || !$pdo->query("SELECT 1 FROM users WHERE id=$owner AND is_active=1")->fetchColumn()) throw new DomainException('Invalid network');
    $node=privateNetworkNode($pdo,(int)$network['node_id'],$owner);
    $api=new ProxmoxApiClient($node);
    $base='/nodes/'.rawurlencode($node['node_name']);
    privateNetworkBridgeSafe(privateNetworkInterfaces($api,$base)[$network['bridge']]??[],$network);
    if ($action==='configure') {
        $initial=$network['state']==='creating' && !$request['nat'] && !$request['dhcp'];
        if (!$initial && !($network['state']==='ready' && $network['services_state']==='applying')) throw new DomainException('Unexpected state');
    } else {
        if ($network['state']!=='ready') throw new DomainException('Network not ready');
        if ($action==='remove') privateNetworkAssertNoGuests($api,$base,$network['bridge']);
    }
    $reply=privateNetworkServiceRpc($node,$network,$action,$request['nat'],$request['dhcp']);
    echo json_encode($reply,JSON_THROW_ON_ERROR)."\n";
} catch (Throwable $e) {
    error_log('Network worker failed: '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());
    echo "{}\n";
}
