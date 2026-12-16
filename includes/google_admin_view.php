<?php
if (!isset($db, $googleCallback, $backUrl)) {
    http_response_code(404);
    exit;
}
header('Cache-Control: no-store');
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: frame-ancestors 'self'");
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
$csrf = $_SESSION['google_settings_csrf'] ??= bin2hex(random_bytes(32));
$config = ['enabled'=>0, 'client_id'=>'', 'secret_box'=>''];
$message = $_SESSION['google_settings_saved'] ?? '';
unset($_SESSION['google_settings_saved']);
$failed = false;
$submittedClient = null;
$submittedEnabled = null;
try {
    $config = $db->query('SELECT enabled, client_id, secret_box FROM web_login_google WHERE id=1')
        ->fetch(PDO::FETCH_ASSOC) ?: $config;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
            http_response_code(403);
            exit('Сессия формы истекла.');
        }
        $client = trim(is_string($_POST['client_id'] ?? null) ? $_POST['client_id'] : '');
        $secret = trim(is_string($_POST['client_secret'] ?? null) ? $_POST['client_secret'] : '');
        $enabled = isset($_POST['enabled']);
        $submittedClient = $client;
        $submittedEnabled = $enabled;
        if ($client !== '' && !preg_match('/^[A-Za-z0-9_-]{1,210}\.apps\.googleusercontent\.com$/D', $client)) {
            throw new DomainException('Проверьте Client ID веб-клиента Google.');
        }
        if ($secret !== '' && !preg_match('/^[A-Za-z0-9_-]{10,255}$/D', $secret)) {
            throw new DomainException('Проверьте Client Secret.');
        }
        $box = $secret === '' && $client === $config['client_id'] ? $config['secret_box'] : '';
        if ($secret !== '') {
            try {
                $box = accountTotpCrypt($secret, true);
            } catch (RuntimeException $error) {
                error_log('Google settings: secret encryption unavailable');
                throw new DomainException('Не удалось зашифровать Client Secret. Проверьте ключ шифрования панели.');
            }
        }
        if ($enabled && ($client === '' || $box === '')) throw new DomainException('Для включения нужны Client ID и Client Secret.');
        $save = $db->prepare('INSERT INTO web_login_google (id,enabled,client_id,secret_box) VALUES (1,?,?,?)
            ON DUPLICATE KEY UPDATE enabled=VALUES(enabled),client_id=VALUES(client_id),secret_box=VALUES(secret_box)');
        $save->execute([(int)$enabled, $client, $box]);
        $_SESSION['google_settings_saved'] = $enabled ? 'Настройки сохранены. Вход через Google включён.' :
            'Настройки сохранены. Вход через Google пока выключен.';
        header('Location: /admin/google_settings.php', true, 303);
        exit;
    }
} catch (DomainException $error) {
    $failed = true;
    $message = $error->getMessage();
} catch (Throwable $error) {
    $failed = true;
    $driver = $error instanceof PDOException ? (int)($error->errorInfo[1] ?? 0) : 0;
    error_log('Google settings write failed: ' . $error::class . ' / ' . $driver);
    $message = 'Не удалось сохранить настройки Google. Попробуйте ещё раз.';
}
?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<?php require __DIR__ . '/interface/head.php'; ?>
<title>Вход через Google</title>
<link rel="stylesheet" href="/admin/css/admin-workspace.css?v=2">
<link rel="stylesheet" href="/admin/css/admin-services.css?v=1">
<link rel="stylesheet" href="/admin/css/admin-finish.css?v=1">
<script>try { document.documentElement.dataset.theme = localStorage.getItem('theme') === 'dark' ? 'dark' : 'light'; } catch {}</script>
</head>
<body class="aw-login-settings"><main class="aw-service-page">
<header class="aw-titlebar"><h1>Вход через Google</h1><a class="aw-button" target="_top" href="<?= $escape($backUrl) ?>">Настройки панели</a></header>
<section class="aw-card">
<header class="aw-card-head"><h2>Подключение Google OAuth</h2></header>
<div class="aw-service-form">
<label>Разрешённый URI перенаправления в Google Cloud Console
<input readonly value="<?= $escape($googleCallback) ?>">
</label>
<?php if ($message !== ''): ?><p class="aw-service-notice" role="<?= $failed ? 'alert' : 'status' ?>"><?= $escape($message) ?></p><?php endif; ?>
<form method="post" action="/admin/google_settings.php" class="aw-service-form">
<input type="hidden" name="csrf" value="<?= $escape($csrf) ?>">
<?php if (isset($nodeCsrf)): ?><input type="hidden" name="node_csrf" value="<?= $escape($nodeCsrf) ?>"><?php endif; ?>
<label><input type="checkbox" name="enabled" <?= ($submittedEnabled ?? $config['enabled']) ? 'checked' : '' ?>> Включить вход через Google</label>
<div class="aw-service-fields">
<label>Client ID <input name="client_id" maxlength="255" autocomplete="off" value="<?= $escape($submittedClient ?? $config['client_id']) ?>"></label>
<label>Client Secret <input type="password" name="client_secret" maxlength="255" autocomplete="new-password"></label>
</div>
<?php if ($failed && $submittedClient !== null): ?><p>Перед повторной отправкой снова введите Client Secret, если вы его меняете.</p><?php endif ?>
<?php if ($config['secret_box'] !== ''): ?><p>Секрет сохранён. При том же Client ID поле можно оставить пустым.</p><?php endif; ?>
<button type="submit" class="aw-primary">Сохранить</button>
</form>
</div></section></main></body>
</html>
