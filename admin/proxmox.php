<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/proxmox_functions.php';
require_once 'admin_functions.php';

if (!isAdmin()) {
    header('Location: /login/login.php');
    exit;
}

$db = new Database();
$pdo = $db->getConnection();

// Получаем ноды (без подсчета ВМ из БД, статистика будет загружена асинхронно)
$nodes = $pdo->query("
    SELECT n.*, c.name as cluster_name
    FROM proxmox_nodes n
    JOIN proxmox_clusters c ON c.id = n.cluster_id
    WHERE n.is_active = 1
    ORDER BY c.name, n.node_name
")->fetchAll(PDO::FETCH_ASSOC) ?: [];

if (($_GET['view'] ?? '') !== 'nodes') {
    require __DIR__ . '/views/guest-workspace.php';
    return;
}

$title = "Управление Proxmox | HomeVlad Cloud";
require 'admin_header.php';
?>

<style>
/* ОСНОВНЫЕ ПЕРЕМЕННЫЕ (СИНХРОНИЗИРОВАНЫ С ШАПКОЙ И САЙДБАРОМ) */
:root {
    --admin-bg: #f8fafc;
    --admin-card-bg: #ffffff;
    --admin-text: #1e293b;
    --admin-text-secondary: #475569;
    --admin-border: #cbd5e1;
    --admin-accent: #0ea5e9;
    --admin-accent-hover: #0284c7;
    --admin-accent-light: rgba(14, 165, 233, 0.15);
    --admin-danger: #ef4444;
    --admin-success: #10b981;
    --admin-warning: #f59e0b;
    --admin-info: #3b82f6;
    --admin-purple: #8b5cf6;
    --admin-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
    --admin-hover-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
}

[data-theme="dark"] {
    --admin-bg: #1e293b;
    --admin-card-bg: #1e293b;
    --admin-text: #f1f5f9;
    --admin-text-secondary: #cbd5e1;
    --admin-border: #334155;
    --admin-accent: #38bdf8;
    --admin-accent-hover: #0ea5e9;
    --admin-accent-light: rgba(56, 189, 248, 0.15);
    --admin-shadow: 0 2px 8px rgba(0, 0, 0, 0.3);
    --admin-hover-shadow: 0 4px 12px rgba(0, 0, 0, 0.4);
}

/* ========== ОСНОВНОЙ МАКЕТ ========== */
.dashboard-wrapper {
    padding: 20px;
    background: var(--admin-bg);
    min-height: calc(100vh - 70px);
    margin-left: 280px;
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}

.admin-sidebar.compact + .dashboard-wrapper {
    margin-left: 70px;
}

/* ========== ШАПКА СТРАНИЦЫ ========== */
.dashboard-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
    padding: 24px;
    background: var(--admin-card-bg);
    border-radius: 12px;
    border: 1px solid var(--admin-border);
    box-shadow: var(--admin-shadow);
}

.header-left h1 {
    color: var(--admin-text);
    font-size: 24px;
    margin: 0 0 8px 0;
    display: flex;
    align-items: center;
    gap: 12px;
}

.header-left h1 i {
    color: var(--admin-accent);
}

.header-left p {
    color: var(--admin-text-secondary);
    font-size: 14px;
    margin: 0;
}

.dashboard-quick-actions {
    display: flex;
    gap: 12px;
}

.dashboard-action-btn {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 10px 20px;
    border-radius: 8px;
    text-decoration: none;
    font-weight: 500;
    font-size: 14px;
    transition: all 0.3s ease;
    border: none;
    cursor: pointer;
}

.dashboard-action-btn-primary {
    background: linear-gradient(135deg, var(--admin-accent), var(--admin-accent-hover));
    color: white;
}

.dashboard-action-btn-secondary {
    background: var(--admin-card-bg);
    color: var(--admin-text);
    border: 1px solid var(--admin-border);
}

.dashboard-action-btn:hover {
    transform: translateY(-2px);
    box-shadow: var(--admin-hover-shadow);
}

/* ========== КАРТОЧКИ СТАТИСТИКИ ========== */
.dashboard-stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.dashboard-stat-card {
    background: var(--admin-card-bg);
    border: 1px solid var(--admin-border);
    border-radius: 12px;
    padding: 20px;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
    box-shadow: var(--admin-shadow);
}

.dashboard-stat-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 3px;
    background: var(--stat-color);
    transform: translateX(-100%);
    transition: transform 0.3s ease;
}

.dashboard-stat-card:hover::before {
    transform: translateX(0);
}

.dashboard-stat-card:hover {
    transform: translateY(-4px);
    border-color: var(--admin-accent);
    box-shadow: var(--admin-hover-shadow);
}

.dashboard-stat-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 16px;
}

.dashboard-stat-icon {
    width: 48px;
    height: 48px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    color: white;
    background: var(--stat-color);
}

.dashboard-stat-trend {
    font-size: 12px;
    font-weight: 600;
    padding: 4px 8px;
    border-radius: 20px;
    background: rgba(255, 255, 255, 0.1);
    color: white;
}

.dashboard-stat-trend-positive {
    background: rgba(16, 185, 129, 0.2);
    color: var(--admin-success);
}

.dashboard-stat-trend-warning {
    background: rgba(245, 158, 11, 0.2);
    color: var(--admin-warning);
}

.dashboard-stat-trend-danger {
    background: rgba(239, 68, 68, 0.2);
    color: var(--admin-danger);
}

