<?php
require_once __DIR__.'/ProxmoxApiClient.php';
require_once __DIR__.'/service_images.php';
require_once __DIR__.'/guest_operation_lock.php';

function nodePreparedForPlacement(array $node): bool
{
    // Legacy schemas remain usable until the explicit migration is applied.
    return !array_key_exists('setup_state',$node) || $node['setup_state']==='ready';
}

function nodeSetupPaths(): array
{
    $directory=getenv('HOMEVLAD_NODE_SETUP_DIR')?:dirname(__DIR__,2).'/.node-setup';
    if (!str_starts_with($directory,'/') || is_link($directory) || !is_dir($directory) || (fileperms($directory)&0077)!==0) throw new RuntimeException('Не настроен приватный SSH-каталог подготовки нод');
    foreach (['id_ed25519','known_hosts'] as $name) if (!is_file($directory.'/'.$name) || is_link($directory.'/'.$name) || !is_readable($directory.'/'.$name)) throw new RuntimeException('Отсутствуют SSH-ключ или доверенные ключи нод');
    if ((fileperms($directory.'/id_ed25519')&0077)!==0) throw new RuntimeException('Нарушены права приватного SSH-ключа');
    return [$directory.'/id_ed25519',$directory.'/known_hosts'];
}

function nodeSetupCommand(array $node, array $paths): array
{
    $host=(string)$node['hostname']; $name=(string)$node['node_name']; $token=(string)$node['username']; $port=(int)($node['ssh_port']??22);
    if ((!filter_var($host,FILTER_VALIDATE_IP) && !filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)) || $host[0]==='-' ||
        !preg_match('/^[A-Za-z0-9_.-]+$/D',$name) || !preg_match('/^[A-Za-z0-9_.-]+@[A-Za-z0-9_.-]+![A-Za-z0-9_.-]+$/D',$token) || $port<1 || $port>65535) throw new InvalidArgumentException('Некорректные параметры подготовки ноды');
    return ['/usr/bin/ssh','-F','/dev/null','-i',$paths[0],'-p',(string)$port,'-o','BatchMode=yes','-o','IdentitiesOnly=yes',
        '-o','StrictHostKeyChecking=yes','-o','UserKnownHostsFile='.$paths[1],'-o','ConnectTimeout=10','-o','ServerAliveInterval=10','-o','ServerAliveCountMax=2',
        'root@'.$host,'homevlad-setup '.$name.' '.$token];
}

function performNodeSetup(PDO $pdo, int $id,array $input): void
{
    $zone=(int)nodeProfileRow($pdo,$id)['cluster_id'];
    withGuestOperationLocks(['placement-zone:'.$zone,'placement-node:'.$id,'private-network-node:'.$id],function()use($pdo,$id,$input){
        $find=$pdo->prepare('SELECT * FROM proxmox_nodes WHERE id=?'); $find->execute([$id]); $node=$find->fetch(PDO::FETCH_ASSOC);
        if (!$node) throw new DomainException('Нода не найдена');
        $chosen=nodeProfileInput($node,$input);
        $command=nodeSetupCommand($node,nodeSetupPaths());
        $pdo->prepare("UPDATE proxmox_nodes SET setup_state='running',setup_message=NULL WHERE id=?")->execute([$id]);
        try {
            $process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
            if (!is_resource($process)) throw new RuntimeException('Не удалось запустить подготовку');
            fclose($pipes[0]); stream_set_blocking($pipes[1],false); stream_set_blocking($pipes[2],false);
            $output=''; $deadline=microtime(true)+300; $exit=-1;
            try {
                do {
                    $output.=stream_get_contents($pipes[1]); stream_get_contents($pipes[2]);
                    if (strlen($output)>65536) throw new RuntimeException('Слишком большой ответ подготовки');
                    $status=proc_get_status($process);
                    if (!$status['running']) { $exit=$status['exitcode']; break; }
                    if (microtime(true)>$deadline) throw new RuntimeException('Подготовка ещё выполняется. Проверьте состояние ноды перед повтором');
                    usleep(100000);
                } while (true);
                $output.=stream_get_contents($pipes[1]);
            } finally {
                $status=proc_get_status($process); if ($status['running']) proc_terminate($process);
                fclose($pipes[1]); fclose($pipes[2]); proc_close($process);
            }
            if ($exit!==0) throw new RuntimeException('Подготовка не выполнена. Проверьте установку bootstrap-скрипта, SSH-доступ и доверенный ключ хоста');
            $result=json_decode(trim($output),true,16,JSON_THROW_ON_ERROR);
            if (($result['node']??'')!==$node['node_name'] || ($result['token']??'')!==$node['username'] || empty($result['ready'])) throw new RuntimeException('Нода не подтвердила настройку');
            if(empty($result['network_services']))throw new RuntimeException('Обновите bootstrap-скрипты ноды до текущей версии панели и повторите настройку NAT/DHCP');
            $candidate=$node;
            if (isset($result['secret'])) {
                if (!is_string($result['secret']) || !preg_match('/^[A-Za-z0-9_.~=-]{1,255}$/D',$result['secret'])) throw new RuntimeException('Некорректный результат подготовки API');
                $candidate['password']=encryptNodePassword($result['secret']);
            }
            $api=new ProxmoxApiClient($candidate); $base='/nodes/'.rawurlencode($node['node_name']);
            $permissions=$api->request('GET','/access/permissions',['path'=>$base]);
            // Permission values indicate propagation; zero still grants access at this exact path.
            if (!isset($permissions[$base]['Sys.Modify'],$permissions[$base]['Sys.Audit'])) throw new RuntimeException('Права API ноды не подтверждены');
            $api->request('GET',$base.'/status'); $api->request('GET',$base.'/qemu'); $api->request('GET',$base.'/lxc');
            nodeCheckStorage($api,$node['node_name'],$chosen);
            // SSH/setup can outlive MySQL wait_timeout; no transaction spans the remote operation.
            $pdo=(new Database())->getConnection();
            $pdo->prepare("UPDATE proxmox_nodes SET password=?,setup_state='ready',setup_message='Настройка и доступ API проверены',setup_at=NOW() WHERE id=? AND hostname=? AND node_name=? AND username=? AND password=? AND api_port=? AND ssh_port=?")
                ->execute([$candidate['password'],$id,$node['hostname'],$node['node_name'],$node['username'],$node['password'],$node['api_port'],$node['ssh_port']]);
            if ($pdo->query('SELECT ROW_COUNT()')->fetchColumn()!=1) throw new RuntimeException('Подключение ноды изменилось во время настройки');
            $pdo->beginTransaction();
            try {
                nodeProfileRow($pdo,$id,true);
                nodeApplyProfile($pdo,$node,$chosen,true);
                $pdo->commit();
            } catch(Throwable $e) {
                if($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        } catch (Throwable $e) {
            try {
                $pdo=(new Database())->getConnection();
                $pdo->prepare("UPDATE proxmox_nodes SET setup_state='failed',setup_message='Настройка не подтверждена. Проверьте SSH и API' WHERE id=?")->execute([$id]);
            } catch(Throwable $databaseError) { error_log('Node setup status write unavailable id='.$id); }
            error_log('Node setup failed id='.$id.' class='.get_class($e)); throw $e;
        }
    });
}
