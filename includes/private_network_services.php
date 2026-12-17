<?php
require_once __DIR__.'/node_setup.php';

function privateNetworkServicesSchema(PDO $pdo, bool $apply=false): array
{
    $fields=['nat_enabled'=>'TINYINT(1) NOT NULL DEFAULT 0','dhcp_enabled'=>'TINYINT(1) NOT NULL DEFAULT 0','services_state'=>"VARCHAR(16) NOT NULL DEFAULT 'off'"];
    $missing=[];
    foreach($fields as $key=>$definition) if(!$pdo->query("SHOW COLUMNS FROM private_networks LIKE '$key'")->fetch()) {
        $missing[]=$key;if($apply)$pdo->exec("ALTER TABLE private_networks ADD COLUMN `$key` $definition");
    }
    return ['ready'=>!$missing||$apply,'changed'=>(bool)$missing&&$apply];
}

function privateNetworkIsPrimaryReady(array $network): bool
{
    if ($network['state']!=='ready' || !empty($network['transport_port'])) return false;
    $services=!empty($network['nat_enabled']) || !empty($network['dhcp_enabled']);
    return ($network['services_state']??null)===($services?'ready':'off');
}

function privateNetworkServicePayload(array $network, bool $nat, bool $dhcp): array
{
    if(!preg_match('/^[a-f0-9]{32}$/D',(string)$network['marker'])||!preg_match('/^vmbr[0-9]{9}$/D',(string)$network['bridge']))throw new InvalidArgumentException('Некорректная сеть');
    return ['marker'=>$network['marker'],'bridge'=>$network['bridge'],'subnet'=>privateNetworkSubnet($network['subnet']),'nat'=>$nat,'dhcp'=>$dhcp];
}

function privateNetworkWorkerSocket(): string
{
    $socket=getenv('HOMEVLAD_NETWORK_SOCKET');
    if ($socket) return $socket;
    return !function_exists('proc_open') ? dirname(__DIR__,2).'/private/runtime/network.sock' : '';
}

function privateNetworkWorkerRequest(string $socket,array $network,string $action,array $config): array
{
    $stream=@stream_socket_client('unix://'.$socket,$errno,$error,3);
    if (!$stream) throw new DomainException('Служба приватных сетей временно недоступна. Обратитесь в поддержку.');
    try {
        stream_set_timeout($stream,130);
        $message=json_encode(['action'=>$action,'id'=>(int)$network['id'],'owner'=>(int)$network['user_id'],
            'marker'=>$network['marker'],'nat'=>$config['nat'],'dhcp'=>$config['dhcp']],JSON_THROW_ON_ERROR)."\n";
        if (fwrite($stream,$message)!==strlen($message)) throw new RuntimeException('Не удалось передать запрос сети.');
        $reply=json_decode((string)fgets($stream,4096),true);
        if (empty($reply['ready']) || ($reply['marker']??null)!==$config['marker']
            || ($action!=='remove' && (($reply['bridge']??null)!==$config['bridge']
            || ($reply['nat']??null)!==$config['nat'] || ($reply['dhcp']??null)!==$config['dhcp']))) {
            throw new RuntimeException('Служба приватных сетей не подтвердила операцию.');
        }
        return $reply;
    } finally { fclose($stream); }
}

