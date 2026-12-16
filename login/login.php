<?php
require_once __DIR__ . '/../includes/telegram_auth.php';
$isSecureRequest = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_secure', $isSecureRequest ? '1' : '0');
ini_set('session.cookie_samesite', 'Lax');
session_start();
// Do not write session contents or user records to application logs.
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';
require_once __DIR__ . '/../includes/password_login.php';
require_once __DIR__ . '/../includes/web_totp.php';
header('Cache-Control: no-store');
unset($_SESSION['web_totp']);

// Функция для получения данных бота из базы данных
function getTelegramBotData() {
    try {
        $db = new Database();
        $stmt = $db->getConnection()->prepare("SELECT bot_token, bot_name FROM telegram_support_bot ORDER BY id ASC LIMIT 1");
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($result && !empty($result['bot_token'])) {
            // Убираем символ @ из начала bot_name, если он есть
            $bot_name = $result['bot_name'];
            if (strpos($bot_name, '@') === 0) {
                $bot_name = substr($bot_name, 1);
            }

            return [
                'token' => $result['bot_token'],
                'name' => $bot_name
            ];
        } else {
            error_log("No Telegram bot data found in database");
            return null;
        }
    } catch (Exception $e) {
        error_log("Error fetching Telegram bot data: " . $e->getMessage());
        return null;
    }
}

// Функция для проверки Telegram авторизации


// Получаем данные бота
$bot_data = getTelegramBotData();
$bot_token = $bot_data ? $bot_data['token'] : null;
$telegram_bot_username = $bot_data ? $bot_data['name'] : null;

// Обработка данных из Telegram Widget
if (isset($_POST['auth_date'])) {
    // Проверяем наличие токена бота
    if (!$bot_token) {
        $_SESSION['error'] = "Telegram бот не настроен. Обратитесь к администратору.";
    } else {
        $telegram_data = [
            'id' => $_POST['id'],
            'first_name' => $_POST['first_name'] ?? '',
            'last_name' => $_POST['last_name'] ?? '',
            'username' => $_POST['username'] ?? '',
            'photo_url' => $_POST['photo_url'] ?? '',
            'auth_date' => $_POST['auth_date'],
            'hash' => $_POST['hash']
        ];

        // Проверяем подлинность данных Telegram
        if (consumeTelegramAuthorization((new Database())->getConnection(), $telegram_data, $bot_token ?? '')) {
            try {
                $db = new Database();
                $stmt = $db->getConnection()->prepare("SELECT * FROM users WHERE telegram_id = ?");
                $stmt->execute([$telegram_data['id']]);
                $user = $stmt->fetch();

                if ($user) {
                    // Проверяем активность пользователя
                    if ($user['is_active'] == 0) {
                        $_SESSION['error'] = "Ваш аккаунт деактивирован. Обратитесь к администратору.";
                    } else {
                        if (startWebTotp($db->getConnection(),$user)) {
                            header('Location: /login/totp.php',true,303);
                            exit;
                        }
                        accountTotpVerify($db->getConnection(), (int)$user['id'], null);
                        openAccountSession($user);
                        header('Location: /templates/dashboard.php');
                        exit;
                    }
                } else {
                    $_SESSION['error'] = "Пользователь с таким Telegram ID не найден. Сначала зарегистрируйтесь.";
                    header('Location: register.php?telegram_id=' . $telegram_data['id']);
                    exit;
                }
            } catch (Exception $e) {
                $_SESSION['error'] = "Ошибка при проверке Telegram: " . $e->getMessage();
            }
        } else {
            $_SESSION['error'] = "Не удалось проверить подлинность данных Telegram. Попробуйте еще раз.";
        }
    }
}

require_once __DIR__ . '/../includes/web_login_challenge.php';
$captchaRequired = false;
$siteKey = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['auth_date'])) {
    $email = trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : '');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    try {
        $pdo = (new Database())->getConnection();
        limitWebLogin($pdo, $_SERVER['REMOTE_ADDR'] ?? '');
        $user = verifyPasswordAccount($pdo,$email,$password);
        if (startWebTotp($pdo,$user)) {
            header('Location: /login/totp.php',true,303);
            exit;
        }
        $config = loginCaptchaSettings($pdo);
        if ($config['enabled']) {
            $captchaRequired = true;
            $siteKey = $config['site_key'];
            verifyLoginTurnstile($_POST['cf-turnstile-response'] ?? null, $config);
        }
        accountTotpVerify($pdo,(int)$user['id'],null);
        openAccountSession($user);
        header('Location: /templates/dashboard.php',true,303);
        exit;
    } catch (PDOException $error) {
        $_SESSION['login_error'] = 'Сервис входа временно недоступен.';
    } catch (RuntimeException $error) {
        $_SESSION['login_error'] = $error->getMessage();
    }
    $_SESSION['login_email'] = $email;
}
?>

