(() => {
    const root = document.querySelector('.mt-admin');
    if (!root) return;

    const messages = JSON.parse(root.dataset.messages);
    const dialog = root.querySelector('[data-palette]');
    const help = root.querySelector('[data-shortcut-help]');
    const query = dialog?.querySelector('input');
    const results = dialog?.querySelector('[data-results]');
    let pending;
    let debounce;
    const search = async () => {
        pending?.abort();
        pending = new AbortController();
        results.textContent = messages.searching;
        try {
            const url = new URL(root.dataset.search, location.href);
            url.searchParams.set('q', query.value);
            const response = await fetch(url, { signal: pending.signal });
            if (!response.ok) throw new Error();
            const items = await response.json();
            results.replaceChildren();
            for (const item of items) {
                const href = new URL(item.url, location.href);
                if (href.origin !== location.origin || !['http:', 'https:'].includes(href.protocol)) continue;
                const link = document.createElement('a');
                link.href = href.href;
                const title = document.createElement('span');
                title.textContent = item.label;
                if (item.badge) {
                    const badge = document.createElement('span');
                    badge.className = 'mt-nav-badge';
                    badge.textContent = item.badge;
                    title.append(' ', badge);
                }
                link.append(title);
                const detail = document.createElement('small');
                detail.textContent = item.detail;
                link.append(detail);
                results.append(link);
            }
            if (!results.childElementCount) results.textContent = messages.noMatches;
        } catch (error) {
            if (error.name !== 'AbortError') results.textContent = messages.searchUnavailable;
        }
    };
    const open = () => {
        if (!dialog || dialog.open || help?.open) return;
        dialog.showModal();
        query.focus();
        search();
    };
    root.querySelector('[data-palette-open]')?.addEventListener('click', open);
    query?.addEventListener('input', () => {
        clearTimeout(debounce);
        debounce = setTimeout(search, 180);
    });
    dialog?.addEventListener('keydown', event => {
        if (!['ArrowUp', 'ArrowDown', 'Enter'].includes(event.key)) return;
        const links = [...results.querySelectorAll('a')];
        if (!links.length) return;
        const index = links.indexOf(document.activeElement);
        if (event.key === 'Enter' && index < 0) {
            event.preventDefault();
            links[0].click();
        } else if (event.key !== 'Enter') {
            event.preventDefault();
            links[Math.max(0, Math.min(links.length - 1, index + (event.key === 'ArrowUp' ? -1 : 1)))].focus();
        }
    });

    const rows = [...root.querySelectorAll('[data-admin-row]')];
    const menus = root.querySelectorAll('[data-admin-row] .mt-row-actions details:has(> summary)');
    const syncMenus = () => {
        for (const menu of menus) {
            menu.open = getComputedStyle(menu.querySelector('summary')).display === 'none';
        }
    };
    const nav = root.querySelector('.mt-tabs');
    const more = nav?.querySelector('details');
    const tabs = more ? [...nav.querySelectorAll(':scope > a')] : [];
    const fitTabs = () => {
        if (!more || !tabs.length) return;
        const menu = more.querySelector('.mt-menu');
        const focused = nav.contains(document.activeElement) ? document.activeElement : null;
        const maxRows = Number(getComputedStyle(nav).getPropertyValue('--mt-tab-rows')) || 1;
        const fits = () => new Set([...nav.children].filter(tab => !tab.hidden)
            .map(tab => tab.offsetTop)).size <= maxRows;

        for (const link of tabs) nav.insertBefore(link, more);
        more.hidden = true;
        nav.removeAttribute('data-compact-badges');
        if (!fits()) nav.setAttribute('data-compact-badges', '');
        if (!fits()) {
            more.hidden = false;
            for (const link of [...tabs].reverse()) {
                if (fits()) break;
                if (!link.matches('[aria-current="page"]')) menu.prepend(link);
            }
        }
        if (nav.hasAttribute('data-compact-badges')) {
            nav.removeAttribute('data-compact-badges');
            if (!fits()) nav.setAttribute('data-compact-badges', '');
        }
        if (more.hidden) more.open = false;
        if (focused) {
            if (more.hidden && more.contains(focused)) {
                (nav.querySelector('[aria-current="page"]') ?? tabs[0]).focus({preventScroll: true});
            } else {
                if (menu.contains(focused)) more.open = true;
                focused.focus({preventScroll: true});
            }
        }
    };
    let tabWidth;
    new ResizeObserver(() => {
        syncMenus();
        if (nav && nav.clientWidth !== tabWidth) {
            tabWidth = nav.clientWidth;
            fitTabs();
        }
    }).observe(root);
    syncMenus();
    root.dataset.enhanced = '';
    fitTabs();
    document.fonts.ready.then(fitTabs);
    const selected = rows.map(row => row.querySelector('input[name="ids[]"]')).filter(Boolean);
    const master = root.querySelector('[data-select-all]');
    const bulk = root.querySelector('.mt-bulk');
    const live = root.querySelector('[data-list-message]');
    const syncSelection = () => {
        if (!bulk) return;
        const count = selected.filter(box => box.checked).length;
        bulk.hidden = count === 0;
        if (master) {
            master.checked = count > 0 && count === selected.length;
            master.indeterminate = count > 0 && count < selected.length;
        }
        const counter = bulk.querySelector('[data-selection-count]');
        if (counter) counter.textContent = messages.selected.replace('%s', String(count));
    };
    const selectVisible = value => {
        for (const box of selected) box.checked = value;
        syncSelection();
    };
    master?.addEventListener('change', () => selectVisible(master.checked));
    root.querySelector('[data-clear-selection]')?.addEventListener('click', () => selectVisible(false));
    for (const box of selected) box.addEventListener('change', syncSelection);

    document.addEventListener('keydown', event => {
        if (event.defaultPrevented) return;
        if (event.ctrlKey && !event.altKey && !event.shiftKey && !event.metaKey && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            open();
            return;
        }
        const row = event.target;
        if (root.dataset.shortcuts !== '1' || !rows.includes(row) || event.altKey || event.ctrlKey || event.metaKey) return;
        const key = event.key.toLowerCase();
        const index = rows.indexOf(row);
        if (key === 'j' || key === 'k') {
            event.preventDefault();
            rows[index + (key === 'j' ? 1 : -1)]?.focus();
        } else if (key === 'x') {
            row.querySelector('input[name="ids[]"]')?.click();
        } else if (key === '?' && help) {
            event.preventDefault();
            help.showModal();
        } else {
            const action = [...row.querySelectorAll('[data-key]')].find(link => link.dataset.key === key);
            if (!action) return;
            event.preventDefault();
            if (action.matches('[aria-disabled]')) {
                if (live) live.textContent = messages.actionUnavailable.replace('%s', () => action.getAttribute('aria-label'));
            } else {
                action.click();
            }
        }
    });

    for (const frame of root.querySelectorAll('.mt-form-frame')) {
        const form = frame.querySelector('form');
        const submit = form?.querySelector('input[type="submit"], button[type="submit"]');
        if (!form || !submit) continue;
        const bar = document.createElement('div');
        bar.className = 'mt-save-bar';
        const status = document.createElement('span');
        status.setAttribute('aria-live', 'polite');
        status.textContent = messages.noChanges;
        const save = document.createElement('button');
        save.type = 'button';
        save.className = 'mt-button mt-primary';
        save.textContent = submit.value || submit.textContent || messages.save;
        save.addEventListener('click', () => submit.click());
        bar.append(status, save);
        frame.append(bar);
        form.addEventListener('input', event => {
            status.textContent = messages.unsavedChanges;
            const error = event.target.parentElement?.querySelector(':scope > .mt-field-error');
            if (error) {
                error.remove();
                event.target.removeAttribute('aria-invalid');
            }
        });
        form.addEventListener('invalid', event => {
            const field = event.target;
            field.setAttribute('aria-invalid', 'true');
            let error = field.parentElement.querySelector(':scope > .mt-field-error');
            if (!error) {
                error = document.createElement('span');
                error.className = 'mt-field-error';
                error.setAttribute('role', 'alert');
                field.after(error);
            }
            error.textContent = field.validationMessage;
        }, true);
    }
})();
