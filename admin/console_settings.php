<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/node_admin_guard.php';
require_once __DIR__ . '/../includes/console_settings.php';
require_once __DIR__ . '/admin_functions.php';

$pdo = (new Database())->getConnection();
requireNodeAdministrator($pdo);
header('Cache-Control: no-store');
$connection = consoleConnection();
$consoleNodes = $pdo->query('SELECT id,node_name FROM proxmox_nodes ORDER BY node_name')->fetchAll(PDO::FETCH_KEY_PAIR);
$error = null;
$saved = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $origin = $_POST['origin'] ?? '';
        $ttl = filter_var($_POST['ttl'] ?? null, FILTER_VALIDATE_INT);
        if (!is_string($origin) || $ttl === false) throw new DomainException('Некорректные настройки.');
        $pins = [];
        foreach ($consoleNodes as $id => $name) {
            $value = $_POST['pins'][$id] ?? '';
            if (!is_string($value)) throw new DomainException('Некорректный отпечаток.');
            $value = strtolower(str_replace(':', '', trim($value)));
            if ($value === '') continue;
            if (!preg_match('/^[a-f0-9]{64}$/D', $value)) throw new DomainException('Нужен SHA-256 отпечаток сертификата.');
            $pins[$id] = $value;
        }
        $mode = $_POST['broker_mode'] ?? '';
        $url = $_POST['broker_url'] ?? '';
        $secret = $_POST['broker_secret'] ?? '';
        if (!is_string($mode) || !is_string($url) || !is_string($secret)) {
            throw new DomainException('Некорректные параметры подключения.');
        }
        $candidate = consoleConnectionForEdit($mode, $url, trim($secret), $connection);
        $candidateStatus = consoleBrokerStatus($candidate);
        if (($candidateStatus['status'] ?? '') !== 'ok') {
            throw new DomainException('Прокси не ответил. Проверьте адрес и общий секрет подключения.');
        }
        saveConsoleSettings($origin, $ttl, $candidateStatus, $pins, $candidate);
        $connection = $candidate;
        $saved = true;
    } catch (DomainException | RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}
