<?php
if (!isset($db, $hostname, $backUrl)) { http_response_code(404); exit; }
header('Cache-Control: no-store');
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: frame-ancestors 'self'");
$e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$csrf = $_SESSION['captcha_settings_csrf'] ??= bin2hex(random_bytes(32));
$settings = loginCaptchaSettings($db);
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
        http_response_code(403); exit('Сессия формы истекла.');
    }
    try {
        $siteKey = trim(is_string($_POST['site_key'] ?? null) ? $_POST['site_key'] : '');
        $secret = trim(is_string($_POST['secret'] ?? null) ? $_POST['secret'] : '');
        $enabled = isset($_POST['enabled']) ? 1 : 0;
        foreach ([$siteKey, $secret] as $v) {
            if ($v !== '' && !preg_match('/^[A-Za-z0-9_-]{10,128}$/D', $v)) throw new RuntimeException('Проверьте формат ключей.');
        }
        $box = $secret !== '' ? accountTotpCrypt($secret, true) : $settings['secret_box'];
        if ($enabled && ($siteKey === '' || $box === '')) throw new RuntimeException('Для включения нужны Site key и Secret key.');
        $stmt = $db->prepare('INSERT INTO web_login_captcha (id,enabled,site_key,secret_box,hostname) VALUES (1,?,?,?,?)
            ON DUPLICATE KEY UPDATE enabled=VALUES(enabled),site_key=VALUES(site_key),secret_box=VALUES(secret_box),hostname=VALUES(hostname)');
        $stmt->execute([$enabled,$siteKey,$box,$hostname]);
        $settings = loginCaptchaSettings($db);
        $message = 'Настройки сохранены.';
    } catch (PDOException $error) {
        $message = 'Не удалось сохранить настройки.';
    } catch (RuntimeException $error) {
        $message = $error->getMessage();
    }
}
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Защита входа</title>
<?php require __DIR__ . '/interface/head.php'; ?>
<link rel="stylesheet" href="/admin/css/admin-workspace.css?v=2">
<link rel="stylesheet" href="/admin/css/admin-services.css?v=1">
<link rel="stylesheet" href="/admin/css/admin-finish.css?v=1">
<script>try { document.documentElement.dataset.theme = localStorage.getItem('theme') === 'dark' ? 'dark' : 'light'; } catch {}</script>
</head><body class="aw-login-settings">
<main class="aw-service-page">
<header class="aw-titlebar"><h1>Защита входа</h1><a class="aw-button" target="_top" href="<?= $e($backUrl) ?>">Настройки панели</a></header>
<section class="aw-card">
<header class="aw-card-head"><h2>Cloudflare Turnstile</h2></header>
<p class="aw-service-inset aw-service-hint"><?= $e($hostname) ?> · Вход с Google Authenticator проходит без капчи.</p>
<?php if ($message): ?><p class="aw-service-notice" role="status"><?= $e($message) ?></p><?php endif ?>
<form method="post" class="aw-service-form">
<input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
<?php if (isset($_SESSION["node_csrf"])): ?><input type="hidden" name="node_csrf" value="<?= $e($_SESSION["node_csrf"]) ?>"><?php endif ?>
<label><input type="checkbox" name="enabled" <?= $settings['enabled'] ? 'checked' : '' ?>> Включить капчу</label>
<div class="aw-service-fields">
<label>Site key <input name="site_key" maxlength="128" value="<?= $e($settings['site_key']) ?>" autocomplete="off"></label>
<label>Secret key <input type="password" name="secret" maxlength="128" autocomplete="new-password"></label>
</div>
<?php if ($settings['secret_box']): ?><small>Секрет сохранён. Оставьте поле пустым, чтобы его сохранить.</small><?php endif ?>
<div><button type="submit" class="aw-primary">Сохранить</button></div>
</form></section></main>
</body></html>
