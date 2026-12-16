import RFB from '/console/assets/novnc/core/rfb.js';

const status = document.querySelector('#status');
const screen = document.querySelector('#screen');
const cad = document.querySelector('#cad');
const [token, ...fragmentParameters] = location.hash.slice(1).split('&');
const fragment = new URLSearchParams(fragmentParameters.join('&'));
const control = fragment.get('control') || '';
const credentialPanel = document.querySelector('#guest-credentials');
const passwordButton = credentialPanel.querySelector('[data-credential="password"]');
let sendCredential = null;
let passwordTimer;
let manuallyInstalled = false;
const power = document.querySelector('#power');
const powerResult = document.querySelector('#power-result');
if (/^[a-f0-9]{48}$/.test(control)) {
    power.hidden = false;
    power.addEventListener('click', async event => {
        const action = event.target.dataset.action;
        if (!action) return;
        const labels = {start: 'Запустить', shutdown: 'Выключить ОС', reboot: 'Перезагрузить', stop: 'Принудительно остановить'};
        if (action !== 'start' && !confirm(labels[action] + ' машину?')) return;
        const buttons = [...power.querySelectorAll('button')];
        buttons.forEach(button => { button.disabled = true; });
        powerResult.textContent = 'Отправка команды…';
        try {
            const response = await fetch('/console/control.php', {
                method: 'POST', credentials: 'same-origin',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({control, action}),
            });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.error || 'Команда не выполнена');
            powerResult.textContent = result.already_stopped
                ? 'Машина уже остановлена.'
                : 'Команда принята. При отключении откройте консоль повторно из кабинета.';
        } catch (error) {
            powerResult.textContent = error.message;
        } finally {
            buttons.forEach(button => { button.disabled = false; });
        }
    });
}
async function requestCredential(action) {
    const response = await fetch('/api/guest_credentials.php', {
        method: 'POST', credentials: 'same-origin', cache: 'no-store',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({control, action}),
    });
    const data = await response.json().catch(() => null);
    if (!data) throw new Error('Сервис данных гостя временно недоступен');
    if (!response.ok) throw new Error(data.error || 'Данные недоступны');
    return data;
}

async function enableGuestCredentials(send) {
    if (fragment.get('owner') !== '1' || !/^[a-f0-9]{48}$/.test(control)) return;
    sendCredential = send;
    try {
        const availability = await requestCredential('available');
        if (sendCredential !== send) return;
        clearTimeout(passwordTimer);
        passwordButton.hidden = !(availability.password && availability.ttl > 0);
        manuallyInstalled = !availability.applied;
        if (!passwordButton.hidden) {
            passwordTimer = setTimeout(() => { passwordButton.hidden = true; }, availability.ttl * 1000);
        }
        credentialPanel.hidden = false;
    } catch {
        // Guest console stays usable when its credential endpoint is unavailable.
    }
}

document.addEventListener('visibilitychange', () => {
    if (!document.hidden && sendCredential) enableGuestCredentials(sendCredential);
});

credentialPanel.addEventListener('click', async event => {
    const button = event.target.closest('[data-credential]');
    const send = sendCredential;
    if (!button || !send) return;
    const action = button.dataset.credential;
    if (action === 'password') {
        if (passwordButton.hidden) return;
        const note = manuallyInstalled ? 'Панель не устанавливала этот пароль в ОС. Используйте его, если задали его вручную.\n\n' : '';
        if (!confirm(note + 'Убедитесь, что активно поле пароля и выбрана английская раскладка. Ввести пароль и нажать Enter?')) return;
    }
    button.disabled = true;
    try {
        const {value, ttl} = await requestCredential(action);
        if (action === 'password' && (!ttl || passwordButton.hidden)) {
            throw new Error('Срок доступа к паролю истёк.');
        }
        if (sendCredential !== send) return;
        if (typeof value !== 'string' || !/^[ -~]{1,128}$/.test(value)) {
            throw new Error('Автоввод недоступен для этих символов. Используйте карточку гостя.');
        }
        send(value);
        powerResult.textContent = 'Данные введены, Enter отправлен.';
    } catch (error) {
        powerResult.textContent = error.message;
        if (action === 'password') passwordButton.hidden = true;
    } finally {
        button.disabled = false;
    }
});

