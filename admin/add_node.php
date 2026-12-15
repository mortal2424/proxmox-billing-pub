<?php
require_once __DIR__ . '/../includes/proxmox_node_import.php';
session_start();
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once 'admin_functions.php';

if (!isAdmin()) {
    header('Location: /login/login.php');
    exit;
}

$db = new Database();
$pdo = $db->getConnection();
require_once __DIR__ . '/../includes/node_admin_guard.php';
requireNodeAdministrator($pdo);
require_once __DIR__ . '/../includes/node_resource_capacity.php';
$capacitySchemaReady = nodeCapacityPolicySchema($pdo)['ready'];

$clusters = $pdo->query("SELECT id, name FROM proxmox_clusters WHERE is_active = 1 ORDER BY name")->fetchAll();

$selectedZone = (int)($_POST['cluster_id'] ?? $_GET['cluster_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['add_node']) || isset($_POST['node_form']))) {
    try {
        $cluster_id = intval($_POST['cluster_id']);
        $node_name = trim($_POST['node_name']);
        $hostname = trim($_POST['hostname']);
        $api_port = intval($_POST['api_port'] ?? 8006);
        $username = trim($_POST['api_token_id'] ?? '');
        $password = is_string($_POST['api_token_secret'] ?? null) ? $_POST['api_token_secret'] : '';
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        $available_for_users = isset($_POST['available_for_users']) ? 1 : 0;
        $description = trim($_POST['description'] ?? '');
        $is_cluster_master = isset($_POST['is_cluster_master']) ? 1 : 0;
        $enforce_resource_capacity = isset($_POST['enforce_resource_capacity']) ? 1 : 0;
        if (!$capacitySchemaReady) throw new RuntimeException('Сначала выполните миграцию настройки ресурсов нод.');

        if (empty($cluster_id)) throw new Exception("Выберите зону доступности");
        if (empty($node_name)) throw new Exception("Имя ноды обязательно");
        if (empty($hostname)) throw new Exception("Адрес сервера обязателен");

        $connection = compact('cluster_id', 'node_name', 'hostname', 'api_port', 'username', 'password',
            'is_active', 'description', 'is_cluster_master', 'enforce_resource_capacity', 'available_for_users');
        if ($username==='' && $password==='') {
            $id=registerUnpreparedNode($pdo,$connection);
            $_SESSION['success']='Нода зарегистрирована. Нажмите «Произвести настройку ноды»: API-токен будет создан автоматически через ограниченный SSH-доступ';
            header('Location: setup_node.php?id='.$id,true,303); exit;
        }
        $members = discoverProxmoxMembers(new ProxmoxApiClient($connection), $node_name);
        $result = importProxmoxMembers($pdo, $connection, $members);
        $_SESSION['success'] = sprintf('Найдено нод: %d. Добавлено: %d.', count($members), $result['added']);
        if ($result['skipped']) {
            $_SESSION['error'] = 'Проверьте отдельный адрес и доступ API для нод: ' . implode(', ', $result['skipped']);
        }
        $_SESSION['success'].=' Перед размещением ВМ обязательно произведите настройку каждой новой ноды.';
        header('Location: '.(!empty($result['added_ids'])?'setup_node.php?id='.(int)$result['added_ids'][0]:'nodes.php'));
        exit;
    } catch (Exception $e) {
        $_SESSION['error'] = $e->getMessage();
        error_log("Ошибка при добавлении ноды: " . $e->getMessage());
    }
}

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Добавление ноды | HomeVlad</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;700&family=Poppins:wght@600&display=swap" rel="stylesheet">
    <link rel="icon" href="../img/cloud.png" type="image/png">
    <style>
        <?php include __DIR__ . '/../admin/css/admin_style.css'; ?>

        /* ========== СТИЛИ ДЛЯ ФОРМЫ ДОБАВЛЕНИЯ НОДЫ (оригинальные) ========== */
        :root {
            --node-bg: #f8fafc;
            --node-card-bg: #ffffff;
            --node-border: #e2e8f0;
            --node-text: #1e293b;
            --node-text-secondary: #64748b;
            --node-text-muted: #94a3b8;
            --node-hover: #f1f5f9;
            --node-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
            --node-shadow-hover: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --node-accent: #00bcd4;
            --node-accent-light: rgba(0, 188, 212, 0.1);
            --node-success: #10b981;
            --node-warning: #f59e0b;
            --node-danger: #ef4444;
            --node-info: #3b82f6;
            --node-purple: #8b5cf6;
        }

        [data-theme="dark"] {
            --node-bg: #0f172a;
            --node-card-bg: #1e293b;
            --node-border: #334155;
            --node-text: #ffffff;
            --node-text-secondary: #cbd5e1;
            --node-text-muted: #94a3b8;
            --node-hover: #2d3748;
            --node-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.3), 0 1px 2px 0 rgba(0, 0, 0, 0.2);
            --node-shadow-hover: 0 10px 15px -3px rgba(0, 0, 0, 0.3), 0 4px 6px -2px rgba(0, 0, 0, 0.2);
        }

        /* ========== ОСНОВНАЯ ОБЕРТКА ========== */
        .node-wrapper {
            padding: 20px;
            background: var(--node-bg);
            min-height: calc(100vh - 70px);
            margin-left: 280px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .admin-sidebar.compact + .node-wrapper {
            margin-left: 70px;
        }

        @media (max-width: 1200px) {
            .node-wrapper {
                margin-left: 70px !important;
            }
        }

        @media (max-width: 768px) {
            .node-wrapper {
                margin-left: 0 !important;
                padding: 15px;
            }
        }

        /* ========== ШАПКА СТРАНИЦЫ ========== */
        .node-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding: 24px;
            background: var(--node-card-bg);
            border-radius: 12px;
            border: 1px solid var(--node-border);
            box-shadow: var(--node-shadow);
        }

        .node-header-left h1 {
            color: var(--node-text);
            font-size: 24px;
            margin: 0 0 8px 0;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .node-header-left h1 i {
            color: var(--node-accent);
        }

        .node-header-left p {
            color: var(--node-text-secondary);
            font-size: 14px;
            margin: 0;
        }

        .node-header-right {
            display: flex;
            gap: 10px;
        }

        /* ========== СЕТКА ФОРМЫ (оригинальная 4 колонки) ========== */
        .node-form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 24px;
            margin-bottom: 30px;
        }

        @media (max-width: 1024px) {
            .node-form-grid {
                grid-template-columns: 1fr;
            }
        }

        .form-section {
            background: var(--node-card-bg);
            border-radius: 12px;
            border: 1px solid var(--node-border);
            box-shadow: var(--node-shadow);
            overflow: hidden;
            animation: slideIn 0.5s ease;
        }

        .form-section-header {
            padding: 20px;
            border-bottom: 1px solid var(--node-border);
            background: var(--node-hover);
        }

        .form-section-header h2 {
            color: var(--node-text);
            font-size: 16px;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-section-header h2 i {
            color: var(--node-accent);
        }

        .form-section-body {
            padding: 24px;
        }

        /* ========== ФОРМА ========== */
        .node-form {
            display: flex;
            flex-direction: column;
            gap: 24px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .form-label {
            color: var(--node-text);
            font-size: 14px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .form-label.required::after {
            content: '*';
            color: var(--node-danger);
            margin-left: 4px;
        }

        .form-input {
            padding: 12px 16px;
            border: 2px solid var(--node-border);
            border-radius: 8px;
            background: var(--node-card-bg);
            color: var(--node-text);
            font-size: 14px;
            transition: all 0.3s ease;
            font-family: inherit;
        }

        .form-input:focus {
            outline: none;
            border-color: var(--node-accent);
            box-shadow: 0 0 0 3px var(--node-accent-light);
        }

        select.form-input {
            cursor: pointer;
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' fill='%2364748b' viewBox='0 0 16 16'%3E%3Cpath d='M7.247 11.14 2.451 5.658C1.885 5.013 2.345 4 3.204 4h9.592a1 1 0 0 1 .753 1.659l-4.796 5.48a1 1 0 0 1-1.506 0z'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 16px center;
            background-size: 16px;
            padding-right: 40px;
        }

        /* ========== КНОПКА ПРОВЕРКИ (оригинальные стили) ========== */
        .verification-section {
            background: linear-gradient(135deg, var(--node-info), #2563eb);
            color: white;
            border: none;
        }

        .verification-header {
            background: rgba(255, 255, 255, 0.1);
            border-bottom: 1px solid rgba(255, 255, 255, 0.2);
        }

        .verification-status {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .verification-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 8px;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        @media (max-width: 768px) {
            .verification-item {
                flex-direction: column;
                align-items: flex-start;
            }
        }

        .verification-icon {
            width: 40px;
            height: 40px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            background: rgba(255, 255, 255, 0.2);
            flex-shrink: 0;
        }

        .verification-content {
            flex: 1;
        }

        .verification-label {
            font-size: 14px;
            font-weight: 500;
            margin-bottom: 2px;
        }

        .verification-details {
            font-size: 12px;
            opacity: 0.9;
            margin-bottom: 6px;
        }

        /* Оригинальный класс для статуса (теперь используем verification-status-text) */
        .verification-status-text {
            margin-top: 8px;
            font-size: 12px;
            font-weight: 500;
            padding: 4px 8px;
            border-radius: 6px;
            display: inline-block;
        }
        .verification-status-text.pending {
            background: rgba(148, 163, 184, 0.2);
            color: var(--node-text-muted);
        }
        .verification-status-text.success {
            background: rgba(16, 185, 129, 0.2);
            color: var(--node-success);
        }
        .verification-status-text.error {
            background: rgba(239, 68, 68, 0.2);
            color: var(--node-danger);
        }

        .verification-actions {
            display: flex;
            gap: 10px;
            margin-top: 16px;
        }

        .verification-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.3s ease;
            border: none;
            outline: none;
            font-family: inherit;
            flex: 1;
            justify-content: center;
            background: rgba(255, 255, 255, 0.2);
            color: white;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .verification-btn:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: translateY(-2px);
        }

        /* ========== ЧЕКБОКСЫ (оригинальные) ========== */
        .checkbox-container {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            cursor: pointer;
            user-select: none;
            padding: 10px;
            border-radius: 8px;
            transition: all 0.3s ease;
        }

        .checkbox-container:hover {
            background: var(--node-hover);
        }

        .checkbox-container input[type="checkbox"] {
            display: none;
        }

        .checkmark {
            width: 20px;
            height: 20px;
            border: 2px solid var(--node-border);
            border-radius: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s ease;
            position: relative;
            margin-top: 2px;
            flex-shrink: 0;
        }

        .checkmark::after {
            content: '';
            position: absolute;
            display: none;
            width: 10px;
            height: 10px;
            border-radius: 2px;
            background: var(--node-accent);
        }

        .checkbox-container input[type="checkbox"]:checked ~ .checkmark {
            border-color: var(--node-accent);
            background: var(--node-accent-light);
        }

        .checkbox-container input[type="checkbox"]:checked ~ .checkmark::after {
            display: block;
        }

        .checkbox-label {
            color: var(--node-text);
            font-size: 14px;
            font-weight: 500;
        }

        .checkbox-hint {
            display: block;
            color: var(--node-text-muted);
            font-size: 12px;
            font-weight: normal;
            margin-top: 4px;
        }

        /* ========== КНОПКИ ФОРМЫ (оригинальные) ========== */
        .form-actions {
            display: flex;
            gap: 16px;
            padding: 24px;
            background: var(--node-card-bg);
            border-radius: 12px;
            border: 1px solid var(--node-border);
            box-shadow: var(--node-shadow);
        }

        .form-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.3s ease;
            border: none;
            outline: none;
            font-family: inherit;
        }

        .form-btn-primary {
            background: linear-gradient(135deg, var(--node-accent), #0097a7);
            color: white;
        }

        .form-btn-primary:hover {
            background: linear-gradient(135deg, #0097a7, #00838f);
            transform: translateY(-2px);
            box-shadow: var(--node-shadow-hover);
        }

        .form-btn-secondary {
            background: var(--node-hover);
            color: var(--node-text);
            border: 1px solid var(--node-border);
        }

        .form-btn-secondary:hover {
            background: var(--node-border);
            transform: translateY(-2px);
            box-shadow: var(--node-shadow-hover);
        }

        .form-btn-icon {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.3s ease;
            border: none;
            font-size: 14px;
            background: rgba(148, 163, 184, 0.1);
            color: var(--node-text-muted);
            border: 1px solid var(--node-border);
        }

        .form-btn-icon:hover {
            background: var(--node-hover);
            color: var(--node-text);
            transform: translateY(-2px);
        }

        /* ========== СТАТУС ПРОВЕРКИ (для результатов) ========== */
        .status-indicator {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-success {
            background: rgba(16, 185, 129, 0.2);
            color: var(--node-success);
        }

        .status-warning {
            background: rgba(245, 158, 11, 0.2);
            color: var(--node-warning);
        }

        .status-error {
            background: rgba(239, 68, 68, 0.2);
            color: var(--node-danger);
        }

        .status-pending {
            background: rgba(148, 163, 184, 0.2);
            color: var(--node-text-muted);
        }

        /* ========== АНИМАЦИИ ========== */
        @keyframes slideIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* ========== ЗАГРУЗКА ========== */
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.7);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease;
        }

        .loading-overlay.active {
            opacity: 1;
            visibility: visible;
        }

        .loading-spinner {
            width: 60px;
            height: 60px;
            border: 3px solid var(--node-border);
            border-top-color: var(--node-accent);
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        /* ========== УВЕДОМЛЕНИЯ ========== */
        .alert {
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 24px;
            display: flex;
            align-items: flex-start;
            gap: 12px;
            animation: slideIn 0.3s ease;
        }

        .alert-danger {
            background: rgba(239, 68, 68, 0.1);
            border: 1px solid rgba(239, 68, 68, 0.2);
            color: var(--node-danger);
        }

        .alert-success {
            background: rgba(16, 185, 129, 0.1);
            border: 1px solid rgba(16, 185, 129, 0.2);
            color: var(--node-success);
        }

        .alert i {
            font-size: 18px;
            flex-shrink: 0;
        }

        .alert-content {
            flex: 1;
        }

        .alert-content p {
            margin: 0;
            font-size: 14px;
            line-height: 1.4;
        }

        /* ========== АДАПТИВНОСТЬ ========== */
        @media (max-width: 768px) {
            .node-header {
                flex-direction: column;
                align-items: stretch;
                gap: 15px;
            }

            .form-actions {
                flex-direction: column;
            }

            .form-btn {
                justify-content: center;
                width: 100%;
            }
        }

        @media (max-width: 480px) {
            .node-wrapper {
                padding: 10px;
            }

            .node-header {
                padding: 16px;
            }

            .node-header-left h1 {
                font-size: 20px;
            }

            .form-section-body {
                padding: 16px;
            }
        }

        /* ========== ПОДСКАЗКИ ========== */
        .form-hint {
            display: block;
            color: var(--node-text-muted);
            font-size: 12px;
            margin-top: 4px;
        }

        .field-error {
            color: var(--node-danger);
            font-size: 12px;
            margin-top: 4px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        /* ========== РЕЗУЛЬТАТЫ ПРОВЕРКИ ========== */
        .verification-results {
            margin-top: 16px;
            padding: 16px;
            background: rgba(0, 0, 0, 0.2);
            border-radius: 8px;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        .verification-result-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 0;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }

        .verification-result-item:last-child {
            border-bottom: none;
        }

        .result-label {
            font-size: 13px;
            opacity: 0.9;
        }

        .result-value {
            font-size: 13px;
            font-weight: 600;
        }

        .result-value.status-success {
            color: #a7f3d0;
        }

        .result-value.status-error {
            color: #fecaca;
        }
        
        /* Кнопка "Вернуться к списку" – иконка с эффектами */
.form-btn-icon.form-btn-back {
    width: 40px;
    height: 40px;
    background: rgba(148, 163, 184, 0.15);
    border: 1px solid var(--node-border);
    border-radius: 10px;
    color: var(--node-text-secondary);
    transition: all 0.2s ease;
}

.form-btn-icon.form-btn-back:hover {
    background: var(--node-accent-light);
    border-color: var(--node-accent);
    color: var(--node-accent);
    transform: translateY(-2px);
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
}

/* Блок "Настройки ноды" – отступы, тени, скругления */
.form-section:last-child .checkbox-container {
    background: var(--node-hover);
    border-radius: 10px;
    margin-bottom: 12px;
    padding: 12px 16px;
    transition: all 0.2s;
}

.form-section:last-child .checkbox-container:hover {
    background: var(--node-accent-light);
    transform: translateX(4px);
}

.form-section:last-child .checkbox-container .checkmark {
    border-radius: 6px;
    border-width: 2px;
}

.form-section:last-child .checkbox-label {
    font-weight: 500;
}

.form-section:last-child .checkbox-hint {
    color: var(--node-text-muted);
    font-size: 12px;
    margin-top: 4px;
}

/* Дополнительно – для ровных отступов внутри блока настроек */
.form-section:last-child .form-section-body {
    padding: 20px;
}
    </style>
</head>
<body>
    <?php require __DIR__ . '/admin_header.php'; ?>
    <?php require __DIR__ . '/admin_sidebar.php'; ?>
    <div class="node-wrapper">
        <div class="node-header">
            <div class="node-header-left">
                <h1><i class="fas fa-server"></i> Добавление новой ноды</h1>
                <p>Добавьте сервер Proxmox для управления виртуальными машинами</p>
            </div>
            <div class="node-header-right">
                <a href="nodes.php" class="form-btn-icon form-btn-back" title="Вернуться к списку"><i class="fas fa-arrow-left"></i></a>
            </div>
        </div>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i><div><?= htmlspecialchars($_SESSION['error']) ?></div></div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>

        <form method="POST" id="nodeForm">
            <input type="hidden" name="node_form" value="1">
<input type="hidden" name="node_csrf" value="<?= htmlspecialchars($_SESSION['node_csrf']) ?>">
            <div class="node-form-grid">
                <!-- Основные параметры -->
                <div class="form-section">
                    <div class="form-section-header"><h2><i class="fas fa-cog"></i> Основные параметры</h2></div>
                    <div class="form-section-body">
                        <div class="form-group"><label class="form-label required">Зона доступности</label><select name="cluster_id" class="form-input" id="clusterSelect" required><option value="">Выберите зону доступности</option><?php foreach ($clusters as $c): ?><option value="<?= $c['id'] ?>" <?= (int)$c['id'] === $selectedZone ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option><?php endforeach; ?></select></div>
                        <div class="form-group"><label class="form-label required">Имя ноды</label><input type="text" name="node_name" class="form-input" id="nodeName" maxlength="50" required><span class="form-hint">Уникальное имя в зоне доступности</span></div>
                        <div class="form-group"><label class="form-label required">Адрес сервера</label><input type="text" name="hostname" class="form-input" id="hostname" required><span class="form-hint">IP-адрес или домен</span></div>
                        <div class="form-group"><label class="form-label">Описание</label><textarea name="description" class="form-input" rows="3" id="description"></textarea></div>
                    </div>
                </div>

                <!-- Параметры подключения -->
                <div class="form-section">
                    <div class="form-section-header"><h2><i class="fas fa-plug"></i> Параметры подключения</h2></div>
                    <div class="form-section-body">
                        <div class="form-group"><label class="form-label">API порт</label><input type="number" name="api_port" class="form-input" value="8006" id="apiPort" min="1" max="65535"><span class="form-hint">Порт API Proxmox</span></div>
                        <div class="form-group"><label class="form-label" for="apiTokenId">ID API-токена (необязательно)</label><input type="text" name="api_token_id" class="form-input" id="apiTokenId" placeholder="homevlad-billing@pve!homevlad-node-N-v1" autocomplete="off"></div>
                        <div class="form-group"><label class="form-label" for="apiTokenSecret">Секрет API-токена</label><input type="password" name="api_token_secret" class="form-input" id="apiTokenSecret" autocomplete="new-password"><span class="form-hint">Оставьте оба поля пустыми для автоматического создания токена кнопкой «Произвести настройку ноды». Нужен предварительно установленный ограниченный SSH-доступ. Если указать существующий токен, панель проверит его и обнаружит участников кластера.</span></div>
                    </div>
                </div>

                <!-- Настройки ноды (добавлен чекбокс ignore SSL) -->
                <div class="form-section">
                    <div class="form-section-header"><h2><i class="fas fa-sliders-h"></i> Настройки ноды</h2></div>
                    <div class="form-section-body">
                        <label class="checkbox-container">
                            <input type="checkbox" name="is_active" checked id="isActive">
                            <span class="checkmark"></span>
                            <span class="checkbox-label">Активная нода <span class="checkbox-hint">Нода будет использоваться для создания новых ВМ</span></span>
                        </label>
                        <label class="checkbox-container">
                            <input type="checkbox" name="available_for_users" id="availableForUsers" <?= $_SERVER['REQUEST_METHOD'] !== 'POST' || isset($_POST['available_for_users']) ? 'checked' : '' ?>>
                            <span class="checkmark"></span>
                            <span class="checkbox-label">Доступна пользователям <span class="checkbox-hint">Показывать ноду при создании изолированных сетей и разрешать размещение новых пользовательских ВМ после подготовки ноды. Применяется к новым найденным нодам.</span></span>
                        </label>
                        <label class="checkbox-container">
                            <input type="checkbox" name="enforce_resource_capacity" id="enforceResourceCapacity" <?= isset($_POST['enforce_resource_capacity']) ? 'checked' : '' ?> <?= !$capacitySchemaReady ? 'disabled' : '' ?>>
                            <span class="checkmark"></span>
                            <span class="checkbox-label">Не допускать переподписку CPU и RAM <span class="checkbox-hint">Перед размещением суммируются CPU и RAM всех ВМ и контейнеров, включая остановленные. Если нового ресурса не хватает хотя бы по одному лимиту, нода пропускается. Лимит CPU — число логических процессоров ноды (потоков). По умолчанию выключено. Применяется к новым нодам, найденным при добавлении.</span></span>
                        </label>
                        <?php if (!$capacitySchemaReady): ?><p class="form-hint">Для включения выполните миграцию <code>php cronjobs/migrate_node_resource_capacity.php --apply-offline</code> после резервного копирования БД.</p><?php endif ?>
                        <label class="checkbox-container">
                            <input type="checkbox" name="is_cluster_master" id="isClusterMaster">
                            <span class="checkmark"></span>
                            <span class="checkbox-label">Главная нода зоны <span class="checkbox-hint">Назначает эту ноду главной в выбранной зоне</span></span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" name="add_node" class="form-btn form-btn-primary" id="submitBtn"><i class="fas fa-save"></i> Создать ноду</button>
                <a href="nodes.php" class="form-btn form-btn-secondary"><i class="fas fa-times"></i> Отмена</a>
            </div>
        </form>
    </div>

    <?php require 'admin_footer.php'; ?>
</body>
</html>
