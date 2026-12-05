<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/admin_functions.php';

$pdo = (new Database())->getConnection();
$account = currentSessionAccount($pdo);
if (!$account) {
    header('Location: /login/login.php');
    exit;
}
if (empty($account['is_admin'])) {
    header('Location: /templates/access_denied.php');
    exit;
}
header('Cache-Control: no-store');

$logsDirectory = dirname(__DIR__) . '/logs';
$files = [];
$paths = is_link($logsDirectory) ? [] : (glob($logsDirectory . '/*', GLOB_NOSORT) ?: []);
foreach ($paths as $path) {
    if (is_link($path) || !is_file($path) || !is_readable($path)) continue;
    $name = basename($path);
    if (!preg_match('/\A[^\x00-\x1f\x7f]+\.(?:log|txt)\z/i', $name)) continue;
    $files[$name] = ['path' => $path, 'size' => filesize($path), 'modified' => filemtime($path)];
}
uasort($files, static fn (array $a, array $b): int => $b['modified'] <=> $a['modified']);

$file = is_string($_POST['file'] ?? $_GET['file'] ?? null) ? ($_POST['file'] ?? $_GET['file']) : '';
$selected = $files[$file] ?? null;
$action = $_POST['action'] ?? $_GET['action'] ?? '';
[$notice, $noticeError] = $_SESSION['log_notice'] ?? ['', false];
unset($_SESSION['log_notice']);
if (in_array($action, ['delete', 'clear'], true)) {
    requirePostCsrf();
    if (!$selected) {
        $notice = 'Журнал недоступен.';
        $noticeError = true;
    } else {
        $ok = $action === 'delete'
            ? @unlink($selected['path'])
            : @file_put_contents($selected['path'], '', LOCK_EX) !== false;
        $notice = $ok ? ($action === 'delete' ? 'Журнал удалён.' : 'Журнал очищен.') : 'Операция с журналом не выполнена.';
        $noticeError = !$ok;
        if ($ok && $action === 'delete') $selected = null;
    }
    $_SESSION['log_notice'] = [$notice, $noticeError];
    $query = $selected ? '?' . http_build_query(['action' => 'view', 'file' => $file]) : '';
    header('Location: /admin/logs.php' . $query, true, 303);
    exit;
}
if ($action === 'download') {
    if (!$selected) {
        http_response_code(404);
        exit('Журнал недоступен.');
    }
    header('Content-Type: text/plain; charset=UTF-8');
    header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($file));
    readfile($selected['path']);
    exit;
}

$levels = ['ERROR' => 'Ошибки', 'WARN' => 'Предупреждения', 'INFO' => 'Информация', 'DEBUG' => 'Отладка'];
$periods = ['' => 'Весь фрагмент', '1h' => 'Последний час', '24h' => 'Последние 24 часа', 'today' => 'Сегодня'];
$limits = [100, 500, 1000, 5000];
$level = is_string($_GET['level'] ?? null) && isset($levels[$_GET['level']]) ? $_GET['level'] : '';
$period = is_string($_GET['period'] ?? null) && isset($periods[$_GET['period']]) ? $_GET['period'] : '';
$search = is_string($_GET['search'] ?? null) ? mb_substr(trim($_GET['search']), 0, 200) : '';
$limit = filter_var($_GET['lines'] ?? null, FILTER_VALIDATE_INT);
if (!in_array($limit, $limits, true)) $limit = 500;
$cutoff = match ($period) {
    '1h' => time() - 3600,
    '24h' => time() - 86400,
    'today' => strtotime('today'),
    default => null,
};

$entries = [];
$stats = array_fill_keys(array_keys($levels), 0);
$scanned = 0;
$matched = 0;
$partial = false;
if ($selected && ($handle = @fopen($selected['path'], 'rb'))) {
    $size = (int) (fstat($handle)['size'] ?? 0);
    $window = 4 * 1024 * 1024;
    if ($size > $window && fseek($handle, $size - $window) === 0) {
        $partial = true;
        fgets($handle);
    }
    while (ftell($handle) < $size && ($line = fgets($handle)) !== false) {
        $line = trim($line);
        if ($line === '') continue;
        $scanned++;
        preg_match('/^\[?((?:\d{4}-\d{2}-\d{2}|\d{2}-[A-Za-z]{3}-\d{4})[ T]\d{2}:\d{2}:\d{2}(?: [A-Za-z_+\/-]+)?)/', $line, $stamp);
        $epoch = isset($stamp[1]) ? strtotime($stamp[1]) : false;
        preg_match('/\b(FATAL|CRITICAL|ERROR|WARN(?:ING)?|INFO|NOTICE|DEBUG)\b/i', $line, $category);
        $type = match (strtoupper($category[1] ?? '')) {
            'FATAL', 'CRITICAL', 'ERROR' => 'ERROR',
            'WARNING', 'WARN' => 'WARN',
            'NOTICE', 'INFO' => 'INFO',
            'DEBUG' => 'DEBUG',
            default => '',
        };
        if ($type !== '') $stats[$type]++;
        if (($level !== '' && $type !== $level) ||
            ($search !== '' && mb_stripos($line, $search, 0, 'UTF-8') === false) ||
            ($cutoff !== null && ($epoch === false || $epoch < $cutoff))) continue;
        $entries[$matched % $limit] = [$scanned, $epoch, $type, $line];
        $matched++;
    }
    fclose($handle);
    $offset = $matched > $limit ? $matched % $limit : 0;
    if ($offset) $entries = array_merge(array_slice($entries, $offset), array_slice($entries, 0, $offset));
}