<?php
$authTitle = 'Вход';
require __DIR__ . '/../templates/headers/auth_workspace_head.php';
?>
<main class="auth-main">
    <section class="auth-card" aria-labelledby="auth-title">
        <header class="auth-header">
            <span class="auth-mark" aria-hidden="true"><i class="fas fa-right-to-bracket"></i></span>
            <h1 id="auth-title">Вход в личный кабинет</h1>
        </header>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="notification error" role="alert">
                <i class="fas fa-exclamation-circle" aria-hidden="true"></i>
                <?= htmlspecialchars($_SESSION['error']) ?>
                <?php unset($_SESSION['error']); ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['login_error'])): ?>
            <div class="notification error" role="alert">
                <i class="fas fa-exclamation-circle" aria-hidden="true"></i>
                <?= htmlspecialchars($_SESSION['login_error']) ?>
                <?php unset($_SESSION['login_error']); ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['success'])): ?>
            <div class="notification success" role="status">
                <i class="fas fa-check-circle" aria-hidden="true"></i>
                <?= htmlspecialchars($_SESSION['success']) ?>
                <?php unset($_SESSION['success']); ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['message'])): ?>
            <div class="notification success" role="status">
                <i class="fas fa-check-circle" aria-hidden="true"></i>
                <?= htmlspecialchars($_SESSION['message']) ?>
                <?php unset($_SESSION['message']); ?>
            </div>
        <?php endif; ?>
        <form method="post" id="loginForm" class="auth-form">
            <div class="auth-field">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" required
                       value="<?= htmlspecialchars($_SESSION['login_email'] ?? '') ?>" autocomplete="email">
                <?php unset($_SESSION['login_email']); ?>
            </div>
            <div class="auth-field">
                <label for="password">Пароль</label>
                <div class="auth-password">
                    <input type="password" id="password" name="password" required autocomplete="current-password">
                    <button type="button" id="password-visibility" aria-label="Показать пароль" aria-pressed="false" hidden>
                        <i class="fas fa-eye" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
            <a class="auth-link" href="/login/reset-password.php">Забыли пароль?</a>
            <?php if ($captchaRequired && $siteKey !== ''): ?>
                <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
                <div class="cf-turnstile" data-sitekey="<?= htmlspecialchars($siteKey, ENT_QUOTES) ?>"
                     data-action="panel_login" data-theme="auto" data-size="flexible"></div>
            <?php endif; ?>
            <button type="submit" class="auth-action auth-action-primary">Войти</button>
        </form>

        <div class="auth-social">
            <?php
            require_once __DIR__ . '/../includes/social_oidc.php';
            $telegramLoginAvailable = (bool)$telegram_bot_username;
            $googleLoginAvailable = googleLoginEnabled((new Database())->getConnection());
            require __DIR__ . '/../includes/social_login_icons.php';
            ?>
            <?php if ($telegramLoginAvailable): ?>
                <div id="panelTelegramWidget" class="telegram-widget" hidden>
                    <script async src="https://telegram.org/js/telegram-widget.js?19"
                            data-telegram-login="<?php echo htmlspecialchars($telegram_bot_username); ?>"
                            data-size="large"
                            data-userpic="false"
                            data-radius="12"
                            data-onauth="onTelegramAuth(user)"
                            data-request-access="write"></script>
                </div>
            <?php endif; ?>
        </div>
        <p class="auth-register">Нет аккаунта? <a class="auth-link" href="/login/register.php">Зарегистрироваться</a></p>
    </section>
</main>
<?php require __DIR__ . '/../templates/headers/auth_workspace_footer.php'; ?>
<script>
    (() => {
        const form = document.getElementById('loginForm');
        const submitButton = form.querySelector('button[type="submit"]');
        form.addEventListener('submit', () => {
            submitButton.textContent = 'Вход…';
            submitButton.disabled = true;
        });
        window.addEventListener('pageshow', () => {
            submitButton.textContent = 'Войти';
            submitButton.disabled = false;
        });

        const password = document.getElementById('password');
        const toggle = document.getElementById('password-visibility');
        toggle.hidden = false;
        toggle.addEventListener('click', () => {
            const visible = password.type === 'password';
            password.type = visible ? 'text' : 'password';
            toggle.setAttribute('aria-pressed', String(visible));
            toggle.setAttribute('aria-label', visible ? 'Скрыть пароль' : 'Показать пароль');
            toggle.firstElementChild.classList.toggle('fa-eye', !visible);
            toggle.firstElementChild.classList.toggle('fa-eye-slash', visible);
        });
    })();

        function onTelegramAuth(user) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = '';

            for (const key in user) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = key;
                input.value = user[key];
                form.appendChild(input);
            }

            document.body.appendChild(form);
            form.requestSubmit();
        }
</script>
</body>
</html>
