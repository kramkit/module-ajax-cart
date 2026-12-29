'use strict';

window.KramKitQuickCart = function (context) {
    const {
        dialog, form, fields, price, status, submit, quantity, shortcuts, confirm, drawer, basket, template, cards,
        find, element, button, stepper, ruleLabel, active, open, displayDrawer, sameStore, signal, updateNavigation,
        load
    } = context;
    const text = dialog.dataset;
    let writing = false;
    let refreshing = false;
    let queued = false;
    let includeDirectory = false;

    function refreshCart(afterAdd, sections, showMinicart) {
        if (window.hyva) {
            if (showMinicart) {
                const reveal = () => {
                    if (dialog.open && !writing && !confirm.hidden) {
                        dialog.close();
                        window.dispatchEvent(new CustomEvent('toggle-cart', {detail: {isOpen: true}}));
                    }
                };
                window.addEventListener('private-content-loaded', reveal, {once: true});
                setTimeout(() => window.removeEventListener('private-content-loaded', reveal), 5000);
            }
            window.dispatchEvent(new CustomEvent('reload-customer-section-data'));
            return;
        }
        if (!window.requirejs) {
            return;
        }
        // A slow previous reload must finish before the latest cart can replace it.
        includeDirectory ||= afterAdd;
        if (refreshing) {
            queued = true;
            return;
        }
        refreshing = true;
        const names = includeDirectory ? ['cart', 'messages', 'directory-data'] : ['cart', 'messages'];
        includeDirectory = false;
        function complete() {
            refreshing = false;
            if (queued) {
                queued = false;
                refreshCart(false);
            }
        }
        window.requirejs(['Magento_Customer/js/customer-data'], customerData => {
            try {
                if (sections?.cart && sections?.messages && customerData.set) {
                    customerData.set('cart', sections.cart);
                    customerData.set('messages', sections.messages);
                    complete();
                    const toggle = document.querySelector('.minicart-wrapper .showcart');
                    if (showMinicart && toggle && dialog.open && !writing && !confirm.hidden) {
                        dialog.close();
                        if (toggle.getAttribute('aria-expanded') !== 'true') {
                            toggle.click();
                        }
                    }
                } else {
                    customerData.invalidate(names);
                    Promise.resolve(customerData.reload(names, true)).then(complete, complete);
                }
            } catch (error) {
                complete();
            }
        }, complete);
    }

    function getFormKey() {
        if (window.hyva?.getFormKey) {
            return window.hyva.getFormKey();
        }
        const cookie = document.cookie.split('; ').find(value => value.startsWith('form_key='));
        if (cookie) {
            return decodeURIComponent(cookie.slice(9));
        }
        if (!window.requirejs) {
            return active().card.querySelector('[name="form_key"]')?.value;
        }
    }

    // On a cached listing the hidden field may predate this session. Let Magento initialize the cookie.
    function prepareKey() {
        return new Promise(resolve => {
            const done = init => {
                clearTimeout(timer);
                resolve(init);
            };
            const timer = setTimeout(done, 4000);
            window.requirejs(['Magento_PageCache/js/form-key-provider'], done, () => done());
        });
    }

    const feedback = find('[data-feedback]');
    const storageKey = 'kk-cart-pending-' + text.manage;
    let unresolved = '';

    function remember(value) {
        unresolved = value;
        try {
            if (value) {
                sessionStorage.setItem(storageKey, value);
            } else {
                sessionStorage.removeItem(storageKey);
            }
        } catch (error) {
            // The in-memory guard remains active when storage is unavailable.
        }
    }

    try {
        unresolved = sessionStorage.getItem(storageKey) || '';
    } catch (error) {
        unresolved = '';
    }

    let variants;
    async function loadVariants(signal) {
        if (!variants && await load('KramKitVariants', text.variantScript, signal)) {
            variants ??= window.KramKitVariants(context, transact, () => writing);
        }
        return variants;
    }

    async function editVariant(row, item, version, origin) {
        if (origin.hasAttribute('aria-busy') || !origin.isConnected || drawer.hidden || writing) {
            return;
        }
        if (!variants) {
            const controller = new AbortController();
            const timer = setTimeout(() => controller.abort(), 10000);
            origin.setAttribute('aria-busy', 'true');
            try {
                await loadVariants(controller.signal);
            } catch (error) {
                // The native configuration link remains available if the script times out.
            } finally {
                clearTimeout(timer);
                origin.removeAttribute('aria-busy');
            }
        }
        if (!writing && dialog.open && !drawer.hidden && origin.isConnected) {
            if (variants) {
                variants.editVariant(row, item, version, origin);
            } else {
                feedback.hidden = false;
                feedback.dataset.state = 'error';
                feedback.textContent = text.editFallback;
                feedback.focus();
            }
        }
    }

    function describe(item) {
        return [item.name, ...item.options, text.inCart + ' ' + item.qty].join(' · ');
    }

    function lineControls(row, item, version) {
        const label = [item.name, ...item.options].join(' · ');
        const edits = element('form', '', row);
        edits.className = 'kk-edits';
        edits.setAttribute('aria-label', label);
        if (item.editable) {
            const input = element('input', '', edits);
            input.setAttribute('aria-label', text.quantity + ' — ' + label);
            input.type = 'number';
            input.inputMode = 'numeric';
            const rule = item.quantity || {min: 1, step: 1, max: 999999999};
            input.min = rule.min;
            input.max = rule.max;
            input.step = rule.step;
            input.value = item.qty;
            input.required = true;
            stepper(input, label);
            if (item.quantity && (rule.min > 1 || rule.step > 1 || rule.max < 100)) {
                const limits = element('small', ruleLabel(rule), edits);
                limits.id = 'kk-line-rule-' + item.id;
                input.setAttribute('aria-describedby', limits.id);
            }
            const update = element('button', text.update, edits);
            update.type = 'submit';
            update.setAttribute('aria-label', text.update + ' — ' + label);
            update.disabled = true;
            input.addEventListener('input', () => {
                update.disabled = !input.validity.valid || input.valueAsNumber === item.qty;
            });
            edits.addEventListener('submit', event => {
                event.preventDefault();
                if (!update.disabled) {
                    transact('update', {item: item.id, qty: input.value, version});
                }
            });
        } else {
            element('span', text.quantity + ' ' + item.qty, edits);
        }
        if (item.selection && item.configure && sameStore(item.configure)) {
            const edit = button(text.variant, edits, () => editVariant(row, item, version, edit));
            edit.setAttribute('aria-label', text.variant + ' — ' + label);
        }
        const question = element('div', '', row);
        const prompt = text.removeLabel.replace('%1', () => label);
        question.setAttribute('role', 'group');
        question.setAttribute('aria-label', prompt);
        element('span', prompt, question);
        question.hidden = true;
        const remove = button(text.remove, edits, () => {
            edits.hidden = true;
            question.hidden = false;
            cancel.focus();
        });
        remove.className = 'kk-remove';
        remove.setAttribute('aria-label', text.remove + ' — ' + label);
        button(text.confirmRemove, question, () => transact('remove', {item: item.id, version})).className = 'kk-remove';
        const cancel = button(text.cancel, question, () => {
            question.hidden = true;
            edits.hidden = false;
            remove.focus();
        });
        question.addEventListener('keydown', event => {
            if (event.key === 'Escape' && !writing) {
                event.preventDefault();
                cancel.click();
            }
        });
    }

    function groupControls(related, offers, version) {
        if (offers.length < 2) {
            return;
        }
        const summary = element('div', '', related);
        const amount = element('span', text.pick, summary);
        amount.setAttribute('role', 'status');
        const add = button(text.addSelected, summary, () => {
            if (!add.disabled && related.isConnected && !drawer.hidden) {
                const values = {version};
                offers.forEach(({box, item}) => {
                    if (box.checked) {
                        values['offers[' + item.id + ']'] = item.offer;
                    }
                });
                transact('group', values);
            }
        });
        add.disabled = true;
        function update() {
            const picked = offers.filter(entry => entry.box.checked);
            add.disabled = picked.length < 2;
            let total = picked.reduce((sum, entry) => sum + entry.item.amount, 0);
            try {
                total = total.toLocaleString(document.documentElement.lang.replaceAll('_', '-') || 'en', {
                    style: 'currency', currency: text.currency, minimumFractionDigits: 2, maximumFractionDigits: 2
                });
            } catch (error) {
                total = text.currency + ' ' + total.toFixed(2);
            }
            amount.textContent = picked.length ? text.selected.replace('%1', picked.length).replace('%2', total) :
                text.pick;
        }
        offers.forEach(entry => {
            const box = entry.box = document.createElement('input');
            box.type = 'checkbox';
            box.setAttribute('aria-label', [text.include, entry.item.name, entry.item.offer].join(' — '));
            box.onchange = update;
            entry.row.prepend(box);
        });
    }

    function promotions(cart, suggestions) {
        const panel = find('[data-promotion]');
        if (panel) {
            const coupon = find('[data-coupon]');
            const active = find('[data-applied-code]');
            panel.hidden = !cart.items.length || !Object.hasOwn(cart, 'coupon');
            coupon.hidden = Boolean(cart.coupon);
            active.hidden = !cart.coupon;
            active.querySelector('strong').textContent = cart.coupon || '';
            coupon.onsubmit = event => {
                event.preventDefault();
                transact('apply', {code: coupon.elements.code.value.trim(), version: cart.version});
            };
            active.querySelector('button').onclick = () => {
                coupon.reset();
                transact('clear', {version: cart.version});
            };
        }
        const discount = find('[data-discount]');
        discount.parentElement.hidden = !cart.discount;
        discount.textContent = cart.discount ? '−' + cart.discount : '';
        find('[data-free]').hidden = !cart.freeShipping;
        const links = (suggestions || []).filter(item => item.url && sameStore(item.url));
        if (links.length) {
            const related = element('div', '', find('[data-lines]'));
            related.className = 'kk-related';
            element('strong', text.recommended, related);
            const offers = [];
            links.forEach(item => {
                const row = element('div', '', related);
                const link = element('a', item.name, row);
                link.href = item.url;
                if (/^[1-9]\d*$/.test(item.id)) {
                    const trigger = template.content.querySelector('button').cloneNode(true);
                    trigger.setAttribute('aria-label', trigger.textContent.trim() + ' — ' + item.name);
                    cards.set(trigger, {id: String(item.id), name: item.name, link, card: row, list: related});
                    trigger.addEventListener('click', () => {
                        open(trigger);
                        find('.kk-bar [data-close]').focus();
                    });
                    row.append(trigger);
                    if (typeof item.offer === 'string' && item.offer && sameStore(form.action)) {
                        if (Number.isFinite(item.amount)) {
                            offers.push({item, row});
                        }
                        const label = text.quickAdd.replace('%1', () => item.offer);
                        const quick = button(label, row, () => {
                            if (row.isConnected && !drawer.hidden) {
                                transact('add', {}, item);
                            }
                        });
                        quick.dataset.quickAddItem = item.id;
                        quick.setAttribute('aria-label', label + ' — ' + item.name);
                    }
                }
            });
            groupControls(related, offers, cart.version);
        }
    }

    function renderCart(result, message, success) {
        const lines = find('[data-lines]');
        variants?.closeEditor();
        lines.replaceChildren();
        const cart = result.cart;
        const items = cart.items.slice().sort((a, b) => Number(b.id === result.line) - Number(a.id === result.line));
        items.forEach(item => {
            const line = element('article', '', lines);
            if ((result.lines || [result.line]).includes(item.id) && success) {
                line.className = 'kk-recent';
            }
            const image = element('img', '', line);
            image.alt = '';
            if (item.image) {
                image.loading = 'lazy';
                image.src = item.image;
            }
            const info = element('div', '', line);
            element('strong', item.name, info);
            item.options.forEach(option => element('small', option, info));
            if (item.configure && sameStore(item.configure)) {
                const edit = element('a', text.configure, info);
                edit.href = item.configure;
                edit.setAttribute('aria-label', [text.configure, item.name, ...item.options].join(' — '));
            }
            element('div', item.price, info);
            if (item.notice) {
                element('small', item.notice, info);
            }
            lineControls(info, item, cart.version);
        });
        if (!items.length) {
            element('p', text.empty, lines);
        }
        promotions(cart, result.suggestions);
        find('[data-subtotal]').textContent = cart.subtotal;
        find('[data-total]').textContent = cart.total;
        find('[data-totals]').hidden = !items.length || !cart.total;
        feedback.textContent = message;
        feedback.dataset.state = success ? 'success' : 'error';
        feedback.hidden = !message;
        displayDrawer(true);
        drawer.scrollTop = lines.scrollTop = 0;
        (message ? feedback : find('#kk-cart-name')).focus({preventScroll: true});
    }

    function present(result, intent, offer) {
        const state = result.state;
        const saved = ['added', 'updated', 'removed', 'applied', 'cleared'].includes(state);
        const line = result.cart?.items.find(item => item.id === result.line);
        let message = result.message || text[state] || text.uncertain;
        dialog.querySelectorAll('[data-checkout]').forEach(link => {
            link.hidden = !result.cart?.checkout || !result.cart.items.length ||
                (!drawer && state !== 'added');
        });
        if (state === 'ready') {
            message = '';
        } else if (intent === 'review' && (state === 'price' || state === 'rejected')) {
            // A receipt may belong to a different product or to an earlier selection.
            message = text.notSaved;
        } else if (intent === 'variant' && (state === 'price' || state === 'rejected')) {
            variants?.invalidate();
            if (state === 'price') {
                message = text.variantChanged;
            }
        } else if ((offer || intent === 'group') && state === 'price') {
            message = text.offerChanged;
        } else if (state === 'price') {
            price.textContent = result.price;
            if (result.amount != null) {
                price.dataset.amount = result.amount;
            }
            message = text.changed;
        } else if (saved && line) {
            if (intent === 'variant') {
                message = text.variantSaved;
            }
            const savedLines = result.lines || [line.id];
            message += ' · ' + result.cart.items.filter(item => savedLines.includes(item.id)).map(describe).join(' / ');
        }
        if (intent === 'add') {
            signal(saved ? 'added' : 'failure', result.lines?.length, offer?.id);
        }
        if (intent === 'group' && state === 'added' && text.events === '1') {
            result.cart.items.filter(item => result.lines.includes(item.id)).forEach(item =>
                signal('added', 1, item.product));
        }
        if (intent !== 'review' && state === 'added' && result.redirect && sameStore(result.redirect)) {
            location.assign(result.redirect);
            return;
        }
        if (intent === 'review' && !drawer && result.cart) {
            status.textContent = message;
            status.dataset.state = saved ? 'success' : 'error';
            confirm.hidden = false;
            status.focus();
            return;
        }
        const correctable = !offer && intent === 'add' && ['price', 'rejected'].includes(state);
        if ((!offer && intent === 'add') || !drawer) {
            status.textContent = message;
            status.dataset.state = saved ? 'success' : 'error';
            form.hidden = !correctable && !(drawer && result.cart);
            confirm.hidden = correctable || Boolean(drawer && result.cart);
        }
        if (!correctable && drawer && result.cart) {
            renderCart(result, message, saved);
        } else if (drawer && !drawer.hidden) {
            feedback.hidden = false;
            feedback.dataset.state = 'error';
            feedback.textContent = message;
            feedback.focus();
        } else if (correctable) {
            const invalid = form.querySelector(':invalid');
            const target = invalid || (state === 'price' || !fields.childElementCount ? quantity : status);
            target.focus();
        } else {
            status.textContent = message;
            status.dataset.state = saved ? 'success' : 'error';
            confirm.hidden = false;
            (saved ? confirm.querySelector('a:not([hidden])') : status).focus();
        }
    }

    async function send(intent, body, token, offer) {
        let key = getFormKey();
        if (!key && window.requirejs && !window.hyva) {
            const init = await prepareKey();
            if (dialog.open && !getFormKey() && typeof init === 'function') {
                init();
            }
            key = getFormKey();
        }
        if (!key || (!dialog.open && intent !== 'review')) {
            return {state: 'session'};
        }
        if (intent !== 'review') {
            token = Array.from(crypto.getRandomValues(new Uint8Array(16)), n =>
                n.toString(16).padStart(2, '0')).join('');
            remember(token);
        }
        body.set('form_key', key);
        const headers = {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'};
        if (token) {
            headers['X-KramKit-Operation'] = token;
        }
        if (token && !window.hyva && window.requirejs) {
            headers['X-KramKit-Sections'] = 'cart';
        }
        if (intent === 'add') {
            const seen = offer?.offer || (price.dataset.amount ? '@' + price.dataset.amount : price.textContent);
            headers['X-KramKit-Price'] = encodeURIComponent(seen);
            body.set('product', offer?.id || active().id);
            if (offer) {
                body.set('qty', '1');
            }
            body.set('kk_quickview', '1');
        } else {
            body.set('intent', intent);
        }
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 20000);
        try {
            const response = await fetch(intent === 'add' ? form.action : text.manage, {
                method: 'POST', mode: 'same-origin', body, redirect: 'error', signal: controller.signal, headers
            });
            const result = await response.json();
            if (!result.state || response.status >= 500) {
                throw new Error();
            }
            return result;
        } finally {
            clearTimeout(timer);
        }
    }

    function busy(state) {
        form.inert = state;
        if (shortcuts) {
            shortcuts.inert = state;
        }
        if (basket) {
            basket.disabled = state;
            find('[data-lines]').inert = state;
            find('[data-return]').disabled = state;
            find('.kk-drawer footer').inert = state;
        }
        updateNavigation();
    }

    async function transact(intent, values = {}, offer) {
        if (writing) {
            return;
        }
        const recovering = Boolean(unresolved);
        if (recovering) {
            intent = 'review';
            offer = null;
        }
        // A recommended product must never inherit quantity, options or shopper input from the open product.
        const body = intent === 'add' && !offer ? new FormData(form) : new FormData();
        Object.entries(values).forEach(([key, value]) => body.set(key, value));
        const wasDrawer = drawer && !drawer.hidden;
        const target = wasDrawer ? feedback : status;
        writing = true;
        target.hidden = false;
        target.removeAttribute('data-state');
        target.textContent = intent === 'review' ? text.checking :
            intent === 'add' || intent === 'group' ? text.adding : text.saving;
        target.focus({preventScroll: true});
        busy(true);
        let result;
        try {
            result = await send(intent, body, unresolved, offer);
        } catch (error) {
            // The server may have committed already. Only a read is safe, even on a timeout.
            if (intent !== 'review' && unresolved) {
                target.textContent = text.checking;
                try {
                    result = await send('review', new FormData(), unresolved);
                } catch (unavailable) {
                    result = null;
                }
            }
        } finally {
            writing = false;
            busy(false);
            if (dialog.open) {
                if (result?.cart) {
                    remember('');
                }
                present(result || {state: 'unknown'}, intent, offer);
            }
            if (intent !== 'review' || recovering) {
                refreshCart(intent === 'add' || intent === 'group' || recovering, result?.sections,
                    result?.state === 'added' && text.minicart === '1' && !recovering && !result.redirect);
            }
        }
    }

    function add(event) {
        event.preventDefault();
        if (!form.hidden && !submit.disabled && form.reportValidity()) {
            transact('add');
        }
    }

    basket?.addEventListener('click', () => transact('review'));
    find('[data-return]')?.addEventListener('click', () => {
        variants?.closeEditor();
        displayDrawer(false);
        if (status.dataset.state === 'success' && !unresolved) {
            status.textContent = '';
            status.removeAttribute('data-state');
            confirm.hidden = true;
        }
        basket.focus();
    });

    form.addEventListener('submit', add);
    return {
        loadVariants,
        get writing() {
            return writing;
        },
        recover() {
            if (unresolved) {
                transact('review');
            }
        }
    };
};