// QEMU receives physical US keyboard events, even without a guest clipboard agent.
const keyPairs = [
    ['1234567890','!@#$%^&*()',Array.from('1234567890', n => 'Digit'+n)],
    ["-=[]\\;',./` ", '_+{}|:"<>?~ ', ['Minus','Equal','BracketLeft','BracketRight','Backslash','Semicolon','Quote','Comma','Period','Slash','Backquote','Space']]
];
function typeCharacter(rfb, ch) {
    if (ch === '\n') return rfb.sendKey(0xff0d, 'Enter');
    let code = 'Key' + ch.toUpperCase();
    let shift = /[A-Z]/.test(ch);
    for (const [normal, upper, codes] of keyPairs) {
        const index = normal.indexOf(ch);
        if (index < 0 && !upper.includes(ch)) continue;
        shift = index < 0;
        code = codes[shift ? upper.indexOf(ch) : index];
        break;
    }
    if (shift) rfb.sendKey(0xffe1, 'ShiftLeft', true);
    try { rfb.sendKey(ch.charCodeAt(0), code); }
    finally { if (shift) rfb.sendKey(0xffe1, 'ShiftLeft', false); }
}

function typeGuestCredential(rfb, value) {
    for (const ch of value) typeCharacter(rfb, ch);
    typeCharacter(rfb, '\n');
    rfb.focus();
}

const paste = document.querySelector('#paste-text');
const copy = document.querySelector('#copy-text');
const box = document.querySelector('#clipboard-box');
const field = document.querySelector('#clipboard-input');
const submit = document.querySelector('#clipboard-send');
const note = document.querySelector('#clipboard-note');
let clipboardGuest;
let generation = 0;
let received = '';
function connectClipboard(guest) {
    clipboardGuest = guest;
    paste.hidden = false;
    if (guest.getSelection) {
        guest.onSelectionChange(() => { copy.hidden = !guest.hasSelection(); });
    } else {
        guest.addEventListener('clipboard', event => {
            received = event.detail.text || '';
            copy.hidden = !received;
        });
    }
}
function showClipboard(readOnly) {
    const guest = clipboardGuest;
    if (!guest) return;
    field.readOnly = readOnly;
    field.value = readOnly ? (guest.getSelection ? guest.getSelection() : received) : '';
    document.querySelector('#clipboard-title').textContent = readOnly ? 'Копировать из консоли' : 'Вставить текст';
    document.querySelector('#clipboard-help').textContent = readOnly
        ? 'Проверьте текст и нажмите «Копировать» или Ctrl+C.'
        : 'Вставьте текст в поле. В конце Enter не отправляется. ' +
          (guest.getSelection ? '' : 'В гостевой ОС выберите английскую раскладку США и отключите Caps Lock.');
    note.textContent = '';
    submit.textContent = readOnly ? 'Копировать' : 'Вставить';
    submit.disabled = false;
    box.showModal();
    field.focus();
    if (readOnly) field.select();
}
paste.onclick = () => showClipboard(false);
copy.onclick = () => showClipboard(true);
document.querySelector('#clipboard-close').onclick = () => box.close();
box.onclose = () => {
    generation++;
    field.value = '';
    clipboardGuest?.focus();
};
submit.onclick = async () => {
    const guest = clipboardGuest;
    if (!guest || submit.disabled) return;
    if (field.readOnly) {
        try {
            await navigator.clipboard.writeText(field.value);
            powerResult.textContent = 'Скопировано.';
            box.close();
        } catch {
            field.select();
            note.textContent = 'Нажмите Ctrl+C или ⌘C для копирования.';
        }
        return;
    }
    const text = field.value.replace(/\r\n?/g,'\n').replace(/\n+$/,'');
    const terminal = !!guest.getSelection;
    if (!text || text.length > 4096) {
        note.textContent = 'Введите от 1 до 4096 символов.';
        return;
    }
    if ((terminal ? /[\x00-\x09\x0b-\x1f\x7f-\x9f]/ : /[^ -~\n]/).test(text)) {
        note.textContent = terminal ? 'Удалите табуляцию и управляющие символы.' : 'QEMU поддерживает латиницу, цифры и знаки клавиатуры США. Удалите табуляцию и другие символы.';
        return;
    }
    if (text.includes('\n') && !confirm('Переносы строк могут выполнить команды в гостевой ОС. Вставить несколько строк?')) return;
    const current = ++generation;
    submit.disabled = true;
    field.value = '';
    try {
        if (terminal) guest.paste(text);
        else {
            for (let i = 0; i < text.length; i++) {
                if (current !== generation || !box.open || guest !== clipboardGuest) return;
                typeCharacter(guest, text[i]);
                if (i % 4 === 3) {
                    note.textContent = 'Ввод… ' + (i+1) + ' / ' + text.length;
                    await new Promise(resolve => setTimeout(resolve, 80));
                }
            }
        }
        if (current !== generation || !box.open) return;
        powerResult.textContent = 'Текст передан. Нажмите Enter при необходимости.';
        box.close();
    } catch {
        note.textContent = 'Ввод прерван. Проверьте текст в консоли.';
        submit.disabled = false;
    }
};
history.replaceState(null, '', location.pathname);

