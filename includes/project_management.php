<?php
declare(strict_types=1);
require_once __DIR__.'/projects.php';
require_once __DIR__.'/guest_operation_lock.php';

function projectManage(PDO $db,int $actor,int $id,array $input): int
{
    $action=$input['action']??'';
    if ($action==='switch') {
        projectResolve($db,$actor,$id);
        return $id;
    }
    $db->beginTransaction();
    try {
        $role=$input['role']??'reader';
        if (!is_string($role) || !isset(PROJECT_ROLES[$role])) throw new DomainException('Выберите роль.');
        $target=(int)($input['target']??0);
        if ($action==='create' || $action==='rename') {
            $name=is_string($input['name']??null) ? trim($input['name']) : '';
            if ($name==='' || mb_strlen($name)>80 || preg_match('/[[:cntrl:]]/u',$name)) throw new DomainException('Укажите название проекта до 80 символов.');
            $owner=$actor;
            if ($action==='rename' && $id!==0) {
                $q=$db->prepare('SELECT owner_id FROM cloud_projects WHERE id=? FOR UPDATE');
                $q->execute([$id]);
                $owner=(int)$q->fetchColumn();
                if (!$owner || projectResolve($db,$actor,$id)['role']!=='admin') {
                    throw new DomainException('Переименовать проект может только администратор.');
                }
            }
            $personal=$action==='rename' && $id===0;
            $q=$db->prepare('SELECT personal_project_name FROM users WHERE id=? FOR UPDATE');
            $q->execute([$owner]);
            $personalName=$q->fetchColumn() ?? 'Личный проект';
            $q=$db->prepare('SELECT id FROM cloud_projects WHERE owner_id=? AND name=? AND id<>?');
            $q->execute([$owner,$name,$action==='create'?0:$id]);
            if ($q->fetchColumn() || (!$personal && mb_strtolower($name)===mb_strtolower($personalName))) {
                throw new DomainException('У владельца уже есть проект с таким названием.');
            }
            if ($action==='create') {
                $db->prepare('INSERT INTO cloud_projects(owner_id,name) VALUES(?,?)')->execute([$actor,$name]);
                $id=(int)$db->lastInsertId();
            } elseif ($personal) {
                $db->prepare('UPDATE users SET personal_project_name=? WHERE id=?')->execute([$name,$actor]);
            } else {
                $db->prepare('UPDATE cloud_projects SET name=? WHERE id=? AND owner_id=?')->execute([$name,$id,$owner]);
            }
        } elseif ($action==='accept') {
            $q=$db->prepare('SELECT i.* FROM project_invites i JOIN users u ON u.email=i.email
                WHERE u.id=? AND u.email_verified=1 AND u.is_active=1 AND i.id=? AND i.expires_at>CURRENT_TIMESTAMP FOR UPDATE');
            $q->execute([$actor,$target]);
            $invite=$q->fetch(PDO::FETCH_ASSOC);
            if (!$invite || !is_string($input['code']??null) || !hash_equals($invite['token_hash'],hash('sha256',trim($input['code'])))) throw new DomainException('Приглашение недоступно. Подтвердите почту.');
            $id=(int)$invite['project_id'];
            $db->prepare('INSERT INTO project_members(project_id,user_id,role) VALUES(?,?,?)')->execute([$id,$actor,$invite['role']]);
            $db->prepare('DELETE FROM project_invites WHERE id=?')->execute([$target]);
            $role=$invite['role'];
        } elseif ($action==='transfer') {
            projectTransfer($db,$actor,$id,$target,$input['resources']??[]);
        } else {
            $q=$db->prepare('SELECT owner_id FROM cloud_projects WHERE id=? FOR UPDATE');
            $q->execute([$id]);
            $owner=(int)$q->fetchColumn();
            if (!$owner || projectResolve($db,$actor,$id)['role']!=='admin') throw new DomainException('Требуются права администратора проекта.');
            if ($action==='invite') {
                $email=trim((string)($input['email']??''));
                if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>254) throw new DomainException('Проверьте электронную почту.');
                $q=$db->prepare('SELECT u.id FROM users u LEFT JOIN project_members m ON m.user_id=u.id AND m.project_id=? WHERE u.email=? AND (u.id=? OR m.user_id IS NOT NULL)');
                $q->execute([$id,$email,$owner]);
                if ($q->fetchColumn()) throw new DomainException('Этот пользователь уже в проекте.');
                $code=bin2hex(random_bytes(16));
                $db->prepare('INSERT INTO project_invites(project_id,email,role,token_hash,expires_at) VALUES(?,?,?,?,DATE_ADD(NOW(),INTERVAL 7 DAY)) ON DUPLICATE KEY UPDATE role=VALUES(role),token_hash=VALUES(token_hash),expires_at=VALUES(expires_at)')->execute([$id,$email,$role,hash('sha256',$code)]);
            } elseif ($action==='cancel') {
                $db->prepare('DELETE FROM project_invites WHERE id=? AND project_id=?')->execute([$target,$id]);
            } elseif (in_array($action,['role','remove'],true)) {
                if (in_array($target,[$owner,$actor],true)) throw new DomainException('Нельзя менять доступ владельца или собственную роль.');
                if ($action==='role') $db->prepare('UPDATE project_members SET role=? WHERE user_id=? AND project_id=?')->execute([$role,$target,$id]);
                else $db->prepare('DELETE FROM project_members WHERE user_id=? AND project_id=?')->execute([$target,$id]);
            } else throw new DomainException('Неизвестная операция.');
        }
        if ($action==='rename') projectEvent($db,$actor,$id,'rename',['name'=>$name]);
        elseif ($action!=='transfer') projectEvent($db,$actor,$id,$action,['target'=>$target,'role'=>$role]);
        $db->commit();
        if (isset($code)) $_SESSION['invite_code']=$code;
        return $id;
    } catch(Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
