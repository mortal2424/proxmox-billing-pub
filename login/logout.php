<?php
session_start();
session_unset();
session_destroy();

$authTitle = 'Выход';
require __DIR__ . '/../templates/headers/auth_workspace_head.php';
?>
<main class="auth-main">
    <section class="auth-card auth-logout" aria-labelledby="auth-title">
        <header class="auth-header">
            <span class="auth-mark" aria-hidden="true"><i class="fas fa-check"></i></span>
            <h1 id="auth-title">Вы вышли из аккаунта</h1>
        </header>
        <div class="auth-logout-actions">
            <a href="/login/login.php" class="auth-action auth-action-primary">Войти снова</a>
            <a href="/" class="auth-action">На главную</a>
        </div>
        <p class="auth-countdown" id="logout-countdown" hidden>
            Переход на главную через <span id="logout-seconds">8</span> с.
            <button type="button" class="auth-link" id="logout-stay">Остаться здесь</button>
        </p>
    </section>
</main>
<?php require __DIR__ . '/../templates/headers/auth_workspace_footer.php'; ?>
<script>
    (() => {
        const countdown = document.getElementById('logout-countdown');
        const seconds = document.getElementById('logout-seconds');
        const stay = document.getElementById('logout-stay');
        countdown.hidden = false;
        let remaining = 8;
        const timer = setInterval(() => {
            remaining--;
            seconds.textContent = String(remaining);
            if (remaining === 0) {
                clearInterval(timer);
                window.location.assign('/');
            }
        }, 1000);
        stay.addEventListener('click', () => {
            clearInterval(timer);
            countdown.hidden = true;
        });
    })();
</script>
</body>
</html>
