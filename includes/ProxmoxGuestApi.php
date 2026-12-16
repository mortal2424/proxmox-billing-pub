<?php
/** Restricted guest mutations. The callback must wait for asynchronous UPID tasks. */
final class ProxmoxGuestApi
{
    private Closure $request;
    public function __construct(callable $request, private string $node)
    {
        if (!preg_match('/^[A-Za-z0-9_.-]+$/D',$node)) throw new InvalidArgumentException('Некорректная нода');
        $this->request=Closure::fromCallable($request);
    }
    public function base($vmid,string $type): string
    {
        if (!in_array($type,['qemu','lxc'],true)||!preg_match('/^[1-9][0-9]{0,8}$/D',(string)$vmid)) {
            throw new InvalidArgumentException('Некорректный тип гостя или VMID');
        }
        return '/nodes/'.$this->node.'/'.$type.'/'.(int)$vmid;
    }
    public function config($vmid,string $type): array
    {
        $config=($this->request)('GET',$this->base($vmid,$type).'/config',[]);
        if(!is_array($config)||!preg_match('/^[a-f0-9]{40}$/iD',(string)($config['digest']??''))) {
            throw new RuntimeException('Не получена проверяемая конфигурация гостя');
        }
        if(!empty($config['lock'])||!empty($config['template']))throw new RuntimeException('Гость заблокирован или является шаблоном');
        return $config;
    }
    public function stopped($vmid,string $type): void
    {
        $status=($this->request)('GET',$this->base($vmid,$type).'/status/current',[]);
        if(($status['status']??'')!=='stopped')throw new RuntimeException('Сначала остановите ВМ или контейнер');
    }
    public static function diskKey(string $type,$disk): string
    {
        if($type==='lxc'&&in_array((string)$disk,['0','rootfs'],true))return 'rootfs';
        $key=ctype_digit((string)$disk)?'scsi'.$disk:(string)$disk;
        if($type!=='qemu'||!preg_match('/^(?:scsi(?:[0-9]|[12][0-9]|30)|virtio(?:[0-9]|1[0-5])|sata[0-5]|ide[0-3])$/D',$key)) {
            throw new InvalidArgumentException('Некорректный диск');
        }
        return $key;
    }
    public static function disk(array $config,string $key): array
    {
        $value=$config[$key]??null;
        if(!is_string($value)||str_contains($value,'media=cdrom')||
            !preg_match('/^([A-Za-z0-9_.-]+):([^,]+)(?:,|$)/D',$value,$volume)||
            !preg_match('/(?:^|,)size=([0-9]+(?:\.[0-9]+)?)([KMGT]?)(?:,|$)/D',$value,$size)) {
            throw new RuntimeException('Не удалось безопасно определить том и размер диска');
        }
        $units=[''=>1,'K'=>1024,'M'=>1048576,'G'=>1073741824,'T'=>1099511627776];
        $bytes=(float)$size[1]*$units[$size[2]];
        if(!is_finite($bytes)||$bytes<=0)throw new RuntimeException('Некорректный размер тома');
        return ['volume'=>$volume[1].':'.$volume[2], 'storage'=>$volume[1], 'bytes'=>$bytes];
    }
    public static function allocatedDisks(array $config,string $type): array
    {
        $volumes=[];
        foreach($config as$key=>$value){
            if(!preg_match($type==='lxc'?'/^(?:rootfs|mp[0-9]+)$/D':'/^(?:scsi|virtio|sata|ide)[0-9]+$/D',(string)$key))continue;
            if(!is_string($value)||str_contains($value,'media=cdrom')||$value==='none')continue;
            // LXC bind mounts are host paths, not allocated storage volumes.
            if($type==='lxc'&&str_starts_with($value,'/'))continue;
            $disk=self::disk($config,$key);$volumes[$disk['volume']]=['key'=>$key,'bytes'=>$disk['bytes']];
        }
        if(!$volumes)throw new RuntimeException('Не найдены диски для учёта ресурсов');
        return array_column($volumes, 'bytes', 'key');
    }

    public static function allocatedBytes(array $config,string $type): float
    {
        return (float)array_sum(self::allocatedDisks($config, $type));
    }

    public static function allocatedGiB(array $config,string $type): int
    {
        return (int)ceil(self::allocatedBytes($config,$type)/1073741824);
    }

