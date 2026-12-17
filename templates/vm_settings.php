<?php
require_once __DIR__ . '/../includes/guest_install_image.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/proxmox_functions.php';
require_once __DIR__ . '/../includes/guest_password_reset.php';
require_once __DIR__ . '/../includes/guest_network_choices.php';
require_once __DIR__ . '/../includes/guest_card_pricing.php';

checkAuth();

$db = new Database();
$pdo = $db->getConnection();
$user_id = projectBind($pdo,$_SERVER['REQUEST_METHOD']==='POST');
$pid=projectId();

// Получаем данные пользователя
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();
if (!$user || !$user['is_active']) { http_response_code(403); exit('Доступ запрещён'); }
$_SESSION['guest_settings_csrf'] ??= bin2hex(random_bytes(32));
header('Cache-Control: no-store');

// Получаем ID VM из параметров
$vm_db_id = isset($_GET['id']) ? intval($_GET['id']) : null;

if (!$vm_db_id) {
    header("Location: my_vms.php");
    exit;
}

// Получаем базовые данные о VM из базы
$stmt = $pdo->prepare("
    SELECT
        v.*,
        n.hostname AS node_hostname,
        n.username,
        n.password,
        n.node_name,
        t.name as tariff_name,
        t.cpu as tariff_cpu,
        t.ram as tariff_ram,
        t.disk as tariff_disk
    FROM vms v
    JOIN proxmox_nodes n ON v.node_id = n.id
    LEFT JOIN tariffs t ON v.tariff_id = t.id
    WHERE v.project_id=$pid AND v.id = ? AND v.user_id = ? AND v.status<>'deleted' AND n.is_active=1
");
$stmt->execute([$vm_db_id, $user_id]);
$vm = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$vm) {
    header("Location: my_vms.php");
    exit;
}

