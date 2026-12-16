<?php
require_once __DIR__.'/guest_initial_password.php';
require_once __DIR__.'/node_setup.php';
require_once __DIR__.'/guest_operation_lock.php';

function guestResetLogin(array $vm, ?string $saved): string
{
    if (($vm['vm_type'] ?? '') === 'lxc') return 'root';
    if ($saved !== null && $saved !== '') return $saved;
    return strtolower((string)$vm['os_type']) === 'windows' ? 'Administrator' : 'root';
}

function guestPasswordChannel(array $node, int $vmid, #[SensitiveParameter] array $payload): void
{
    $cmd=nodeSetupCommand($node,nodeSetupPaths());
    $cmd[count($cmd)-1]='homevlad-password '.$node['node_name'].' '.$vmid;
    $input=json_encode($payload,JSON_THROW_ON_ERROR);
    $process=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['file','/dev/null','a']],$pipes);
    if (!is_resource($process)) throw new RuntimeException('SSH unavailable');
    $sent=fwrite($pipes[0],$input);
    fclose($pipes[0]);
    $reply=stream_get_contents($pipes[1],64);
    fclose($pipes[1]);
    $exit=proc_close($process);
    if ($sent!==strlen($input) || $exit!==0 || trim($reply)!==($payload['mode']==='check'?'ready':'changed')) {
        throw new RuntimeException('Password service unavailable');
    }
}

function applyGuestPassword(callable $request, callable $channel, string $node, int $vmid, string $login, #[SensitiveParameter] string $password, string $type='qemu'): void
{
    if (!in_array($type,['qemu','lxc'],true)) throw new DomainException('Неизвестный тип ресурса.');
    $base='/nodes/'.rawurlencode($node).'/'.$type.'/'.$vmid;
    $state=$request('GET',$base.'/status/current');
    if (($state['status'] ?? '') !== 'running' || !empty($state['lock']) || !empty($state['template'])
        || ($state['qmpstatus'] ?? 'running') !== 'running') {
        throw new DomainException('Для смены пароля запустите ресурс и дождитесь полной загрузки ОС.');
    }
    if ($type === 'qemu') {
        try {
            $request('POST',$base.'/agent/ping');
        } catch (Throwable $e) {
            throw new DomainException('QEMU Guest Agent недоступен. Проверьте, что служба запущена внутри ВМ.');
        }
    }
    $config=$request('GET',$base.'/config');
    if ($type==='lxc' && ($login!=='root' || empty($config['unprivileged']))) {
        throw new DomainException('Для LXC поддерживается только root в непривилегированном контейнере.');
    }
    $marker=trim($config['description'] ?? '');
    if (!preg_match('/^HomeVlad provisioning [a-f0-9]{32}$/D',$marker)) {
        throw new DomainException('Смена пароля доступна только для ресурсов, созданных панелью.');
    }
    $channel(['type'=>$type,'mode'=>'reset','marker'=>$marker,'login'=>$login,'password'=>$password]);
}

function guestPasswordRevision(int $guestId, ?string $ciphertext): string
{
    return hash('sha256', $guestId.':'.($ciphertext ?? 'none'));
}

function resetGuestOsPassword(PDO $pdo, array $vm, int $owner, string $expectedLogin, string $revision, bool $checkOnly=false): void
{
    $type=$vm['vm_type'];
    if (!in_array($type,['qemu','lxc'],true)) throw new DomainException('Неизвестный тип ресурса.');
    $nodeId=(int)$vm['node_id'];
    $vmid=(int)$vm['vm_id'];
    $id=(int)$vm['id'];
    $socket = getenv('HOMEVLAD_PASSWORD_SOCKET');
    if (PHP_SAPI !== 'cli' && $socket) {
        $stream = @stream_socket_client('unix://'.$socket,$errno,$error,3);
        if (!$stream) throw new RuntimeException('Служба смены пароля недоступна. Обратитесь в поддержку.');
        try {
            stream_set_timeout($stream,55);
            $message=json_encode(['action'=>$checkOnly?'check':'reset','id'=>$id,'owner'=>$owner,
                'login'=>$expectedLogin,'revision'=>$revision],JSON_THROW_ON_ERROR)."\n";
            if (fwrite($stream,$message)!==strlen($message)) throw new RuntimeException('Не удалось отправить запрос.');
            $reply=trim((string)fgets($stream,2048));
            if (str_starts_with($reply,'DENIED ')) throw new DomainException(substr($reply,7));
            if ($reply!=='OK') throw new RuntimeException('Смена пароля не подтверждена. Обновите страницу перед повтором.');
            return;
        } finally { fclose($stream); }
    }
    withGuestOperationLocks(["user:$owner","guest:$nodeId:$type:$vmid"],static function() use ($pdo,$nodeId,$vmid,$id,$owner,$expectedLogin,$type,$revision,$checkOnly) {
        $pdo->beginTransaction();
        try {
            $query=$pdo->prepare("SELECT v.vm_type, v.os_type, v.admin_managed, u.is_admin FROM vms v JOIN users u ON u.id=v.user_id
                WHERE v.id=? AND v.user_id=? AND v.node_id=? AND v.vm_id=? AND v.vm_type=?
                AND v.status IN ('running','stopped') AND u.is_active=1 FOR UPDATE");
            $query->execute([$id,$owner,$nodeId,$vmid,$type]);
            $guest=$query->fetch(PDO::FETCH_ASSOC);
            if (!$guest || ($guest['admin_managed'] && !$guest['is_admin'])) throw new DomainException('Изменение пароля недоступно.');
            $query=$pdo->prepare('SELECT username,ciphertext FROM guest_initial_passwords WHERE guest_id=? FOR UPDATE');
            $query->execute([$id]);
            $record=$query->fetch(PDO::FETCH_ASSOC);
            if (!hash_equals(guestPasswordRevision($id,$record['ciphertext'] ?? null),$revision)) {
                throw new DomainException('Пароль уже изменён. Обновите страницу перед повторной сменой.');
            }
            $login=guestResetLogin($guest,$record['username'] ?? null);
            if ($login !== $expectedLogin) throw new DomainException('Обновите страницу и проверьте имя пользователя.');
            $query=$pdo->prepare('SELECT * FROM proxmox_nodes WHERE id=? AND is_active=1');
            $query->execute([$nodeId]);
            $node=$query->fetch(PDO::FETCH_ASSOC);
            if (!$node) throw new DomainException('Нода недоступна.');
            $api=new ProxmoxApiClient($node,10);
            $password=generateGuestPassword();
            // Stage encrypted storage first. Other sessions only see the new value after agent success.
            saveGuestPassword($pdo,$id,$password,$login,true);
            applyGuestPassword([$api,'request'],static fn(#[SensitiveParameter] array $payload) =>
                guestPasswordChannel($node,$vmid,$checkOnly
                    ? ['mode'=>'check','type'=>$type,'marker'=>$payload['marker']] : $payload),$node['node_name'],$vmid,$login,$password,$type);
            if ($checkOnly) $pdo->rollBack();
            else $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($e instanceof DomainException) throw $e;
            error_log('Guest password reset not confirmed guest='.$id.' error='.get_class($e).' code='.(int)$e->getCode());
            throw new RuntimeException($e->getCode()===403
                ? 'Proxmox не разрешил смену пароля. Обратитесь к администратору.'
                : 'Смена пароля не подтверждена. Проверьте учётную запись и службу смены пароля в ОС. Если вход недоступен, обратитесь в поддержку.');
        }
    });
}
