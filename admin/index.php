<?php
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

// Получаем статистику для карточек
$stats = getDashboardStats($pdo);

// Получаем последние тикеты
$recent_tickets = getRecentTickets($pdo, 5);

// Получаем последних пользователей
$recent_users = getRecentUsers($pdo, 6);

// Получаем последние ВМ
$recent_vms = getRecentVMs($pdo, 6);

// Получаем уведомления
$notifications = getAdminNotifications($pdo);

// Функции для получения данных
function getDashboardStats($pdo) {
    $stats = [];

    // Пользователи
    $stats['total_users'] = (int)safeQuery($pdo, "SELECT COUNT(*) FROM users")->fetchColumn();
    $stats['new_users_today'] = (int)safeQuery($pdo, "SELECT COUNT(*) FROM users WHERE DATE(created_at) = CURDATE()")->fetchColumn();

    // ВМ - ИСПРАВЛЕНО: получаем все статусы отдельно
    $stats['total_vms'] = (int)safeQuery($pdo, "SELECT COUNT(*) FROM vms")->fetchColumn();
    $stats['running_vms'] = (int)safeQuery($pdo, "SELECT COUNT(*) FROM vms WHERE status = 'running'")->fetchColumn();
    $stats['stopped_vms'] = (int)safeQuery($pdo, "SELECT COUNT(*) FROM vms WHERE status = 'stopped'")->fetchColumn();
    $stats['error_vms'] = (int)safeQuery($pdo, "SELECT COUNT(*) FROM vms WHERE status = 'error'")->fetchColumn();
    $stats['other_vms'] = $stats['total_vms'] - $stats['running_vms'] - $stats['stopped_vms'] - $stats['error_vms'];

    // Ноды
    if (safeQuery($pdo, "SHOW TABLES LIKE 'proxmox_nodes'")->rowCount() > 0) {
        $stats['total_nodes'] = (int)safeQuery($pdo, "SELECT COUNT(*) FROM proxmox_nodes")->fetchColumn();
        $stats['active_nodes'] = (int)safeQuery($pdo, "SELECT COUNT(*) FROM proxmox_nodes WHERE is_active = 1")->fetchColumn();
        $stats['inactive_nodes'] = $stats['total_nodes'] - $stats['active_nodes'];
    } else {
        $stats['total_nodes'] = 0;
        $stats['active_nodes'] = 0;
        $stats['inactive_nodes'] = 0;
    }

    // Тикеты
    if (safeQuery($pdo, "SHOW TABLES LIKE 'tickets'")->rowCount() > 0) {
        $stats['total_tickets'] = (int)safeQuery($pdo, "SELECT COUNT(*) FROM tickets")->fetchColumn();
        $stats['open_tickets'] = (int)safeQuery($pdo, "SELECT COUNT(*) FROM tickets WHERE status = 'open'")->fetchColumn();
        $stats['pending_tickets'] = (int)safeQuery($pdo, "SELECT COUNT(*) FROM tickets WHERE status = 'pending'")->fetchColumn();
        $stats['closed_tickets'] = (int)safeQuery($pdo, "SELECT COUNT(*) FROM tickets WHERE status = 'closed'")->fetchColumn();
    } else {
        $stats['total_tickets'] = 0;
        $stats['open_tickets'] = 0;
        $stats['pending_tickets'] = 0;
        $stats['closed_tickets'] = 0;
    }

    // Платежи - ИСПРАВЛЕНО: получаем общий доход и месячный доход
    if (safeQuery($pdo, "SHOW TABLES LIKE 'payments'")->rowCount() > 0) {
        $stats['total_income'] = (float)safeQuery($pdo, "SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'completed'")->fetchColumn();
        $stats['today_income'] = (float)safeQuery($pdo, "SELECT COALESCE(SUM(amount), 0) FROM payments WHERE DATE(created_at) = CURDATE() AND status = 'completed'")->fetchColumn();
        $stats['monthly_income'] = (float)safeQuery($pdo, "SELECT COALESCE(SUM(amount), 0) FROM payments WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE()) AND status = 'completed'")->fetchColumn();
        $stats['yearly_income'] = (float)safeQuery($pdo, "SELECT COALESCE(SUM(amount), 0) FROM payments WHERE YEAR(created_at) = YEAR(CURDATE()) AND status = 'completed'")->fetchColumn();
    } else {
        $stats['total_income'] = 0;
        $stats['today_income'] = 0;
        $stats['monthly_income'] = 0;
        $stats['yearly_income'] = 0;
    }

    return $stats;
}