$isChr = $vm['vm_type']==='qemu' && str_contains((string)($vm['installation_image']??''),'homevlad-mikrotik-chr-');
// Получаем список тарифов для соответствующего типа VM
$plans = $pdo->prepare("
    SELECT id, name, cpu, ram, disk
    FROM tariffs
    WHERE is_active = 1 AND is_custom=0 AND vm_type=? AND os_type=?
      AND cpu>=? AND ram>=? AND disk>=?
      AND (cpu>? OR ram>? OR disk>?)
    ORDER BY cpu, ram, disk, name
");
$resources = [(int)$vm['cpu'], (int)$vm['ram'], (int)$vm['disk']];
$plans->execute([$vm['vm_type'], $vm['os_type'], ...$resources, ...$resources]);
$plans = $plans->fetchAll(PDO::FETCH_ASSOC);

$success_message = $_SESSION['network_notice'][$vm_db_id] ?? '';
unset($_SESSION['network_notice'][$vm_db_id]);
$error_message = '';

// Обработка формы
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!is_string($_POST['guest_settings_csrf'] ?? null) || !hash_equals($_SESSION['guest_settings_csrf'],$_POST['guest_settings_csrf'])) {
            http_response_code(403); throw new RuntimeException('Сессия формы истекла. Обновите страницу');
        }
        $actions = array_filter(['enable_chr_network','move_disk','delete_disk','add_disk','change_resources','change_disk','add_network','remove_network','delete_vm','generate_guest_password'],fn($action)=>isset($_POST[$action]));
        if(count($actions)!==1)throw new RuntimeException('Выберите одну операцию');
        if (isset($_POST['enable_chr_network'])) {
            if (!$isChr || ($_POST['chr_secured']??'')!=='yes') throw new RuntimeException('Сначала установите пароль в RouterOS.');
            withGuestOperationLocks(["user:$user_id","guest:{$vm['node_id']}:qemu:{$vm['vm_id']}"],static function() use($pdo,$vm,$vm_db_id,$user_id){
                $query=$pdo->prepare("SELECT n.* FROM proxmox_nodes n JOIN vms v ON v.node_id=n.id
                    WHERE v.id=? AND v.user_id=? AND n.id=? AND v.vm_id=? AND v.vm_type='qemu'
                    AND v.installation_image=? AND v.status<>'deleted' AND n.is_active=1");
                $query->execute([$vm_db_id,$user_id,$vm['node_id'],$vm['vm_id'],$vm['installation_image']]);
                $node=$query->fetch(PDO::FETCH_ASSOC);
                if (!$node) throw new RuntimeException('ВМ недоступна');
                $api=new ProxmoxApiClient($node);
                $path='/nodes/'.rawurlencode($node['node_name']).'/qemu/'.(int)$vm['vm_id'].'/config';
                $config=$api->request('GET',$path);
                if (empty($config['net0']) || empty($config['digest'])) throw new RuntimeException('Не удалось проверить основной интерфейс.');
                $parts=explode(',',$config['net0']);
                if (in_array('link_down=1',$parts,true)) {
                    $api->requestAndWait('PUT',$path,['net0'=>implode(',',array_diff($parts,['link_down=1'])),'digest'=>$config['digest']]);
                }
            });
            $_SESSION['network_notice'][$vm_db_id]='Основной интерфейс RouterOS включён.';
            header('Location: vm_settings.php?id='.$vm_db_id.'#guest-password',true,303);
            exit;
        }
        if ($isChr && isset($_POST['generate_guest_password'])) throw new RuntimeException('Измените пароль в RouterOS.');
        if (isset($_POST['generate_guest_password'])) {
            if (($_POST['confirm_os_reset'] ?? '') !== 'yes' || !is_string($_POST['reset_login'] ?? null)) {
                throw new RuntimeException('Подтвердите замену пароля в ОС.');
            }
            resetGuestOsPassword($pdo, $vm, (int)$user_id, $_POST['reset_login'],
                is_string($_POST['password_revision'] ?? null) ? $_POST['password_revision'] : '');
            header('Location: vm_settings.php?id=' . $vm_db_id . '#guest-password', true, 303);
            exit;
        }
        if (isset($_POST['add_network']) || isset($_POST['remove_network'])) {
            $attach = isset($_POST['add_network']);
            $pool = $_POST['network_pool'] ?? '';
            if (!is_string($pool)) throw new RuntimeException('Некорректная сеть');
            $managedId = 0;
            if ($attach && preg_match('/^managed:([1-9][0-9]*)$/D', $pool, $match)) {
                $managedId = (int)$match[1];
                if (!in_array($managedId, array_map('intval',array_column(guestNetworkChoices($pdo,$vm),'id')),true)) {
                    throw new RuntimeException('Сеть недоступна на этой ноде или уже подключена');
                }
            } elseif (!$attach && is_string($_POST['network_id'] ?? null)) {
                $managedId = guestManagedNetwork($pdo,$vm,$_POST['network_id']);
            }
            if ($managedId) {
                try {
                    privateNetworkMutate($pdo,(int)$user_id,$managedId,$attach?'attach':'detach',$vm_db_id);
                } catch (DomainException $e) {
                    throw $e;
                } catch (Throwable $e) {
                    error_log('Guest network operation failed vm='.$vm_db_id.' class='.get_class($e));
                    throw new RuntimeException('Проверьте состояние подключения в разделе «Мои сети» перед повтором.');
                }
                $_SESSION['network_notice'][$vm_db_id] = $attach ? 'Сеть подключена' : 'Интерфейс отключён';
                header('Location: vm_settings.php?id='.$vm_db_id.'#networks-section', true, 303);
                exit;
            }
        }
        // Инициализация Proxmox API для POST-запросов
        $proxmox = new ProxmoxAPI(
            $vm['node_hostname'],
            $vm['username'],
            $vm['password'],
            $vm['ssh_port'] ?? 22,
            $vm['node_name'],
            $vm['node_id'],
            $pdo
        );

        // Обработка изменения тарифа/ресурсов
        if (isset($_POST['change_resources'])) {
            $new_plan_id = isset($_POST['plan_id']) ? intval($_POST['plan_id']) : null;
            $custom_cpu = isset($_POST['custom_cpu']) ? intval($_POST['custom_cpu']) : null;
            $custom_ram = isset($_POST['custom_ram']) ? intval($_POST['custom_ram']) : null;
            $custom_disk = isset($_POST['custom_disk']) ? intval($_POST['custom_disk']) : null;

            $result = $proxmox->changeVmResources(
                $vm['vm_id'],
                $vm['vm_type'],
                $new_plan_id,
                $custom_cpu,
                $custom_ram,
                $custom_disk
            );

            if ($result['status'] === 'success') {
                $success_message = $result['message'];
                // Обновляем данные VM после изменения
                $stmt = $pdo->prepare("SELECT * FROM vms WHERE id = ?");
                $stmt->execute([$vm_db_id]);
                $vm = $stmt->fetch(PDO::FETCH_ASSOC);
            } else {
                throw new Exception($result['message']);
            }
        }

        // Обработка изменения/добавления диска
        if (isset($_POST['delete_disk']) || isset($_POST['move_disk'])) {
            $remove = isset($_POST['delete_disk']);
            $slot = $_POST['disk_id'] ?? '';
            $target = $_POST['target_store'] ?? '';
            if ($vm['vm_type']!=='qemu' || !is_string($slot) || !is_string($target) || !is_string($_POST['disk_digest']??null)
                || ($remove && (($_POST['confirm_disk_name']??null)!==strtoupper($slot) || ($_POST['disk_released']??null)!=='yes'))) {
                throw new RuntimeException('Проверьте данные и подтвердите операцию с диском.');
            }
            $result=$proxmox->manageVmDisk((int)$vm['vm_id'],$vm_db_id,$slot,$_POST['disk_digest'],
                $remove?'delete_disk':'move_disk',$target);
            if ($result['status']!=='success') throw new RuntimeException($result['message']);
            $_SESSION['network_notice'][$vm_db_id]=$result['message'];
            header('Location: vm_settings.php?id='.$vm_db_id.'#disks-section',true,303);
            exit;
        }
        if (isset($_POST['add_disk'])) {
            if ($vm['vm_type']!=='qemu' || !is_string($_POST['new_disk_store']??null) || !is_string($_POST['disk_digest']??null)
                || ($_POST['confirm_disk']??'')!=='yes') throw new RuntimeException('Подтвердите добавление диска.');
            $size=filter_var($_POST['new_disk_size']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1048576]]);
            if (!$size) throw new RuntimeException('Введите размер диска в целых ГиБ.');
            $result=$proxmox->addVmDisk((int)$vm['vm_id'],$vm_db_id,$_POST['new_disk_store'],$size,$_POST['disk_digest']);
            if ($result['status']!=='success') throw new RuntimeException($result['message']);
            $_SESSION['network_notice'][$vm_db_id]=$result['message'];
            header('Location: vm_settings.php?id='.$vm_db_id.'#disks-section',true,303);
            exit;
        }
        if (isset($_POST['change_disk'])) {
            $disk_id = $_POST['disk_id'];
            $new_size = $_POST['disk_size'];
            $new_storage = $_POST['disk_storage'];

            $result = $proxmox->changeVmDisk(
                $vm['vm_id'], $vm['vm_type'], $disk_id, $new_size,
                $vm['vm_type']==='lxc' ? '' : $new_storage
            );

            if ($result['status'] === 'success') {
                $success_message = $result['message'];
            } else {
                throw new Exception($result['message']);
            }
        }

        // Обработка добавления сети
        if (isset($_POST['add_network'])) {
            $network_id = $_POST['network_id'];
            $pool = $_POST['network_pool'] ?? '';

            $result = $proxmox->addVmNetwork(
                $vm['vm_id'],
                $vm['vm_type'],
                $network_id,
                $pool
            );

            if ($result['status'] === 'success') {
                $success_message = $result['message'];
            } else {
                throw new Exception($result['message']);
            }
        }

        if (isset($_POST['remove_network'])) {
            $key = $_POST['network_id'] ?? '';
            if (!is_string($key)) throw new RuntimeException('Некорректный интерфейс');
            $result = $proxmox->removeVmNetwork($vm['vm_id'], $vm['vm_type'], $key);
            if ($result['status'] !== 'success') throw new RuntimeException($result['message']);
            $success_message = $result['message'];
        }

        // Обработка удаления VM
        if (isset($_POST['delete_vm'])) {
            $result = $proxmox->deleteVm($vm['vm_id'], $vm['vm_type']);

            if ($result['status'] === 'success') {
                header("Location: my_vms.php");
                exit();
            } else {
                throw new Exception($result['message']);
            }
        }

    } catch (Exception $e) {
        $error_message = $e->getMessage();
    }
}
$guestChoices = guestNetworkChoices($pdo,$vm,true);
$passwordInfo = null;
$passwordUnavailable = projectReadOnly();
if (!$passwordUnavailable) try {
    $revisionQuery = $pdo->prepare('SELECT ciphertext FROM guest_initial_passwords WHERE guest_id=?');
    $revisionQuery->execute([$vm_db_id]);
    $passwordRevision = guestPasswordRevision($vm_db_id, $revisionQuery->fetchColumn() ?: null);
    $passwordInfo = visibleGuestPassword($pdo, $vm_db_id, (int) $user_id);
    if ($vm['vm_type'] === 'qemu') {
        $loginQuery = $pdo->prepare('SELECT username FROM guest_initial_passwords WHERE guest_id=?');
        $loginQuery->execute([$vm_db_id]);
        $resetLogin = guestResetLogin($vm, $loginQuery->fetchColumn() ?: null);
    } else {
        $resetLogin = 'root';
    }
    $passwordMask = $passwordInfo ? str_repeat('*', strlen($passwordInfo['password'])) : '';
    unset($passwordInfo['password']);
} catch (Throwable $error) {
    $passwordUnavailable = true;
    error_log('Guest password card unavailable: ' . get_class($error));
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/css/user-palette.css">
    <?php require __DIR__ . '/../includes/app_head.php'; ?>
    <?php require __DIR__ . '/headers/workspace_preference.php'; ?>
    <?php if ($workspaceLite): ?>
        <link rel="stylesheet" href="/css/workspace.css?v=14">
    <link rel="stylesheet" href="/css/workspace-navigation.css?v=1">
    <?php endif; ?>
    <title>Настройки <?= $vm['vm_type'] === 'qemu' ? 'ВМ' : 'Контейнера' ?> | <?= panelNameHtml() ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="/css/themes.css">
    <style>
        :root {
            --primary-gradient: linear-gradient(135deg, #0e1727 0%, #172438 100%);
            --secondary-gradient: linear-gradient(135deg, #007b72, #00635f);
            --success-gradient: linear-gradient(135deg, #10b981, #059669);
            --warning-gradient: linear-gradient(135deg, #f59e0b, #d97706);
            --danger-gradient: linear-gradient(135deg, #ef4444, #dc2626);
            --info-gradient: linear-gradient(135deg, #3b82f6, #2563eb);
            --purple-gradient: linear-gradient(135deg, #8b5cf6, #7c3aed);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f7fafc 0%, #edf4f7 100%);
            color: #172438;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        body.dark-theme {
            background: linear-gradient(135deg, #0e1727 0%, #172438 100%);
            color: #cbd5e1;
        }

        /* Основной контейнер */
        .main-container {
            display: flex;
            flex: 1;
            min-height: calc(100vh - 70px);
            margin-top: 70px;
        }

        /* Основной контент */
        .main-content {
            flex: 1;
            padding: 24px;
            margin-left: 280px;
            transition: margin-left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .sidebar-collapsed .main-content {
            margin-left: 80px;
        }

        @media (max-width: 992px) {
            .main-content {
                margin-left: 0;
                padding: 20px;
            }
        }

        /* Заголовок страницы */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            padding-bottom: 16px;
            border-bottom: 1px solid rgba(148, 163, 184, 0.1);
        }

        .page-title {
            font-size: 28px;
            font-weight: 700;
            background: linear-gradient(135deg, #007b72, #00635f);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .page-title small {
            font-size: 18px;
            font-weight: 400;
            background: none;
            -webkit-background-clip: initial;
            background-clip: initial;
            color: #64748b;
        }

        body.dark-theme .page-title small {
            color: #94a3b8;
        }

        .page-title i {
            font-size: 32px;
        }

        /* Карточки настроек */
        .settings-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(500px, 1fr));
            gap: 24px;
            margin-bottom: 24px;
        }

        @media (max-width: 768px) {
            .settings-grid {
                grid-template-columns: 1fr;
            }
        }

        .settings-card {
            background: white;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            border: 1px solid rgba(148, 163, 184, 0.1);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        body.dark-theme .settings-card {
            background: rgba(30, 41, 59, 0.7);
            border-color: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(10px);
        }

        .settings-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.12);
        }

        .settings-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(135deg, #007b72, #00635f);
            border-radius: 16px 16px 0 0;
        }

        .settings-card.danger::before {
            background: var(--danger-gradient);
        }

        .card-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
            padding-bottom: 16px;
            border-bottom: 1px solid rgba(148, 163, 184, 0.1);
        }

        body.dark-theme .card-header {
            border-bottom-color: rgba(255, 255, 255, 0.1);
        }

        .card-header h5 {
            font-size: 18px;
            font-weight: 600;
            color: #172438;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        body.dark-theme .card-header h5 {
            color: #edf4f7;
        }

        .card-header i {
            color: var(--mint-text);
            font-size: 20px;
        }

        .settings-card.danger .card-header {
            background: linear-gradient(135deg, rgba(239, 68, 68, 0.1), rgba(220, 38, 38, 0.1));
            margin: -24px -24px 20px -24px;
            padding: 24px;
            color: white;
        }

        .vm-settings-page #guest-safety.danger .card-header { margin:0; }
        .vm-settings-page #guest-safety.danger .card-header h5 { margin:0; }
        .settings-card.danger .card-header h5 {
            color: white;
        }

        .settings-card.danger .card-header i {
            color: white;
        }

        /* Формы */
        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #172438;
            font-size: 14px;
        }

        body.dark-theme .form-group label {
            color: #edf4f7;
        }

        .form-control {
            width: 100%;
            padding: 12px 16px;
            border: 1px solid rgba(148, 163, 184, 0.3);
            border-radius: 10px;
            background: rgba(248, 250, 252, 0.5);
            color: #172438;
            font-family: 'Inter', sans-serif;
            font-size: 14px;
            transition: all 0.3s ease;
        }

        body.dark-theme .form-control {
            background: rgba(30, 41, 59, 0.5);
            border-color: rgba(255, 255, 255, 0.2);
            color: #edf4f7;
        }

        .form-control:focus {
            outline: none;
            border-color: #007b72;
            box-shadow: 0 0 0 3px rgba(13, 148, 136, 0.1);
        }

        .tariff-select {
            width: 100%;
            padding: 12px 16px;
            border: 1px solid rgba(148, 163, 184, 0.3);
            border-radius: 10px;
            background: rgba(248, 250, 252, 0.5);
            color: #172438;
            font-family: 'Inter', sans-serif;
            font-size: 14px;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        body.dark-theme .tariff-select {
            background: rgba(30, 41, 59, 0.5);
            border-color: rgba(255, 255, 255, 0.2);
            color: #edf4f7;
        }

        .tariff-select option {
            background: white;
            color: #172438;
        }

        body.dark-theme .tariff-select option {
            background: #172438;
            color: #edf4f7;
        }

        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 16px;
        }

        /* Кнопки */
        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 10px;
            font-family: 'Inter', sans-serif;
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-decoration: none;
        }

        .btn-primary {
            background: linear-gradient(135deg, #007b72, #00635f);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(13, 148, 136, 0.3);
        }

        .btn-danger {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
        }

        .btn-danger:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(239, 68, 68, 0.3);
        }

        /* Уведомления */
        .alert {
            padding: 16px 20px;
            border-radius: 12px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: slideIn 0.3s ease;
        }

        .alert-success {
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.1), rgba(5, 150, 105, 0.1));
            border: 1px solid rgba(16, 185, 129, 0.2);
            color: #10b981;
        }

        .alert-danger {
            background: linear-gradient(135deg, rgba(239, 68, 68, 0.1), rgba(220, 38, 38, 0.1));
            border: 1px solid rgba(239, 68, 68, 0.2);
            color: #ef4444;
        }

        .alert i {
            font-size: 18px;
        }

        /* Диски и сети */
        .guest-password-actions:not([hidden]) { display:flex; flex-wrap:wrap; align-items:center; gap:8px; }
        .guest-password-actions [data-reveal] { max-width:100%; overflow-wrap:anywhere; white-space:normal; }
        #guest-reset-form:not([hidden]) { margin-top:14px; padding:16px; border:1px solid #8296ad55; border-radius:12px; }
        #guest-reset-form[hidden], .guest-password-actions[hidden] { display:none!important; }
        .extra-volume { border:1px solid var(--workspace-border,#98aabd66); padding:18px; margin-top:20px; border-radius:12px; }
        .volume-actions { display:flex; flex-wrap:wrap; gap:10px; align-items:start; padding:12px 0 18px; color:var(--workspace-muted,inherit); font-size:14px; }
        .volume-actions details { min-width:0; max-width:100%; }
        .volume-actions details[open] { flex-basis:100%; }
        .volume-actions summary { padding:9px 14px; width:fit-content; cursor:pointer; border:1px solid currentColor; border-radius:8px; color:var(--mint-text,#347368); font-weight:600; }
        .volume-actions summary.volume-remove { color:#c04747; }
        .volume-actions form { display:flex; flex-wrap:wrap; align-items:end; gap:14px; padding:16px; margin-top:10px; background:#8395a515; border-radius:10px; }
        .volume-actions form p { flex-basis:100%; overflow-wrap:anywhere; }
        .volume-actions label { min-width:0; flex:1 1 240px; }
        .volume-actions .form-control { width:100%; margin-top:6px; box-sizing:border-box; }
        .extra-volume summary { cursor:pointer; font-weight:650; }
        .extra-volume .volume-fields { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,230px),1fr)); gap:14px; margin:16px 0; }
        .extra-volume label { min-width:0; }
        .extra-volume .form-control { margin-top:6px; width:100%; box-sizing:border-box; }
        .extra-volume output { display:block; font-weight:600; margin-bottom:10px; }
        .extra-volume .volume-submit { margin-top:14px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; }
        .extra-volume .volume-submit input { width:auto; }
        .disk-form, .network-form {
            background: rgba(248, 250, 252, 0.5);
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 16px;
            border: 1px solid rgba(148, 163, 184, 0.1);
        }

        body.dark-theme .disk-form,
        body.dark-theme .network-form {
            background: rgba(30, 41, 59, 0.5);
        }

        .disk-info, .network-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 16px;
        }

        .disk-info-item, .network-info-item {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .disk-info-item strong,
        .network-info-item strong {
            font-size: 12px;
            color: #64748b;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        body.dark-theme .disk-info-item strong,
        body.dark-theme .network-info-item strong {
            color: #94a3b8;
        }

        .disk-info-item div,
        .network-info-item div {
            font-size: 14px;
            color: #172438;
            font-weight: 500;
        }

        body.dark-theme .disk-info-item div,
        body.dark-theme .network-info-item div {
            color: #edf4f7;
        }

        .sdn-alias {
            display: inline-block;
            padding: 4px 12px;
            background: linear-gradient(135deg, rgba(139, 92, 246, 0.1), rgba(124, 58, 237, 0.1));
            border-radius: 20px;
            font-size: 12px;
            color: #8b5cf6;
            margin-top: 8px;
        }

        /* Загрузка */
        .loading-placeholder {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 200px;
        }

        .loading-spinner {
            width: 40px;
            height: 40px;
            border: 3px solid rgba(148, 163, 184, 0.1);
            border-top: 3px solid #007b72;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Предупреждение об удалении */
        .delete-warning {
            background: linear-gradient(135deg, rgba(239, 68, 68, 0.05), rgba(220, 38, 38, 0.05));
            border: 1px solid rgba(239, 68, 68, 0.2);
            border-radius: 12px;
            padding: 16px;
            margin-bottom: 20px;
        }

        .delete-warning p {
            color: #ef4444;
            font-size: 14px;
            line-height: 1.5;
        }

        /* Кнопка обновления */
        .btn-refresh {
            padding: 8px 16px;
            background: linear-gradient(135deg, #007b72, #00635f);
            border: none;
            border-radius: 10px;
            color: white;
            font-weight: 500;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
        }

        .btn-refresh:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(13, 148, 136, 0.3);
        }

        /* Стили для темы */
        .text-muted {
            color: #94a3b8;
            font-size: 12px;
        }

        small.text-muted {
            display: block;
            margin-top: 4px;
        }

        /* Адаптивность */
        @media (max-width: 768px) {
            .main-content {
                padding: 16px;
            }

            .page-title {
                font-size: 24px;
            }

            .settings-card {
                padding: 20px;
            }

            .form-row {
                grid-template-columns: 1fr;
            }
        }
        /* === ОБЩИЙ ФУТЕР === */
        /* Исправляем футер для правильного отображения */
        .modern-footer {
            background: var(--primary-gradient);
            padding: 80px 0 30px;
            color: rgba(255, 255, 255, 0.8);
            position: relative;
            overflow: hidden;
            margin-top: auto;
            width: 100%;
        }

        .modern-footer .container {
            width: 100%;
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }

        .modern-footer::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(13, 148, 136, 0.5), transparent);
        }
    </style>
<?php if ($workspaceLite): ?><link rel="stylesheet" href="/css/vm-settings-workspace.css?v=3"><script src="/js/panel-dialog.js?v=165" defer></script><script src="/js/vm-settings-layout.js?v=3" defer></script><?php endif; ?>
</head>
<body<?= $workspaceLite ? ' class="workspace vm-settings-page"' : '' ?>>
    <?php if ($workspaceLite): ?>
        <?php require __DIR__ . '/headers/workspace_nav.php'; ?>
    <?php else: ?>
        <?php include '../templates/headers/user_header.php'; ?>
    <?php endif; ?>

    <!-- Кнопка вверх -->
    <a href="#" class="scroll-to-top" id="scrollToTop">
        <i class="fas fa-chevron-up"></i>
    </a>

    <?php if ($workspaceLite): ?>
    <div class="workspace-layout">
    <?php require __DIR__ . '/headers/workspace_sidebar.php'; ?>
    <?php endif; ?>
    <div class="main-container">
        <?php if (!$workspaceLite) { include '../templates/headers/user_sidebar.php'; } ?>

        <div class="main-content">
            <!-- Заголовок страницы -->
            <div class="page-header">
                <div class="workspace-title">
                    <h1 class="page-title">
                    <i class="fas fa-cog"></i> <?= $workspaceLite?htmlspecialchars($vm['hostname'],ENT_QUOTES):('Настройки '.($vm['vm_type']==='qemu'?'Виртуальной машины':'Контейнера').' #'.(int)$vm['vm_id']) ?>
                    <small><?= htmlspecialchars($vm['name'] ?? '') ?></small>
                </h1>
                    <p>Образ: <strong style="overflow-wrap: anywhere"><?= htmlspecialchars(guestInstallImageLabel($vm), ENT_QUOTES, 'UTF-8') ?></strong></p>
                    <?php if ($workspaceLite): ?><p class="vm-settings-summary">#<?= (int)$vm['vm_id'] ?> · <?= (int)$vm['cpu'] ?> vCPU · <?= round($vm['ram']/1024,2) ?> ГиБ RAM · <?= (int)$vm['disk'] ?> ГиБ SSD · <?= htmlspecialchars($vm['node_name']) ?></p><?php endif; ?>
                    <p>IP <strong id="guest-ip"><?= htmlspecialchars($vm['ip_address'] ?: 'Пока не определён') ?></strong>
                        <small id="guest-ip-source"><?= $vm['ip_address'] ? 'Последний известный' : '' ?></small>
                    </p>
                </div>
                <div class="header-actions">
                    <?php if ($workspaceLite): ?><a class="btn-refresh vm-resources-button" href="/templates/my_vms.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Мои ресурсы</a><?php endif; ?>
                    <button class="btn-refresh" onclick="window.location.reload()">
                        <i class="fas fa-sync-alt"></i> Обновить
                    </button>
                </div>
            </div>

            <?php if (!empty($success_message)): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success_message) ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($error_message)): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error_message) ?>
                </div>
            <?php endif; ?>

            <?php if ($workspaceLite): ?>
            <div class="vm-settings-toolbar"><div id="vm-settings-layout" class="vm-layout-switch" role="group" aria-label="Вид настроек">
                <button type="button" data-layout="tabs" title="Горизонтальные вкладки" aria-label="Горизонтальные вкладки" aria-pressed="true"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M9 4v5M15 4v5"/></svg></button>
                <button type="button" data-layout="sections" title="Разделы слева" aria-label="Разделы слева" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16M3 9h6M3 14h6"/></svg></button>
                <button type="button" data-layout="form" title="Единая форма" aria-label="Единая форма" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 8h10M7 12h10M7 16h10"/></svg></button>
            </div></div><div class="vm-settings-shell"><nav class="vm-settings-navigation" aria-label="Разделы настроек ВМ"><?php if (!projectReadOnly()): ?>
                <a class="vm-console-link" href="/templates/vnc_console.php?node_id=<?= (int)$vm['node_id'] ?>&amp;vm_id=<?= (int)$vm['vm_id'] ?>&amp;redirect=1" target="_blank" rel="noopener" data-panel-dialog="Консоль <?= $vm['vm_type']==='lxc'?'LXC':'QEMU' ?>" data-panel-dialog-wide title="Открыть консоль <?= $vm['vm_type']==='lxc'?'LXC':'QEMU' ?>"><i class="fas fa-terminal" aria-hidden="true"></i> VNC</a>
            <?php endif ?></nav><?php endif; ?>
            <div class="settings-grid">
                <section class="settings-card" id="guest-password">
                    <div class="card-header"><h5><i class="fas fa-key"></i> Доступ к гостю</h5></div>
                    <div class="card-body">
                        <?php if (projectReadOnly()): ?><p>В режиме просмотра пароли и консоль недоступны.</p><?php elseif ($isChr): ?>
                        <p>При первом запуске откройте VNC, войдите как <strong>admin</strong> с пустым паролем и задайте свой пароль. До этого не подключайте другие интерфейсы.</p>
                        <form method="post">
                            <input type="hidden" name="guest_settings_csrf" value="<?= htmlspecialchars($_SESSION['guest_settings_csrf'],ENT_QUOTES) ?>">
                            <label style="display:block;margin:16px 0"><input type="checkbox" style="width:auto" name="chr_secured" value="yes" required> Я установил пароль администратора RouterOS</label>
                            <button class="btn btn-primary" name="enable_chr_network">Включить основной интерфейс</button>
                        </form>
                        <?php elseif ($passwordUnavailable): ?>
                            <p>Раздел пароля временно недоступен.</p>
                        <?php elseif ($passwordInfo): ?>
                            <?php if ($passwordInfo['username'] !== ''): ?>
                                <p>Логин <code><?= htmlspecialchars($passwordInfo['username'], ENT_QUOTES) ?></code></p>
                            <?php endif; ?>
                            <p><?= $passwordInfo['applied']
                                ? 'Пароль установлен в гостевой ОС. Если вы сменили его в ОС, используйте новый.'
                                : 'Установите этот пароль вручную в гостевой ОС или в установщике.' ?></p>
                            <div class="guest-password-actions"
                                 data-guest-id="<?= $vm_db_id ?>"
                                 data-csrf="<?= htmlspecialchars($_SESSION['guest_settings_csrf'], ENT_QUOTES) ?>"
                                 data-ttl="<?= max(0, $passwordInfo['expires_at'] - time()) ?>">
                                <button class="btn btn-secondary" type="button" data-reveal aria-pressed="false" aria-label="Показать пароль"><?= $passwordMask ?></button>
                                <button class="btn btn-primary" type="button" data-copy aria-label="Копировать пароль" title="Копировать пароль">
                                    <i class="fas fa-copy" aria-hidden="true"></i>
                                </button>
                                <button type="button" class="btn btn-primary" data-reset-toggle aria-controls="guest-reset-form" aria-expanded="false">
                                    <i class="fas fa-rotate" aria-hidden="true"></i> Сгенерировать новый
                                </button>
                                <span role="status" data-result></span>
                            </div>
                            <p>Пароль доступен 24 часа с момента генерации.</p>
                        <?php endif; ?>
                        <?php if (!$isChr && !$passwordUnavailable): ?>
                        <form method="POST" action="vm_settings.php?id=<?= $vm_db_id ?>#guest-password" id="guest-reset-form" data-generate <?= $passwordInfo ? 'hidden' : '' ?>>
                            <input type="hidden" name="guest_settings_csrf" value="<?= htmlspecialchars($_SESSION['guest_settings_csrf'], ENT_QUOTES) ?>">
                            <input type="hidden" name="password_revision" value="<?= $passwordRevision ?>">
                            <input type="hidden" name="reset_login" value="<?= htmlspecialchars($resetLogin, ENT_QUOTES) ?>">
                            <p>Панель заменит пароль пользователя <strong><?= htmlspecialchars($resetLogin, ENT_QUOTES) ?></strong> в ОС. <?= $vm['vm_type'] === 'lxc' ? 'Запустите непривилегированный контейнер. Внутри него должна быть доступна утилита chpasswd.' : 'ВМ должна быть запущена, а служба QEMU Guest Agent доступна.' ?> Новый пароль можно посмотреть и вставить в консоль в течение 24 часов.</p>
                            <label style="display:flex;gap:10px;align-items:center;margin:14px 0">
                                <input style="width:auto" type="checkbox" name="confirm_os_reset" value="yes" required>
                                Подтверждаю смену пароля. Старый пароль перестанет действовать.
                            </label>
                            <button type="submit" name="generate_guest_password" class="btn btn-primary">Сгенерировать и установить пароль</button>
                        </form>
                        <?php endif; ?>
                    </div>
                </section>

                <!-- Блок изменения ресурсов -->
                <div class="settings-card" id="resources-section">
                    <div class="card-header">
                        <h5><i class="fas fa-sliders-h"></i> Изменение ресурсов</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <input type="hidden" name="guest_settings_csrf" value="<?= htmlspecialchars($_SESSION['guest_settings_csrf'],ENT_QUOTES) ?>">
                            <div class="form-group">
                                <p>Остановите гостя перед сменой тарифа. Новый тариф увеличивает хотя бы один ресурс. Увеличение диска при смене тарифа доступно для гостя с одним диском.</p>
                                <label for="planSelect">Новый тариф</label>
                                <select class="tariff-select" name="plan_id" id="planSelect" required>
                                    <option value="" selected disabled>Выберите тариф</option>
                                    <option value="0">Индивидуальные ресурсы</option>
                                    <?php foreach ($plans as $plan): ?>
                                    <option value="<?= $plan['id'] ?>">
                                        <?= htmlspecialchars($plan['name']) ?>
                                        (CPU: <?= $plan['cpu'] ?>, RAM: <?= $plan['ram'] ?>MB,
                                        Disk: <?= $plan['disk'] ?>GB)
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div id="custom_resources" style="display:none;">
                                <div class="form-row">
                                    <div class="form-group">
                                        <label>CPU (ядра)</label>
                                        <input type="number" class="form-control" name="custom_cpu"
                                               value="<?= $vm['cpu'] ?? 1 ?>" min="1" max="<?= $vm['vm_type'] === 'qemu' ? '32' : '16' ?>">
                                    </div>
                                    <div class="form-group">
                                        <label>RAM (MB)</label>
                                        <input type="number" class="form-control" name="custom_ram"
                                               value="<?= $vm['ram'] ?? 1024 ?>" min="128" max="<?= $vm['vm_type'] === 'qemu' ? '131072' : '65536' ?>">
                                    </div>
                                    <div class="form-group">
                                        <label>Текущий объём дисков (GB)</label>
                                        <input type="number" class="form-control" name="custom_disk" readonly
                                               value="<?= $vm['disk'] ?? 10 ?>" min="1" max="2048" <?= $vm['vm_type'] === 'lxc' ? 'required' : '' ?>>
                                    </div>
                                </div>
                            </div>

                            <button type="submit" name="change_resources" class="btn btn-primary">
                                <i class="fas fa-save"></i> Изменить ресурсы
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Блок управления дисками -->
                <div class="settings-card" id="disks-section">
                    <div class="card-header">
                        <h5><i class="fas fa-hdd"></i> Управление дисками</h5>
                    </div>
                    <div class="card-body">
                        <div class="loading-placeholder">
                            <div class="loading-spinner"></div>
                        </div>
                    </div>
                </div>

                <!-- Блок управления сетями -->
                <div class="settings-card" id="networks-section">
                    <div class="card-header">
                        <h5><i class="fas fa-network-wired"></i> Управление сетями</h5>
                    </div>
                    <div class="card-body">
                        <div class="loading-placeholder">
                            <div class="loading-spinner"></div>
                        </div>
                    </div>
                </div>

                <!-- Блок удаления VM -->
                <?php if (!empty($vm['admin_managed'])): ?>
                <div class="settings-card" id="guest-safety"><div class="card-header"><h5><i class="fas fa-shield-halved"></i> Административная ВМ</h5></div><div class="card-body"><p>ВМ добавлена из административного списка. Удаление из личного кабинета запрещено. Списания за неё не начисляются.</p></div></div>
                <?php else: ?>
                <div class="settings-card danger" id="guest-safety">
                    <div class="card-header">
                        <h5><i class="fas fa-trash-alt"></i> Удаление <?= $vm['vm_type'] === 'qemu' ? 'ВМ' : 'контейнера' ?></h5>
                    </div>
                    <div class="card-body">
                        <div class="delete-warning">
                            <p><i class="fas fa-exclamation-triangle"></i> <strong>Внимание!</strong> Это действие невозможно отменить. <?= $vm['vm_type'] === 'qemu' ? 'ВМ' : 'Контейнер' ?> будет полностью удален с гипервизора вместе со всеми данными.</p>
                        </div>
                        <form method="POST" id="deleteForm">
                            <input type="hidden" name="guest_settings_csrf" value="<?= htmlspecialchars($_SESSION['guest_settings_csrf'],ENT_QUOTES) ?>">
                            <p>Для удаления сначала остановите гостя. Защита от удаления и блокировки Proxmox сохраняются.</p>
                            <button type="button" onclick="confirmDelete()" class="btn btn-danger">
                                <i class="fas fa-trash-alt"></i> Удалить <?= $vm['vm_type'] === 'qemu' ? 'ВМ' : 'Контейнер' ?>
                            </button>
                        </form>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <?php if ($workspaceLite): ?></div><?php endif; ?>
        </div>
    </div>
    <?php if ($workspaceLite): ?></div><?php endif; ?>

    <?php include '../templates/headers/user_footer.php'; ?>

    <script>
    // Показываем/скрываем кастомные ресурсы при изменении тарифа
    document.getElementById('planSelect').addEventListener('change', function() {
        document.getElementById('custom_resources').style.display = this.value == '0' ? 'block' : 'none';
    });

    // Инициализация состояния при загрузке
    document.addEventListener('DOMContentLoaded', function() {
        const planSelect = document.getElementById('planSelect');
        if (planSelect.value == '0') {
            document.getElementById('custom_resources').style.display = 'block';
        }

        // Асинхронная загрузка данных
        loadVmData();

        // Кнопка "Наверх"
        const scrollToTopBtn = document.getElementById('scrollToTop');

        window.addEventListener('scroll', function() {
            if (window.pageYOffset > 300) {
                scrollToTopBtn.classList.add('visible');
            } else {
                scrollToTopBtn.classList.remove('visible');
            }
        });

        scrollToTopBtn.addEventListener('click', function(e) {
            e.preventDefault();
            window.scrollTo({
                top: 0,
                behavior: 'smooth'
            });
        });

        // Адаптивность для сайдбара
        function handleSidebarCollapse() {
            const sidebar = document.querySelector('.modern-sidebar');
            const mainContent = document.querySelector('.main-content');

            if (window.innerWidth <= 992) {
                if (sidebar && mainContent) {
                    sidebar.style.transform = 'translateX(-100%)';
                    mainContent.style.marginLeft = '0';
                }
            } else {
                if (sidebar && mainContent) {
                    const isCollapsed = localStorage.getItem('sidebarCollapsed') === 'true';
                    if (isCollapsed) {
                        sidebar.classList.add('collapsed');
                        mainContent.style.marginLeft = '80px';
                    } else {
                        sidebar.classList.remove('collapsed');
                        mainContent.style.marginLeft = '280px';
                    }
                }
            }
        }

        handleSidebarCollapse();
        window.addEventListener('resize', handleSidebarCollapse);
    });

    // Подтверждение удаления
    function confirmDelete() {
        const vmType = '<?= $vm['vm_type'] === 'qemu' ? 'ВМ' : 'контейнер' ?>';
        const vmName = <?= json_encode($vm['hostname'] ?? '',JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;

        if (confirm(`Вы уверены что хотите удалить ${vmType} "${vmName}"? Это действие нельзя отменить!`)) {
            const form = document.getElementById('deleteForm');
            const submitBtn = document.createElement('button');
            submitBtn.type = 'submit';
            submitBtn.name = 'delete_vm';
            submitBtn.style.display = 'none';
            form.appendChild(submitBtn);
            submitBtn.click();
        }
    }

    // Функция для асинхронной загрузки данных
    function loadVmData() {
        const vmId = <?= $vm['id'] ?>;
        const vmType = '<?= $vm['vm_type'] ?>';

        fetch(`/api/vm_settings.php?action=get_ip&id=${vmId}`)
            .then(response => response.ok ? response.json() : null)
            .then(data => {
                if (!data || typeof data.addresses !== 'string' || !data.addresses) return;
                document.getElementById('guest-ip').textContent = data.addresses;
                document.getElementById('guest-ip-source').textContent = data.live ? '' : 'Последний известный';
            })
            .catch(() => {});

        // Загрузка данных о дисках
        fetch(`/api/vm_settings.php?action=get_disks&id=${vmId}`)
            .then(response => response.json())
            .then(data => {
                const disksSection = document.getElementById('disks-section');
                disksSection.querySelector('.card-body').innerHTML = '';

                if (vmType === 'qemu') {
                    if (data.createDisk) disksSection.querySelector('.card-body').append(extraVolume(data.createDisk));
                    // Для KVM отображаем все диски
                    if (data.disks && data.disks.length > 0) {
                        data.disks.forEach(disk => {
                            const diskForm = createDiskForm(disk);
                            disksSection.querySelector('.card-body').append(diskForm,diskActions(disk,data.createDisk));
                        });
                    } else {
                        disksSection.querySelector('.card-body').innerHTML = '<p class="text-muted">Диски не найдены</p>';
                    }
                } else {
                    // Для LXC отображаем только rootfs
                    const currentSize = data.disk_size || <?= $vm['disk'] ?? 10 ?>;
                    const diskForm = createLxcDiskForm(currentSize);
                    disksSection.querySelector('.card-body').appendChild(diskForm);
                }
            })
            .catch(error => {
                console.error('Error loading disks:', error);
                document.getElementById('disks-section').querySelector('.card-body').innerHTML =
                    '<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> Ошибка загрузки данных о дисках</div>';
            });

        // Загрузка данных о сетях
        fetch(`/api/vm_settings.php?action=get_networks&id=${vmId}`)
            .then(response => response.json())
            .then(data => {
                const choices = <?= json_encode($guestChoices, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
                for (const net of data.networks || []) {
                    const connected = choices.find(item => item.bridge === net.bridge);
                    if (connected) {
                        net.managed = true;
                        net.alias = (connected.kind === 'vpn' ? 'L3VPN' : 'Приватная сеть') + ' · ' + connected.name + ' · ' + connected.subnet;
                    }
                }
                const networksSection = document.getElementById('networks-section');
                networksSection.querySelector('.card-body').innerHTML = '';

                if (data.networks && data.networks.length > 0) {
                    data.networks.forEach(net => {
                        const netElement = createNetworkElement(net, vmType, data.networks.length === 1);
                        networksSection.querySelector('.card-body').appendChild(netElement);
                    });
                } else {
                    networksSection.querySelector('.card-body').innerHTML += '<p class="text-muted">Нет сетевых интерфейсов. Чтобы подключить сеть, добавьте интерфейс ниже.</p>';
                }

                // Добавляем форму для добавления новой сети
                const addNetworkForm = createAddNetworkForm(data.availableNetworks || [],
                    choices.filter(item => !item.slot &&
                        !(data.networks || []).some(net => net.bridge === item.bridge)),
                    Array.from({length:10},(_,i)=>i).find(i=>!(data.networks||[]).some(net=>String(net.id).replace(/^net/,'')===String(i))) ?? 10, vmType);
                networksSection.querySelector('.card-body').appendChild(addNetworkForm);
            })
            .catch(error => {
                console.error('Error loading networks:', error);
                document.getElementById('networks-section').querySelector('.card-body').innerHTML =
                    '<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> Ошибка загрузки данных о сетях</div>';
            });
    }

    function guestHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, character => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[character]));
    }

    // Создание формы для диска KVM
    function extraVolume(options) {
        const box=document.createElement('details');
        box.className='extra-volume';
        box.innerHTML=`<summary><i class="fas fa-plus"></i> Добавить диск</summary>
          <form method="post" action="?id=<?= (int)$vm_db_id ?>#disks-section">
            <input type="hidden" name="guest_settings_csrf" value="<?= htmlspecialchars($_SESSION['guest_settings_csrf'],ENT_QUOTES) ?>">
            <input type="hidden" name="disk_digest">
            <div class="volume-fields">
              <label>Хранилище на ноде<select class="form-control" name="new_disk_store" required></select></label>
              <label>Размер нового диска, ГиБ<input class="form-control" name="new_disk_size" type="number" min="1" step="1" value="10" required></label>
            </div>
            <output aria-live="polite"></output>
            <p>Диск можно подключить во время работы ВМ. Создайте раздел и файловую систему на новом диске внутри ОС. Существующие диски сохранятся.</p>
            <div class="volume-submit"><label><input type="checkbox" name="confirm_disk" value="yes" required> Подтверждаю добавление и стоимость</label>
            <button class="btn btn-primary" type="submit" name="add_disk">Создать и подключить</button></div>
          </form>`;
        const form=box.querySelector('form');
        const {new_disk_store:store,new_disk_size:size,confirm_disk:confirmDisk}=form.elements;
        const rate=<?= json_encode(!empty($vm['admin_managed'])?0:(float)guestResourceRates($pdo)['price_per_hour_disk']) ?>;
        const money=new Intl.NumberFormat('ru-RU',{maximumFractionDigits:6});
        form.elements.disk_digest.value=options.digest;
        for (const [name,free] of Object.entries(options.stores)) {
            store.add(new Option(name+' · доступно '+free+' ГиБ',name));
        }
        if (!store.options.length) {
            form.textContent='Нет доступных хранилищ для нового диска на этой ноде.';
            return box;
        }
        function update() {
            confirmDisk.checked=false;
            size.max=options.stores[store.value];
            const cost=rate*size.valueAsNumber;
            box.querySelector('output').value=size.validity.valid
                ? 'Доплата при работе ВМ — '+money.format(cost)+' ₽/ч (≈ '+money.format(cost*720)+' ₽ за 30 дней). При остановке — '+money.format(cost*.1)+' ₽/ч.'
                : 'Введите от 1 до '+size.max+' ГиБ.';
        }
        size.addEventListener('input',update);
        store.addEventListener('change',update);
        update();
        return box;
    }
    function diskActions(disk, options) {
        const bar=document.createElement('div');
        bar.className='volume-actions';
        if (!disk.extra) {
            bar.textContent=disk.id==='scsi0' ? 'Системный диск · удаление запрещено' : 'Защищённый диск · удаление недоступно';
            return bar;
        }
        const targets=Object.entries(options.stores).filter(([name,free]) => name!==disk.storage && free>=disk.size);
        const label=disk.id.toUpperCase();
        function operation(remove) {
            const details=document.createElement('details');
            const summary=document.createElement('summary');
            summary.textContent=remove?'Удалить диск':'Перенести диск';
            summary.className=remove?'volume-remove':'';
            const form=document.createElement('form');
            form.method='post';
            form.action='?id=<?= (int)$vm_db_id ?>#disks-section';
            for (const [name,value] of Object.entries({disk_id:disk.id,disk_digest:options.digest,
                guest_settings_csrf:<?= json_encode($_SESSION['guest_settings_csrf']) ?>})) {
                const field=document.createElement('input');
                field.type='hidden'; field.name=name; field.value=value; form.append(field);
            }
            const info=document.createElement('p');
            info.textContent=label+' · '+disk.size+' ГиБ · '+disk.storage+'. '+(remove
                ? 'Все данные этого диска будут удалены без возможности восстановления. Сделайте резервную копию, остановите запись и размонтируйте диск в Linux или переведите его в офлайн в Windows.'
                : 'Перенос возможен во время работы ВМ. После успешного копирования Proxmox удалит исходный том. Размер и стоимость сохранятся.');
            form.append(info);
            if (!remove && !targets.length) {
                info.textContent='На ноде нет другого разрешённого хранилища с достаточным свободным местом.';
            } else {
                const prompt=document.createElement('label');
                prompt.textContent=remove?'Для подтверждения введите '+label:'Новое хранилище';
                const control=document.createElement(remove?'input':'select');
                control.required=true;
                control.className='form-control';
                if (remove) {
                    control.name='confirm_disk_name';
                    control.autocomplete='off';
                    control.pattern=label;
                } else {
                    control.name='target_store';
                    control.add(new Option('Выберите хранилище',''));
                    for (const [name,free] of targets) control.add(new Option(name+' · '+free+' ГиБ доступно',name));
                }
                prompt.append(control);
                const submit=document.createElement('button');
                submit.className=remove?'btn btn-danger':'btn btn-primary';
                submit.type='submit';
                submit.name=remove?'delete_disk':'move_disk';
                submit.textContent=remove?'Удалить '+label+' навсегда':'Перенести '+label;
                if (remove) {
                    const released=document.createElement('label');
                    released.style.flexBasis='100%';
                    released.innerHTML='<input type="checkbox" name="disk_released" value="yes" required style="width:auto"> Подтверждаю, что диск не используется в ОС и его данные можно удалить.';
                    form.append(released);
                }
                form.append(prompt,submit);
                form.addEventListener('submit',event=>{
                    if (form.dataset.busy) {event.preventDefault();return;}
                    form.dataset.busy='1';
                    submit.textContent=remove?'Удаляем…':'Переносим…';
                });
            }
            details.append(summary,form);
            details.addEventListener('toggle',()=>{
                if (details.open) for (const other of bar.querySelectorAll('details')) {
                    if (other!==details) other.open=false;
                }
                if (!details.open) form.reset();
            });
            return details;
        }
        bar.append(operation(false),operation(true));
        return bar;
    }
    function createDiskForm(disk) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.className = 'disk-form';

        form.innerHTML = `
            <input type="hidden" name="disk_id" value="${guestHtml(disk.id)}">
            <div class="disk-info">
                <div class="disk-info-item">
                    <strong>Диск ${guestHtml(disk.id)}</strong>
                    <div>${guestHtml(disk.size)} GB</div>
                </div>
                <div class="disk-info-item">
                    <strong>Хранилище</strong>
                    <div>${guestHtml(disk.storage)}</div>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Новый размер (GB)</label>
                    <input type="number" class="form-control" name="disk_size"
                           value="${parseInt(disk.size) + 1}" min="${parseInt(disk.size) + 1}" max="2048" required>
                    <small class="text-muted">Минимальный размер: ${parseInt(disk.size) + 1}GB</small>
                </div>
                <div class="form-group">
                    <label>Хранилище</label>
                    <select class="form-control" name="disk_storage" required>
                        ${disk.storages.map(storage => `
                            <option value="${guestHtml(storage.name)}" ${storage.selected ? 'selected' : ''}>
                                ${guestHtml(storage.name)} (${guestHtml(storage.available)}GB свободно)
                            </option>
                        `).join('')}
                    </select>
                </div>
            </div>
            <button type="submit" name="change_disk" class="btn btn-primary">
                <i class="fas fa-hdd"></i> Изменить диск
            </button>
        `;

        const csrf=document.createElement('input');csrf.type='hidden';csrf.name='guest_settings_csrf';csrf.value=<?= json_encode($_SESSION['guest_settings_csrf']) ?>;form.appendChild(csrf);
        return form;
    }

    // Создание формы для диска LXC (только изменение размера)
    function createLxcDiskForm(currentSize) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.className = 'disk-form';

        // Для LXC минимальный размер = текущий + 1GB
        const minSize = parseInt(currentSize) + 1;

        form.innerHTML = `
            <div class="disk-info">
                <div class="disk-info-item">
                    <strong>RootFS</strong>
                    <div>${currentSize} GB</div>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Новый размер (GB)</label>
                    <input type="number" class="form-control" name="disk_size"
                           value="${minSize}" min="${minSize}" max="2048" required>
                    <small class="text-muted">Минимальный размер: ${minSize}GB</small>
                </div>
            </div>
            <input type="hidden" name="disk_id" value="0">
            <input type="hidden" name="disk_storage" value="">
            <button type="submit" name="change_disk" class="btn btn-primary">
                <i class="fas fa-hdd"></i> Изменить размер
            </button>
        `;

        const csrf=document.createElement('input');csrf.type='hidden';csrf.name='guest_settings_csrf';csrf.value=<?= json_encode($_SESSION['guest_settings_csrf']) ?>;form.appendChild(csrf);
        return form;
    }

    // Создание элемента сети
    function createNetworkElement(net, vmType, lastNetwork) {
        const div = document.createElement('div');
        div.className = 'network-form';

        let networkContent = `
            <h6 style="margin-bottom: 12px; color: #172438; font-size: 14px; font-weight: 600;">
                <i class="fas fa-ethernet"></i> Интерфейс ${guestHtml(net.id)}
            </h6>
            <div class="network-info">
                <div class="network-info-item">
                    <strong>${net.mac ? 'MAC' : 'Имя'}</strong>
                    <div>${guestHtml(net.mac || net.name || 'N/A')}</div>
                </div>
                <div class="network-info-item">
                    <strong>Bridge</strong>
                    <div>${guestHtml(net.bridge)}</div>
                </div>
        `;

        if (net.alias) {
            networkContent += `
                <div class="network-info-item">
                    <strong>Описание</strong>
                    <div>${guestHtml(net.alias)}</div>
                </div>
            `;
        }

        networkContent += `</div>`;

        if (net.alias) {
            if (!net.managed) networkContent += `<div class="sdn-alias">${guestHtml(net.alias)}</div>`;
        }

        div.innerHTML = networkContent;
        const slot = String(net.id ?? '').replace(/^net/, '');
        if (/^(?:0|[1-9][0-9]?)$/.test(slot)) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="network_id" value="net${slot}">
                <button type="submit" name="remove_network" class="btn btn-secondary">Удалить интерфейс</button>
            `;
            const csrf = document.createElement('input');
            csrf.type = 'hidden';
            csrf.name = 'guest_settings_csrf';
            csrf.value = <?= json_encode($_SESSION['guest_settings_csrf']) ?>;
            form.appendChild(csrf);
            form.addEventListener('submit', event => {
                const message = lastNetwork
                    ? 'Удалить последний интерфейс? Ресурс останется без сети. SSH и RDP перестанут работать. Останется доступ через консоль.'
                    : 'Удалить интерфейс net' + slot + '? Соединения через него прервутся.';
                if (!window.confirm(message)) {
                    event.preventDefault();
                }
            });
            div.appendChild(form);
        }
        return div;
    }

    // Создание формы для добавления сети
    function createAddNetworkForm(availableNetworks, managed, currentNetworksCount, vmType) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.className = 'network-form';
        form.action = location.pathname + location.search + '#networks-section';

        let networkIdField = '';
        if (vmType === 'lxc') {
            // Для LXC имя обязательно (net0, net1 и т.д.)
            const nextId = currentNetworksCount;
            networkIdField = `
                <div class="form-group">
                    <label>ID интерфейса</label>
                    <input type="text" class="form-control" name="network_id"
                           value="net${nextId}" pattern="net[0-9]" maxlength="4" required>
                    <small class="text-muted">Формат: net0, net1, ..., net9</small>
                </div>
            `;
        } else {
            // Для KVM имя не обязательно
            networkIdField = `
                <input type="hidden" name="network_id" value="net${currentNetworksCount}">
            `;
        }

        let networkOptions = '';
        if (availableNetworks.length > 0) {
            availableNetworks.forEach(net => {
                if (typeof net === 'object') {
                    // SDN сеть с alias
                    networkOptions += `
                        <option value="${guestHtml(net.name)}">
                            ${guestHtml(net.name)}${net.alias ? ' (' + guestHtml(net.alias) + ')' : ''}
                        </option>
                    `;
                } else {
                    // Обычная сеть
                    networkOptions += `<option value="${guestHtml(net)}">${guestHtml(net)}</option>`;
                }
            });
        } else {
            networkOptions = '';
        }

        form.innerHTML = `
            <h6 style="margin-bottom: 12px; color: #172438; font-size: 14px; font-weight: 600;">
                <i class="fas fa-plus-circle"></i> Добавить интерфейс
            </h6>
            <div class="form-row">
                ${networkIdField}
                <div class="form-group">
                    <label for="guest-network-pool">Сеть для подключения</label>
                    <select id="guest-network-pool" class="form-control" name="network_pool" aria-describedby="guest-network-help" required>
                        ${networkOptions ? '<optgroup label="Внешние сети">' + networkOptions + '</optgroup>' : ''}
                    </select>
                </div>
            </div>
            <button type="submit" name="add_network" class="btn btn-primary" ${availableNetworks.length || managed.length ? '' : 'disabled'}>
                <i class="fas fa-network-wired"></i> Добавить интерфейс
            </button>
        `;

        const select = form.elements.network_pool;
        for (const [kind, label] of [['private','Приватные сети'],['vpn','L3VPN']]) {
            const group = document.createElement('optgroup');
            group.label = label;
            for (const item of managed.filter(item => item.kind === kind)) {
                group.append(new Option(item.name + ' · ' + item.subnet, 'managed:' + item.id));
            }
            if (kind==='private' && !group.children.length) {
                const empty = new Option('Нет свободных сетей проекта на этой ноде', '');
                empty.disabled=true;
                group.append(empty);
            }
            if (group.children.length) select.append(group);
        }
        if (!select.options.length) select.append(new Option('Нет доступных сетей', ''));
        const help = document.createElement('small');
        help.id = 'guest-network-help';
        help.className = 'text-muted';
        help.style.display = 'block';
        help.style.marginTop = '8px';
        select.title='Локальная сеть доступна только на своей ноде в текущем проекте. L3VPN доступна после подтверждения связности.';
        const createNetwork=document.createElement('a');
        createNetwork.href='/templates/my_networks.php?create_node=<?= (int)$vm['node_id'] ?>';
        createNetwork.textContent='Создать приватную сеть на ' + <?= json_encode($vm['node_name'], JSON_HEX_TAG) ?>;
        help.append(createNetwork);
        select.after(help);
        const syncSlot = () => {
            const auto = select.value.startsWith('managed:');
            const slot = form.elements.network_id;
            slot.disabled = auto;
            if (slot.type !== 'hidden') slot.closest('.form-group').hidden = auto;
        };
        select.addEventListener('change', syncSlot);
        syncSlot();
        const csrf=document.createElement('input');csrf.type='hidden';csrf.name='guest_settings_csrf';csrf.value=<?= json_encode($_SESSION['guest_settings_csrf']) ?>;form.appendChild(csrf);
        return form;
    }
    </script>
    <script defer src="/js/guest-password.js?v=4"></script>
</body>
</html>