    public static function networkSnapshot(callable $request, string $base, string $type, bool $after=false): array
    {
        $status=$request('GET',$base.'/status/current',[]);
        if (!in_array($status['status']??'', ['running','stopped'],true) || !empty($status['lock'])
            || in_array($status['qmpstatus']??'',['paused','suspended','prelaunch'],true)) {
            throw new DomainException('Ресурс занят или приостановлен. Проверьте состояние и повторите позже.');
        }
        $config=$request('GET',$base.'/config',[]);
        if (!is_array($config) || empty($config['digest']) || !empty($config['lock']) || !empty($config['template'])) {
            throw new DomainException('Конфигурация недоступна для изменения.');
        }
        if ($status['status']==='running') {
            $live=$request('GET',$base.'/config',['current'=>1]);
            if (!is_array($live) || empty($live['digest'])) throw new DomainException('Не удалось проверить активную конфигурацию.');
            foreach (array_unique(array_merge(array_keys($config),array_keys($live))) as $key) {
                if (preg_match('/^net[0-9]+$/D',(string)$key) && ($config[$key]??null)!==($live[$key]??null)) {
                    throw new DomainException('Proxmox отложил изменение сети. Проверьте отложенные изменения перед повтором.');
                }
            }
            if (!$after && $type==='qemu') {
                $flags=(string)($live['hotplug']??'1');
                if ($flags!=='1' && !in_array('network',explode(',',$flags),true)) {
                    throw new DomainException('Для этой ВМ отключено горячее изменение сети. Попросите администратора включить Network Hotplug.');
                }
            }
        }
        return $config;
    }

    public function addNetwork($vmid,string $type,$slot,string $bridge): void
    {
        $slot=preg_replace('/^net/','',(string)$slot);
        if(!preg_match('/^[0-9]$/D',$slot)||!preg_match('/^[A-Za-z0-9_.-]{1,15}$/D',$bridge))throw new InvalidArgumentException('Некорректный сетевой интерфейс');
        $base=$this->base($vmid,$type);
        $config=self::networkSnapshot($this->request,$base,$type);$key='net'.$slot;
        if(isset($config[$key]))throw new RuntimeException('Сетевой интерфейс уже существует');
        $value=$type==='qemu'?'virtio,bridge='.$bridge:'name=eth'.$slot.',bridge='.$bridge.',ip=dhcp,firewall=1';
        ($this->request)('PUT',$base.'/config',[$key=>$value,'digest'=>$config['digest']]);
        $actual=self::networkSnapshot($this->request,$base,$type,true);
        if (!in_array('bridge='.$bridge,explode(',',(string)($actual[$key]??'')),true)) {
            throw new DomainException('Не удалось подтвердить подключение сети.');
        }
    }

    public function removeNetwork($vmid, string $type, string $key): array
    {
        if (!preg_match('/^net[1-9][0-9]?$/D', $key) && !($type === 'qemu' && $key === 'net0')) {
            throw new InvalidArgumentException('Некорректный интерфейс или основной интерфейс контейнера');
        }
        $config = self::networkSnapshot($this->request,$this->base($vmid,$type),$type);
        if (!isset($config[$key])) {
            throw new RuntimeException('Интерфейс не найден');
        }
        $properties = self::networkRemovalKeys($config, $type, $key);
        ($this->request)('PUT', $this->base($vmid, $type) . '/config', [
            'delete' => implode(',', $properties), 'digest' => $config['digest'],
        ]);
        $after = self::networkSnapshot($this->request,$this->base($vmid,$type),$type,true);
        if (array_intersect($properties,array_keys($after))) {
            throw new RuntimeException('Не удалось подтвердить удаление интерфейса');
        }
        return $after;
    }

    public static function networkRemovalKeys(array $config, string $type, string $slot): array
    {
        $ip = 'ipconfig'.substr($slot,3);
        return $type === 'qemu' && isset($config[$ip]) ? [$slot,$ip] : [$slot];
    }

    public static function recordNetworkRemoval(PDO $pdo, array $vm, string $slot, array $after): void
    {
        if ($vm['vm_type'] !== 'qemu') return;
        $empty = !preg_grep('/^net[0-9]+$/D',array_keys($after));
        if ($slot === 'net0' || $empty) {
            $pdo->prepare("UPDATE vms SET network='',sdn=NULL,ip_address=NULL WHERE id=? AND user_id=?")
                ->execute([$vm['id'],$vm['user_id']]);
        }
    }

