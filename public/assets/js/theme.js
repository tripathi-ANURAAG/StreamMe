(() => {
    try {
        const root = document.documentElement;
        root.dataset.bsTheme = localStorage.getItem('streamme-theme') || 'light';
        if (localStorage.getItem('streamme-collapsed') === 'yes') root.classList.add('collapsed-nav');
    } catch {}
})();