$title = 'Журналы | HomeVlad Cloud';
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$linkFor = static fn (string $name, string $op = 'view'): string =>
    '?' . http_build_query(['action' => $op, 'file' => $name]);
require __DIR__ . '/admin_header.php';
require __DIR__ . '/admin_sidebar.php';
?>
<main class="aw-main aw-service-page">
    <header class="aw-titlebar">
        <h1>Журналы</h1>
        <?php if ($selected): ?><a class="aw-button" href="<?= $escape($_SERVER['REQUEST_URI']) ?>"><i class="fas fa-rotate" aria-hidden="true"></i> Обновить</a><?php endif; ?>
    </header>
    <?php if ($notice): ?><p class="aw-service-notice" role="<?= $noticeError ? 'alert' : 'status' ?>"><?= $escape($notice) ?></p><?php endif; ?>
    <?php if ($selected): ?>
        <?php
        $recordMetrics = [
            ['Строк во фрагменте', $scanned, 'list', ''],
            ['Совпадений', $matched, 'filter', ''],
            ['Ошибки', $stats['ERROR'], 'circle-exclamation', 'danger'],
            ['Предупреждения', $stats['WARN'], 'triangle-exclamation', 'warning'],
        ];
        require __DIR__ . '/views/record-metrics.php';
        ?>
    <?php endif; ?>
    <div class="aw-service-split aw-log-layout">
        <section class="aw-card aw-log-files" data-record-list>
            <header class="aw-card-head">
                <h2>Файлы журналов</h2>
                <input type="search" data-record-search placeholder="Имя файла" aria-label="Поиск по файлам журналов">
            </header>
            <?php if (!$files): ?><p class="aw-empty">Файлы журналов не найдены.</p><?php else: ?>
                <div class="aw-table-scroll" tabindex="0" role="region" aria-label="Таблица файлов журналов">
                    <table class="aw-table">
                        <thead><tr><th>Файл</th><th>Размер</th><th>Изменён</th></tr></thead>
                        <tbody>
                        <?php foreach ($files as $name => $entry): ?>
                            <tr data-record-row <?= $name === $file ? 'data-selected' : '' ?>>
                                <td><a href="<?= $escape($linkFor($name)) ?>" <?= $name === $file ? 'aria-current="true"' : '' ?>><?= $escape($name) ?></a></td>
                                <td><?= number_format((float) $entry['size'] / 1024, 1, ',', ' ') ?> КиБ</td>
                                <td><?= date('d.m.Y H:i', (int) $entry['modified']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="aw-empty" data-record-empty hidden>Нет файлов по этому запросу.</p>
            <?php endif; ?>
            <details class="aw-service-disclosure">
                <summary>Обслуживание журналов</summary>
                <div class="aw-actions">
                    <button type="button" data-log-maintenance="compress_logs">Архивировать старше 7 дней</button>
                    <button type="button" class="aw-danger-button" data-log-maintenance="delete_old_logs">Удалить старше 30 дней</button>
                </div>
                <p id="log-maintenance-status" role="status"></p>
            </details>
        </section>
        <section class="aw-card aw-log-viewer">
            <header class="aw-card-head">
                <h2><?= $selected ? $escape($file) : 'Просмотр журнала' ?></h2>
                <?php if ($selected): ?><a class="aw-button" href="<?= $escape($linkFor($file, 'download')) ?>">Скачать файл</a><?php endif; ?>
            </header>
            <?php if (!$selected): ?>
                <p class="aw-empty"><?= $file && !$notice ? 'Выбранный журнал недоступен.' : 'Выберите файл в таблице.' ?></p>
            <?php else: ?>
                <form class="aw-service-filters" id="logFilters" method="get">
                    <input type="hidden" name="action" value="view">
                    <input type="hidden" name="file" value="<?= $escape($file) ?>">
                    <label>По тексту<input type="search" name="search" value="<?= $escape($search) ?>" maxlength="200" placeholder="Текст записи"></label>
                    <label>Уровень<select name="level"><option value="">Все уровни</option><?php foreach ($levels as $code => $label): ?>
                        <option value="<?= $code ?>" <?= $level === $code ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?></select></label>
                    <label>Период<select name="period"><?php foreach ($periods as $code => $label): ?>
                        <option value="<?= $code ?>" <?= $period === $code ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?></select></label>
                    <label>Строк<select name="lines"><?php foreach ($limits as $count): ?>
                        <option <?= $limit === $count ? 'selected' : '' ?>><?= $count ?></option>
                    <?php endforeach; ?></select></label>
                    <button type="submit" class="aw-primary">Применить</button>
                    <a class="aw-button" href="<?= $escape($linkFor($file)) ?>">Сбросить</a>
                </form>
                <div class="aw-card-head aw-log-options">
                    <span><?= count($entries) ?> из <?= $matched ?><?= $partial ? ' · последние 4 МиБ файла' : '' ?></span>
                    <label><input id="wrapLog" type="checkbox" checked> Перенос строк</label>
                    <label><input id="numberLog" type="checkbox" checked> Номера строк</label>
                    <label><input id="timeLog" type="checkbox" checked> Время</label>
                    <label><input id="refreshLog" type="checkbox"> Автообновление · 10 с</label>
                </div>
                <?php if (!$entries): ?><p class="aw-empty">Нет записей по выбранным фильтрам.</p><?php else: ?>
                    <div class="aw-table-scroll" tabindex="0" role="region" aria-label="Таблица записей журнала">
                        <table class="aw-table aw-log-entries" id="logEntries">
                            <thead><tr><th class="aw-log-number">№</th><th class="aw-log-time">Время</th><th>Уровень</th><th>Сообщение</th><th><span class="aw-visually-hidden">Копирование</span></th></tr></thead>
                            <tbody>
                            <?php foreach ($entries as [$number, $epoch, $type, $line]): ?>
                                <tr><td class="aw-log-number"><?= $number ?></td><td class="aw-log-time"><?= $epoch === false ? '—' : date('d.m.Y H:i:s', $epoch) ?></td>
                                    <td><span class="aw-pill <?= $type === 'ERROR' ? 'danger' : ($type === 'WARN' ? 'warning' : '') ?>"><?= $type ?: '—' ?></span></td>
                                    <td class="aw-log-message"><?= $escape($line) ?></td>
                                    <td><button type="button" class="aw-copy-log" aria-label="Скопировать сообщение"><i class="fas fa-copy" aria-hidden="true"></i></button></td></tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                <p class="aw-empty" id="log-copy-status" role="status"></p>
                <details class="aw-service-disclosure">
                    <summary>Действия с файлом</summary>
                    <form class="aw-actions" method="post" data-log-file-actions>
                        <input type="hidden" name="form_csrf" value="<?= $escape(formCsrfToken()) ?>">
                        <input type="hidden" name="file" value="<?= $escape($file) ?>">
                        <button type="submit" name="action" value="clear">Очистить</button>
                        <button type="submit" name="action" value="delete" class="aw-danger-button">Удалить</button>
                    </form>
                </details>
            <?php endif; ?>
        </section>
    </div>
</main>
<script>
(() => {
    const filters = document.getElementById('logFilters');
    const refresh = document.getElementById('refreshLog');
    const entries = document.getElementById('logEntries');
    for (const [id, className] of [['wrapLog','no-wrap'], ['numberLog','no-number'], ['timeLog','no-time']]) {
        document.getElementById(id)?.addEventListener('change', event => entries?.classList.toggle(className, !event.target.checked));
    }
    entries?.addEventListener('click', async event => {
        const copy = event.target.closest('.aw-copy-log');
        if (!copy) return;
        const status = document.getElementById('log-copy-status');
        try {
            await navigator.clipboard.writeText(copy.closest('tr').querySelector('.aw-log-message').textContent);
            status.textContent = 'Сообщение скопировано.';
        } catch {
            status.textContent = 'Не удалось скопировать сообщение.';
        }
    });
    if (refresh) {
        refresh.checked = sessionStorage.getItem('homevlad-log-refresh') === '1';
        refresh.addEventListener('change', () => sessionStorage.setItem('homevlad-log-refresh', refresh.checked ? '1' : '0'));
        setInterval(() => {
            if (refresh.checked && !document.hidden && !filters.contains(document.activeElement)) location.reload();
        }, 10000);
    }
    document.querySelector('[data-log-file-actions]')?.addEventListener('submit', event => {
        if (!confirm(event.submitter.value === 'delete' ? 'Удалить выбранный журнал?' : 'Очистить выбранный журнал?')) event.preventDefault();
    });
    for (const button of document.querySelectorAll('[data-log-maintenance]')) {
        button.addEventListener('click', async () => {
            if (!confirm(button.textContent.trim() + '?')) return;
            const status = document.getElementById('log-maintenance-status');
            button.disabled = true;
            try {
                const response = await fetch('ajax/' + button.dataset.logMaintenance + '.php', {
                    method: 'POST',
                    headers: {'X-CSRF-Token': <?= json_encode(formCsrfToken(), JSON_HEX_TAG) ?>}
                });
                const data = await response.json();
                if (!response.ok || !data.success) throw Error();
                status.textContent = data.message || 'Удалено файлов: ' + data.deleted;
            } catch {
                status.textContent = 'Не удалось выполнить операцию.';
            } finally {
                button.disabled = false;
            }
        });
    }
})();
</script>
<?php require __DIR__ . '/admin_footer.php'; ?>
