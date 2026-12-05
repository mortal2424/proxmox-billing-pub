<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/license_guard.php';
require_once __DIR__ . '/../includes/node_admin_guard.php';
require_once __DIR__ . '/admin_functions.php';
require_once __DIR__ . '/../includes/license_request_email.php';

$pdo = (new Database())->getConnection();
requireNodeAdministrator($pdo);
header('Cache-Control: no-store');
$title = 'Лицензия панели';
$usage = [];
$claims = null;
$request = null;
$smtp = licenseRequestSmtp($pdo);
$sent = !empty($_SESSION['license_request_sent']);
unset($_SESSION['license_request_sent']);
$status = ['mode' => 'restricted'];
$csrf = $_SESSION['node_csrf'];
$error = null;
try {
    $config = homevladLicenseConfig();
    if ($config === null) throw new DomainException('Лицензирование не настроено.');
    $request = homevladLicenseRequest($config);
    $force = false;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (($_POST['action'] ?? '') === 'send-request') {
            $reply = $_POST['reply_email'] ?? '';
            if (!$smtp) throw new DomainException('Настройте SMTP в системных настройках.');
            if (!$request || !is_string($reply)) throw new DomainException('Проверьте адрес для ответа.');
            sendLicenseRequestEmail($smtp, $reply, $request, $config['request_recipient'] ?? '');
            $_SESSION['license_request_sent'] = true;
            header('Location: /admin/license_status.php', true, 303);
            exit;
        }
        if (($_POST['action'] ?? '') === 'activate') {
            $key = $_POST['license_key'] ?? '';
            if (!is_string($key) || strlen($key) > 128) throw new DomainException('Проверьте формат ключа лицензии.');
            homevladActivateLicense($pdo, $config, trim($key));
        } elseif (($_POST['action'] ?? '') === 'refresh') {
            $force = true;
        }
    }
    $usage = homevladLicenseUsage($pdo);
    $status = homevladLicenseMode($config, $usage, $force);
    $claims = $status['claims'] ?? null;
} catch (Throwable $exception) {
    $error = $exception instanceof DomainException ? $exception->getMessage() : 'Лицензия недоступна.';
}
require __DIR__ . '/admin_header.php';
require __DIR__ . '/admin_sidebar.php';
?>
<?php
$mode = $status['mode'] ?? 'restricted';
$modeLabel = match ($mode) {
    'licensed' => 'Активна',
    'trial' => 'Пробный период',
    default => 'Ограниченный режим',
};
$term = $claims['valid_until'] ?? $status['until'] ?? null;
$recordMetrics = [
    ['Статус', $modeLabel, 'key', $mode === 'licensed' ? 'ok' : 'warning'],
    ['Тариф', $claims['plan'] ?? '—', 'tag', ''],
    ['Домен', $claims['domain'] ?? '—', 'globe', ''],
    ['Подтверждение до', $term ? gmdate('d.m.Y H:i', $term) . ' UTC' : '—', 'clock', ''],
];
?>
<main class="aw-main aw-service-page">
    <header class="aw-titlebar">
        <h1>Лицензия панели</h1>
        <?php if ($claims): ?>
            <form method="post" class="aw-actions">
                <input type="hidden" name="node_csrf" value="<?= htmlspecialchars($csrf) ?>">
                <button type="submit" class="aw-button" name="action" value="refresh"><i class="fas fa-rotate" aria-hidden="true"></i> Обновить лимиты</button>
            </form>
        <?php endif; ?>
    </header>
    <?php require __DIR__ . '/views/record-metrics.php'; ?>
    <?php if ($sent): ?><p class="aw-service-notice" role="status">Код запроса отправлен. Ответ придёт на указанный email.</p><?php endif; ?>
    <?php if ($error): ?><p class="aw-service-notice" role="alert"><?= htmlspecialchars($error) ?></p>
    <?php elseif ($mode === 'restricted'): ?><p class="aw-service-notice">Управление существующими ВМ доступно. Активируйте лицензию для добавления ресурсов.</p><?php endif; ?>

    <div class="aw-service-split">
        <section class="aw-card">
            <header class="aw-card-head"><h2>Лимиты ресурсов</h2></header>
            <?php if ($usage): ?>
                <div class="aw-table-scroll" tabindex="0" role="region" aria-label="Таблица лимитов лицензии">
                    <table class="aw-table aw-service-table">
                        <thead><tr><th scope="col">Ресурс</th><th scope="col">Использовано</th><th scope="col">Лимит</th></tr></thead>
                        <tbody>
                        <?php foreach (HOMEVLAD_LICENSE_LABELS as $metric => $label):
                            $cap = $claims['limits'][$metric] ?? null;
                            $used = $usage[$metric] ?? 0;
                        ?>
                            <tr><th scope="row"><?= htmlspecialchars($label) ?></th><td><?= (int) $used ?></td>
                                <td><span class="aw-pill<?= $cap !== null && $used >= $cap ? ' warning' : '' ?>"><?= $claims ? ($cap ?? 'Без лимита') : '—' ?></span></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?><p class="aw-empty">Данные об использовании ресурсов недоступны.</p><?php endif; ?>
        </section>
        <?php if ($request): ?>
            <aside class="aw-stack" aria-label="Запрос и активация лицензии">
                <section class="aw-card">
                    <header class="aw-card-head"><h2>Код запроса</h2></header>
                    <div class="aw-service-form">
                        <label for="license-request-code">Код установки<textarea id="license-request-code" readonly rows="4" spellcheck="false"><?= htmlspecialchars($request) ?></textarea></label>
                        <div class="aw-actions"><button type="button" id="copy-license-code">Скопировать код</button><span id="copy-license-status" role="status"></span></div>
                        <?php if (!$smtp): ?>
                            <p class="aw-service-hint">Для отправки кода из панели настройте SMTP в <a href="/admin/settings.php">системных настройках</a>.</p>
                        <?php else: ?>
                            <form class="aw-service-form" method="post">
                                <input type="hidden" name="node_csrf" value="<?= htmlspecialchars($csrf) ?>">
                                <label for="license-reply">Email для получения ключа<input id="license-reply" name="reply_email" type="email" maxlength="254" required></label>
                                <button type="submit" name="action" value="send-request" class="aw-button">Отправить код установки</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </section>
                <section class="aw-card">
                    <header class="aw-card-head"><h2>Активация</h2></header>
                    <form method="post" class="aw-service-form">
                        <input type="hidden" name="node_csrf" value="<?= htmlspecialchars($csrf) ?>">
                        <label for="license-key">Ключ от администратора<input id="license-key" name="license_key" type="password" maxlength="128" required autocomplete="off" placeholder="dvl1_…"></label>
                        <button type="submit" name="action" value="activate" class="aw-primary">Активировать</button>
                    </form>
                </section>
            </aside>
        <?php endif; ?>
    </div>
</main>
<script>
document.getElementById('copy-license-code')?.addEventListener('click', async () => {
    const code = document.getElementById('license-request-code');
    const status = document.getElementById('copy-license-status');
    try {
        await navigator.clipboard.writeText(code.value);
        status.textContent = 'Код скопирован.';
    } catch {
        code.select();
        status.textContent = 'Код выделен для копирования.';
    }
});
</script>
<?php require __DIR__ . '/admin_footer.php'; ?>
