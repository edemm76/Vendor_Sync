const ringgit = value => 'RM ' + value.toLocaleString('en-MY',{minimumFractionDigits:2,maximumFractionDigits:2});
(() => {
    'use strict';
    const paths = {
        logout: '<path d="M9 4H4v16h5M13 8l4 4-4 4M8 12h13"/>',
        boxes: '<path d="m12 2 5 3v6l-5 3-5-3V5zM7 5l5 3 5-3M12 8v6M7 10l-5 3v6l5 3 5-3v-5M2 13l5 3 5-3M7 16v6M17 10l5 3v6l-5 3-5-3M12 13l5 3 5-3M17 16v6"/>',
        dashboard: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        box: '<path d="m12 3 9 5v9l-9 5-9-5V8zM3 8l9 5 9-5M12 13v9M7 5.8l9 5"/>',
        stock: '<path d="m3 9 9-6 9 6v12H3zM7 21V11h10v10M7 15h10M7 18h10"/>',
        truck: '<path d="M2 5h12v13H2zM14 10h4l4 5v3h-8"/><circle cx="6" cy="18" r="2"/><circle cx="18" cy="18" r="2"/>',
        clipboard: '<rect x="5" y="4" width="14" height="18" rx="2"/><rect x="9" y="2" width="6" height="4" rx="1"/><path d="M9 11h6M9 15h6M9 19h4"/>',
        sparkles: '<path d="m12 3 2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5zM20 2v4M18 4h4"/>',
        search: '<circle cx="10.5" cy="10.5" r="7.5"/><path d="m16 16 5 5"/>',
        moon: '<path d="M21 13a9 9 0 0 1-10-10 9 9 0 1 0 10 10z"/>',
        sun: '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.5 1.5M17.5 17.5 1.5 1.5M5 19l1.5-1.5M17.5 6.5 1.5-1.5"/>',
        check: '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
        alert: '<path d="m10.3 4-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.7-3l-8-14a2 2 0 0 0-3.4 0zM12 9v4M12 17h.01"/>',
        'box-off': '<path d="m12 3 9 5v5M3 8l9 5 9-5M12 13v9l-9-5V8l9-5M7 5.8l9 5M17 17l5 5M22 17l-5 5"/>',
        chevron: '<path d="m6 9 6 6 6-6"/>',
        adjust: '<path d="M4 6h4M12 6h8M8 3v6M4 12h10M18 12h2M14 9v6M4 18h3M11 18h9M7 15v6"/>',
        menu: '<path d="M3 6h18M3 12h18M3 18h18"/>',
        close: '<path d="m6 6 12 12M6 18 12-12"/>'
    };
    const icon = name => '<svg viewBox="0 0 24 24" aria-hidden="true">' + (paths[name] || paths.box) + '</svg>';
    document.querySelectorAll('[data-icon]').forEach(el => { el.innerHTML = icon(el.dataset.icon); });

    const themeButton = document.getElementById('theme-toggle');
    function setTheme(dark) {
        document.documentElement.dataset.theme = dark ? 'dark' : 'light';
        themeButton?.setAttribute('aria-pressed', String(dark));
        themeButton?.setAttribute('aria-label', dark ? 'Switch to light theme' : 'Switch to dark theme');
        if (themeButton) themeButton.innerHTML = icon(dark ? 'sun' : 'moon');
    }
    try { setTheme(localStorage.getItem('vendorsync-theme') === 'dark'); } catch { setTheme(false); }
    themeButton?.addEventListener('click', () => {
        const dark = document.documentElement.dataset.theme !== 'dark'; setTheme(dark);
        try { localStorage.setItem('vendorsync-theme', dark ? 'dark' : 'light'); } catch {}
    });
    const menu = document.getElementById('menu-toggle');
    const sidebar = document.getElementById('sidebar');
    function closeMenu() { sidebar?.classList.remove('is-open'); menu?.setAttribute('aria-expanded', 'false'); }
    menu?.addEventListener('click', () => { const open = sidebar.classList.toggle('is-open'); menu.setAttribute('aria-expanded', String(open)); });
    document.addEventListener('keydown', event => { if (event.key === 'Escape') closeMenu(); });
    document.addEventListener('click', event => { if (!event.target.closest('#sidebar, #menu-toggle')) closeMenu(); });
    // In-page confirm instead of window.confirm(), which some embedded browsers silently block.
    const confirmDialog = document.createElement('dialog');
    confirmDialog.setAttribute('aria-labelledby', 'confirm-message');
    confirmDialog.innerHTML = '<p id="confirm-message" style="margin:0"></p><form method="dialog" class="dialog-actions"><button class="button" value="cancel">Cancel</button><button class="button primary" value="ok">Confirm</button></form>';
    document.body.append(confirmDialog);
    let confirmedForm = null;
    document.querySelectorAll('form[data-confirm]').forEach(form => form.addEventListener('submit', event => {
        if (confirmedForm === form) { confirmedForm = null; return; }
        event.preventDefault();
        const submitter = event.submitter;
        confirmDialog.querySelector('#confirm-message').textContent = form.dataset.confirm;
        confirmDialog.returnValue = '';
        confirmDialog.onclose = () => {
            if (confirmDialog.returnValue !== 'ok') return;
            confirmedForm = form;
            form.requestSubmit(submitter);
        };
        confirmDialog.showModal();
        confirmDialog.querySelector('[value=ok]').focus();
    }));
    const orderForm = document.getElementById('order-form');
    if (orderForm) {
        const supplier = document.getElementById('supplier_id');
        const items = document.getElementById('order-items');
        let nextIndex = Math.max(-1,...Array.from(items.querySelectorAll('.order-product')).map(s => Number(s.name.match(/items\[(\d+)\]/)?.[1] || 0))) + 1;
        function filterProducts(row, fillDefaults = false) {
            const select = row.querySelector('.order-product');
            Array.from(select.options).forEach(option => {
                if (!option.value) return;
                const terms = JSON.parse(option.dataset.terms || '{}');
                option.disabled = !terms[supplier.value]; option.hidden = option.disabled;
            });
            if (select.selectedOptions[0]?.disabled) select.value = '';
            const option = select.selectedOptions[0];
            const terms = JSON.parse(option?.dataset.terms || '{}')[supplier.value];
            const quantity = row.querySelector('.order-quantity');
            quantity.min = terms?.minimum || 1;
            row.querySelector('.order-unit').textContent = option?.dataset.unit || '';
            if (fillDefaults && terms) quantity.value = Math.max(Number(quantity.value),Number(terms.minimum));
            updateTotals();
        }
        // Prices are the manager's product prices; shown here, never sent by the form.
        function updateTotals() {
            let sum = 0;
            items.querySelectorAll('[data-order-row]').forEach(row => {
                const option = row.querySelector('.order-product').selectedOptions[0];
                const price = option?.value ? Number(option.dataset.price) : null;
                const line = price === null ? 0 : price * Number(row.querySelector('.order-quantity').value || 0);
                row.querySelector('.order-price').textContent = price === null ? '—' : ringgit(price);
                row.querySelector('.order-line-total').textContent = price === null ? '—' : ringgit(line);
                sum += line;
            });
            document.getElementById('order-grand-total').textContent = ringgit(sum);
        }
        items.addEventListener('input', updateTotals);
        items.querySelectorAll('[data-order-row]').forEach(row => filterProducts(row));
        supplier.addEventListener('change', () => items.querySelectorAll('[data-order-row]').forEach(row => filterProducts(row,true)));
        items.addEventListener('change', event => { if (event.target.matches('.order-product')) filterProducts(event.target.closest('tr'),true); });
        document.getElementById('add-order-item').addEventListener('click', () => {
            if (items.children.length >= 100) return;
            const html = document.getElementById('order-item-template').innerHTML.replaceAll('__INDEX__',String(nextIndex++));
            items.insertAdjacentHTML('beforeend',html); filterProducts(items.lastElementChild); items.lastElementChild.querySelector('select').focus();
        });
        items.addEventListener('click', event => {
            if (event.target.closest('.remove-order-item') && items.children.length > 1) { event.target.closest('tr').remove(); updateTotals(); }
        });
    }
})();

