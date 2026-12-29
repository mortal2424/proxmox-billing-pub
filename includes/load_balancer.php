<?php
declare(strict_types=1);
require_once __DIR__.'/managed_services.php';
require_once __DIR__.'/private_networks.php';

require_once __DIR__.'/vault.php';

function lbCheckCertificate(PDO $db,int $owner,int $project,int $id,string $mode): void
{
    if (!$id) return;
    if ($mode!=='http' || !psRows($db,"SELECT id FROM project_services WHERE id=? AND owner_id=? AND project_id=?
        AND state='active' AND kind='secrets' AND JSON_UNQUOTE(JSON_EXTRACT(details,'$.type'))='acme'
        AND CAST(JSON_EXTRACT(details,'$.expires') AS UNSIGNED)>UNIX_TIMESTAMP() FOR UPDATE",[$id,$owner,$project]))
        throw new DomainException('Выберите действующий сертификат этого проекта для HTTP.');
}

function lbTlsChange(PDO $db,int $actor,int $project,array $input): void
{
    $scope=projectResolve($db,$actor,$project,true);
    $owner=(int)$scope['owner_id'];
    $id=(int)$input['id'];
    withGuestOperationLocks(['user:'.$owner,'service:'.$id],static function()use($db,$actor,$owner,$project,$input,$id){
        $db->beginTransaction();
        try{
            $plan=instanceOne($db,"SELECT * FROM managed_services WHERE user_id=? AND project_id=? AND kind='load_balancer' AND id=? FOR UPDATE",[$owner,$project,$id]);
            $vm=instanceOne($db,"SELECT * FROM managed_instances WHERE service_id=? AND id=? AND state='active' AND user_id=? AND project_id=? FOR UPDATE",[$id,(int)$input['instance'],$owner,$project]);
            $spec=json_decode($plan['spec'],true,32,JSON_THROW_ON_ERROR);
            $current=json_decode($vm['spec'],true,32,JSON_THROW_ON_ERROR);
            $cert=filter_var($input['certificate']??null,FILTER_VALIDATE_INT);
            if ($cert===false || $cert<0 || (int)$input['revision']!==(int)$plan['revision'] || $spec['mode']!=='http' || $current['mode']!=='http')
                throw new DomainException('Обновите страницу балансировщика.');
            lbCheckCertificate($db,$owner,$project,$cert,'http');
            $spec['certificate']=$current['certificate']=$cert;
            $current['tls_pending']=true;
            $db->prepare('UPDATE managed_services SET spec=?,revision=revision+1,changed_by=? WHERE id=?')->execute([json_encode($spec),$actor,$id]);
            $db->prepare('UPDATE managed_instances SET spec=?,next_check=0 WHERE id=?')->execute([json_encode($current),$vm['id']]);
            projectEvent($db,$actor,$project,'lb_tls',['id'=>$id,'certificate'=>$cert]);
            $db->commit();
        }catch(Throwable $e){
            if($db->inTransaction())$db->rollBack();
            throw $e;
        }
    });
}

final class LoadBalancer implements ManagedServiceProvider
{
    public const ALGORITHMS=['roundrobin'=>'По очереди','leastconn'=>'Меньше соединений','source'=>'По IP клиента'];
    public function kind(): string { return 'load_balancer'; }

    public static function networks(PDO $db,array $scope): array
    {
        return serviceNetworks($db,$scope);
    }

    public static function members(PDO $db,array $scope,int $network): array
    {
        return array_column(serviceRows($db,"SELECT v.id,v.vm_id,v.hostname,v.vm_type,v.status,m.mac,m.slot
            FROM private_network_members m JOIN private_networks p ON p.id=m.network_id
            JOIN vms v ON v.id=m.vm_record_id AND v.node_id=p.node_id AND v.user_id=p.user_id AND v.project_id=p.project_id
            WHERE p.user_id=? AND p.project_id=? AND p.id=? AND p.state='ready' AND p.transport_port IS NULL
            AND m.state='ready' AND v.status IN ('running','stopped','suspended') AND COALESCE(v.admin_managed,0)=0
            ORDER BY v.hostname,v.id",[$scope['owner_id'],$scope['id'],$network]),null,'id');
    }

    private static function number(mixed $value,int $max=65535): int
    {
        $n=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>$max]]);
        if (!$n || is_bool($value)) throw new DomainException("Ожидается число от 1 до $max.");
        return $n;
    }

    private static function settings(array $input): array
    {
        $mode=$input['mode']??'';
        $algorithm=$input['algorithm']??'';
        if (!in_array($mode,['http','tcp'],true) || !is_string($algorithm) || !isset(self::ALGORITHMS[$algorithm])) {
            throw new DomainException('Выберите протокол и алгоритм.');
        }
        $path=$mode==='http'?($input['path']??'/'):'';
        if ($mode==='http' && (!is_string($path) || !preg_match('~^/[a-zA-Z0-9_./-]{0,119}$~D',$path))) {
            throw new DomainException('Путь проверки должен начинаться с / и не содержать параметров.');
        }
        return ['mode'=>$mode,'port'=>self::number($input['port']??0),'algorithm'=>$algorithm,'path'=>$path];
    }

    public function normalize(PDO $db,array $scope,array $input): array
    {
        $id=self::number($input['network']??0,PHP_INT_MAX);
        $network=self::networks($db,$scope)[$id]??throw new DomainException('Выберите доступную сеть проекта.');
        $members=self::members($db,$scope,$id);
        $targets=[];
        foreach (($input['targets']??[]) as $key=>$row) {
            if (empty($row['enabled'])) continue;
            if (!isset($members[$key]) || count($targets)>=32) throw new DomainException('Выберите до 32 ресурсов одной сети проекта.');
            $targets[$key]=['port'=>self::number($row['port']??0),'weight'=>self::number($row['weight']??0,256)];
        }
        if (!$targets) throw new DomainException('Отметьте хотя бы один сервер.');
        $certificate=(int)($input['certificate']??0);
        lbCheckCertificate($db,(int)$scope['owner_id'],(int)$scope['id'],$certificate,$input['mode']??'');
        return self::settings($input)+['certificate'=>$certificate,'network'=>$id,'node'=>(int)$network['node_id'],'targets'=>$targets];
    }

    // Ignore public/management addresses and addresses reported for a different NIC.
    public static function address(array $interfaces,string $mac,string $subnet): string
    {
        $base=ip2long(explode('/',privateNetworkSubnet($subnet))[0]);
        $matches=[];
        foreach ($interfaces as $nic) {
            if (!$mac || strcasecmp($nic['hardware-address']??$nic['hwaddr']??'',$mac)!==0) continue;
            $ips=array_merge([$nic['inet']??''],array_column($nic['ip-addresses']??[],'ip-address'));
            foreach ($ips as $raw) {
                $ip=explode('/',(string)$raw)[0];
                if (filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4) && ip2long($ip)>$base+1 && ip2long($ip)<$base+255) $matches[$ip]=true;
            }
        }
        if (count($matches)!==1) throw new DomainException('Не найден единственный IPv4 на адаптере выбранной сети. Проверьте адрес и гостевой агент.');
        return array_key_first($matches);
    }

    public static function config(array $spec,array $targets): string
    {
        $opts=self::settings($spec);
        if (!$targets) throw new DomainException('Пустой пул серверов.');
        $mode=$opts['mode'];
        $cfg="global\n    maxconn 2048\n\ndefaults\n    mode $mode\n    timeout connect 5s\n    timeout client 60s\n    timeout server 60s\n    timeout check 3s\n\n";
        $tls=empty($spec['certificate'])?'':' ssl crt /etc/haproxy/managed.pem ssl-min-ver TLSv1.2';
        $cfg.="frontend ingress\n    bind 0.0.0.0:".$opts['port'].$tls."\n    default_backend members\n\nbackend members\n    balance ".$opts['algorithm']."\n";
        if ($mode==='http') $cfg.="    option httpchk GET ".$opts['path']."\n    http-check expect rstatus ^[23]\n";
        else $cfg.="    option tcp-check\n";
        $seen=[];
        foreach ($targets as $id=>$target) {
            $id=self::number($id,PHP_INT_MAX);
            $ip=$target['ip'];
            if (!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4) || isset($seen[$ip])) throw new DomainException('Проверьте IPv4 серверов. Адреса должны различаться.');
            $seen[$ip]=true;
            $port=self::number($target['port']);
            $weight=self::number($target['weight'],256);
            $cfg.="    server guest_$id $ip:$port weight $weight check inter 5s fall 3 rise 2\n";
        }
        return $cfg;
    }

    public function prepare(PDO $db,array $scope,array $spec,array $plan): array
    {
        $id=$spec['network'];
        $network=self::networks($db,$scope)[$id]??throw new DomainException('Сеть недоступна в проекте.');
        if ((int)$network['node_id']!==$spec['node']) throw new DomainException('Изменилась нода размещения.');
        $node=privateNetworkNode($db,$spec['node'],(int)$scope['owner_id']);
        $api=new ProxmoxApiClient($node,5);
        $base='/nodes/'.rawurlencode($node['node_name']);
        $bridge=serviceRows($db,'SELECT * FROM private_networks WHERE id=? AND user_id=? AND project_id=?',[$id,$scope['owner_id'],$scope['id']])[0]??throw new DomainException('Сеть изменилась.');
        $interfaces=privateNetworkInterfaces($api,$base);
        privateNetworkBridgeSafe($interfaces[$bridge['bridge']]??[],$bridge);
        $members=self::members($db,$scope,$id);
        $targets=[];
        foreach ($spec['targets'] as $key=>$target) {
            $vm=$members[$key]??throw new DomainException('Изменился состав сети. Выберите серверы заново.');
            if ($vm['status']!=='running') throw new DomainException('Для проверки адресов запустите все выбранные серверы.');
            $guest=$base.'/'.$vm['vm_type'].'/'.(int)$vm['vm_id'];
            $config=$api->request('GET',$guest.'/config',['current'=>1]);
            privateNetworkMemberSafe($config,$vm['slot'],$bridge['bridge'],$vm['mac'],true);
            $path=$vm['vm_type']==='lxc'?'/interfaces':'/agent/network-get-interfaces';
            $result=$api->request('GET',$guest.$path);
            $ip=self::address($result['result']??$result,$vm['mac'],$network['subnet']);
            $targets[$key]=['ip'=>$ip,'port'=>$target['port'],'weight'=>$target['weight']];
        }
        $instance=serviceVmPlan($db,(int)$scope['owner_id'],$node,$plan,[$api,'request']);
        return ['instance'=>$instance+['network_id'=>$id,'nic_count'=>1],
            'targets'=>$targets,'haproxy'=>self::config($spec,$targets)];
    }
}
