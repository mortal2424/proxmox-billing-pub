<?php
declare(strict_types=1);
require_once __DIR__.'/projects.php';
require_once __DIR__.'/zone_access.php';
require_once __DIR__.'/node_credentials.php';

const PS_CATALOG=[
 'secrets'=>['Секреты','fa-key'],
 'dns'=>['DNS-зоны','fa-globe'],
 'shares'=>['Файловые ресурсы','fa-folder-tree'],
 'objects'=>['Объектное хранилище','fa-box-archive']
];
const PS_STATES=['active'=>'Действует','revoked'=>'Отозван','draft'=>'Черновик','queued'=>'Ожидает публикации','conflict'=>'Зона уже существует','failed'=>'Проверьте настройки DNS','requested'=>'Заявка принята','approved'=>'Согласовано','ready'=>'Доступ выдан','rejected'=>'Отклонено','removing'=>'Запрошено отключение','closed'=>'Отключено'];
function psRows(PDO $db,string $sql,array $args=[]): array
{
    $q=$db->prepare($sql);
    $q->execute($args);
    return $q->fetchAll(PDO::FETCH_ASSOC);
}

function psZones(PDO $db,int $owner,string $kind): array
{
    $dns=$kind==='dns'?" AND EXISTS(SELECT 1 FROM proxmox_nodes n WHERE n.cluster_id=z.id AND n.is_active=1 AND n.available_for_users=1 AND n.setup_state='ready' AND (n.service_profile IS NULL OR FIND_IN_SET('dns',n.service_profile)))":"";
    return array_column(psRows($db,"SELECT z.id,z.name FROM proxmox_clusters z WHERE z.is_active=1 $dns AND COALESCE(z.maintenance_mode,0)=0
        AND FIND_IN_SET(?,z.service_flags) AND ".ZONE_ACCESS_FILTER.' ORDER BY z.name',[$kind,$owner]),null,'id');
}

function psDomain(string $value): string
{
    $name=strtolower(rtrim(trim($value),'.'));
    if (strlen($name)>180 || !str_contains($name,'.') || !filter_var($name,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME) || filter_var($name,FILTER_VALIDATE_IP))
        throw new DomainException('Введите полное доменное имя. Для международных доменов используйте Punycode.');
    return $name;
}

const PS_DNS_TYPES = ['A','AAAA','AFSDB','CAA','CERT','CDNSKEY','CDS','CNAME','DNAME','DS','HINFO','LOC','MX','NAPTR','NS','OPENPGPKEY','PTR','RP','SPF','SSHFP','SRV','TLSA','SMIMEA','TXT','URI'];

function psRecord(array $input,array $records): array
{
    $name=strtolower(trim($input['host']??''));
    $type=$input['type']??'';
    $value=trim($input['value']??'');
    $ttl=filter_var($input['ttl']??null,FILTER_VALIDATE_INT);
    if (!preg_match('/^(?:@|\*|[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?(?:\.[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?)*)$/D',$name) ||
        !$ttl || $ttl<60 || $ttl>604800 || !$value && $value!=='0' || strlen($value)>255 || preg_match('/[[:cntrl:]]/',$value))
        throw new DomainException('Проверьте имя записи, значение и TTL от 60 до 604800 секунд.');
    require_once __DIR__.'/dns_config.php';
    if (!in_array($type,dnsRecordTypes()??[],true)) throw new DomainException('Тип записи недоступен. Обновите список типов.');
    if ($type==='NS' && in_array($name,['@','*'],true)) throw new DomainException('NS можно добавить только для поддомена.');
    $value=match ($type) {
        'A'=>filter_var($value,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4),
        'AAAA'=>filter_var($value,FILTER_VALIDATE_IP,FILTER_FLAG_IPV6),
        'CNAME'=>$name==='@'?false:psDomain($value).'.',
        'MX'=>preg_match('/^([0-9]{1,5}) +([^ ]+)$/D',$value,$m) && (int)$m[1]<=65535?(int)$m[1].' '.psDomain($m[2]).'.':false,
        'TXT'=>'"'.addcslashes($value,"\\\"").'"',
        'CAA'=>preg_match('/^[0-9]{1,3} [a-zA-Z0-9]+ "[^"]*"$/D',$value)?$value:false,
        'SRV'=>preg_match('/^[0-9]{1,5} +[0-9]{1,5} +[0-9]{1,5} +[^ ]+$/D',$value)?$value:false,
        'NS','PTR','DNAME'=>psDomain($value).'.',
        default=>$value
    };
    if ($value===false) throw new DomainException('Значение не подходит для выбранного типа записи.');
    foreach ($records as $r) {
        if ($r['name']!==$name) continue;
        if ($type==='CNAME' || $r['type']==='CNAME') throw new DomainException('CNAME не может соседствовать с другими записями этого имени.');
        if ($r['type']===$type && ($r['value']===$value || $r['ttl']!==$ttl)) throw new DomainException('Проверьте дубликаты и одинаковый TTL в наборе записей.');
    }
    return compact('name','type','value','ttl');
}

const PS_SECRET_TYPES=['password'=>'Пароль','api'=>'API-ключ','ssh'=>'SSH-ключ','pem'=>'Сертификат PEM','text'=>'Другой текст'];

function psSecret(array $row,int $version,string $value,bool $read=false): string
{
    $context='hv-vault-v1:'.$row['owner_id'].':'.$row['project_id'].':'.$row['id'].':'.$version;
    $key=hash_hkdf('sha256',nodeCredentialKey(),32,$context);
    if ($read) {
        $plain=sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($value,24),$context,substr($value,0,24),$key);
        if ($plain===false) throw new DomainException('Проверка секрета не пройдена.');
        return $plain;
    }
    if (!strlen($value)||strlen($value)>16384) throw new DomainException('Введите секрет до 16 КиБ.');
    $nonce=random_bytes(24);
    return $nonce.sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($value,$context,$nonce,$key);
}

function psAction(PDO $db,int $actor,int $project,string $kind,array $input): ?string
{
    $db->beginTransaction();
    try {
        $scope=projectResolve($db,$actor,$project,true);
        $owner=(int)$scope['owner_id'];
        $action=$input['action']??'';
        $id=(int)($input['id']??0);
        $creating=$action==='create';
        $plain=null;
        if ($creating) {
            $zone=(int)($input['zone']??0);
            if (!isset(psZones($db,$owner,$kind)[$zone])) throw new DomainException('Услуга недоступна в зоне.');
            $name=trim($input['name']??'');
            if ($kind==='dns') {
                require_once __DIR__.'/dns_config.php';
                $name=psDomain($name);
                if (!dnsConfig($db)['nameservers']) throw new DomainException('В панели не указаны NS-серверы.');
                if (!preg_match('/\.[a-z]{2,}$/D',$name) || str_ends_with($name,'.arpa')) throw new DomainException('Укажите прямую DNS-зону.');
            }
            elseif (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{1,62}$/D',$name)) throw new DomainException('Используйте латинские буквы, цифры, дефис, точку или подчёркивание.');
            $details=[];
            if ($kind==='secrets') {
                $format=$input['secret_type']??'text';
                if (!is_string($format) || !isset(PS_SECRET_TYPES[$format])) throw new DomainException('Выберите тип секрета.');
                $details=['type'=>$format];
            }
            if (in_array($kind,['shares','objects'],true)) {
                $proto=$input['protocol']??'';
                $size=filter_var($input['size']??0,FILTER_VALIDATE_INT);
                if (!$size || $size<1 || $size>10240 || !in_array($proto,$kind==='shares'?['NFS','SMB']:['S3','Swift'],true)) throw new DomainException('Проверьте протокол и объём.');
                if ($kind==='objects' && (!preg_match('/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/D',$name))) throw new DomainException('Для бакета используйте 3–63 строчные латинские буквы, цифры и дефисы.');
                $details=compact('proto','size');
            }
            $state=match($kind){'secrets'=>'active','dns'=>dnsNeedsTxt($name) ? 'draft' : 'queued','shares','objects'=>'requested'};
            psRows($db,'SELECT id FROM users WHERE id=? FOR UPDATE',[$owner]);
            if(count(psRows($db,'SELECT id FROM project_services WHERE owner_id=? AND project_id=? AND kind=? FOR UPDATE',[$owner,$project,$kind]))>=64) throw new DomainException('Лимит — 64 объекта каждого типа на проект.');
            $db->prepare('INSERT INTO project_services(owner_id,project_id,cluster_id,kind,name,state,details) VALUES(?,?,?,?,?,?,?)')
                ->execute([$owner,$project,$zone,$kind,$name,$state,json_encode($details,JSON_THROW_ON_ERROR)]);
            $id=(int)$db->lastInsertId();
        }
        $row=psRows($db,'SELECT * FROM project_services WHERE id=? AND owner_id=? AND project_id=? AND kind=? FOR UPDATE',[$id,$owner,$project,$kind])[0]??throw new DomainException('Объект недоступен.');
        $rev=(int)$row['revision'];
        if (!$creating && (int)($input['revision']??0)!==$rev) throw new DomainException('Данные изменились. Обновите страницу.');
        $state=$row['state'];
        $details=json_decode($row['details'],true,24,JSON_THROW_ON_ERROR);
        $audit=['id'=>$id,'kind'=>$kind];
        if ($kind==='secrets' && in_array($action,['create','rotate','reveal'],true)) {
            if ($state!=='active') throw new DomainException('Секрет недоступен.');
            if ($action==='rotate' && in_array($details['type']??'',['sshgen','acme'],true))
                throw new DomainException('Управляемый секрет нельзя заменить вручную.');
            if ($action!=='reveal' && ($details['type']??'')==='api' && !empty($input['generate_api']))
                $input['secret']='hv_'.sodium_bin2base64(random_bytes(32),SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
            if ($action==='reveal') {
                $version=(int)($input['version']??0);
                $secret=psRows($db,'SELECT sealed FROM project_secret_versions WHERE service_id=? AND revision=?',[$id,$version])[0]??throw new DomainException('Версия недоступна.');
                $plain=psSecret($row,$version,$secret['sealed'],true);
            } else {
                $version=$creating?1:$rev+1;
                if ($version>100) throw new DomainException('Создайте новый секрет после 100 версий.');
                $db->prepare('INSERT INTO project_secret_versions(service_id,revision,sealed,actor_id) VALUES(?,?,?,?)')->execute([$id,$version,psSecret($row,$version,$input['secret']??''),$actor]);
            }
            $audit['version']=$version;
        } elseif (!$creating) {
            if ($kind==='dns' && $state==='active' && in_array($action,['link_guest','unlink_guest'],true)) {
                require_once __DIR__.'/dns_config.php';
                $guest=(int)($input['guest']??0);
                if (!psRows($db,"SELECT id FROM vms WHERE id=? AND project_id=? AND user_id=? AND status<>'deleted' AND vm_type IN ('qemu','lxc') FOR UPDATE",[$guest,$project,$owner]))
                    throw new DomainException('Ресурс недоступен в проекте.');
                if (psRows($db,'SELECT 1 FROM dns_record_jobs WHERE service_id=? FOR UPDATE',[$id]))
                    throw new DomainException('Дождитесь завершения изменения записей.');
                if ($action==='link_guest') {
                    if (!in_array('REVERSE_PTR',dnsTypeSnapshot()??[],true) || !dnsConfig($db)['reverse_zones'])
                        throw new DomainException('Создание обратных записей PTR недоступно.');
                    $label=strtolower(trim($input['label']??''));
                    if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',$label) ||
                        strlen($label.'.'.$row['name'])>253 || in_array($label,array_column($details,'name'),true))
                        throw new DomainException('Имя недопустимо или уже используется.');
                    if (psRows($db,'SELECT 1 FROM dns_guest_sync WHERE guest_id=?',[$guest]))
                        throw new DomainException('Дождитесь отключения предыдущей привязки.');
                    $db->prepare('INSERT INTO dns_guest_links(guest_id,service_id,label) VALUES(?,?,?)')->execute([$guest,$id,$label]);
                } else {
                    $db->prepare('DELETE FROM dns_guest_links WHERE guest_id=? AND service_id=?')->execute([$guest,$id]);
                }
                $audit['guest']=$guest;
            } elseif ($kind==='dns' && $state==='active' && $action==='dismiss_record_error') {
                $db->prepare("DELETE FROM dns_record_jobs WHERE service_id=? AND state='error'")->execute([$id]);
                $db->commit();
                return null;
            } elseif ($kind==='dns' && $action==='publish' && in_array($state,['draft','failed'],true)) {
                require_once __DIR__.'/dns_config.php';
                if (!isset(psZones($db,$owner,'dns')[$row['cluster_id']]) || !dnsConfig($db)['nameservers'])
                    throw new DomainException('Для зоны пока не настроена публикация DNS.');
                if ($details) throw new DomainException('Публикация черновиков с записями пока недоступна.');
                $state='queued';
            } elseif ($action==='delete' && in_array($state,['draft','conflict','revoked','requested','rejected','closed'],true)) {
                $db->prepare('DELETE FROM project_services WHERE id=?')->execute([$id]);
            } elseif ($kind==='secrets' && $action==='revoke' && in_array($state,['active','queued','failed'],true)) {
                if (($details['type']??'')==='acme' && psRows($db,"SELECT id FROM managed_services WHERE user_id=? AND project_id=? AND kind='load_balancer' AND CAST(JSON_EXTRACT(spec,'$.certificate') AS UNSIGNED)=? FOR UPDATE",[$owner,$project,$id]))
                    throw new DomainException('Сначала отключите сертификат в настройках балансировщика.');
                $state='revoked';
            } elseif ($kind==='dns' && $state==='active' && $action==='add_record' && count($details)<128) {
                $record=psRecord($input,$details);
                if (strlen($row['name'])+strlen($record['name'])>252) throw new DomainException('Имя слишком длинное.');
                $details[bin2hex(random_bytes(8))]=$record;
            } elseif ($kind==='dns' && $state==='active' && $action==='edit_record' && isset($details[$input['record']])) {
                $key=$input['record'];
                $old=$details[$key];
                $others=$details;
                unset($others[$key]);
                $input['host']=$old['name'];
                $input['type']=$old['type'];
                $record=psRecord($input,$others);
                $details[$key]=$record;
            } elseif ($kind==='dns' && $state==='active' && $action==='remove_record' && isset($details[$input['record']])) {
                $record=$details[$input['record']];
                unset($details[$input['record']]);
            } elseif (in_array($kind,['shares','objects'],true) && $state==='ready' && $action==='remove') {
                $state='removing';
            } else throw new DomainException('Операция недоступна.');
        }
        if(isset($record)){
            if(psRows($db,'SELECT service_id FROM dns_record_jobs WHERE service_id=? FOR UPDATE',[$id]))
                throw new DomainException('Дождитесь завершения предыдущего изменения.');
            if(psRows($db,'SELECT guest_id FROM dns_guest_links WHERE service_id=? AND label=?',[$id,$record['name']]))
                throw new DomainException('Это имя закреплено за ресурсом.');
            $values=[];
            foreach($details as $r) if($r['name']===$record['name'] && $r['type']===$record['type']) $values[]=$r['value'];
            $payload=['op'=>'records','remove'=>$action==='remove_record','zone'=>$row['name'],'host'=>$record['name'],'type'=>$record['type'],'ttl'=>$record['ttl'],'values'=>$values];
            $db->prepare('INSERT INTO dns_record_jobs(service_id,revision,payload) VALUES(?,?,?)')
                ->execute([$id,$rev+1,json_encode(['request'=>$payload,'details'=>$details],JSON_THROW_ON_ERROR)]);
            $details=json_decode($row['details'],true,24,JSON_THROW_ON_ERROR);
        }
        if (!$creating && !in_array($action,['reveal','delete'],true))
            $db->prepare('UPDATE project_services SET revision=revision+1,details=?,state=? WHERE id=?')->execute([json_encode($details,JSON_THROW_ON_ERROR),$state,$id]);
        projectEvent($db,$actor,$project,'cloud_'.$action,$audit);
        $db->commit();
        return $plain;
    } catch(Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        if ($e instanceof PDOException && $e->getCode()==='23000') throw new DomainException('Название уже используется.');
        throw $e;
    }
}