.dashboard-stat-content h3 {
    color: var(--admin-text-secondary);
    font-size: 14px;
    font-weight: 500;
    margin: 0 0 8px 0;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.dashboard-stat-value {
    color: var(--admin-text);
    font-size: 28px;
    font-weight: 700;
    margin: 0 0 4px 0;
    display: flex;
    align-items: baseline;
    gap: 8px;
}

.dashboard-stat-subtext {
    color: var(--admin-text-muted);
    font-size: 12px;
    margin: 0;
}

/* Цвета для карточек */
.dashboard-stat-card-vms { --stat-color: var(--admin-warning); }
.dashboard-stat-card-nodes { --stat-color: var(--admin-purple); }
.dashboard-stat-card-resources { --stat-color: var(--admin-accent); }
.dashboard-stat-card-clusters { --stat-color: var(--admin-success); }

/* ========== ОСНОВНАЯ СЕТКА ========== */
.dashboard-main-grid {
    display: grid;
    grid-template-columns: 2fr 1fr;
    gap: 25px;
    margin-bottom: 30px;
}

@media (max-width: 1200px) {
    .dashboard-wrapper {
        margin-left: 70px !important;
    }

    .dashboard-main-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 768px) {
    .dashboard-wrapper {
        margin-left: 0 !important;
        padding: 15px;
    }

    .dashboard-header {
        flex-direction: column;
        align-items: stretch;
        gap: 15px;
    }

    .dashboard-quick-actions {
        flex-direction: column;
    }

    .dashboard-stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 480px) {
    .dashboard-stats-grid {
        grid-template-columns: 1fr;
    }
}

/* ========== ВИДЖЕТЫ ========== */
.dashboard-widget {
    background: var(--admin-card-bg);
    border: 1px solid var(--admin-border);
    border-radius: 12px;
    overflow: hidden;
    box-shadow: var(--admin-shadow);
}

.dashboard-widget-header {
    padding: 20px;
    border-bottom: 1px solid var(--admin-border);
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.dashboard-widget-header h3 {
    color: var(--admin-text);
    font-size: 18px;
    margin: 0;
    display: flex;
    align-items: center;
    gap: 10px;
}

.dashboard-widget-header h3 i {
    color: var(--admin-accent);
}

.dashboard-widget-link {
    color: var(--admin-accent);
    text-decoration: none;
    font-size: 13px;
    font-weight: 500;
    transition: all 0.3s ease;
}

.dashboard-widget-link:hover {
    color: #0097a7;
    text-decoration: underline;
}

.dashboard-widget-body {
    padding: 20px;
}

/* ========== АККОРДЕОН НОД ========== */
.proxmox-nodes-grid {
    display: flex;
    flex-direction: column;
    gap: 15px;
}

.proxmox-node-card {
    background: var(--admin-card-bg);
    border: 1px solid var(--admin-border);
    border-radius: 12px;
    overflow: hidden;
    transition: all 0.3s ease;
    box-shadow: var(--admin-shadow);
}

.proxmox-node-card:hover {
    box-shadow: var(--admin-hover-shadow);
    border-color: var(--admin-accent);
}

.node-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 20px;
    cursor: pointer;
    user-select: none;
    transition: background 0.3s ease;
}

.node-card-header:hover {
    background: var(--admin-accent-light);
}

.node-header-left {
    display: flex;
    align-items: center;
    gap: 15px;
}

.node-avatar {
    width: 48px;
    height: 48px;
    border-radius: 12px;
    background: linear-gradient(135deg, var(--admin-purple), #7c3aed);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 20px;
}

.node-info {
    display: flex;
    flex-direction: column;
}

.node-name {
    color: var(--admin-text);
    font-size: 16px;
    font-weight: 600;
    margin-bottom: 4px;
}

.node-cluster {
    color: var(--admin-text-secondary);
    font-size: 13px;
}

.node-header-right {
    display: flex;
    align-items: center;
    gap: 20px;
}

.node-stats {
    display: flex;
    gap: 15px;
}

.node-stat {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 14px;
    color: var(--admin-text-secondary);
}

.node-stat i {
    font-size: 16px;
}

.node-stat span {
    font-weight: 600;
    color: var(--admin-text);
}

.node-chevron {
    color: var(--admin-text-muted);
    transition: transform 0.3s ease;
}

.node-vms-container {
    max-height: 0;
    overflow: hidden;
    transition: max-height 0.3s ease;
}

.node-vms-container.expanded {
    max-height: 800px;
}

.vm-table-container {
    padding: 20px;
    border-top: 1px solid var(--admin-border);
    background: var(--admin-bg);
}

/* ========== ТАБЛИЦА ВМ ========== */
.dashboard-table {
    width: 100%;
    border-collapse: collapse;
}

.dashboard-table thead th {
    color: var(--admin-text-secondary);
    font-size: 12px;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    padding: 12px;
    text-align: left;
    border-bottom: 1px solid var(--admin-border);
}

.dashboard-table tbody tr {
    border-bottom: 1px solid var(--admin-border);
    transition: all 0.3s ease;
}

.dashboard-table tbody tr:hover {
    background: var(--admin-accent-light);
}

.dashboard-table tbody td {
    color: var(--admin-text);
    font-size: 14px;
    padding: 12px;
    vertical-align: middle;
}

.dashboard-table-user {
    display: flex;
    align-items: center;
    gap: 10px;
}

.dashboard-user-avatar {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    background: linear-gradient(135deg, var(--admin-purple), #7c3aed);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 14px;
}

.dashboard-user-info {
    display: flex;
    flex-direction: column;
}

.dashboard-user-name {
    color: var(--admin-text);
    font-size: 14px;
    font-weight: 500;
}

.dashboard-user-email {
    color: var(--admin-text-secondary);
    font-size: 12px;
}

.dashboard-item-status {
    font-size: 11px;
    font-weight: 600;
    padding: 3px 8px;
    border-radius: 10px;
    text-transform: uppercase;
}

.dashboard-item-status-running { background: rgba(16, 185, 129, 0.2); color: var(--admin-success); }
.dashboard-item-status-stopped { background: rgba(148, 163, 184, 0.2); color: var(--admin-text-muted); }
.dashboard-item-status-error { background: rgba(239, 68, 68, 0.2); color: var(--admin-danger); }

.vm-actions {
    display: flex;
    gap: 8px;
    flex-wrap: nowrap;
}

.dashboard-mini-action-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 8px 12px;
    border-radius: 6px;
    text-decoration: none;
    font-size: 12px;
    font-weight: 500;
    transition: all 0.3s ease;
    border: 1px solid var(--admin-border);
    background: var(--admin-card-bg);
    color: var(--admin-text);
    cursor: pointer;
    min-width: 36px;
    min-height: 36px;
}

.dashboard-mini-action-btn:hover {
    background: var(--admin-accent-light);
    border-color: var(--admin-accent);
    color: var(--admin-accent);
    transform: translateY(-2px);
}

/* ========== СТАТУС КЛАСТЕРОВ ========== */
.dashboard-status-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 15px;
}

.dashboard-status-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 15px;
    background: var(--admin-bg);
    border: 1px solid var(--admin-border);
    border-radius: 8px;
}