document.querySelectorAll('[data-auto-submit]').forEach(select => select.addEventListener('change', () => select.form.requestSubmit()));
document.addEventListener('click', event => { document.querySelectorAll('.catalog-menu[open]').forEach(menu => { if (!menu.contains(event.target)) menu.open = false; }); });
document.addEventListener('keydown', event => { if (event.key === 'Escape') document.querySelectorAll('.catalog-menu[open]').forEach(menu => { menu.open = false; menu.querySelector('summary').focus(); }); });

document.querySelectorAll('[data-order-dialog]').forEach(button => button.addEventListener('click', () => { document.querySelectorAll('.catalog-menu[open]').forEach(menu => menu.open = false); document.getElementById(button.dataset.orderDialog).showModal(); }));
document.querySelectorAll('[data-close-dialog]').forEach(button => button.addEventListener('click', () => button.closest('dialog').close()));

(() => {
 const form=document.getElementById('simple-create-order'); if(!form) return;
 const supplier=document.getElementById('create-supplier'), product=document.getElementById('create-product'), qty=document.getElementById('create-quantity'), unit=document.getElementById('create-unit'), price=document.getElementById('create-price'), total=document.getElementById('create-total'), help=document.getElementById('create-product-help');
 const recalc=()=>{const option=product.selectedOptions[0]; const each=option?.value ? Number(option.dataset.price) : null; price.textContent=each===null ? '—' : ringgit(each)+(option.dataset.unit ? ' / '+option.dataset.unit : ''); total.textContent=ringgit((each||0)*Number(qty.value||0));};
 const terms=()=>JSON.parse(product.selectedOptions[0]?.dataset.terms || '{}')[supplier.value];
 const selectProduct=()=>{const term=terms(); qty.min=term?.minimum || 1; unit.textContent=product.selectedOptions[0]?.dataset.unit ? '('+product.selectedOptions[0].dataset.unit+')' : ''; if(term) qty.value=Math.max(Number(qty.value),Number(term.minimum)); recalc();};
 const filter=()=>{let count=0; Array.from(product.options).forEach(option=>{if(!option.value)return;const allowed=Boolean(JSON.parse(option.dataset.terms||'{}')[supplier.value]);option.hidden=!allowed;option.disabled=!allowed;if(allowed)count++;});if(product.selectedOptions[0]?.disabled)product.value='';help.textContent=!supplier.value?'Select a supplier to see its products.':count?'Only products linked to this supplier are shown.':'No linked products. Add a supplier link on the product page first.';};
 supplier.addEventListener('change',()=>{filter();selectProduct();});product.addEventListener('change',selectProduct);qty.addEventListener('input',recalc);filter();selectProduct();
 const dialog=form.closest('dialog');if(dialog.hasAttribute('data-reopen'))dialog.showModal();
})();


