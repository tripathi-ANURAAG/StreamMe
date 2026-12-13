const root = document.documentElement;
const account = document.querySelector('meta[name="streamme-account"]').content;
try {
    if (account) localStorage.setItem('streamme-account', account);
    else localStorage.removeItem('streamme-account');
} catch {}
document.querySelector('form[action$="/logout"]')?.addEventListener('submit', () => {
    try { localStorage.removeItem('streamme-account'); } catch {}
});
document.addEventListener('submit', event => {
    const message = event.target.dataset.confirm;
    if (message && !window.confirm(message)) event.preventDefault();
});
const navToggle = document.querySelector('#nav-toggle');
const sidebar = document.querySelector('#side-nav');
const narrow = matchMedia('(max-width: 991px)');

function save(key, value) {
    try { localStorage.setItem(key, value); } catch {}
}

function syncMenu() {
    const open = narrow.matches ? root.classList.contains('drawer-open') : !root.classList.contains('collapsed-nav');
    sidebar.inert = !open;
    navToggle.setAttribute('aria-expanded', String(open));
}

function closeMenu() {
    root.classList.remove('drawer-open');
    syncMenu();
}

navToggle.addEventListener('click', () => {
    if (narrow.matches) root.classList.toggle('drawer-open');
    else save('streamme-collapsed', root.classList.toggle('collapsed-nav') ? 'yes' : 'no');
    syncMenu();
});
document.querySelector('#drawer-shade').addEventListener('click', closeMenu);
document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && root.classList.contains('drawer-open')) {
        closeMenu();
        navToggle.focus();
    }
});
narrow.addEventListener('change', closeMenu);
syncMenu();

const theme = document.querySelector('#theme-toggle');
function themeLabel() {
    theme.title = root.dataset.bsTheme === 'dark' ? 'Use light theme' : 'Use dark theme';
    theme.setAttribute('aria-label', theme.title);
}
themeLabel();
theme.addEventListener('click', () => {
    root.dataset.bsTheme = root.dataset.bsTheme === 'dark' ? 'light' : 'dark';
    save('streamme-theme', root.dataset.bsTheme);
    themeLabel();
});

document.querySelectorAll('[data-preview]').forEach(input => {
    const target = document.getElementById(input.dataset.preview);
    const original = [...target.childNodes];
    let source;
    input.addEventListener('change', () => {
        if (source) URL.revokeObjectURL(source);
        target.replaceChildren(...original);
        const file = input.files[0];
        input.setCustomValidity('');
        if (!file) return;
        if (file.size > 5 * 1024 * 1024 || !['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
            input.setCustomValidity('Choose a JPG, PNG or WebP image up to 5 MB.');
            input.reportValidity();
            return;
        }
        source = URL.createObjectURL(file);
        const image = new Image();
        image.src = source;
        image.alt = 'Selected ' + input.name;
        target.replaceChildren(image);
    });
});

const confirmDelete = document.querySelector('#delete-video');
document.querySelectorAll('[data-open]').forEach(button => button.addEventListener('click', () => {
    document.getElementById(button.dataset.open).showModal();
}));
document.querySelectorAll('[data-dismiss]').forEach(button => button.addEventListener('click', () => {
    button.closest('dialog').close();
}));
document.querySelectorAll('[data-delete]').forEach(button => button.addEventListener('click', () => {
    confirmDelete.querySelector('strong').textContent = button.dataset.title;
    confirmDelete.querySelector('form').action = button.dataset.delete;
    confirmDelete.showModal();
}));
confirmDelete?.querySelector('[data-cancel]').addEventListener('click', () => confirmDelete.close());
