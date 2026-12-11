<?php
require_once __DIR__ . '/../includes/db.php';

header('Cache-Control: no-store');
$embedded = ($_GET['embed'] ?? '') === '1';
if ($embedded) {
    header('X-Frame-Options: SAMEORIGIN');
    header("Content-Security-Policy: frame-ancestors 'self'");
}

$databaseAvailable = false;
$monitoringAvailable = false;
$nodes = [];
try {
    $pdo = (new Database())->getConnection();
    $pdo->query('SELECT 1')->fetchColumn();
    $databaseAvailable = true;
    $nodes = $pdo->query('SELECT n.id, s.created_at,
        TIMESTAMPDIFF(SECOND, s.created_at, NOW()) AS age_seconds
        FROM proxmox_nodes n JOIN proxmox_clusters z ON z.id = n.cluster_id
        LEFT JOIN node_stats s ON s.id = (
            SELECT recent.id FROM node_stats recent
            WHERE recent.node_id = n.id ORDER BY recent.created_at DESC, recent.id DESC LIMIT 1
        )
        WHERE n.is_active = 1 AND n.available_for_users = 1 AND z.allowed_user_ids IS NULL ORDER BY n.id')->fetchAll();
    $monitoringAvailable = true;
} catch (Throwable $exception) {
    error_log('Platform status: database or metrics query failed');
}

$console = @stream_socket_client('unix:///run/homevlad-console/issuer.sock', $socketError, $socketMessage, 1);
$consoleAvailable = $console !== false;
if ($consoleAvailable) {
    fclose($console);
}

function recentMeasurement(array $node): bool
{
    return $node['age_seconds'] !== null && (int) $node['age_seconds'] >= 0 && (int) $node['age_seconds'] <= 900;
}

$freshNodes = count(array_filter($nodes, 'recentMeasurement'));
$services = [
    ['База данных', $databaseAvailable ? 'Доступна' : 'Недоступна', $databaseAvailable, 'Ответ на проверочный запрос.'],
    ['Прокси консоли', $consoleAvailable ? 'Принимает соединения' : 'Нет ответа', $consoleAvailable, 'Проверка локального сокета прокси.'],
    ['Мониторинг узлов', $freshNodes > 0 ? 'Есть свежие замеры' : 'Нет свежих замеров', $freshNodes > 0,
        $monitoringAvailable && $nodes ? "Узлов со свежими замерами: {$freshNodes} из " . count($nodes) . '.' : 'Нет данных о публичных узлах.'],
];
require_once __DIR__ . '/../includes/auth.php';
ensureSessionStarted();
$statusAccount = $databaseAvailable ? currentSessionAccount($pdo) : null;
$statusCabinet = $statusAccount !== null;
require __DIR__ . '/view.php';
