<?php
if (empty($_SESSION['user']['id']) || !isset($pdo)) { http_response_code(404); exit; }
$escapeKey=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$keyCsrf='<input type="hidden" name="profile_settings_csrf" value="'.$escapeKey($_SESSION['profile_settings_csrf']).'">';
?>
<style>
.key-library {display:grid;gap:16px;min-width:0;color:inherit}
.key-library p {margin:4px 0 10px;font-size:.92rem;line-height:1.5}
.key-library article,.key-editor {padding:16px;border:1px solid var(--workspace-border,#8a9bad55);border-radius:12px;min-width:0}
.key-library article {display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap}
.key-library article>div {min-width:0;overflow-wrap:anywhere}
.key-library code {display:block;margin:5px 0;overflow-wrap:anywhere;white-space:normal;font-size:13px}
.key-library summary {cursor:pointer;color:var(--mint-text,#38806e);font-weight:600}
.key-library label {display:grid;gap:6px;font-size:14px;margin:14px 0}
.key-library input,.key-library textarea {font:inherit;color:inherit;box-sizing:border-box;min-width:0;width:100%;padding:11px;border:1px solid #8497af77;background:transparent;border-radius:8px}
.key-library textarea {font:14px monospace;resize:vertical}
.key-library button {background:#327368;color:white;border:none;border-radius:8px;font:600 14px system-ui;padding:10px 16px;cursor:pointer}
.key-library .key-remove {background:transparent;border:1px solid #d85a5a66;color:#d35353}
</style>
<?php $keyEditFailed=isset($_SESSION['key_feedback']) && !in_array($_SESSION['key_feedback'],['SSH-ключ добавлен.','Ключ удалён из кабинета.'],true); ?>
<div class="key-library">
    <div><h2><i class="fas fa-key" aria-hidden="true"></i> SSH-ключи</h2>
    <p>Для входа в новые Linux ВМ из Cloud-образов. Удаление ключа из кабинета не отзывает доступ на уже созданных серверах.</p></div>
    <?php if (!empty($_SESSION['key_feedback'])): ?><p role="status"><?= $escapeKey($_SESSION['key_feedback']) ?></p><?php unset($_SESSION['key_feedback']); endif; ?>
    <?php if ($sshLibrary===null): ?><p>Хранилище ключей временно недоступно.</p>
    <?php else: ?>
    <details class="key-editor" <?= !$sshLibrary || !empty($keyEditFailed)?'open':'' ?>>
        <summary>＋ Добавить SSH-ключ</summary>
        <form method="post" action="/templates/settings.php#ssh-keys">
            <?= $keyCsrf ?>
            <label>Название<input name="key_name" required maxlength="80" placeholder="Например, рабочий ноутбук"></label>
            <label>Публичный ключ OpenSSH<textarea name="public_key" rows="4" required maxlength="4096" spellcheck="false" autocomplete="off" placeholder="ssh-ed25519 AAAA…"></textarea></label>
            <p>Вставьте одну строку из файла .pub. Поддерживаются Ed25519, RSA и ECDSA. Закрытый ключ остаётся на вашем устройстве.</p>
            <button name="ssh_action" value="add" type="submit">Сохранить ключ</button>
        </form>
    </details>
    <?php foreach ($sshLibrary as $key): ?>
        <article><div><strong><?= $escapeKey($key['name']) ?></strong> · <?= $escapeKey(explode(' ',$key['public_key'])[0]) ?>
            <code><?= $escapeKey($key['fingerprint']) ?></code>
            <details><summary>Публичный ключ</summary><code><?= $escapeKey($key['public_key']) ?></code></details>
        </div>
        <form method="post" action="/templates/settings.php#ssh-keys" onsubmit="return confirm('Удалить ключ из списка? Уже созданные ВМ сохранят доступ.')">
            <?= $keyCsrf ?><input type="hidden" name="key_id" value="<?= (int)$key['id'] ?>">
            <button class="key-remove" name="ssh_action" value="remove" type="submit">Удалить</button>
        </form></article>
    <?php endforeach; endif; ?>
</div>
<script>
document.querySelector('.key-editor textarea')?.addEventListener('input',function(){
    this.setCustomValidity(/PRIVATE KEY/i.test(this.value)?'Это закрытый ключ. Используйте файл .pub.':'');
});
</script>
