<?php
if (!isset($is_telegram_connected, $bot_info, $bot_token, $stats, $messages, $pdo) || empty($_SESSION['user']['id'])) {
    http_response_code(404);
    return;
}
$tgEscape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$tgUsername = ltrim(trim((string) ($bot_info['bot_info']['username'] ?? $bot_username ?? '')), '@');
$tgUrl = preg_match('/^[A-Za-z0-9_]{5,32}$/D', $tgUsername) ? 'https://t.me/' . $tgUsername : null;
$tgReady = !empty($bot_token) && $tgUrl !== null;
$tgCsrf = '<input type="hidden" name="telegram_csrf" value="' . $tgEscape($_SESSION['telegram_csrf']) . '">';
$tgCommands = [
    ['balance','fa-wallet','Баланс','Основной и бонусный счёт'],
    ['vms','fa-server','Мои ресурсы','Список и управление ресурсами'],
    ['start','fa-house','Главное меню','Открыть меню бота'],
    ['help','fa-circle-question','Помощь','Возможности и команды'],
    ['status','fa-heart-pulse','Проверка связи','Получить ответ в Telegram'],
    ['support','fa-headset','Поддержка','Как связаться с поддержкой'],
];
?><!doctype html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Telegram Bot | HomeVlad Cloud</title>
    <?php require __DIR__ . '/../../includes/app_head.php'; ?>
    <link rel="icon" href="/img/cloud.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="/css/workspace.css?v=14">
    <link rel="stylesheet" href="/css/workspace-navigation.css?v=1">
    <link rel="stylesheet" href="/css/workspace-telegram.css?v=1">
    <script src="/js/workspace-telegram.js?v=1" defer></script>
