// Never put authenticated HTML or session tokens in the offline shell.
const shell = 'streamme-shell-v1';
const assets = ['/assets/mark.svg', '/assets/icons.svg', '/assets/css/bootstrap.min.css',
    '/assets/css/streamme.css', '/assets/js/theme.js', '/assets/js/downloads.js'];

self.addEventListener('install', event => event.waitUntil((async () => {
    const cache = await caches.open(shell);
    const requests = [...assets, '/downloads/offline'].map(url =>
        new Request(url, {credentials: 'omit', cache: 'reload'}));
    await cache.addAll(requests);
    await self.skipWaiting();
})()));

self.addEventListener('activate', event => event.waitUntil((async () => {
    for (const name of await caches.keys()) {
        if (name.startsWith('streamme-shell-') && name !== shell) await caches.delete(name);
    }
    await self.clients.claim();
})()));

self.addEventListener('fetch', event => {
    const {request} = event;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin || request.method !== 'GET') return;
    const downloads = request.mode === 'navigate' && url.pathname === '/downloads';
    if (!downloads && !assets.includes(url.pathname)) return;
    event.respondWith(fetch(request).catch(async () => {
        const cache = await caches.open(shell);
        return await cache.match(downloads ? '/downloads/offline' : url.pathname) || Response.error();
    }));
});