// Shared Add/Edit popup. Links still work as normal pages without JavaScript.
(() => {
    const dialog = document.getElementById('module-form-dialog');
    if (!dialog) return;
    const content = document.getElementById('module-form-content');
    const heading = document.getElementById('module-form-title');
    let controller;
    let loading = false;
    let saving = false;
    function isFormLink(anchor) {
        const url = new URL(anchor.href, location.href);
        return url.origin === location.origin && /\/(products|suppliers|stocks)\/(create|\d+\/edit)\/?$/.test(url.pathname);
    }
    function notice(message) {
        const box = document.createElement('div');
        box.className = 'notice error'; box.setAttribute('role', 'alert'); box.textContent = message;
        return box;
    }
    async function openForm(anchor) {
        if (saving) return;
        controller?.abort(); controller = new AbortController();
        const currentController = controller;
        heading.textContent = 'Loading…'; content.replaceChildren();
        content.setAttribute('aria-busy', 'true'); loading = true;
        document.querySelectorAll('.catalog-menu[open]').forEach(menu => menu.open = false);
        if (!dialog.open) dialog.showModal();
        try {
            const response = await fetch(anchor.href, {signal: currentController.signal, headers: {'Accept': 'text/html'}});
            if (!response.ok) throw new Error('The form could not be loaded. Please close this popup and try again.');
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const form = page.querySelector('main .form-panel form');
            if (!form) { location.assign(response.url); return; }
            heading.textContent = page.querySelector('.topbar h1')?.textContent.trim() || 'Edit details';
            const imported = document.importNode(form, true);
            imported.querySelectorAll('.form-actions a.button').forEach(link => {
                const cancel = document.createElement('button'); cancel.type = 'button'; cancel.className = 'button'; cancel.textContent = 'Cancel';
                cancel.addEventListener('click', () => dialog.close()); link.replaceWith(cancel);
            });
            content.replaceChildren(imported);
            const focusTarget = imported.querySelector('input:not([type="hidden"]), select, textarea');
            focusTarget?.focus();
        } catch (error) {
            if (error.name !== 'AbortError') { heading.textContent = 'Unable to open form'; content.replaceChildren(notice(error.message)); }
        } finally {
            if (controller === currentController) { loading = false; content.removeAttribute('aria-busy'); }
        }
    }
    document.addEventListener('click', event => {
        const anchor = event.target.closest('a[href]');
        if (!anchor || event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0 || !isFormLink(anchor)) return;
        event.preventDefault(); openForm(anchor);
    });
    dialog.addEventListener('cancel', event => { if (saving) event.preventDefault(); });
    dialog.addEventListener('close', () => { controller?.abort(); });
    content.addEventListener('submit', async event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        event.preventDefault(); if (saving || loading) return;
        const data = new FormData(form);
        saving = true;
        const buttons = Array.from(dialog.querySelectorAll('button'));
        const states = buttons.map(button => button.disabled);
        buttons.forEach(button => button.disabled = true);
        content.querySelectorAll('.notice.error').forEach(box => box.remove());
        form.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(form.action, {method: 'POST', body: data, headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
            if (response.status === 422) {
                const result = await response.json();
                const box = notice('Please check the following:');
                const list = document.createElement('ul');
                Object.values(result.errors || {}).flat().forEach(message => { const li = document.createElement('li'); li.textContent = message; list.append(li); });
                box.append(list); box.tabIndex = -1; form.prepend(box); box.focus(); return;
            }
            if (response.status === 401 || (response.redirected && new URL(response.url).pathname.endsWith('/login'))) { location.assign(response.url); return; }
            if (!response.ok) throw new Error(response.status === 419 ? 'Your session expired. Refresh the page and try again.' : 'Could not save. Your entries are still here; please try again.');
            // A controller can answer with {redirect} so its success message is still there on the next page.
            if ((response.headers.get('content-type') || '').includes('application/json')) {
                const result = await response.json();
                if (result.redirect) { location.assign(result.redirect); return; }
            }
            // Follow the normal controller destination so newly created records are easy to find.
            location.assign(response.redirected ? response.url : location.href);
        } catch (error) {
            const box = notice(error.message); box.tabIndex = -1; form.prepend(box); box.focus();
        } finally {
            saving = false; buttons.forEach((button,index) => button.disabled = states[index]); form.removeAttribute('aria-busy');
        }
    });
})();
