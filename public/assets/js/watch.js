(() => {
    const player = document.querySelector('[data-play]');
    const actions = document.querySelector('.watch-actions');
    const status = document.querySelector('#watch-status');
    const autoplay = document.getElementById('autoplay');
    const token = document.querySelector('meta[name=csrf-token]').content;
    const count = value => Number(value).toLocaleString();
    const loginRequired = () => {
        if (!actions.dataset.login) return false;
        location.assign(actions.dataset.login);
        return true;
    };

    async function send(url, method, data = {}) {
        const response = await fetch(url, {
            method, headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token},
            body: JSON.stringify(data),
        });
        if (response.status === 204) return response.headers.get('X-Video-Views');
        const result = await response.json().catch(() => ({}));
        if (!response.ok) {
            if ([401,419].includes(response.status)) throw new Error('Session expired. Refresh and log in again.');
            throw new Error(result.message || 'Unable to save. Try again.');
        }
        return result;
    }

    if (player) {
        let recorded = false;
        let started = null;
        let pending = 0;
        function track(stop = false) {
            if (started === null) return;
            const now = performance.now();
            pending += (now - started) / 1000;
            started = stop ? null : now;
            if (!recorded || pending < (stop ? 1 : 10)) return;
            const seconds = Math.min(30, Math.floor(pending));
            pending -= seconds;
            fetch(player.dataset.progress, {
                method: 'POST', keepalive: true,
                headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token},
                body: JSON.stringify({ seconds, position: Math.floor(player.currentTime) }),
            }).catch(() => {});
        }
        player.addEventListener('playing', () => { started ??= performance.now(); });
        player.addEventListener('timeupdate', () => track());
        for (const event of ['pause', 'waiting', 'seeking', 'ended']) player.addEventListener(event, () => track(true));
        window.addEventListener('pagehide', () => track(true));
        player.addEventListener('playing', async () => {
            try {
                const views = await send(player.dataset.play, 'POST');
                recorded = true;
                if (views !== null) {
                    document.getElementById('views').textContent = count(views);
                    document.getElementById('view-label').textContent = Number(views) === 1 ? 'view' : 'views';
                }
            } catch {
                status.textContent = 'Playback started, but the view could not be recorded.';
            }
        }, { once: true });
        player.addEventListener('error', () => {
            status.textContent = 'Unable to play this video. Try reloading the page.';
        });

        try { autoplay.checked = localStorage.getItem('streamme-autoplay') === 'yes'; } catch {}
        async function start() {
            try {
                await player.play();
            } catch {
                status.textContent = 'Press play to start the video.';
            }
        }
        if (autoplay.checked && !location.hash) start();
        autoplay.onchange = () => {
            try { localStorage.setItem('streamme-autoplay', autoplay.checked ? 'yes' : 'no'); } catch {}
            if (autoplay.checked && player.paused) start();
        };
        player.addEventListener('ended', () => {
            const next = document.querySelector('.suggestion');
            if (autoplay.checked && next) location.assign(next.href);
        });
    }

    const votes = [...actions.querySelectorAll('[data-vote]')];
    for (const button of votes) {
        button.onclick = async () => {
            if (loginRequired()) return;
            votes.forEach(item => item.disabled = true);
            const active = button.getAttribute('aria-pressed') === 'true';
            try {
                const result = await send(actions.dataset.reaction, active ? 'DELETE' : 'PUT', {
                    is_like: button.dataset.vote === 'like',
                });
                votes.forEach(item => {
                    const like = item.dataset.vote === 'like';
                    item.setAttribute('aria-pressed', String(result.reaction === like));
                    item.querySelector('span').textContent = count(like ? result.likes : result.dislikes);
                });
                status.textContent = '';
            } catch (error) {
                status.textContent = error.message;
            } finally {
                votes.forEach(item => item.disabled = false);
            }
        };
    }

    const subscription = document.querySelector('#subscription form');
    subscription?.addEventListener('submit', async event => {
        event.preventDefault();
        const button = subscription.querySelector('button');
        const method = subscription.elements._method;
        button.disabled = true;
        try {
            const result = await send(subscription.action, method.value);
            method.value = result.subscribed ? 'DELETE' : 'PUT';
            button.textContent = result.subscribed ? 'Unsubscribe' : 'Subscribe';
            button.classList.toggle('btn-danger', !result.subscribed);
            button.classList.toggle('soft', result.subscribed);
            document.getElementById('subscriber-count').textContent = count(result.count) +
                (result.count === 1 ? ' subscriber' : ' subscribers');
            status.textContent = '';
        } catch (error) {
            status.textContent = error.message;
        } finally {
            button.disabled = false;
        }
    });

    document.getElementById('share').onclick = async event => {
        const url = event.currentTarget.dataset.link;
        const field = document.getElementById('share-link');
        try {
            await navigator.clipboard.writeText(url);
            status.textContent = 'Link copied.';
            field.hidden = true;
        } catch {
            field.hidden = false;
            field.select();
            status.textContent = document.execCommand('copy') ? 'Link copied.' : 'Copy the selected link.';
        }
    };

    const dialog = document.getElementById('playlist-picker');
    document.getElementById('save').onclick = () => {
        if (!loginRequired()) dialog.showModal();
    };
    if (!dialog) return;

    const options = dialog.querySelector('.playlist-options');
    const form = dialog.querySelector('form');
    const notice = dialog.querySelector('#playlist-status');
    dialog.querySelector('[data-close]').onclick = () => dialog.close();
    options.onchange = async event => {
        const input = event.target;
        input.disabled = true;
        try {
            await send(form.action, 'POST', { playlist_id: input.value, saved: input.checked });
            notice.textContent = input.checked ? 'Video saved.' : 'Video removed.';
        } catch (error) {
            input.checked = !input.checked;
            notice.textContent = error.message;
        } finally {
            input.disabled = false;
        }
    };
    form.onsubmit = async event => {
        event.preventDefault();
        const button = form.querySelector('button');
        button.disabled = true;
        try {
            const result = await send(form.action, 'POST', {
                title: form.elements.title.value, visibility: form.elements.visibility.value, saved: true,
            });
            const item = document.createElement('label');
            const input = document.createElement('input');
            input.type = 'checkbox';
            input.value = result.id;
            input.checked = true;
            item.append(input, document.createTextNode(' ' + result.title));
            options.prepend(item);
            options.scrollTop = 0;
            form.reset();
            notice.textContent = 'Playlist created and video saved.';
        } catch (error) {
            notice.textContent = error.message;
        } finally {
            button.disabled = false;
        }
    };
})();
