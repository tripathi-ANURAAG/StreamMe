(() => {
    if (document.body.hasAttribute('data-signed-out')) {
        try { localStorage.removeItem('streamme-account'); } catch {}
    }

    const login = document.getElementById('sign-in');
    if (login) {
        const modes = document.querySelectorAll('[data-mode]');
        const passwordFields = document.getElementById('password-fields');
        for (const tab of modes) {
            tab.addEventListener('click', event => {
                if (event.ctrlKey || event.metaKey || event.shiftKey) return;
                event.preventDefault();
                const mode = tab.dataset.mode;
                const password = mode === 'password';
                login.elements.mode.value = mode;
                login.action = login.dataset[mode];
                passwordFields.hidden = passwordFields.disabled = !password;
                document.getElementById('otp-help').hidden = password;
                login.querySelector('button').textContent = password ? 'Sign in' : 'Send code';
                modes.forEach(el => el.removeAttribute('aria-current'));
                tab.setAttribute('aria-current', 'page');
                history.replaceState(null, '', tab.href);
            });
        }
    }

    const resend = document.querySelector('[data-cooldown]');
    if (resend) {
        const deadline = Date.now() + Number(resend.dataset.cooldown) * 1000;
        const tick = () => {
            const seconds = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
            resend.disabled = seconds > 0;
            resend.querySelector('span').textContent = seconds ? '(' + seconds + 's)' : '';
            if (seconds) setTimeout(tick, 1000);
        };
        tick();
    }

    const form = document.getElementById('verify-code');
    if (!form) return;
    const group = form.querySelector('.otp-digits');
    const boxes = [...group.querySelectorAll('input')];
    const code = form.elements.code;
    code.type = 'hidden';
    document.getElementById('single-code').hidden = true;
    group.hidden = false;
    const update = () => { code.value = boxes.map(el => el.value).join(''); };
    const distribute = (index, value) => {
        const digits = value.replace(/\D/g, '').slice(0, 6);
        if (digits.length === 6) index = 0;
        for (let i = 0; i < digits.length && i + index < boxes.length; i++) {
            boxes[index + i].value = digits[i];
        }
        update();
        boxes[Math.min(index + digits.length, 5)].focus();
    };
    boxes.forEach((box, i) => {
        box.required = true;
        box.addEventListener('focus', () => box.select());
        box.addEventListener('click', () => box.select());
        box.addEventListener('input', () => {
            const value = box.value;
            box.value = '';
            distribute(i, value);
        });
        box.addEventListener('paste', event => {
            event.preventDefault();
            distribute(i, event.clipboardData.getData('text'));
        });
        box.addEventListener('keydown', event => {
            if (event.key === 'Backspace' && !box.value && i) {
                event.preventDefault();
                boxes[i - 1].value = '';
                boxes[i - 1].focus();
                update();
            }
            if (event.key === 'ArrowLeft' && i) boxes[i - 1].focus();
            if (event.key === 'ArrowRight' && i < 5) boxes[i + 1].focus();
        });
    });
    distribute(0, code.value);
    form.addEventListener('submit', update);
})();
