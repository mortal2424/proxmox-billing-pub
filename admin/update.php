<?php
session_start();
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/update_queue.php';
require_once __DIR__ . '/admin_functions.php';
if (!isAdmin()) {
    header('Location: /login/login.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && (isset($_GET['status']) || isset($_GET['log']))) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        $payload = isset($_GET['log']) ? ['log'=>readPanelUpdateLog(dirname(__DIR__))]
            : ['job'=>readUpdateJob(updateQueuePath(dirname(__DIR__)))];
        echo json_encode($payload, JSON_THROW_ON_ERROR);
    } catch (Throwable $error) {
        http_response_code(503);
        echo '{"error":"Состояние обновления недоступно"}';
    }
    exit;
}
$_SESSION['update_csrf'] ??= bin2hex(random_bytes(32));
$message = $_SESSION['update_check_message'] ?? '';
unset($_SESSION['update_check_message']);
$error = '';
$manifest = null;
$trustError = '';
try {
    $trust = configuredUpdateTrust();
} catch (RuntimeException $exception) {
    $trustError = $exception->getMessage();
}
$conflicts = [];
$releases = null;
$version = is_string($_REQUEST['version'] ?? null) ? $_REQUEST['version'] : '';
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!is_string($_POST['csrf_token'] ?? null) ||
            !hash_equals($_SESSION['update_csrf'], $_POST['csrf_token'])) {
            throw new RuntimeException('Неверный CSRF-токен');
        }
        $action = $_POST['action'] ?? '';
        if ($action === 'check') {
            $releases = refreshUpdateCatalogCache();
            $_SESSION['update_check_message'] = 'Каталог проверен ' . date('d.m.Y H:i:s') . '.';
            header('Location: /admin/update.php', true, 303);
            exit;
        } elseif ($action === 'preview') {
            $manifest = releaseManifest($version);
            $conflicts = previewUpdate(dirname(__DIR__), $manifest);
        } elseif ($action === 'install') {
            if ($trustError !== '') throw new RuntimeException($trustError);
            enqueuePanelUpdate(dirname(__DIR__), $version);
            header('Location: /admin/update.php', true, 303);
            exit;
        } else {
            throw new RuntimeException('Неизвестное действие обновлятора');
        }
    }
    $releases ??= updateCatalog();
} catch (Throwable $exception) {
    $error = $exception->getMessage();
    try {
        $releases = updateCatalog();
    } catch (Throwable) {
        $releases = [];
    }
}
$pdo = (new Database())->getConnection();
$currentVersion = homevladVersion($pdo->query('SELECT version FROM system_versions ORDER BY id DESC LIMIT 1')->fetchColumn());
$releases = array_filter($releases, static fn (array $release): bool =>
    homevladCompareVersions(updateReleaseLabel($release), $currentVersion) > 0
);
$title = 'Обновления | HomeVlad Cloud';
require __DIR__ . '/admin_header.php';
require __DIR__ . '/admin_sidebar.php';
?>
<main class="aw-main aw-service-page updates-main">
    <header class="aw-titlebar">
        <h1>Обновления</h1>
        <div class="aw-actions">
            <button id="update-log-button" type="button"><i class="fas fa-list" aria-hidden="true"></i> Лог обновления</button>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['update_csrf'], ENT_QUOTES) ?>">
                <button type="submit" class="aw-primary" name="action" value="check">Проверить обновления</button>
            </form>
        </div>
    </header>

    <?php
    $recordMetrics = [
        ['Установлена версия', $currentVersion, 'code-branch', ''],
        ['Доступно пакетов', count($releases), 'box', ''],
        ['Подпись Ed25519', $trustError ? 'Ошибка настройки' : ($trust['required'] ? 'Обязательна' : ($trust['public_key'] !== null ? 'Включена' : 'Ключ отсутствует')), 'shield', $trustError ? 'danger' : ($trust['public_key'] !== null ? 'ok' : 'warning')],
    ];
    require __DIR__ . '/views/record-metrics.php';
    ?>
    <?php if ($trustError): ?><p class="aw-service-notice" role="alert"><?= htmlspecialchars($trustError) ?></p><?php endif; ?>
    <?php if (getenv('HOMEVLAD_IMMUTABLE_IMAGE') === '1'): ?>
        <p class="aw-service-notice">Для установки обновления пересоберите Docker-образ и пересоздайте контейнер, сохранив тома.</p>
    <?php endif; ?>
    <p id="update-job-result" class="aw-service-notice" role="status"<?= $message || $error ? '' : ' hidden' ?> data-check-result="<?= $message || $error ? '1' : '0' ?>"><?= htmlspecialchars($error ?: $message) ?></p>

    <section class="aw-card" id="update-job" hidden>
        <header class="aw-card-head"><h2>Ход установки</h2></header>
        <div class="aw-service-inset">
            <p id="update-job-status" role="status"></p>
            <progress id="update-job-progress" aria-label="Ход установки"></progress>
            <p id="update-job-message"></p>
        </div>
    </section>

    <div class="aw-service-split">
        <section class="aw-card">
            <header class="aw-card-head"><h2>Доступные обновления</h2></header>
            <?php if (!$releases): ?>
                <p class="aw-empty"><?= $error ? 'Доступные пакеты не загружены.' : 'Новых пакетов в каталоге нет.' ?></p>
            <?php else: ?>
                <div class="aw-table-scroll" tabindex="0" role="region" aria-label="Таблица доступных обновлений">
                    <table class="aw-table aw-service-table">
                        <thead><tr><th scope="col">Версия</th><th scope="col">Изменения</th><th scope="col">Действие</th></tr></thead>
                        <tbody><?php foreach ($releases as $release): ?>
                            <tr<?= $manifest && updateReleaseLabel($release) === $manifest['version'] ? ' data-selected' : '' ?>>
                                <td><strong><?= htmlspecialchars(updateReleaseLabel($release)) ?></strong></td>
                                <td><?= nl2br(htmlspecialchars($release['summary'] ?? '')) ?></td>
                                <td><form method="post">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['update_csrf']) ?>">
                                    <input type="hidden" name="version" value="<?= htmlspecialchars(updateReleaseLabel($release)) ?>">
                                    <button type="submit" name="action" value="preview">Проверить пакет и изменения</button>
                                </form></td>
                            </tr>
                        <?php endforeach; ?></tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
        <aside class="aw-card aw-update-detail">
            <header class="aw-card-head"><h2><?= $manifest ? 'Пакет ' . htmlspecialchars($manifest['version']) : 'Проверка пакета' ?></h2></header>
            <?php if ($manifest): ?>
                <div class="aw-service-inset">
                    <p><?= nl2br(htmlspecialchars($manifest['changelog'] ?? '')) ?></p>
                    <p>Файлов в пакете: <?= count($manifest['files'] ?? []) ?></p>
                </div>
                <div class="aw-table-scroll" tabindex="0" role="region" aria-label="Файлы пакета">
                    <table class="aw-table aw-service-table aw-update-file-table">
                        <thead><tr><th scope="col">Файл</th><th scope="col">Действие</th></tr></thead>
                        <tbody><?php foreach ($manifest['files'] as $path => $info):
                            $conflict = in_array($path, $conflicts, true);
                        ?>
                            <tr><td><code><?= htmlspecialchars($path) ?></code></td>
                                <td><span class="aw-pill<?= $conflict ? ' warning' : '' ?>"><?= $conflict ? 'Конфликт' : (($info['before'] ?? null) === null ? 'Добавление' : 'Замена') ?></span></td></tr>
                        <?php endforeach; ?></tbody>
                    </table>
                </div>
                <?php if ($conflicts): ?>
                    <p class="aw-service-inset" role="alert">Требуется ручное слияние. Сохраните свои изменения, перенесите правки пакета и повторите проверку.</p>
                <?php elseif ($trustError === '' && getenv('HOMEVLAD_IMMUTABLE_IMAGE') !== '1' && homevladCompareVersions($manifest['version'], $currentVersion) > 0): ?>
                    <form method="post" class="aw-service-form">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['update_csrf']) ?>">
                        <input type="hidden" name="version" value="<?= htmlspecialchars($manifest['version']) ?>">
                        <button type="submit" class="aw-primary" name="action" value="install">Установить в фоне</button>
                    </form>
                <?php endif; ?>
            <?php else: ?>
                <p class="aw-service-inset">Перед установкой сохраните резервную копию базы данных. Проверка покажет список файлов и конфликты с локальными изменениями.</p>
            <?php endif; ?>
        </aside>
    </div>

    <dialog id="update-log-dialog" class="aw-card aw-service-dialog" aria-labelledby="update-log-title">
        <header class="aw-card-head">
            <h2 id="update-log-title">Лог обновления</h2>
            <form method="dialog"><button type="submit">Закрыть</button></form>
        </header>
        <p class="aw-service-inset" id="update-log-status" role="status"></p>
        <div class="aw-table-scroll" id="update-log-files" hidden tabindex="0" role="region" aria-label="Таблица изменений обновлятора">
            <table class="aw-table aw-service-table aw-update-file-table">
                <thead><tr><th scope="col">Файл</th><th scope="col">Действие</th></tr></thead>
                <tbody id="update-log-rows"></tbody>
            </table>
        </div>
    </dialog>