function getRecentTickets($pdo, $limit = 5) {
    $tickets = [];
    if (safeQuery($pdo, "SHOW TABLES LIKE 'tickets'")->rowCount() > 0) {
        $query = safeQuery($pdo, "
            SELECT t.*, u.email, u.full_name
            FROM tickets t
            JOIN users u ON t.user_id = u.id
            ORDER BY t.created_at DESC
            LIMIT ?
        ", [$limit]);

        $tickets = $query->fetchAll(PDO::FETCH_ASSOC);
    }
    return $tickets;
}

function getRecentUsers($pdo, $limit = 6) {
    $query = safeQuery($pdo, "
        SELECT id, email, balance, created_at
        FROM users
        ORDER BY id DESC
        LIMIT ?
    ", [$limit]);

    return $query->fetchAll(PDO::FETCH_ASSOC);
}

function getRecentVMs($pdo, $limit = 6) {
    $query = safeQuery($pdo, "
        SELECT vms.*, users.email, users.full_name
        FROM vms
        JOIN users ON vms.user_id = users.id
        ORDER BY vms.created_at DESC
        LIMIT ?
    ", [$limit]);

    return $query->fetchAll(PDO::FETCH_ASSOC);
}

function getAdminNotifications($pdo) {
    $notifications = [];

    // Новые пользователи сегодня
    $new_users_today = (int)safeQuery($pdo, "
        SELECT COUNT(*) FROM users
        WHERE DATE(created_at) = CURDATE()
    ")->fetchColumn();

    if ($new_users_today > 0) {
        $notifications[] = [
            'type' => 'success',
            'icon' => 'fa-user-plus',
            'title' => 'Новые пользователи',
            'message' => $new_users_today . ' новых пользователей сегодня',
            'link' => '/admin/users.php'
        ];
    }

    // Открытые тикеты
    if (safeQuery($pdo, "SHOW TABLES LIKE 'tickets'")->rowCount() > 0) {
        $open_tickets = (int)safeQuery($pdo, "
            SELECT COUNT(*) FROM tickets
            WHERE status = 'open'
        ")->fetchColumn();

        if ($open_tickets > 0) {
            $notifications[] = [
                'type' => 'warning',
                'icon' => 'fa-ticket-alt',
                'title' => 'Открытые тикеты',
                'message' => $open_tickets . ' тикетов требуют внимания',
                'link' => '/admin/ticket.php'
            ];
        }
    }

    // ВМ с ошибками
    $error_vms = (int)safeQuery($pdo, "
        SELECT COUNT(*) FROM vms
        WHERE status = 'error'
    ")->fetchColumn();

    if ($error_vms > 0) {
        $notifications[] = [
            'type' => 'danger',
            'icon' => 'fa-exclamation-triangle',
            'title' => 'Ошибки ВМ',
            'message' => $error_vms . ' виртуальных машин с ошибками',
            'link' => '/admin/vms.php?status=error'
        ];
    }

    // Неактивные ноды
    if (safeQuery($pdo, "SHOW TABLES LIKE 'proxmox_nodes'")->rowCount() > 0) {
        $inactive_nodes = (int)safeQuery($pdo, "
            SELECT COUNT(*) FROM proxmox_nodes
            WHERE is_active = 0
        ")->fetchColumn();

        if ($inactive_nodes > 0) {
            $notifications[] = [
                'type' => 'danger',
                'icon' => 'fa-server',
                'title' => 'Неактивные ноды',
                'message' => $inactive_nodes . ' серверов недоступно',
                'link' => '/admin/nodes.php'
            ];
        }
    }

    return $notifications;
}

require __DIR__ . '/views/operations.php';