function privateNetworkServiceRpc(array $node, array $network, string $action, ?bool $nat=null, ?bool $dhcp=null): array
{
    if(!in_array($action,['configure','remove','status'],true))throw new InvalidArgumentException('Некорректная операция');
    $configuration=privateNetworkServicePayload($network,$nat??!empty($network['nat_enabled']),$dhcp??!empty($network['dhcp_enabled']));
    if (PHP_SAPI!=='cli' && ($socket=privateNetworkWorkerSocket())!=='') {
        return privateNetworkWorkerRequest($socket,$network,$action,$configuration);
    }
    $command=nodeSetupCommand($node,nodeSetupPaths());
    $command[count($command)-1]='homevlad-network '.$node['node_name'].' '.$network['marker'];
    $process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($process))throw new RuntimeException('Не удалось подключиться к сервисам сети');
    $request=json_encode(['action'=>$action,'network'=>$configuration],JSON_THROW_ON_ERROR);
    fwrite($pipes[0],$request);fclose($pipes[0]);stream_set_blocking($pipes[1],false);stream_set_blocking($pipes[2],false);
    $output='';$error='';$exit=-1;$deadline=microtime(true)+120;
    try{
        do{
            $output.=stream_get_contents($pipes[1]);$error.=stream_get_contents($pipes[2]);
            if(strlen($output)+strlen($error)>65536)throw new RuntimeException('Ответ сервисов сети слишком большой');
            $status=proc_get_status($process);
            if(!$status['running']){$exit=$status['exitcode'];break;}
            if(microtime(true)>$deadline)throw new RuntimeException('Операция сети ещё не подтверждена. Обратитесь в поддержку перед повтором');
            usleep(100000);
        }while(true);
        $output.=stream_get_contents($pipes[1]);$error.=stream_get_contents($pipes[2]);
    }finally{$state=proc_get_status($process);if($state['running'])proc_terminate($process);fclose($pipes[1]);fclose($pipes[2]);proc_close($process);}
    if($exit!==0){error_log('Network service RPC failed marker='.$network['marker'].' action='.$action.' detail='.substr(str_replace(["\n","\r"],' ',$error),0,800));throw new RuntimeException('Сервисы сети не подтвердили операцию. Проверьте подготовку ноды или обратитесь в поддержку');}
    $result=json_decode(trim($output),true,16,JSON_THROW_ON_ERROR);
    if(($result['marker']??'')!==$network['marker']||empty($result['ready']))throw new RuntimeException('Сервисы сети недоступны');
    if($action!=='remove' && (($result['bridge']??'')!==$network['bridge'] || ($result['nat']??null)!==$configuration['nat'] || ($result['dhcp']??null)!==$configuration['dhcp']))throw new RuntimeException('Настройки сервисов сети не совпадают');
    return $result;
}

function configurePrivateNetworkServices(PDO $pdo, int $userId, int $id, bool $nat, bool $dhcp): void
{
    $network=privateNetworkOwned($pdo,$id,$userId);
    withGuestOperationLocks(['user:'.$userId,'private-network-node:'.$network['node_id']],function()use($pdo,$userId,$id,$nat,$dhcp){
        $network=privateNetworkOwned($pdo,$id,$userId);
        if (!empty($network['transport_port'])) throw new DomainException('Для межзонной сети маршрутизацию и DHCP настраивает администратор');
        $node=privateNetworkNode($pdo,(int)$network['node_id'],$userId);
        if($network['state']!=='ready')throw new DomainException('Сеть требует проверки');
        $api=new ProxmoxApiClient($node);$base='/nodes/'.rawurlencode($node['node_name']);
        privateNetworkBridgeSafe(privateNetworkInterfaces($api,$base)[$network['bridge']]??[],$network);
        $pdo->prepare("UPDATE private_networks SET services_state='applying' WHERE id=?")->execute([$id]);
        try{
            privateNetworkServiceRpc($node,$network,'configure',$nat,$dhcp);
            $pdo=(new Database())->getConnection();
            $pdo->prepare('UPDATE private_networks SET nat_enabled=?,dhcp_enabled=?,services_state=? WHERE id=? AND user_id=?')->execute([(int)$nat,(int)$dhcp,($nat||$dhcp)?'ready':'off',$id,$userId]);
        }catch(Throwable $e){
            try{$pdo=(new Database())->getConnection();$pdo->prepare("UPDATE private_networks SET services_state='attention' WHERE id=?")->execute([$id]);}catch(Throwable $ignored){}
            throw $e;
        }
    });
}