function disconnected() {
    clipboardGuest = null;
    received = '';
    paste.hidden = copy.hidden = true;
    box.close();
    cad.hidden = true;
    credentialPanel.hidden = true;
    clearTimeout(passwordTimer);
    passwordButton.hidden = true;
    sendCredential = null;
    status.textContent = 'Консоль отключена. Откройте её снова из биллинга.';
}

if (!/^[a-f0-9]{64}$/.test(token)) {
    disconnected();
} else {
    // Load the terminal before opening the socket, so initial frames are not lost.
    try {
        for (const path of ['xterm/lib/xterm.js', 'fit/lib/addon-fit.js']) {
            await new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.src = '/console/assets/' + path;
                script.onload = resolve;
                script.onerror = reject;
                document.head.append(script);
            });
        }
        const endpoint = document.querySelector('meta[name="console-socket"]')?.content;
        const socket = new WebSocket(endpoint || ('wss://' + location.host + '/console/socket'));
        socket.binaryType = 'arraybuffer';
        socket.addEventListener('open', () => socket.send(token));
        socket.addEventListener('close', disconnected);
        socket.addEventListener('message', event => {
            try {
                const setup = JSON.parse(event.data);
                if (setup.type === 'qemu') {
                    const rfb = new RFB(screen, socket, {credentials: {password: setup.password}});
                    rfb.scaleViewport = true;
                    rfb.addEventListener('connect', () => {
                        status.textContent = 'Консоль QEMU';
                        cad.hidden = false;
                        connectClipboard(rfb);
                        enableGuestCredentials(value => typeGuestCredential(rfb, value));
                    });
                    cad.addEventListener('click', () => rfb.sendCtrlAltDel());
                    rfb.addEventListener('disconnect', disconnected);
                } else if (setup.type === 'lxc') {
                    openTerminal(socket);
                } else {
                    socket.close();
                }
            } catch {
                socket.close();
            }
        }, {once: true});
    } catch {
        disconnected();
    }
}

function openTerminal(socket) {
    const terminal = new window.Terminal({cursorBlink: true});
    const fit = new window.FitAddon.FitAddon();
    terminal.loadAddon(fit);
    terminal.open(screen);
    const send = data => {
        if (socket.readyState === WebSocket.OPEN) socket.send(data);
    };
    const encoder = new TextEncoder();
    const enterText = data => send('0:' + encoder.encode(data).length + ':' + data);
    terminal.onData(enterText);
    terminal.onResize(({cols, rows}) => send('1:' + cols + ':' + rows + ':'));
    socket.addEventListener('message', event => {
        terminal.write(typeof event.data === 'string' ? event.data : new Uint8Array(event.data));
    });
    fit.fit();
    send('1:' + terminal.cols + ':' + terminal.rows + ':');
    terminal.focus();
    connectClipboard(terminal);
    status.textContent = 'Консоль LXC';
    enableGuestCredentials(value => {
        enterText(value + '\r');
        terminal.focus();
    });
    const observer = new ResizeObserver(() => fit.fit());
    observer.observe(screen);
    const timer = setInterval(() => send('2'), 30000);
    socket.addEventListener('close', () => {
        observer.disconnect();
        clearInterval(timer);
    }, {once: true});
}