    public function diskStores(array $allowed): array
    {
        $stores=[];
        foreach (($this->request)('GET','/nodes/'.$this->node.'/storage',[]) as $row) {
            $name=$row['storage'] ?? '';
            if (empty($row['enabled']) || empty($row['active']) || !in_array($name,$allowed,true)
                || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]*$/D',$name)
                || !in_array('images',explode(',',(string)($row['content']??'')),true)) continue;
            $free=(int)floor(((float)($row['avail']??0)-67108864)/1073741824);
            if ($free>0) $stores[$name]=min(1048576,$free);
        }
        ksort($stores);
        return $stores;
    }

    /** A positive marker is required in addition to an unambiguous boot order. */
    public static function extraDiskSerial(array $config, int $vmid, string $key): ?string
    {
        if (!preg_match('/^scsi(?:[1-9]|[12][0-9]|30)$/D',$key) || !isset($config[$key])
            || !empty($config['protection']) || !empty($config['template']) || !empty($config['lock'])
            || !empty($config['args']) || !empty($config['kernel'])
            || !preg_match('/(?:^|,)serial=(HV[a-f0-9]{16})(?:,|$)/D',(string)$config[$key],$serial)) return null;
        $boot=(string)($config['boot']??'');
        if (!str_starts_with($boot,'order=')) return null;
        $order=explode(';',substr($boot,6));
        if (!in_array('scsi0',$order,true) || in_array($key,$order,true) ||
            (!empty($config['bootdisk']) && $config['bootdisk']!=='scsi0')) return null;
        try {
            $disk=self::disk($config,$key);
            $system=self::disk($config,'scsi0');
        } catch (RuntimeException $e) { return null; }
        if ($system['volume']===$disk['volume'] || str_contains($config[$key],'cloudinit')
            || !preg_match('~^[A-Za-z0-9_.-]+:(?:'.$vmid.'/)?vm-'.$vmid.'-disk-\d+(?:\.(?:raw|qcow2|vmdk))?$~D',$disk['volume'])) return null;
        return $serial[1];
    }

    /** Compare effective and pending devices before writing or changing billed capacity. */
    public function diskRuntime(int $vmid, array $config, bool $requireHotplug=true): bool
    {
        $base=$this->base($vmid,'qemu');
        $state=($this->request)('GET',$base.'/status/current',[]);
        if (!empty($state['lock']) || !empty($state['template'])) throw new DomainException('ВМ занята или является шаблоном.');
        if (($state['status']??null)==='stopped') return false;
        if (($state['status']??null)!=='running' || ($state['qmpstatus']??'running')!=='running') {
            throw new DomainException('ВМ меняет состояние или приостановлена. Повторите запрос позже.');
        }
        $active=($this->request)('GET',$base.'/config',['current'=>1]);
        if (!is_array($active) || empty($active['digest']) || !empty($active['lock']) || !empty($active['template'])) {
            throw new DomainException('Не удалось подтвердить активную конфигурацию ВМ.');
        }
        foreach (array_unique(array_merge(array_keys($config),array_keys($active))) as $key) {
            if (preg_match('/^(?:(?:scsi|sata|virtio|ide|unused)\d+|boot|bootdisk|scsihw|args|kernel|protection|hotplug)$/D',(string)$key)
                && ($config[$key]??null)!==($active[$key]??null)) {
                throw new DomainException('Активные диски или параметры загрузки отличаются от сохранённых. Проверьте отложенные изменения Proxmox. Не повторяйте операцию до сверки.');
            }
        }
        $flags=(string)($active['hotplug']??'1');
        if ($requireHotplug && $flags!=='1' && !in_array('disk',explode(',',$flags),true)) {
            throw new DomainException('На ВМ отключён Disk Hotplug. Включите его в настройках Proxmox или обратитесь к администратору.');
        }
        return true;
    }

    public function manageExtraDisk(int $vmid, string $key, string $digest, string $operation,
        string $target, array $allowed, int $expectedGiB): int
    {
        $base=$this->base($vmid,'qemu');
        $before=$this->config($vmid,'qemu');
        if (!hash_equals($before['digest'],$digest)) throw new DomainException('Конфигурация изменилась. Обновите страницу.');
        $serial=self::extraDiskSerial($before,$vmid,$key);
        if (!$serial) throw new DomainException('Операция разрешена только для дополнительных дисков панели вне порядка загрузки.');
        if (self::allocatedGiB($before,'qemu')!==$expectedGiB) throw new DomainException('Сначала сверьте объём дисков с поддержкой.');
        $disk=self::disk($before,$key);
        $total=self::allocatedBytes($before,'qemu');
        $running=$this->diskRuntime($vmid,$before,$operation==='delete_disk');
        if ($operation==='move_disk') {
            $stores=$this->diskStores($allowed);
            if ($target===$disk['storage'] || ($stores[$target]??0)*1073741824 < $disk['bytes']) {
                throw new DomainException('Выберите другое доступное хранилище с достаточным местом.');
            }
            ($this->request)('POST',$base.'/move_disk',['disk'=>$key,'storage'=>$target,'delete'=>1,'digest'=>$digest]);
        } elseif ($operation==='delete_disk') {
            ($this->request)($running?'POST':'PUT',$base.'/config',['delete'=>$key,'force'=>1,'digest'=>$digest]);
            $total-=$disk['bytes'];
        } else {
            throw new DomainException('Неизвестная операция с диском.');
        }
        $after=$this->config($vmid,'qemu');
        $this->diskRuntime($vmid,$after,false);
        $error='Изменение диска не подтверждено. Обновите список и обратитесь в поддержку перед повтором.';
        if (self::allocatedBytes($after,'qemu')!==$total || ($before['scsi0']!==($after['scsi0']??null))) {
            throw new RuntimeException($error);
        }
        if ($operation==='move_disk') {
            $moved=self::disk($after,$key);
            if ($moved['storage']!==$target || $moved['bytes']!==$disk['bytes']
                || self::extraDiskSerial($after,$vmid,$key)!==$serial) throw new RuntimeException($error);
        } elseif (isset($after[$key])) throw new RuntimeException($error);
        return self::allocatedGiB($after,'qemu');
    }

    public function createDisk(int $vmid, array $config, string $storage, int $size, array $allowed): int
    {
        if ($size<1 || $size>1048576 || $size>($this->diskStores($allowed)[$storage]??0)) {
            throw new DomainException('Хранилище недоступно или не хватает свободного места.');
        }
        $running=$this->diskRuntime($vmid,$config);
        $before=self::allocatedBytes($config,'qemu');
        for ($i=1;$i<=30;$i++) {
            $key='scsi'.$i;
            if (!array_key_exists($key,$config)) break;
        }
        if ($i>30) throw new DomainException('Нет свободных слотов SCSI.');
        ($this->request)($running?'POST':'PUT',$this->base($vmid,'qemu').'/config',[
            $key=>$storage.':'.$size.',serial=HV'.bin2hex(random_bytes(8)), 'digest'=>$config['digest']
        ]);
        $after=$this->config($vmid,'qemu');
        $this->diskRuntime($vmid,$after,false);
        $disk=self::disk($after,$key);
        if ($disk['storage']!==$storage || $disk['bytes']!==$size*1073741824.0
            || self::allocatedBytes($after,'qemu')!==$before+$disk['bytes']) {
            throw new RuntimeException('Новый диск требует сверки с Proxmox. Не повторяйте операцию до проверки.');
        }
        return self::allocatedGiB($after,'qemu');
    }

    public function resize($vmid,string $type,$disk,$newSize,string $storage=''): array
    {
        $key=self::diskKey($type,$disk);
        $size=filter_var($newSize,FILTER_VALIDATE_INT);
        if($size===false||$size<1||$size>1048576)throw new InvalidArgumentException('Некорректный размер диска');
        $config=$this->config($vmid,$type);$before=self::disk($config,$key);
        if($storage!==''&&$storage!==$before['storage'])throw new RuntimeException('Перенос хранилища не совмещается с увеличением диска');
        if($size*1073741824<$before['bytes'])throw new RuntimeException('Уменьшение диска запрещено');
        if($size*1073741824>$before['bytes']) {
            ($this->request)('PUT',$this->base($vmid,$type).'/resize',['disk'=>$key,'size'=>$size.'G','digest'=>$config['digest']]);
        }
        $after=self::disk($this->config($vmid,$type),$key);
        if($after['volume']!==$before['volume']||$after['bytes']<$size*1073741824) {
            throw new RuntimeException('Результат увеличения диска требует проверки администратора; не повторяйте запрос');
        }
        return ['before'=>$before,'after'=>$after,'disk'=>$key];
    }
    public function resources($vmid,string $type,int $cpu,int $ram): void
    {
        if($cpu<1||$cpu>256||$ram<16||$ram>1048576)throw new InvalidArgumentException('Некорректные ресурсы');
        $config=$this->config($vmid,$type);$this->stopped($vmid,$type);
        $parameters=['cores'=>$cpu,'memory'=>$ram,'digest'=>$config['digest']];
        if($type==='qemu')$parameters['sockets']=1;
        ($this->request)('PUT',$this->base($vmid,$type).'/config',$parameters);
        $after=$this->config($vmid,$type);
        if((int)($after['cores']??0)!==$cpu||(int)($after['memory']??0)!==$ram||
            ($type==='qemu'&&(int)($after['sockets']??1)!==1)) {
            throw new RuntimeException('Результат изменения ресурсов требует проверки администратора');
        }
    }
    public function destroy($vmid,string $type): void
    {
        $config=$this->config($vmid,$type);
        if(!empty($config['protection']))throw new RuntimeException('На госте включена защита от удаления');
        $this->stopped($vmid,$type);
        $latest=$this->config($vmid,$type);
        if($latest['digest']!==$config['digest'])throw new RuntimeException('Конфигурация изменилась; обновите страницу');
        // No purge/skiplock/unreferenced-disk flags: never broaden deletion scope.
        ($this->request)('DELETE',$this->base($vmid,$type),[]);
        $guests=($this->request)('GET','/nodes/'.$this->node.'/'.$type,[]);
        if(!is_array($guests))throw new RuntimeException('Не удалось подтвердить удаление гостя');
        foreach($guests as$guest)if((int)($guest['vmid']??0)===(int)$vmid)throw new RuntimeException('Гость всё ещё присутствует на Proxmox; проверьте результат задачи');
    }
}
