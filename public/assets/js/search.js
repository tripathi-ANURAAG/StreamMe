(() => {
    const form = document.querySelector('form.search');
    const input = form.elements.q;
    const list = document.getElementById('recent-searches');
    const account = document.querySelector('meta[name="streamme-account"]').content;
    const key = 'streamme-search:' + (account || 'guest');
    let terms = [];
    if (form.dataset.sync) terms = JSON.parse(form.dataset.recent);
    else {
        try {
            const local = JSON.parse(localStorage.getItem(key));
            if (Array.isArray(local)) terms = local.filter(t => typeof t === 'string').slice(0, 10);
        } catch {}
    }

    function save(values) {
        terms = values;
        try { localStorage.setItem(key, JSON.stringify(terms)); } catch {}
    }
    save(terms);

    function close() {
        list.hidden = true;
        input.setAttribute('aria-expanded', 'false');
    }

    async function sync(method, q) {
        if (!form.dataset.sync) return;
        const response = await fetch(form.dataset.sync, {
            method, body: JSON.stringify({q}),
            headers: {'Content-Type': 'application/json', Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content},
            keepalive: true, signal: AbortSignal.timeout(3500),
        });
        if (!response.ok) throw new Error('Search history could not be updated.');
        save(await response.json());
    }

    function show(filter = '') {
        list.replaceChildren();
        for (const text of terms.filter(t => t.toLowerCase().includes(filter.toLowerCase()))) {
            const node = document.getElementById('recent-row').content.cloneNode(true);
            node.querySelector('span').textContent = text;
            node.querySelector('.recent-term').onclick = () => {
                input.value = text;
                form.requestSubmit();
            };
            const remove = node.querySelector('.recent-remove');
            remove.setAttribute('aria-label', 'Remove ' + text);
            remove.onclick = async () => {
                remove.disabled = true;
                try {
                    await sync('DELETE', text);
                    save(terms.filter(t => t !== text));
                    input.focus();
                    show(filter);
                } catch {
                    remove.disabled = false;
                    remove.textContent = 'Retry';
                }
            };
            list.append(node);
        }
        list.hidden = !list.childElementCount;
        input.setAttribute('aria-expanded', String(!list.hidden));
    }

    input.onfocus = input.onclick = () => show();
    input.oninput = () => show(input.value.trim());
    document.addEventListener('pointerdown', e => { if (!form.contains(e.target)) close(); });
    form.addEventListener('focusout', e => { if (e.relatedTarget && !form.contains(e.relatedTarget)) close(); });
    form.addEventListener('keydown', e => {
        if (e.key === 'Escape') {
            e.preventDefault();
            input.focus();
            close();
        }
        if (!['ArrowDown', 'ArrowUp'].includes(e.key)) return;
        e.preventDefault();
        if (list.hidden) show();
        const items = [input, ...list.querySelectorAll('.recent-term')];
        const index = items.indexOf(document.activeElement);
        items[(index + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length].focus();
    });
    form.addEventListener('submit', async e => {
        e.preventDefault();
        if (form.hasAttribute('aria-busy')) return;
        const term = input.value.trim().replace(/\s+/g, ' ');
        input.value = term;
        close();
        if (term) {
            form.setAttribute('aria-busy', 'true');
            save([term, ...terms.filter(t => t.toLowerCase() !== term.toLowerCase())].slice(0, 10));
            try { await sync('POST', term); } catch { /* Search still works if history is unavailable. */ }
            form.removeAttribute('aria-busy');
        }
        form.submit();
    });
})();