$settings = consoleSettings();
$status = $saved ? $candidateStatus : consoleBrokerStatus($connection);
$configuredOrigin = $settings['origin'] ?? ($status['origins'][0] ?? '');
$title = 'Настройки VNC';
require __DIR__ . '/admin_header.php';
require __DIR__ . '/admin_sidebar.php';
?>
<?php
$isRemote = $connection['url'] !== null;
$proxyStatus = match ($status['status']) {
    'ok' => 'Подключён',
    'legacy' => 'Требуется обновление',
    default => 'Нет ответа',
};
$ticketTtl = (int) ($settings['ticket_ttl'] ?? $status['ticket_ttl'] ?? 30);
$recordMetrics = [
    ['Состояние прокси', $proxyStatus, 'circle-check', $status['status'] === 'ok' ? 'ok' : 'warning'],
    ['Тип подключения', $isRemote ? 'Внешний HTTPS' : 'Локальный сокет', 'terminal', ''],
    ['Срок билета', $ticketTtl . ' с', 'clock', ''],
    ['Отпечатки нод', count(array_intersect_key($settings['pins'] ?? [], $consoleNodes)) . ' / ' . count($consoleNodes), 'fingerprint', ''],
];
?>
<main class="aw-main aw-service-page">
    <header class="aw-titlebar"><h1>Настройки VNC</h1></header>
    <?php require __DIR__ . '/views/record-metrics.php'; ?>
    <?php if ($saved): ?><p class="aw-service-notice" role="status">Настройки сохранены. Они применятся к новым сеансам.</p><?php endif; ?>
    <?php if ($error): ?><p class="aw-service-notice" role="alert"><?= htmlspecialchars($error) ?></p><?php endif; ?>
    <div class="aw-service-split">
        <?php if (consoleSettingsPath() !== null): ?>
            <form method="post" class="aw-stack">
                <input type="hidden" name="node_csrf" value="<?= htmlspecialchars($_SESSION['node_csrf']) ?>">
                <section class="aw-card">
                    <header class="aw-card-head"><h2>Редактирование подключения</h2></header>
                    <div class="aw-service-form">
                        <div class="aw-service-fields">
                            <label>Тип подключения<select name="broker_mode">
                                <option value="local" <?= !$isRemote ? 'selected' : '' ?>>Локальный сокет</option>
                                <option value="remote" <?= $isRemote ? 'selected' : '' ?>>Внешний HTTPS-прокси</option>
                            </select></label>
                            <label>Срок билета, секунды<input type="number" name="ttl" min="15" max="90" value="<?= $ticketTtl ?>" required></label>
                        </div>
                        <label>HTTPS-адрес панели<input type="url" name="origin" list="console-origins" value="<?= htmlspecialchars($configuredOrigin) ?>" required></label>
                        <datalist id="console-origins">
                            <?php foreach ($status['origins'] ?? [] as $origin): ?>
                                <option value="<?= htmlspecialchars($origin) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                        <fieldset class="aw-service-fieldset">
                            <legend>Внешний прокси</legend>
                            <div class="aw-service-fields">
                                <label>HTTPS-адрес внешнего прокси<input type="url" name="broker_url" value="<?= htmlspecialchars($connection['url'] ?? '') ?>" placeholder="https://console.example.org"></label>
                                <label>Общий секрет внешнего прокси<input type="password" name="broker_secret" autocomplete="new-password" maxlength="64"></label>
                            </div>
                            <p class="aw-service-hint">Используйте доверенный прокси: он получает учётные данные Proxmox при открытии консоли. Пустое поле секрета сохраняет текущий секрет при прежнем адресе.</p>
                        </fieldset>
                    </div>
                </section>
                <?php if ($consoleNodes): ?>
                    <section class="aw-card">
                        <header class="aw-card-head"><h2>SHA-256 сертификатов Proxmox</h2></header>
                        <p class="aw-service-hint aw-service-inset">Заполняйте после проверки отпечатка. Пустое поле использует настройки TLS прокси.</p>
                        <div class="aw-table-scroll" tabindex="0" role="region" aria-label="Таблица отпечатков нод">
                            <table class="aw-table aw-service-table aw-pin-table">
                                <thead><tr><th scope="col">Нода</th><th scope="col">Отпечаток SHA-256</th></tr></thead>
                                <tbody><?php foreach ($consoleNodes as $id => $name): ?>
                                    <tr><th scope="row"><label for="console-pin-<?= (int) $id ?>"><?= htmlspecialchars($name) ?></label></th>
                                        <td><input id="console-pin-<?= (int) $id ?>" name="pins[<?= (int) $id ?>]" maxlength="95" value="<?= htmlspecialchars($settings['pins'][$id] ?? '') ?>" spellcheck="false" autocomplete="off"></td></tr>
                                <?php endforeach; ?></tbody>
                            </table>
                        </div>
                    </section>
                <?php endif; ?>
                <div class="aw-actions"><button type="submit" class="aw-primary">Проверить и сохранить</button></div>
            </form>
        <?php else: ?>
            <section class="aw-card">
                <header class="aw-card-head"><h2>Редактирование подключения</h2></header>
                <p class="aw-service-inset">Для сохранения параметров укажите путь <code>HOMEVLAD_CONSOLE_SETTINGS</code> к JSON-файлу вне веб-корня.</p>
            </section>
        <?php endif; ?>
        <aside class="aw-stack">
            <section class="aw-card">
                <header class="aw-card-head"><h2>Подключение</h2></header>
                <dl class="aw-service-key-values">
                    <div><dt><?= $isRemote ? 'Внешний прокси' : 'Локальный сокет' ?></dt><dd><code><?= htmlspecialchars($isRemote ? $connection['url'] : consoleSocketPath()) ?></code></dd></div>
                    <div><dt>Адрес панели</dt><dd><?= htmlspecialchars($configuredOrigin ?: '—') ?></dd></div>
                </dl>
                <?php if ($status['status'] !== 'ok'): ?>
                    <p class="aw-service-inset aw-service-hint"><?= $status['status'] === 'legacy' ? 'Прокси отвечает. Для настройки из панели обновите его версию.' : 'Прокси не отвечает. Проверьте соединение и конфигурацию выбранного режима.' ?></p>
                <?php endif; ?>
            </section>
            <section class="aw-card aw-service-guide" aria-labelledby="console-hosting-title">
                <header class="aw-card-head"><h2 id="console-hosting-title">VNC на хостинге без root</h2></header>
<ol>
    <li>Запустите <code>console/bridge.py</code> с Python и aiohttp на своём VPS или другом сервере с доступом к API Proxmox. Опубликуйте прокси через HTTPS с поддержкой WebSocket.</li>
    <li>Создайте общий секрет командой <code>openssl rand -hex 32</code>. На прокси задайте <code>CONSOLE_ISSUER_SECRET</code> и укажите HTTPS-адрес панели в <code>CONSOLE_ORIGIN</code>.</li>
    <li>На PHP-хостинге с cURL создайте <code>homevlad-console.php</code> на уровень выше веб-корня. Задайте в нём HTTPS-адрес прокси в <code>HOMEVLAD_CONSOLE_BROKER</code>, тот же секрет в <code>HOMEVLAD_CONSOLE_BROKER_SECRET</code> и путь к приватному JSON в <code>HOMEVLAD_CONSOLE_SETTINGS</code>.</li>
    <li>Откройте эту страницу. Когда появится статус «Прокси подключён», сохраните настройки и откройте консоль тестовой ВМ из веб-панели.</li>
</ol>
<p><a href="https://github.com/mortal2424/proxmox-billing-pub/blob/main/console/README.md#хостинг-без-root">Пример файла конфигурации и требования к прокси</a></p>
            </section>
        </aside>
    </div>
</main>
<?php require __DIR__ . '/admin_footer.php'; ?>