.dashboard-status-indicator {
    width: 12px;
    height: 12px;
    border-radius: 50%;
    background: var(--admin-success);
    position: relative;
}

.dashboard-status-indicator::after {
    content: '';
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    width: 16px;
    height: 16px;
    border-radius: 50%;
    background: rgba(16, 185, 129, 0.3);
    animation: pulse 2s infinite;
}

.dashboard-status-indicator-warning {
    background: var(--admin-warning);
}

.dashboard-status-indicator-warning::after {
    background: rgba(245, 158, 11, 0.3);
}

.dashboard-status-indicator-danger {
    background: var(--admin-danger);
}

.dashboard-status-indicator-danger::after {
    background: rgba(239, 68, 68, 0.3);
}

.dashboard-status-content {
    flex: 1;
}

.dashboard-status-label {
    color: var(--admin-text-secondary);
    font-size: 12px;
    margin: 0 0 2px 0;
}

.dashboard-status-value {
    color: var(--admin-text);
    font-size: 14px;
    font-weight: 600;
    margin: 0;
}

/* ========== БЫСТРЫЕ ДЕЙСТВИЯ ========== */
.dashboard-quick-actions-widget .dashboard-widget-body {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 10px;
}

/* ========== НЕТ ДАННЫХ ========== */
.dashboard-no-data {
    text-align: center;
    padding: 40px 20px;
    color: var(--admin-text-secondary);
    font-size: 14px;
}

.dashboard-no-data i {
    font-size: 32px;
    margin-bottom: 10px;
    opacity: 0.5;
}

/* ========== ЗАГРУЗКА И ОШИБКИ ========== */
.loading-spinner {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
    padding: 20px;
    color: var(--admin-text-secondary);
}