</main>
<script>
(() => {
    const section = document.getElementById('update-job');
    const status = document.getElementById('update-job-status');
    const progress = document.getElementById('update-job-progress');
    const message = document.getElementById('update-job-message');
    const result = document.getElementById('update-job-result');
    const dialog = document.getElementById('update-log-dialog');
    const logStatus = document.getElementById('update-log-status');
    const logFiles = document.getElementById('update-log-files');
    const logRows = document.getElementById('update-log-rows');
    const labels = {
        queued: 'Ожидает запуска фонового задания',
        downloading: 'Загрузка и проверка файлов',
        applying: 'Установка файлов',
        completed: 'Обновление установлено',
        failed: 'Установка завершилась ошибкой'
    };
    document.getElementById('update-log-button').addEventListener('click', async () => {
        dialog.showModal();
        logStatus.textContent = 'Загрузка…';
        logFiles.hidden = true;
        logRows.replaceChildren();
        try {
            const response = await fetch('/admin/update.php?log=1', {cache:'no-store'});
            if (!response.ok) throw Error();
            const {log} = await response.json();
            if (!log) {
                logStatus.textContent = 'Журнал начнёт заполняться со следующего запуска обновлятора.';
                return;
            }
            const time = log.updated_at ? ' · ' + new Date(log.updated_at * 1000).toLocaleString() : '';
            logStatus.textContent = log.version + ' · ' + (labels[log.state] || '') + time +
                (log.message ? ' · ' + log.message : '');
            for (const file of log.files || []) {
                const row = logRows.insertRow();
                const code = document.createElement('code');
                code.textContent = file.path;
                row.insertCell().append(code);
                const action = file.action === 'added' ? 'Добавлен' : 'Заменён';
                row.insertCell().textContent = (log.state === 'failed' ? 'Попытка: ' : '') + action;
            }
            logFiles.hidden = !logRows.rows.length;
        } catch {
            logStatus.textContent = 'Не удалось загрузить лог обновления.';
        }
    });
    async function poll() {
        try {
            const response = await fetch('/admin/update.php?status=1', {cache:'no-store'});
            if (!response.ok) throw Error();
            const {job} = await response.json();
            if (job && labels[job.state]) {
                const finished = job.state === 'completed' || job.state === 'failed';
                section.hidden = finished;
                result.hidden = !finished;
                if (finished) {
                    if (result.dataset.checkResult === '1') return;
                    result.textContent = job.version + ' · ' + labels[job.state] + (job.message ? ' · ' + job.message : '');
                    return;
                }
                const count = job.total ? ' · ' + job.done + '/' + job.total : '';
                status.textContent = job.version + ' · ' + labels[job.state] + count;
                message.textContent = job.message || '';
                progress.hidden = job.state === 'failed';
                if (job.total) {
                    progress.max = job.total;
                    progress.value = job.done;
                } else {
                    progress.removeAttribute('value');
                }
            }
        } catch {
            if (!section.hidden) message.textContent = 'Связь потеряна. Повторяем проверку состояния.';
        }
        setTimeout(poll, 4000);
    }
    poll();
})();
</script>
<?php require __DIR__ . '/admin_footer.php'; ?>
