(() => {
    const page = document.querySelector('[data-telegram-page]');
    if (!page) return;
    const endpoint = page.dataset.endpoint;
    const feedback = document.getElementById('tg-feedback');
    function notify(message, error = false) {
        feedback.textContent = message;
        feedback.classList.toggle('error',error);
        feedback.hidden = false;
    }
    for (const form of page.querySelectorAll('[data-tg-confirm]')) {
        form.addEventListener('submit', event => { if (!confirm(form.dataset.tgConfirm)) event.preventDefault(); });
    }
    const log = document.getElementById('tg-messages');
    if (!log || page.dataset.connected !== 'true') return;
    const sync = document.getElementById('tg-sync');
    const input = document.getElementById('tg-message');
    const form = document.getElementById('tg-message-form');
    const commands = [...page.querySelectorAll('[data-tg-command]')];
    const seen = new Set([...log.querySelectorAll('[data-message-id]')].map(element => Number(element.dataset.messageId)));
    let cursor = Math.max(0,...seen);
    let polling = false;
    let sending = false;
    let stopped = false;
    log.scrollTop = log.scrollHeight;
    input.addEventListener('input', () => { document.getElementById('tg-character-count').textContent = input.value.length; });
    input.addEventListener('keydown', event => {
        if ((event.ctrlKey || event.metaKey) && event.key === 'Enter') { event.preventDefault(); form.requestSubmit(form.querySelector('[name="send_message"]')); }
    });
    form.addEventListener('submit', event => {
        if (!input.value.trim()) { event.preventDefault(); input.focus(); return; }
        // Keep the submitter's name in the POST while preventing repeated submissions.
        if (form.dataset.sending) { event.preventDefault(); return; }
        form.dataset.sending = 'true';
        const button = form.querySelector('[name="send_message"]');
        button.setAttribute('aria-busy','true');
        button.textContent = 'Отправляем…';
    });
    function append(message) {
        const id = Number(message.id);
        if (!Number.isSafeInteger(id) || id <= 0 || seen.has(id)) return;
        const atBottom = log.scrollHeight-log.scrollTop-log.clientHeight < 80;
        seen.add(id); cursor = Math.max(cursor,id);
        document.getElementById('tg-empty')?.remove();
        const item = document.createElement('article');
        item.className = 'tg-message ' + (message.message_type === 'user' ? 'from-user' : 'from-bot');
        item.dataset.messageId = id;
        const header = document.createElement('header');
        const sender = document.createElement('strong');
        sender.textContent = message.message_type === 'user' ? 'Вы' : 'Бот';
        const time = document.createElement('time');
        const date = new Date(String(message.created_at).replace(' ','T'));
        time.textContent = Number.isNaN(date.getTime()) ? '' : date.toLocaleString('ru-RU',{day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'});
        const text = document.createElement('p'); text.textContent = String(message.message_text ?? '');
        header.append(sender,time); item.append(header,text); log.append(item);
        if (message.message_type === 'bot') {
            const count = page.querySelector('[data-tg-unread]');
            count.textContent = (Number(count.textContent)||0)+1;
        }
        while (log.querySelectorAll('[data-message-id]').length > 50) log.querySelector('[data-message-id]').remove();
        if (atBottom) log.scrollTop = log.scrollHeight;
    }
    async function poll() {
        if (stopped || polling || document.hidden) return;
        polling = true;
        try {
            const response = await fetch(endpoint+'?check_updates=1&ajax=1&after_id='+cursor,{headers:{Accept:'application/json'},signal:AbortSignal.timeout(15000)});
            if (!response.ok) throw new Error('unavailable');
            const data = await response.json();
            if (!data.success || !Array.isArray(data.new_messages)) throw new Error('unavailable');
            data.new_messages.forEach(append);
            sync.textContent = 'Обновлено в '+new Date().toLocaleTimeString('ru-RU',{hour:'2-digit',minute:'2-digit'})+' · автоматически';
        } catch {
            sync.textContent = 'Не удалось обновить переписку. Повторим автоматически.';
        } finally { polling = false; }
    }
    for (const button of commands) button.addEventListener('click', async () => {
        if (sending) return;
        sending = true;
        const disabled = commands.map(command => command.disabled);
        commands.forEach(command => { command.disabled = true; });
        button.setAttribute('aria-busy','true');
        try {
            const response = await fetch(endpoint,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded',Accept:'application/json'},body:new URLSearchParams({quick_command:button.dataset.tgCommand,ajax:'1',telegram_csrf:page.dataset.csrf}),signal:AbortSignal.timeout(30000)});
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error(data.error || 'Команда недоступна. Повторите позже.');
            notify('Команда отправлена. Ответ появится в переписке и в Telegram.');
            await poll();
        } catch (error) { notify(error.name === 'TimeoutError' ? 'Ответ задерживается. Проверьте переписку перед повторной отправкой.' : (error.message === 'Failed to fetch' ? 'Нет связи с сервером. Проверьте подключение.' : error.message),true); }
        finally { commands.forEach((command,index) => { command.disabled = disabled[index]; }); button.removeAttribute('aria-busy'); sending = false; }
    });
    const timer = setInterval(poll,5000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
    window.addEventListener('pagehide', () => { stopped = true; clearInterval(timer); });
    poll();
})();