.loading-spinner i {
    color: var(--admin-accent);
    animation: spin 1s linear infinite;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

.error-message {
    padding: 20px;
    background: rgba(239, 68, 68, 0.15);
    border: 1px solid rgba(239, 68, 68, 0.3);
    border-radius: 8px;
    color: #b91c1c;
    text-align: center;
}

/* ========== УВЕДОМЛЕНИЯ ========== */
.alert {
    padding: 16px 20px;
    border-radius: 12px;
    margin-bottom: 24px;
    display: flex;
    align-items: center;
    gap: 12px;
    animation: slideIn 0.3s ease;
    border: 1px solid transparent;
}

@keyframes slideIn {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.alert-success {
    background: rgba(16, 185, 129, 0.15);
    border-color: rgba(16, 185, 129, 0.3);
    color: #065f46;
}

.alert-danger {
    background: rgba(239, 68, 68, 0.15);
    border-color: rgba(239, 68, 68, 0.3);
    color: #b91c1c;
}

.alert i {
    font-size: 18px;
}

.alert-success i {
    color: var(--admin-success);
}

.alert-danger i {
    color: var(--admin-danger);
}

/* ========== VNC КОНСОЛЬ МОДАЛЬНОЕ ОКНО ========== */
.vnc-console-modal {
    width: 90vw !important;
    max-width: 1200px !important;
    height: 85vh !important;
    padding: 0 !important;
}

.vnc-console-modal .swal2-html-container {
    padding: 0;
    height: 100%;
    margin: 0;
    overflow: hidden;
}

.vnc-console-iframe {
    width: 100%;
    height: 100%;
    border: none;
    border-radius: 8px;
}

@keyframes pulse {
    0% {
        transform: translate(-50%, -50%) scale(1);
        opacity: 1;
    }
    100% {
        transform: translate(-50%, -50%) scale(2);
        opacity: 0;
    }
}
</style>

<!-- Подключаем сайдбар -->
<?php require 'admin_sidebar.php'; ?>

<!-- Дашборд -->
<div class="dashboard-wrapper">
    <!-- Шапка дашборда -->
    <div class="dashboard-header">
        <div class="header-left">
            <h1><i class="fas fa-network-wired"></i> Управление Proxmox</h1>
            <p>Мониторинг и управление виртуальными машинами</p>
        </div>
        <div class="dashboard-quick-actions">
            <a href="javascript:void(0)" onclick="refreshAllNodes()" class="dashboard-action-btn dashboard-action-btn-primary">
                <i class="fas fa-sync-alt"></i> Обновить все
            </a>
            <a href="/admin/nodes.php?action=add" class="dashboard-action-btn dashboard-action-btn-secondary">
                <i class="fas fa-plus-circle"></i> Добавить ноду
            </a>
        </div>
    </div>

    <!-- Уведомления -->
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> <?= htmlspecialchars($_SESSION['success']) ?>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($_SESSION['error']) ?>
        </div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <!-- Карточки статистики -->
    <div class="dashboard-stats-grid">
        <!-- Всего ВМ (обновляется через JS) -->
        <div class="dashboard-stat-card dashboard-stat-card-vms">
            <div class="dashboard-stat-header">
                <div class="dashboard-stat-icon">
                    <i class="fas fa-server"></i>
                </div>
                <span class="dashboard-stat-trend dashboard-stat-trend-positive" id="total-running">0 запущено</span>
            </div>
            <div class="dashboard-stat-content">
                <h3>Виртуальные машины</h3>
                <div class="dashboard-stat-value" id="total-vms">0</div>
                <p class="dashboard-stat-subtext">
                    <span id="total-running-count">0</span> запущено / <span id="total-stopped-count">0</span> остановлено
                </p>
            </div>
        </div>

        <!-- Ноды -->
        <div class="dashboard-stat-card dashboard-stat-card-nodes">
            <div class="dashboard-stat-header">
                <div class="dashboard-stat-icon">
                    <i class="fas fa-network-wired"></i>
                </div>
                <span class="dashboard-stat-trend <?= count($nodes) > 0 ? 'dashboard-stat-trend-positive' : 'dashboard-stat-trend-warning' ?>">
                    <?= count($nodes) ?> активно
                </span>
            </div>
            <div class="dashboard-stat-content">
                <h3>Ноды Proxmox</h3>
                <div class="dashboard-stat-value"><?= count($nodes) ?></div>
                <p class="dashboard-stat-subtext">
                    Все ноды в рабочем состоянии
                </p>
            </div>
        </div>

        <!-- Ресурсы -->
        <div class="dashboard-stat-card dashboard-stat-card-resources">
            <div class="dashboard-stat-header">
                <div class="dashboard-stat-icon">
                    <i class="fas fa-microchip"></i>
                </div>
                <span id="resource-coverage" class="dashboard-stat-trend"></span>
            </div>
            <div class="dashboard-stat-content" aria-live="polite">
                <h3>Ресурсы</h3>
                <p class="dashboard-stat-subtext" id="resource-status">Загрузка данных с нод…</p>
                <p class="dashboard-stat-subtext" id="resource-cpu" hidden></p>
                <p class="dashboard-stat-subtext" id="resource-memory" hidden></p>
            </div>
        </div>

        <!-- Зоны доступности -->
        <?php
        $clusters = array_unique(array_column($nodes, 'cluster_name'));
        ?>
        <div class="dashboard-stat-card dashboard-stat-card-clusters">
            <div class="dashboard-stat-header">
                <div class="dashboard-stat-icon">
                    <i class="fas fa-sitemap"></i>
                </div>
                <?php if (count($clusters) > 1): ?>
                <span class="dashboard-stat-trend dashboard-stat-trend-positive"><?= count($clusters) ?> зоны доступности</span>
                <?php endif; ?>
            </div>
            <div class="dashboard-stat-content">
                <h3>Зоны доступности</h3>
                <div class="dashboard-stat-value"><?= count($clusters) ?></div>
                <p class="dashboard-stat-subtext">
                    <?= !empty($clusters) ? htmlspecialchars(implode(', ', $clusters)) : 'Нет зон доступности' ?>
                </p>
            </div>
        </div>
    </div>

    <!-- Основная сетка -->
    <div class="dashboard-main-grid">
        <!-- Левая колонка - Ноды -->
        <div class="left-column">
            <div class="dashboard-widget">
                <div class="dashboard-widget-header">
                    <h3><i class="fas fa-server"></i> Ноды Proxmox</h3>
                    <a href="/admin/nodes.php" class="dashboard-widget-link">Управление нодами →</a>
                </div>
                <div class="dashboard-widget-body">
                    <?php if (!empty($nodes)): ?>
                        <div class="proxmox-nodes-grid">
                            <?php foreach ($nodes as $node): ?>
                            <div class="proxmox-node-card" data-node-id="<?= $node['id'] ?>">
                                <div class="node-card-header" onclick="loadNodeVms(<?= $node['id'] ?>, this)">
                                    <div class="node-header-left">
                                        <div class="node-avatar">
                                            <i class="fas fa-server"></i>
                                        </div>
                                        <div class="node-info">
                                            <div class="node-name"><?= htmlspecialchars($node['node_name']) ?></div>
                                            <div class="node-cluster"><?= htmlspecialchars($node['cluster_name']) ?></div>
                                        </div>
                                    </div>
                                    <div class="node-header-right">
                                        <div class="node-stats">
                                            <div class="node-stat">
                                                <i class="fas fa-play-circle" style="color: var(--admin-success);"></i>
                                                <span class="running-count">0</span>
                                            </div>
                                            <div class="node-stat">
                                                <i class="fas fa-stop-circle" style="color: var(--admin-warning);"></i>
                                                <span class="stopped-count">0</span>
                                            </div>
                                            <div class="node-stat">
                                                <i class="fas fa-exclamation-triangle" style="color: var(--admin-danger);"></i>
                                                <span class="error-count">0</span>
                                            </div>
                                        </div>
                                        <i class="fas fa-chevron-down node-chevron"></i>
                                    </div>
                                </div>
                                <div class="node-vms-container" id="node-vms-<?= $node['id'] ?>">
                                    <div class="loading-spinner">
                                        <i class="fas fa-spinner fa-spin"></i> Загрузка виртуальных машин...
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="dashboard-no-data">
                            <i class="fas fa-info-circle"></i>
                            <p>Нет активных нод Proxmox</p>
                            <a href="/admin/nodes.php?action=add" class="dashboard-mini-action-btn" style="margin-top: 15px; display: inline-flex;">
                                <i class="fas fa-plus-circle"></i> Добавить ноду
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Правая колонка - Быстрые действия и информация -->
        <div class="right-column">
            <!-- Быстрые действия -->
            <div class="dashboard-widget dashboard-quick-actions-widget">
                <div class="dashboard-widget-header">
                    <h3><i class="fas fa-bolt"></i> Быстрые действия</h3>
                </div>
                <div class="dashboard-widget-body">
                    <a href="javascript:void(0)" onclick="showAllVms()" class="dashboard-mini-action-btn">
                        <i class="fas fa-list"></i> Все ВМ
                    </a>
                    <a href="javascript:void(0)" onclick="showRunningVms()" class="dashboard-mini-action-btn">
                        <i class="fas fa-play-circle"></i> Запущенные
                    </a>
                    <a href="javascript:void(0)" onclick="showStoppedVms()" class="dashboard-mini-action-btn">
                        <i class="fas fa-stop-circle"></i> Остановленные
                    </a>
                    <a href="/admin/vm_add.php" class="dashboard-mini-action-btn">
                        <i class="fas fa-plus-circle"></i> Новая ВМ
                    </a>
                </div>
            </div>

            <!-- Статус зон доступности -->
            <div class="dashboard-widget" style="margin-top: 25px;">
                <div class="dashboard-widget-header">
                    <h3><i class="fas fa-sitemap"></i> Статус зон доступности</h3>
                </div>
                <div class="dashboard-widget-body">
                    <div class="dashboard-status-grid">
                        <?php foreach ($clusters as $cluster):
                            $cluster_nodes = array_filter($nodes, function($n) use ($cluster) {
                                return $n['cluster_name'] === $cluster;
                            });
                        ?>
                        <div class="dashboard-status-item">
                            <div class="dashboard-status-indicator"></div>
                            <div class="dashboard-status-content">
                                <div class="dashboard-status-label"><?= htmlspecialchars($cluster) ?></div>
                                <div class="dashboard-status-value"><?= count($cluster_nodes) ?> нод</div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
// Глобальные переменные
let nodeVmsData = {};
let nodeStatsLoading = {};

async function loadResourceTotals(nodeIds) {
    const status = document.getElementById('resource-status');
    if (!nodeIds.length) {
        status.textContent = 'Нет активных нод';
        return;
    }

    const results = await Promise.allSettled(nodeIds.map(async id => {
        const response = await fetch(`get_node_vms.php?view=resources&node_id=${encodeURIComponent(id)}`);
        if (!response.ok) throw new Error('Данные ноды недоступны');
        return response.json();
    }));
    const nodes = results.flatMap(result => result.status === 'fulfilled' ? [result.value] : []);
    const coverage = document.getElementById('resource-coverage');
    coverage.textContent = `${nodes.length}/${nodeIds.length} нод`;
    coverage.classList.add(nodes.length === nodeIds.length ? 'dashboard-stat-trend-positive' : 'dashboard-stat-trend-warning');
    if (!nodes.length) {
        status.textContent = 'Данные о ресурсах недоступны';
        return;
    }

    const totals = nodes.reduce((sum, node) => ({
        threads: sum.threads + node.threads,
        cpu: sum.cpu + node.cpu * node.threads,
        memoryUsed: sum.memoryUsed + node.memoryUsed,
        memoryTotal: sum.memoryTotal + node.memoryTotal
    }), {threads: 0, cpu: 0, memoryUsed: 0, memoryTotal: 0});
    const number = new Intl.NumberFormat('ru-RU', {maximumFractionDigits: 1});
    const gib = bytes => number.format(bytes / (1024 ** 3));
    const cpu = document.getElementById('resource-cpu');
    const memory = document.getElementById('resource-memory');
    cpu.textContent = `CPU: ${number.format(100 * totals.cpu / totals.threads)} % · ${totals.threads} потоков`;
    memory.textContent = `RAM: ${gib(totals.memoryUsed)} / ${gib(totals.memoryTotal)} ГиБ`;
    cpu.hidden = memory.hidden = false;
    status.textContent = nodes.length === nodeIds.length ? 'Сумма по всем активным нодам' : 'Сумма только по ответившим нодам';
}

// Обновление глобальной статистики (верхние карточки)
function updateGlobalStats() {
    let totalRunning = 0, totalStopped = 0, totalError = 0;
    Object.values(nodeVmsData).forEach(nodeData => {
        totalRunning += nodeData.running;
        totalStopped += nodeData.stopped;
        totalError += nodeData.error;
    });
    const totalVms = totalRunning + totalStopped + totalError;
    document.getElementById('total-vms').textContent = totalVms;
    document.getElementById('total-running-count').textContent = totalRunning;
    document.getElementById('total-stopped-count').textContent = totalStopped;
    document.getElementById('total-running').textContent = totalRunning + ' запущено';
    if (totalError > 0) {
        document.getElementById('total-running').innerHTML = totalRunning + ' запущено / ' + totalError + ' ошибок';
    }
}

// Загрузка статистики для одной ноды
async function loadNodeStats(nodeId) {
    if (nodeStatsLoading[nodeId]) return;
    nodeStatsLoading[nodeId] = true;
    try {
        const response = await fetch(`get_node_vms.php?node_id=${nodeId}`);
        const data = await response.json();
        if (data.error) throw new Error(data.error);
        const vms = data.vms || [];
        const running = vms.filter(vm => vm.status === 'running').length;
        const stopped = vms.filter(vm => vm.status === 'stopped').length;
        const error = vms.filter(vm => vm.status === 'error').length;

        nodeVmsData[nodeId] = {
            vms: vms,
            running: running,
            stopped: stopped,
            error: error
        };

        const nodeCard = document.querySelector(`.proxmox-node-card[data-node-id="${nodeId}"]`);
        if (nodeCard) {
            const runningSpan = nodeCard.querySelector('.running-count');
            const stoppedSpan = nodeCard.querySelector('.stopped-count');
            const errorSpan = nodeCard.querySelector('.error-count');
            if (runningSpan) runningSpan.textContent = running;
            if (stoppedSpan) stoppedSpan.textContent = stopped;
            if (errorSpan) errorSpan.textContent = error;
        }
        updateGlobalStats();
        return nodeVmsData[nodeId];
    } catch (error) {
        console.error(`Ошибка загрузки ноды ${nodeId}:`, error);
        return null;
    } finally {
        nodeStatsLoading[nodeId] = false;
    }
}

// Открытие/закрытие списка ВМ
async function loadNodeVms(nodeId, headerElement) {
    const container = document.getElementById(`node-vms-${nodeId}`);
    const chevron = headerElement.querySelector('.node-chevron');
    if (container.classList.contains('expanded')) {
        container.classList.remove('expanded');
        chevron.classList.remove('fa-rotate-180');
        return;
    }
    // Закрыть другие
    document.querySelectorAll('.node-vms-container.expanded').forEach(el => {
        el.classList.remove('expanded');
        el.closest('.proxmox-node-card').querySelector('.node-chevron').classList.remove('fa-rotate-180');
    });
    // Если данные уже загружены
    if (nodeVmsData[nodeId]) {
        renderNodeVms(nodeId, nodeVmsData[nodeId].vms);
        container.classList.add('expanded');
        chevron.classList.add('fa-rotate-180');
        return;
    }
    container.innerHTML = '<div class="loading-spinner"><i class="fas fa-spinner fa-spin"></i> Загрузка виртуальных машин...</div>';
    container.classList.add('expanded');
    chevron.classList.add('fa-rotate-180');
    try {
        const response = await fetch(`get_node_vms.php?node_id=${nodeId}`);
        const data = await response.json();
        if (data.error) throw new Error(data.error);
        const vms = data.vms || [];
        const running = vms.filter(vm => vm.status === 'running').length;
        const stopped = vms.filter(vm => vm.status === 'stopped').length;
        const error = vms.filter(vm => vm.status === 'error').length;
        nodeVmsData[nodeId] = { vms, running, stopped, error };
        // Обновляем счетчики в шапке
        const nodeCard = document.querySelector(`.proxmox-node-card[data-node-id="${nodeId}"]`);
        if (nodeCard) {
            const runningSpan = nodeCard.querySelector('.running-count');
            const stoppedSpan = nodeCard.querySelector('.stopped-count');
            const errorSpan = nodeCard.querySelector('.error-count');
            if (runningSpan) runningSpan.textContent = running;
            if (stoppedSpan) stoppedSpan.textContent = stopped;
            if (errorSpan) errorSpan.textContent = error;
        }
        updateGlobalStats();
        renderNodeVms(nodeId, vms);
    } catch (error) {
        container.innerHTML = `<div class="error-message">Ошибка загрузки: ${error.message}</div>`;
    }
}

function renderNodeVms(nodeId, vms) {
    const container = document.getElementById(`node-vms-${nodeId}`);
    if (!container) return;
    let html = `
        <div class="vm-table-container">
            <div class="table-responsive">
                <table class="dashboard-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Имя</th>
                            <th>Статус</th>
                            <th>CPU</th>
                            <th>RAM</th>
                            <th>Диск</th>
                            <th>Действия</th>
                        </tr>
                    </thead>
                    <tbody>
    `;
    vms.forEach(vm => {
        html += `
            <tr>
                <td><strong>${vm.vmid}</strong></td>
                <td>
                    <div class="dashboard-table-user">
                        <div class="dashboard-user-avatar"><i class="fas fa-server"></i></div>
                        <div class="dashboard-user-info">
                            <div class="dashboard-user-name">${escapeHtml(vm.name)}</div>
                            <div class="dashboard-user-email">ID: ${vm.vmid} · ${vm.type === 'lxc' ? 'LXC' : 'QEMU'}</div>
                        </div>
                    </div>
                </td>
                <td><span class="dashboard-item-status ${vm.status === 'running' ? 'dashboard-item-status-running' : 'dashboard-item-status-stopped'}">${vm.status === 'running' ? 'Запущена' : 'Остановлена'}</span></td>
                <td>${vm.cpus} ядер</td>
                <td>${vm.mem} GB</td>
                <td>${vm.disk} GB</td>
                <td>
                    <div class="vm-actions">
                        <button class="dashboard-mini-action-btn" onclick="openVncConsoleProxmox(${nodeId}, ${vm.vmid})" title="Консоль"><i class="fas fa-terminal"></i></button>
                        ${vm.type !== 'lxc' ? `
                        <button class="dashboard-mini-action-btn" onclick="showVmInfo(${nodeId}, ${vm.vmid})" title="Информация"><i class="fas fa-info-circle"></i></button>
                        ${vm.status === 'running' ?
                            `<button class="dashboard-mini-action-btn" onclick="vmActions.stop(${nodeId}, ${vm.vmid})" style="background: rgba(239,68,68,0.1); color: var(--admin-danger);" title="Остановить"><i class="fas fa-stop"></i></button>` :
                            `<button class="dashboard-mini-action-btn" onclick="vmActions.start(${nodeId}, ${vm.vmid})" style="background: rgba(16,185,129,0.1); color: var(--admin-success);" title="Запустить"><i class="fas fa-play"></i></button>`
                        }
                        <button class="dashboard-mini-action-btn" onclick="vmActions.reboot(${nodeId}, ${vm.vmid})" style="background: rgba(245,158,11,0.1); color: var(--admin-warning);" title="Перезагрузить"><i class="fas fa-redo"></i></button>
                        ` : ''}
                    </div>
                </td>
            </tr>
        `;
    });
    html += `</tbody></table></div></div>`;
    container.innerHTML = html;
}

// Действия с ВМ
const vmActions = {
    pending: {},
    start: async function(nodeId, vmid) {
        if (this.pending[`${nodeId}-${vmid}`]) return;
        this.pending[`${nodeId}-${vmid}`] = true;
        Swal.fire({ title: 'Запуск VM...', html: '<div class="loading-spinner"><i class="fas fa-spinner fa-spin"></i> Пожалуйста, подождите</div>', showConfirmButton: false, allowOutsideClick: false });
        try {
            const response = await fetch('vm_action.php', {
                method: 'POST',
                body: new URLSearchParams({action: 'start', node_id: nodeId, vmid, form_csrf: <?= json_encode(formCsrfToken()) ?>})
            });
            const data = await response.json();
            delete this.pending[`${nodeId}-${vmid}`];
            if (data.error) throw new Error(data.error);
            Swal.fire({ title: 'Успех', text: 'Виртуальная машина успешно запущена', icon: 'success', timer: 2000 });
            await loadNodeStats(nodeId);
            const container = document.getElementById(`node-vms-${nodeId}`);
            if (container && container.classList.contains('expanded')) {
                loadNodeVms(nodeId, document.querySelector(`.proxmox-node-card[data-node-id="${nodeId}"] .node-card-header`));
            }
        } catch(error) {
            delete this.pending[`${nodeId}-${vmid}`];
            Swal.fire({ title: 'Ошибка', text: error.message, icon: 'error' });
        }
    },
    stop: async function(nodeId, vmid) {
        if (this.pending[`${nodeId}-${vmid}`]) return;
        this.pending[`${nodeId}-${vmid}`] = true;
        Swal.fire({ title: 'Остановка VM...', html: '<div class="loading-spinner"><i class="fas fa-spinner fa-spin"></i> Пожалуйста, подождите</div>', showConfirmButton: false, allowOutsideClick: false });
        try {
            const response = await fetch('vm_action.php', {
                method: 'POST',
                body: new URLSearchParams({action: 'stop', node_id: nodeId, vmid, form_csrf: <?= json_encode(formCsrfToken()) ?>})
            });
            const data = await response.json();
            delete this.pending[`${nodeId}-${vmid}`];
            if (data.error) throw new Error(data.error);
            Swal.fire({ title: 'Успех', text: 'Виртуальная машина успешно остановлена', icon: 'success', timer: 2000 });
            await loadNodeStats(nodeId);
            const container = document.getElementById(`node-vms-${nodeId}`);
            if (container && container.classList.contains('expanded')) {
                loadNodeVms(nodeId, document.querySelector(`.proxmox-node-card[data-node-id="${nodeId}"] .node-card-header`));
            }
        } catch(error) {
            delete this.pending[`${nodeId}-${vmid}`];
            Swal.fire({ title: 'Ошибка', text: error.message, icon: 'error' });
        }
    },
    reboot: async function(nodeId, vmid) {
        if (this.pending[`${nodeId}-${vmid}`]) return;
        this.pending[`${nodeId}-${vmid}`] = true;
        Swal.fire({ title: 'Перезагрузка VM...', html: '<div class="loading-spinner"><i class="fas fa-spinner fa-spin"></i> Пожалуйста, подождите</div>', showConfirmButton: false, allowOutsideClick: false });
        try {
            const response = await fetch('vm_action.php', {
                method: 'POST',
                body: new URLSearchParams({action: 'reboot', node_id: nodeId, vmid, form_csrf: <?= json_encode(formCsrfToken()) ?>})
            });
            const data = await response.json();
            delete this.pending[`${nodeId}-${vmid}`];
            if (data.error) throw new Error(data.error);
            Swal.fire({ title: 'Успех', text: 'Виртуальная машина успешно перезагружена', icon: 'success', timer: 2000 });
            await loadNodeStats(nodeId);
            const container = document.getElementById(`node-vms-${nodeId}`);
            if (container && container.classList.contains('expanded')) {
                loadNodeVms(nodeId, document.querySelector(`.proxmox-node-card[data-node-id="${nodeId}"] .node-card-header`));
            }
        } catch(error) {
            delete this.pending[`${nodeId}-${vmid}`];
            Swal.fire({ title: 'Ошибка', text: error.message, icon: 'error' });
        }
    }
};

function refreshAllNodes() {
    Swal.fire({ title: 'Обновление данных...', html: '<div class="loading-spinner"><i class="fas fa-spinner fa-spin"></i> Обновление информации о нодах...</div>', showConfirmButton: false, allowOutsideClick: false });
    document.querySelectorAll('.node-vms-container.expanded').forEach(el => {
        el.classList.remove('expanded');
        el.closest('.proxmox-node-card').querySelector('.node-chevron').classList.remove('fa-rotate-180');
    });
    nodeVmsData = {};
    const nodeIds = Array.from(document.querySelectorAll('.proxmox-node-card')).map(card => card.dataset.nodeId);
    Promise.all(nodeIds.map(id => loadNodeStats(id))).then(() => {
        Swal.close();
        Swal.fire({ title: 'Готово', text: 'Данные обновлены', icon: 'success', timer: 1500 });
    }).catch(() => { Swal.close(); });
}

function showAllVms() {
    document.querySelectorAll('.proxmox-node-card').forEach(card => {
        const nodeId = card.dataset.nodeId;
        const header = card.querySelector('.node-card-header');
        loadNodeVms(nodeId, header);
    });
}

function showRunningVms() {
    document.querySelectorAll('.proxmox-node-card').forEach(card => {
        const running = parseInt(card.querySelector('.running-count').textContent);
        if (running > 0) {
            const nodeId = card.dataset.nodeId;
            const header = card.querySelector('.node-card-header');
            loadNodeVms(nodeId, header);
        }
    });
}

function showStoppedVms() {
    document.querySelectorAll('.proxmox-node-card').forEach(card => {
        const stopped = parseInt(card.querySelector('.stopped-count').textContent);
        if (stopped > 0) {
            const nodeId = card.dataset.nodeId;
            const header = card.querySelector('.node-card-header');
            loadNodeVms(nodeId, header);
        }
    });
}

function showVmInfo(nodeId, vmid) {
    Swal.fire({
        title: 'Получение информации о VM...',
        html: '<div class="loading-spinner"><i class="fas fa-spinner fa-spin"></i> Загрузка данных...</div>',
        showConfirmButton: false,
        allowOutsideClick: false,
        didOpen: () => {
            fetch(`get_vm_info.php?node_id=${nodeId}&vmid=${vmid}`)
                .then(response => response.json())
                .then(data => {
                    if (data.error) throw new Error(data.error);
                    let html = `<div style="display: flex; flex-direction: column; gap: 10px;">
                        <div style="display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid var(--admin-border);">
                            <span style="color: var(--admin-text-secondary);">ID VM:</span>
                            <span style="color: var(--admin-text); font-weight: 600;">${data.vmid}</span>
                        </div>
                        <div style="display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid var(--admin-border);">
                            <span style="color: var(--admin-text-secondary);">Имя:</span>
                            <span style="color: var(--admin-text); font-weight: 600;">${escapeHtml(data.name)}</span>
                        </div>
                        <div style="display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid var(--admin-border);">
                            <span style="color: var(--admin-text-secondary);">Статус:</span>
                            <span class="dashboard-item-status ${data.status === 'running' ? 'dashboard-item-status-running' : 'dashboard-item-status-stopped'}">${data.status === 'running' ? 'Запущена' : 'Остановлена'}</span>
                        </div>
                        <div style="display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid var(--admin-border);">
                            <span style="color: var(--admin-text-secondary);">CPU:</span>
                            <span style="color: var(--admin-text); font-weight: 600;">${data.cpus} ядер</span>
                        </div>
                        <div style="display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid var(--admin-border);">
                            <span style="color: var(--admin-text-secondary);">Память:</span>
                            <span style="color: var(--admin-text); font-weight: 600;">${data.mem} GB</span>
                        </div>
                        <div style="display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid var(--admin-border);">
                            <span style="color: var(--admin-text-secondary);">Диск:</span>
                            <span style="color: var(--admin-text); font-weight: 600;">${data.disk} GB</span>
                        </div>`;
                    if (data.ip) {
                        html += `<div style="display: flex; justify-content: space-between; padding: 8px 0;">
                            <span style="color: var(--admin-text-secondary);">IP-адрес:</span>
                            <span style="color: var(--admin-text); font-weight: 600;">${data.ip}</span>
                        </div>`;
                    }
                    html += `</div>`;
                    Swal.fire({ title: `Информация о VM ${data.vmid}`, html: html, confirmButtonText: 'Закрыть', width: 500 });
                })
                .catch(error => {
                    Swal.fire({ title: 'Ошибка', text: 'Не удалось получить информацию: ' + error.message, icon: 'error' });
                });
        }
    });
}

function openVncConsoleProxmox(nodeId, vmId) {
    const query = new URLSearchParams({node_id: nodeId, vm_id: vmId, redirect: '1'});
    window.open('/admin/vnc_console_prox.php?' + query, '_blank', 'noopener');
}

function escapeHtml(unsafe) {
    if (!unsafe) return '';
    return unsafe.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
}

// Загрузка статистики для всех нод при старте
document.addEventListener('DOMContentLoaded', function() {
    const nodeIds = Array.from(document.querySelectorAll('.proxmox-node-card')).map(card => card.dataset.nodeId);
    loadResourceTotals(nodeIds);
    nodeIds.forEach(id => loadNodeStats(id));
    // Обновление отступа при сворачивании сайдбара
    const sidebar = document.querySelector('.admin-sidebar');
    const dashboard = document.querySelector('.dashboard-wrapper');
    if (sidebar && dashboard) {
        const observer = new MutationObserver(() => {
            if (sidebar.classList.contains('compact')) dashboard.style.marginLeft = '70px';
            else dashboard.style.marginLeft = '280px';
        });
        observer.observe(sidebar, { attributes: true });
    }
});
</script>

<?php require 'admin_footer.php'; ?>
