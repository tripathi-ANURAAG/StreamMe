(() => {
    const button = document.getElementById('download');
    const status = document.getElementById('download-status');
    const library = document.getElementById('downloads');
    if (!button && !library) return;

    const storageName = 'streamme-downloads';
    const currentAccount = () => localStorage.getItem('streamme-account');
    let db, cache, account;
    const key = id => account + '/' + id;
    const url = (item, part) => '/__streamme_offline__/' + item.key + '/' + part;
    const jsonHeaders = {Accept: 'application/json'};
    const lifetime = 29 * 86400000;

    function openDB() {
        return new Promise((resolve, reject) => {
            const request = indexedDB.open(storageName, 1);
            request.onupgradeneeded = () => {
                const store = request.result.createObjectStore('videos', {keyPath: 'key'});
                store.createIndex('account', 'account');
            };
            request.onsuccess = () => resolve(request.result);
            request.onerror = () => reject(request.error);
        });
    }

    function records(action, write = false) {
        return new Promise((resolve, reject) => {
            const tx = db.transaction('videos', write ? 'readwrite' : 'readonly');
            const req = action(tx.objectStore('videos'));
            tx.oncomplete = () => resolve(req.result);
            tx.onabort = () => reject(tx.error);
        });
    }

    const put = item => records(store => store.put(item), true);
    async function remove(item) {
        await Promise.all([cache.delete(url(item, 'video')), cache.delete(url(item, 'poster'))]);
        await records(store => store.delete(item.key), true);
    }

    async function shellReady() {
        const registration = await navigator.serviceWorker.register('/streamme-sw.js');
        if (registration.active) return;
        const installing = registration.installing || registration.waiting;
        if (installing) {
            await new Promise((resolve, reject) => {
                const check = () => {
                    if (installing.state === 'activated') resolve();
                    if (installing.state === 'redundant') reject(new Error('Offline setup failed. Please retry.'));
                };
                installing.addEventListener('statechange', check);
                check();
            });
        }
        await navigator.serviceWorker.ready;
    }

    function showState(saved, percent) {
        const loading = percent !== undefined;
        const text = loading ? percent + '%' : saved ? 'Downloaded' : 'Download';
        button.querySelector('span').textContent = text;
        button.querySelector('use').setAttribute('href', '/assets/icons.svg#' + (saved ? 'check' : 'download'));
        button.setAttribute('aria-label', text);
        button.setAttribute('aria-pressed', String(saved));
        if (loading) button.setAttribute('aria-busy', 'true');
        else button.removeAttribute('aria-busy');
        button.disabled = loading;
    }

    async function storeVideo(item) {
        const player = document.querySelector('video[data-play]');
        await shellReady();
        const poster = await fetch(player.poster, {cache: 'no-store'});
        if (!poster.ok || !poster.headers.get('content-type')?.startsWith('image/')) {
            throw new Error('Thumbnail unavailable. Please retry.');
        }
        await cache.put(url(item, 'poster'), poster);
        const response = await fetch(player.currentSrc || player.src, {cache: 'no-store'});
        const mime = response.headers.get('content-type');
        const size = Number(response.headers.get('content-length'));
        if (response.status !== 200 || !mime?.startsWith('video/') || !size || !response.body) {
            throw new Error('Video unavailable. Refresh the page and try again.');
        }
        let bytes = 0, percent = -1;
        const meter = new TransformStream({
            transform(chunk, controller) {
                bytes += chunk.byteLength;
                const next = Math.min(99, Math.floor(bytes * 100 / size));
                if (next !== percent) {
                    percent = next;
                    showState(false, next);
                }
                controller.enqueue(chunk);
            },
        });
        // Stream directly into Cache Storage, committing metadata only once all bytes arrive.
        await cache.put(url(item, 'video'), new Response(response.body.pipeThrough(meter), {
            headers: {'Content-Type': mime, 'Content-Length': String(size)},
        }));
        if (bytes !== size || account !== currentAccount()) throw new Error('Download interrupted. Please retry.');
        await put({...item, size, saved: Date.now(), checked: Date.now()});
        showState(false, 100);
    }

    async function watchButton() {
        const {video, title, channel, duration} = button.dataset;
        const item = {key: key(video), account, video, title, channel, duration: Number(duration)};
        const update = async () => {
            const stored = await records(store => store.get(item.key));
            const saved = !!stored && !!await cache.match(url(item, 'video'));
            if (stored && !saved) await remove(item);
            if (saved) await put({...stored, checked: Date.now()});
            showState(saved);
        };
        button.onclick = async () => {
            if (account !== currentAccount()) return location.reload();
            status.textContent = '';
            if (button.getAttribute('aria-pressed') === 'true') {
                if (!confirm('Remove this video from downloads?')) return;
                await remove(item);
                showState(false);
                return;
            }
            showState(false, 0);
            try {
                await storeVideo(item);
                showState(true);
                const link = document.createElement('a');
                link.href = '/downloads';
                link.className = 'back';
                link.textContent = 'View downloads';
                status.replaceChildren(link);
            } catch (error) {
                await remove(item);
                showState(false);
                status.textContent = error.name === 'QuotaExceededError'
                    ? 'Not enough browser storage. Remove a download and retry.'
                    : 'Download failed. Check your connection and available storage, then retry.';
            }
        };
        await update();
        window.addEventListener('pageshow', e => { if (e.persisted) update(); });
    }

    async function sync(items) {
        for (let i = 0; i < items.length; i += 40) {
            const batch = items.slice(i, i + 40);
            const params = new URLSearchParams(batch.map(item => ['ids[]', item.video]));
            const response = await fetch('/downloads/status?' + params, {
                cache: 'no-store', headers: jsonHeaders, signal: AbortSignal.timeout(5000),
            }).catch(() => null);
            if (!response) break;
            if (response.status === 401) {
                localStorage.removeItem('streamme-account');
                return location.reload();
            }
            if (!response.ok) break;
            const data = await response.json();
            if (data.account !== account) return location.reload();
            for (const item of batch) {
                if (!data.available.includes(item.video)) await remove(item);
                else await put({...item, checked: Date.now()});
            }
        }
    }

    async function showLibrary() {
        const panel = document.getElementById('download-player');
        const player = panel.querySelector('video');
        const list = document.getElementById('download-list');
        const getItems = () => records(store => store.index('account').getAll(account));
        let active;
        function stop() {
            if (!active) return;
            player.pause();
            URL.revokeObjectURL(player.src);
            player.removeAttribute('src');
            player.load();
            active = null;
            panel.hidden = true;
        }
        panel.querySelector('button').onclick = stop;
        function count() {
            status.textContent = list.childElementCount ? 'Available offline on this device' : '';
            document.getElementById('no-downloads').hidden = !!list.childElementCount;
        }

        if (navigator.onLine) await sync(await getItems());
        const items = await getItems();
        for (const item of items.sort((a,b) => b.saved - a.saved)) {
            const poster = await cache.match(url(item, 'poster'));
            if (Date.now() - item.checked > lifetime || !poster || !await cache.match(url(item, 'video'))) {
                await remove(item);
                continue;
            }
            const row = document.getElementById('download-row').content.firstElementChild.cloneNode(true);
            const image = row.querySelector('img');
            image.src = URL.createObjectURL(await poster.blob());
            row.querySelector('.poster span').textContent = Math.floor(item.duration / 60) + ':' + String(item.duration % 60).padStart(2, '0');
            row.querySelector('h3').textContent = item.title;
            row.querySelector('.download-channel').textContent = item.channel;
            row.querySelector('.download-size').textContent = item.size >= 1048576
                ? (item.size / 1048576).toFixed(1) + ' MB' : Math.ceil(item.size / 1024) + ' KB';
            row.querySelector('.download-play').onclick = async () => {
                if (currentAccount() !== account) return location.reload();
                const video = await cache.match(url(item, 'video'));
                if (!video) return location.reload();
                stop();
                active = item.key;
                player.src = URL.createObjectURL(await video.blob());
                player.poster = image.src;
                panel.querySelector('h2').textContent = item.title;
                panel.hidden = false;
                panel.scrollIntoView({block: 'center'});
                player.play().catch(() => { status.textContent = 'Press play to start the video.'; });
            };
            const trash = row.querySelector('.danger');
            trash.setAttribute('aria-label', 'Delete ' + item.title + ' from downloads');
            trash.onclick = async () => {
                if (!confirm('Remove this video from downloads?')) return;
                if (active === item.key) stop();
                await remove(item);
                URL.revokeObjectURL(image.src);
                row.remove();
                count();
            };
            list.append(row);
        }
        count();
        window.addEventListener('online', () => location.reload());
        window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });
    }

    async function start() {
        account = currentAccount();
        if (!account) {
            status.textContent = 'Sign in online to access your downloads.';
            return;
        }
        if (!window.isSecureContext || !('serviceWorker' in navigator) || !window.caches || !window.indexedDB) {
            status.textContent = 'Offline downloads require HTTPS or localhost and browser storage.';
            return;
        }
        window.addEventListener('storage', e => {
            if (e.key === 'streamme-account' && e.newValue !== account) location.reload();
        });
        db = await openDB();
        cache = await caches.open(storageName);
        if (button) await watchButton();
        if (library) await showLibrary();
    }
    start().catch(() => { status.textContent = 'Cannot access downloads. Allow browser storage and refresh.'; });
})();
