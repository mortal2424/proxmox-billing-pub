<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../admin_functions.php';

session_start();
checkAuth();

header('Content-Type: application/json');
requirePostCsrf();

// Проверяем права администратора
$db = new Database();
$pdo = $db->getConnection();
$user_id = $_SESSION['user']['id'];

try {
    $stmt = safeQuery($pdo, "SELECT is_admin FROM users WHERE id = ?", [$user_id], 'users');
    $user = $stmt->fetch();
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => 'Ошибка проверки прав: ' . $e->getMessage()]);
    exit;
}

if (!$user || !$user['is_admin']) {
    echo json_encode(['success' => false, 'error' => 'Доступ запрещен']);
    exit;
}

$days = $_POST['days'] ?? 30;
$logs_dir = dirname(__DIR__, 2) . '/logs';
$deleted = 0;

if (is_dir($logs_dir) && !is_link($logs_dir)) {
    $files = scandir($logs_dir);
    $cutoff_time = time() - ($days * 24 * 60 * 60);
    
    foreach ($files as $file) {
        if ($file === '.' || $file === '..') continue;
        
        $filepath = $logs_dir . '/' . $file;
        if (!is_link($filepath) && is_file($filepath) && (preg_match('/\.(log|txt|zip)$/i', $file))) {
            if (filemtime($filepath) < $cutoff_time) {
                if (unlink($filepath)) {
                    $deleted++;
                }
            }
        }
    }
}

echo json_encode(['success' => true, 'deleted' => $deleted]);
?>