</head>
<body class="workspace workspace-telegram">
<?php require __DIR__ . '/workspace_nav.php'; ?>
<div class="workspace-layout">
<?php require __DIR__ . '/workspace_sidebar.php'; ?>
<main class="main-content tg-page" data-telegram-page data-connected="<?= $is_telegram_connected ? 'true' : 'false' ?>" data-csrf="<?= $tgEscape($_SESSION['telegram_csrf']) ?>" data-endpoint="/templates/telegram.php">
    <header class="tg-page-heading"><div><span class="tg-eyebrow">Интеграции</span><h1>Telegram Bot</h1><p>Ваши ресурсы и баланс — прямо в Telegram.</p></div><?php if ($tgUrl): ?><a class="tg-button tg-primary" href="<?= $tgEscape($tgUrl) ?>" target="_blank" rel="noopener noreferrer"><i class="fab fa-telegram" aria-hidden="true"></i> Открыть бота <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i></a><?php endif ?></header>
    <div id="tg-feedback" class="tg-feedback" role="status" aria-live="polite" hidden></div>
    <?php foreach (['telegram_success'=>'success','telegram_error'=>'error'] as $key=>$kind): if (isset($_SESSION[$key])): ?>
        <p class="tg-feedback <?= $kind ?>" role="status"><?= $tgEscape($_SESSION[$key]) ?></p>
    <?php unset($_SESSION[$key]); endif; endforeach ?>
    <section class="tg-connection tg-panel" aria-labelledby="tg-connection-title">
        <div class="tg-bot-avatar"><i class="fab fa-telegram" aria-hidden="true"></i></div>
        <div class="tg-connection-copy"><div class="tg-title-line"><h2 id="tg-connection-title"><?= $tgEscape($bot_name) ?></h2><span class="tg-badge <?= $is_telegram_connected ? 'positive' : '' ?>"><?= $is_telegram_connected ? 'Аккаунт подключён' : 'Не подключён' ?></span></div><p><?= $tgUrl ? '@' . $tgEscape($tgUsername) : 'Бот ещё не настроен администратором' ?></p><small><?= $is_telegram_connected ? 'Telegram ID: ' . $tgEscape($telegram_id) : 'Привяжите аккаунт, чтобы отправлять команды из кабинета.' ?></small></div>
        <div class="tg-connection-actions"><span class="tg-api-status"><i class="fas <?= $bot_status === 'active' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>" aria-hidden="true"></i><?= $bot_status === 'active' ? 'Telegram отвечает' : ($tgReady ? 'Ответ Telegram не получен' : 'Ожидается настройка бота') ?></span><form method="post" action="/templates/telegram.php"><?= $tgCsrf ?><button class="tg-button" name="test_bot" type="submit"><i class="fas fa-rotate" aria-hidden="true"></i> Проверить связь</button></form></div>
    </section>
    <?php if (!$is_telegram_connected): ?>
    <div class="tg-onboarding-grid">
        <section class="tg-panel tg-setup" aria-labelledby="tg-setup-title"><h2 id="tg-setup-title">Подключение за три шага</h2><p>Понадобятся Telegram и числовой ID вашего аккаунта.</p><ol class="tg-steps"><li><div><h3>Откройте нашего бота</h3><p><?= $tgUrl ? 'Перейдите в Telegram по кнопке «Открыть бота».' : 'Бот пока недоступен. Уточните подключение у поддержки.' ?></p></div></li><li><div><h3>Нажмите «Запустить»</h3><p>Отправьте <code>/start</code>. В ответе непривязанному аккаунту бот покажет ваш Telegram ID.</p></div></li><li><div><h3>Укажите свой Telegram ID</h3><p>Это числовой идентификатор, а не @имя пользователя.</p></div></li></ol><form class="tg-connect-form" method="post" action="/templates/telegram.php"><?= $tgCsrf ?><label for="tg-id">Ваш Telegram ID</label><div><input id="tg-id" name="telegram_id" inputmode="numeric" pattern="[0-9]{5,20}" maxlength="20" placeholder="Например, 123456789" aria-describedby="tg-id-help" required<?= !$tgReady ? ' disabled' : '' ?>><button class="tg-button tg-primary" name="connect_telegram" type="submit"<?= !$tgReady ? ' disabled' : '' ?>>Подключить Telegram</button></div><small id="tg-id-help">При подключении на этот ID придёт тестовое сообщение. Указывайте только свой аккаунт.</small></form></section>
        <aside class="tg-panel tg-benefits"><span class="tg-feature-icon"><i class="fas fa-bolt" aria-hidden="true"></i></span><h2>Кабинет всегда под рукой</h2><p>Пользуйтесь ботом с телефона, когда открывать панель неудобно.</p><ul><li><i class="fas fa-server" aria-hidden="true"></i><div><strong>Ресурсы</strong><span>Список серверов и доступные действия.</span></div></li><li><i class="fas fa-wallet" aria-hidden="true"></i><div><strong>Баланс</strong><span>Основной счёт и бонусы.</span></div></li><li><i class="fas fa-headset" aria-hidden="true"></i><div><strong>Поддержка</strong><span>Контакты и способы обращения.</span></div></li></ul><a href="/templates/support.php">Нужна помощь с подключением? <i class="fas fa-arrow-right" aria-hidden="true"></i></a></aside>
    </div>
    <?php else: ?>
    <div class="tg-connected-grid">
        <section class="tg-panel tg-conversation" aria-labelledby="tg-chat-title"><header class="tg-section-heading"><div><h2 id="tg-chat-title">Переписка с ботом</h2><p><span data-tg-unread><?= (int) ($stats['unread_messages'] ?? 0) ?></span> непрочитанных · последние 50 сообщений</p></div><form method="post" action="/templates/telegram.php"><?= $tgCsrf ?><button class="tg-button" type="submit" name="mark_as_read" aria-label="Отметить сообщения прочитанными"><i class="fas fa-check-double" aria-hidden="true"></i> Прочитано</button></form></header>
            <div class="tg-messages" id="tg-messages" role="log" aria-label="Сообщения Telegram" aria-live="polite" tabindex="0">
                <?php if (!$messages): ?><div class="tg-empty" id="tg-empty"><i class="far fa-comments" aria-hidden="true"></i><h3>Здесь появится ваша переписка</h3><p>Выберите быструю команду или напишите сообщение. Ответы бота также придут в Telegram.</p></div><?php endif ?>
                <?php foreach ($messages as $message): ?><article class="tg-message <?= $message['message_type'] === 'user' ? 'from-user' : 'from-bot' ?>" data-message-id="<?= (int) $message['id'] ?>"><header><strong><?= $message['message_type'] === 'user' ? 'Вы' : $tgEscape($bot_name) ?></strong><time><?= $tgEscape(date('d.m · H:i', strtotime($message['created_at']))) ?></time></header><p><?= $tgEscape($message['message_text']) ?></p></article><?php endforeach ?>
            </div><p class="tg-sync" id="tg-sync" role="status">Сообщения обновляются автоматически</p>
            <form class="tg-compose" method="post" action="/templates/telegram.php" id="tg-message-form"><?= $tgCsrf ?><label for="tg-message">Сообщение боту</label><textarea id="tg-message" name="message" rows="2" maxlength="4000" placeholder="Напишите сообщение…" required></textarea><div><small>Ctrl / ⌘ + Enter — отправить · <span id="tg-character-count">0</span>/4000</small><button class="tg-button tg-primary" name="send_message" type="submit"><i class="fas fa-paper-plane" aria-hidden="true"></i> Отправить</button></div></form>
        </section>
        <aside class="tg-side-stack"><section class="tg-panel tg-commands"><h2>Быстрые команды</h2><p>Ответ появится здесь и в Telegram.</p><div class="tg-command-list"><?php foreach ($tgCommands as [$command,$icon,$label,$description]): ?><button type="button" class="tg-command" data-tg-command="<?= $command ?>"<?= !$tgReady ? ' disabled' : '' ?>><i class="fas <?= $icon ?>" aria-hidden="true"></i><span><strong><?= $label ?></strong><small><?= $description ?></small></span><i class="fas fa-chevron-right" aria-hidden="true"></i></button><?php endforeach ?></div></section>
        <section class="tg-panel tg-settings"><h2>Подключение и уведомления</h2><a class="tg-settings-link" href="/templates/settings.php#notifications"><i class="far fa-bell" aria-hidden="true"></i> Настройки уведомлений <i class="fas fa-arrow-right" aria-hidden="true"></i></a><form method="post" action="/templates/telegram.php"><?= $tgCsrf ?><button class="tg-button" name="test_message" type="submit"><i class="fas fa-paper-plane" aria-hidden="true"></i> Отправить тестовое сообщение</button></form><details><summary>Управление подключением</summary><p>Очистка удалит историю только из кабинета. Отключение уберёт привязку Telegram к аккаунту.</p><form method="post" action="/templates/telegram.php" data-tg-confirm="Очистить историю переписки в кабинете? Сообщения в Telegram сохранятся."><?= $tgCsrf ?><button class="tg-button" name="clear_history" type="submit">Очистить историю</button></form><form method="post" action="/templates/telegram.php" data-tg-confirm="Отключить Telegram от этого аккаунта?"><?= $tgCsrf ?><button class="tg-button tg-danger" name="disconnect_telegram" type="submit">Отключить Telegram</button></form></details></section></aside>
    </div>
    <?php endif ?>
    <section class="tg-help-strip"><i class="far fa-circle-question" aria-hidden="true"></i><p>Бот не отвечает? Убедитесь, что вы нажали «Запустить» и не заблокировали бота. Для обращения к специалисту <a href="/templates/support.php">создайте тикет</a>.</p></section>
</main>
</div>
</body>
</html>
