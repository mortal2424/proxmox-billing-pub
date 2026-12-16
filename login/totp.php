<?php
declare(strict_types=1);
ini_set('session.use_strict_mode','1');
ini_set('session.use_only_cookies','1');
ini_set('session.cookie_httponly','1');
ini_set('session.cookie_secure',(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off') || ($_SERVER['HTTP_X_FORWARDED_PROTO']??'')==='https' ? '1':'0');
ini_set('session.cookie_samesite','Lax');
session_start();
header('Cache-Control: no-store');
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/web_totp.php';
require_once __DIR__.'/../includes/web_login_challenge.php';

$error='';
if (($_SESSION['web_totp']['expires']??0)<=time()) {
    if (isset($_SESSION['web_totp'])) $_SESSION['login_error']='Время подтверждения истекло. Войдите заново.';
    unset($_SESSION['web_totp']);
    header('Location: /login/login.php',true,303);
    exit;
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        $pdo=(new Database())->getConnection();
        limitWebLogin($pdo,$_SERVER['REMOTE_ADDR']??'');
        finishWebTotp($pdo,$_POST['csrf']??null,$_POST['totp']??null);
        header('Location: /templates/dashboard.php',true,303);
        exit;
    } catch (PDOException $e) {
        $error='Проверка входа временно недоступна.';
    } catch (RuntimeException $e) {
        $error=$e->getMessage();
    }
    if (!isset($_SESSION['web_totp'])) {
        $_SESSION['login_error']=$error;
        header('Location: /login/login.php',true,303);
        exit;
    }
}
$authTitle='Подтверждение входа';
require __DIR__.'/../templates/headers/auth_workspace_head.php';
?>
<main class="auth-main">
    <section class="auth-card" aria-labelledby="auth-title">
        <header class="auth-header">
            <span class="auth-mark" aria-hidden="true"><i class="fas fa-shield-halved"></i></span>
            <h1 id="auth-title">Подтверждение входа</h1>
        </header>
        <?php if ($error!==''): ?><div class="notification error" role="alert"><?= htmlspecialchars($error,ENT_QUOTES) ?></div><?php endif ?>
        <form method="post" class="auth-form">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['web_totp']['csrf'],ENT_QUOTES) ?>">
            <div class="auth-field">
                <label for="login-totp">Код Google Authenticator</label>
                <input id="login-totp" name="totp" type="text" inputmode="numeric" autocomplete="one-time-code"
                    pattern="[0-9]{6}" maxlength="6" placeholder="000000" required autofocus
                    style="text-align:center;font-size:1.6rem;letter-spacing:.35em" aria-describedby="code-help">
                <small id="code-help">Введите текущий шестизначный код из приложения.</small>
            </div>
            <button type="submit" class="auth-action auth-action-primary">Подтвердить вход</button>
            <a class="auth-link" href="/login/login.php">Вернуться ко входу</a>
        </form>
    </section>
</main>
<?php require __DIR__.'/../templates/headers/auth_workspace_footer.php'; ?>
</body></html>
