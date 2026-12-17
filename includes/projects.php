<?php
declare(strict_types=1);

const PROJECT_ROLES = ['admin'=>'Администратор','editor'=>'Редактор','reader'=>'Только просмотр'];

// Called inside the registration transaction after email verification.
function projectEnroll(PDO $db,int $actor,string $code): void
{
    if (!$db->inTransaction()) throw new LogicException('Registration transaction required');
    $q=$db->prepare('SELECT i.* FROM project_invites i JOIN users u ON u.email=i.email
        JOIN cloud_projects p ON p.id=i.project_id JOIN users o ON o.id=p.owner_id AND o.is_active=1
        WHERE u.id=? AND u.email_verified=1 AND u.is_active=1 AND i.token_hash=? AND i.expires_at>NOW() FOR UPDATE');
    $q->execute([$actor,hash('sha256',$code)]);
    $invite=$q->fetch(PDO::FETCH_ASSOC);
    if (!$invite) throw new DomainException('Проверьте код и почту приглашения или начните регистрацию заново без кода.');
    $db->prepare('INSERT INTO project_members(project_id,user_id,role) VALUES(?,?,?)')
       ->execute([$invite['project_id'],$actor,$invite['role']]);
    $db->prepare('DELETE FROM project_invites WHERE id=?')->execute([$invite['id']]);
    projectEvent($db,$actor,(int)$invite['project_id'],'accept',['role'=>$invite['role']]);
}

function projectList(PDO $db,int $actor): array
{
    $q=$db->prepare("SELECT p.id,p.name,p.owner_id,CASE WHEN p.owner_id=? THEN 'admin' ELSE m.role END AS role
        FROM cloud_projects p JOIN users u ON u.id=p.owner_id AND u.is_active=1
        LEFT JOIN project_members m ON m.project_id=p.id AND m.user_id=?
        WHERE p.owner_id=? OR m.user_id IS NOT NULL ORDER BY p.name,p.id");
    $q->execute([$actor,$actor,$actor]);
    $personal=$db->prepare('SELECT personal_project_name FROM users WHERE id=?');
    $personal->execute([$actor]);
    $items=[0=>['id'=>0,'owner_id'=>$actor,'role'=>'admin','name'=>$personal->fetchColumn() ?? 'Личный проект']];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) $items[(int)$row['id']]=$row;
    return $items;
}

function projectResolve(PDO $db,int $actor,int $id,bool $write=false): array
{
    $scope=projectList($db,$actor)[$id]??null;
    if (!$scope || !isset(PROJECT_ROLES[$scope['role']]) || ($write && $scope['role']==='reader')) {
        throw new DomainException('Недостаточно прав в проекте.');
    }
    return $scope;
}

// Scope is request-local. Never substitute a project owner for the signed-in account.
function projectBind(PDO $db,bool $write=false): int
{
    $actor=(int)($_SESSION['user']['id']??0);
    $id=(int)($_SESSION['active_project']??0);
    try {
        if (!$actor) throw new DomainException();
        $scope=projectResolve($db,$actor,$id,$write);
        $GLOBALS['hv_project_scope']=$scope;
        return (int)$scope['owner_id'];
    } catch (DomainException $e) {
        http_response_code(403);
        exit('Доступ к проекту запрещён. Откройте раздел «Проекты».');
    }
}

function projectId(): int { return (int)($GLOBALS['hv_project_scope']['id']??0); }
function projectReadOnly(): bool { return ($GLOBALS['hv_project_scope']['role']??null)==='reader'; }

function projectCheckResource(PDO $db,string $type,int $id,int $owner): void
{
    $table=match($type){'vm'=>'vms','net'=>'private_networks','vpn'=>'l3vpn_networks'};
    $q=$db->prepare("SELECT 1 FROM $table WHERE id=? AND user_id=? AND project_id=?");
    $q->execute([$id,$owner,projectId()]);
    if (!$q->fetchColumn()) throw new DomainException('Ресурс недоступен в выбранном проекте.');
}

function projectCheckRow(array $row): void
{
    if (isset($GLOBALS['hv_project_scope']) && (int)($row['project_id']??0)!==projectId()) {
        throw new DomainException('Ресурс недоступен в выбранном проекте.');
    }
}

function projectEvent(PDO $db,int $actor,int $project,string $event,array $details): void
{
    $db->prepare('INSERT INTO project_events(actor_id,project_id,event_type,details) VALUES(?,?,?,?)')
        ->execute([$actor,$project,$event,json_encode($details,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
}

function projectSwitch(int $id): void
{
    $_SESSION['active_project']=$id;
    foreach (['order_csrf','guest_settings_csrf','private_network_csrf','route_csrf','console_controls','form_csrf','network_notice'] as $key) unset($_SESSION[$key]);
}

function projectInventory(PDO $db,int $owner,int $project): array
{
    $items=[];
    foreach ([
        'vm'=>"SELECT id,hostname AS name,vm_type AS kind FROM vms WHERE user_id=? AND project_id=? AND status IN ('running','stopped') AND COALESCE(admin_managed,0)=0",
        'net'=>"SELECT id,name,'private' AS kind FROM private_networks WHERE user_id=? AND project_id=? AND state='ready' AND transport_port IS NULL",
        'vpn'=>"SELECT id,name,'L3VPN' AS kind FROM l3vpn_networks WHERE user_id=? AND project_id=? AND state='active' AND reserved_vlan IS NOT NULL"
    ] as $key=>$sql) {
        $q=$db->prepare($sql);
        $q->execute([$owner,$project]);
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row) $items[$key.':'.$row['id']]=$row['kind'].' · '.$row['name'].' #'.$row['id'];
    }
    return $items;
}

// Transfer only explicitly selected resources. No guest may straddle a project boundary.
function projectTransfer(PDO $db,int $actor,int $from,int $to,array $keys): void
{
    if ($from===$to || !$keys || count($keys)>500) throw new DomainException('Выберите ресурсы и другой проект.');
    $projects=projectList($db,$actor);
    foreach ([$from,$to] as $id) if ((int)($projects[$id]['owner_id']??0)!==$actor) {
        throw new DomainException('Перенос доступен только владельцу между своими проектами.');
    }
    $inventory=projectInventory($db,$actor,$from);
    $move=[];
    foreach ($keys as $key) {
        if (!is_string($key) || !isset($inventory[$key])) throw new DomainException('Состав проекта изменился. Обновите страницу.');
        [$type,$id]=explode(':',$key);
        $move[$type][(int)$id]=true;
    }
    require_once __DIR__.'/service_capacity.php';
    if (serviceRuntimeReady($db)) {
        $reserved=$db->prepare('SELECT network_id FROM managed_instances WHERE user_id=? AND project_id=?');
        $reserved->execute([$actor,$from]);
        foreach ($reserved->fetchAll(PDO::FETCH_COLUMN) as $networkId) {
            if (isset($move['net'][$networkId])) throw new DomainException('Перенос сети с балансировщиком недоступен.');
        }
    }
    $q=$db->prepare('SELECT e.vpn_id,e.network_id,e.state FROM l3vpn_nodes e JOIN l3vpn_networks l ON l.id=e.vpn_id WHERE l.user_id=?');
    $q->execute([$actor]);
    $segments=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $ep) {
        $segments[$ep['network_id']]=$ep['vpn_id'];
        if (!isset($move['vpn'][$ep['vpn_id']])) continue;
        if (!$ep['network_id'] || $ep['state']!=='ready') throw new DomainException('Дождитесь завершения настройки L3VPN.');
        $move['net'][$ep['network_id']]=true;
    }
    $q=$db->prepare('SELECT m.network_id,m.vm_record_id FROM private_network_members m JOIN private_networks p ON p.id=m.network_id WHERE p.user_id=?');
    $q->execute([$actor]);
    $missing=[];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $m) {
        $n=$m['network_id'];$v=$m['vm_record_id'];
        if (isset($move['net'][$n])===isset($move['vm'][$v])) continue;
        $other=isset($move['net'][$n])?'vm:'.$v:(isset($segments[$n])?'vpn:'.$segments[$n]:'net:'.$n);
        $missing[$other]=$inventory[$other]??'связанный ресурс недоступен для переноса';
    }
    if ($missing) throw new DomainException('Отметьте также связанные ресурсы или отключите их от сети — '.implode(', ',$missing));
    foreach (['vm'=>'vms','net'=>'private_networks','vpn'=>'l3vpn_networks'] as $type=>$table) {
        $stmt=$db->prepare("UPDATE $table SET project_id=? WHERE id=? AND user_id=? AND project_id=?");
        foreach (array_keys($move[$type]??[]) as $id) {
            $stmt->execute([$to,$id,$actor,$from]);
            if ($stmt->rowCount()!==1) throw new DomainException('Ресурсы изменились во время переноса.');
        }
    }
    projectEvent($db,$actor,$from,'move',['target'=>$to,'resources'=>$keys]);
}
