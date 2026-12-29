(function () {
    'use strict';

    const dialog = document.getElementById('kk-quick');
    const template = document.getElementById('kk-quick-trigger');
    if (!dialog || !template || dialog.dataset.ready || !dialog.showModal || !window.fetch || !window.AbortController ||
        !window.crypto?.getRandomValues) {
        return;
    }
    dialog.dataset.ready = '1';

    const find = selector => dialog.querySelector(selector);
    const form = find('.kk-info form');
    const quantity = form.elements.qty;
    const submit = form.querySelector('button[type="submit"]');
    const fields = find('[data-fields]');
    const price = find('[data-price]');
    const status = find('[data-status]');
    const shortcuts = find('[data-shortcuts]');
    const confirm = find('[data-confirm]');
    const main = find('[data-main]');
    const gallery = find('[data-gallery]');
    const details = find('[data-details]');
    const previous = find('[data-prev]');
    const next = find('[data-next]');
    const text = dialog.dataset;
    const cards = new WeakMap();
    const title = find('#kk-quick-name');
    const itemSelector = text.placement === 'widgets' ? '.product-item, .kk-featured' : '.product-item';
    const group = {
        widgets: '.widget.block-products-list, .widget.block-new-products, .kk-featured',
        product_lists: '.products-related, .products-upsell, [data-slider-type="related"], [data-slider-type="upsell"]'
    }[text.placement] || '.products.wrapper';
    const basket = find('[data-basket]');
    const drawer = find('.kk-drawer');
    const reviews = find('[data-reviews]');
    let current, opener, pending, cart, step, saveChoice;
    let drafts = new WeakMap();

    function sameStore(url) {
        try {
            const target = new URL(url, location.href);
            return target.origin === location.origin && /^https?:$/.test(target.protocol);
        } catch (error) {
            return false;
        }
    }

    function register(root) {
        const items = root.matches(itemSelector) ? [root] : root.querySelectorAll(itemSelector);
        items.forEach(card => {
            const list = card.closest(group);
            const link = card.querySelector('a.product-item-link');
            const id = card.querySelector('input[name="product"]')?.value ||
                card.querySelector('[data-product-id]')?.dataset.productId ||
                /^product-item_([1-9]\d*)$/.exec(card.id)?.[1];
            const existing = card.querySelector('.kk-quick-open');
            if (!list || !link || !sameStore(link.href) || !/^[1-9]\d*$/.test(id) || cards.has(existing)) {
                return;
            }
            existing?.remove();
            const button = template.content.querySelector('button').cloneNode(true);
            const name = link.textContent.trim();
            button.setAttribute('aria-label', button.textContent.trim() + ' — ' + name);
            cards.set(button, {id, name, link, list, card});
            button.addEventListener('click', () => open(button));
            const heading = link.closest('.product-item-name') || link;
            heading.after(button);
        });
    }

    function neighbors() {
        return Array.from(current.list.querySelectorAll('.kk-quick-open')).filter(button =>
            cards.get(button)?.list === current.list && button.getClientRects().length
        );
    }

    function updateNavigation() {
        if (!previous || !dialog.open) {
            return;
        }
        if (cart?.writing) {
            previous.disabled = next.disabled = true;
            return;
        }
        const buttons = neighbors();
        const index = buttons.findIndex(button => cards.get(button) === current);
        const active = document.activeElement;
        previous.disabled = index <= 0;
        next.disabled = index < 0 || index >= buttons.length - 1;
        find('[data-position]').textContent = index < 0 ? '' : (index + 1) + ' / ' + buttons.length;
        find('#kk-position').textContent = index < 0 ? '' :
            text.positionLabel.replace('%1', index + 1).replace('%2', buttons.length);
        if ((active === previous || active === next) && active.disabled) {
            title.focus({preventScroll: true});
        }
    }

    function move(offset) {
        const buttons = neighbors();
        const index = buttons.findIndex(button => cards.get(button) === current);
        if (!cart?.writing && index >= 0 && buttons[index + offset]) {
            open(buttons[index + offset]);
        }
    }

    function showGallery(images) {
        gallery.replaceChildren();
        if (!images.length) {
            return;
        }
        main.src = images[0];
        if (images.length > 1) {
            images.forEach((src, index) => {
                const button = document.createElement('button');
                const thumb = document.createElement('img');
                button.type = 'button';
                button.setAttribute('aria-label', text.photo.replace('%1', index + 1));
                button.setAttribute('aria-pressed', String(index === 0));
                thumb.src = src;
                thumb.alt = '';
                button.append(thumb);
                button.addEventListener('click', () => {
                    main.src = src;
                    gallery.querySelector('[aria-pressed="true"]').setAttribute('aria-pressed', 'false');
                    button.setAttribute('aria-pressed', 'true');
                });
                gallery.append(button);
            });
        }
    }

    function stepper(input, label) {
        const group = document.createElement('div');
        group.className = 'kk-stepper';
        input.before(group);
        const change = increase => {
            if (increase) {
                input.stepUp();
            } else {
                input.stepDown();
            }
            input.dispatchEvent(new Event('input', {bubbles: true}));
        };
        const minus = button('−', group, () => change(false));
        group.append(input);
        const plus = button('+', group, () => change(true));
        const suffix = label ? ' — ' + label : '';
        minus.setAttribute('aria-label', text.decrease + suffix);
        plus.setAttribute('aria-label', text.increase + suffix);
        function refresh() {
            const focused = document.activeElement;
            const value = input.valueAsNumber;
            minus.disabled = value <= Number(input.min);
            plus.disabled = value >= Number(input.max) ||
                (input.validity.valid && value + Number(input.step) > Number(input.max));
            if ((focused === minus || focused === plus) && focused.disabled) {
                input.focus({preventScroll: true});
            }
        }
        input.addEventListener('input', refresh);
        refresh();
        return refresh;
    }

    function ruleLabel(rule) {
        const last = Math.floor(rule.max / rule.step) * rule.step;
        return text.rules.replace('%1', rule.min).replace('%2', rule.step).replace('%3', last);
    }

    function limits(rule, reset) {
        quantity.min = rule.min;
        quantity.max = rule.max;
        quantity.step = rule.step;
        if (reset || !quantity.checkValidity()) {
            quantity.value = rule.min;
        }
        if (!step) {
            step = stepper(quantity);
        } else {
            step();
        }
        const help = find('[data-limits]');
        help.hidden = rule.min === 1 && rule.step === 1 && rule.max >= 100;
        help.textContent = help.hidden ? '' : ruleLabel(rule);
    }

    // A navigation or timeout must settle the script promise as well as the preview request.
    function load(key, url, signal) {
        if (typeof window[key] === 'function' || !url) {
            return Boolean(url);
        }
        return new Promise((resolve, reject) => {
            const script = document.createElement('script');
            const fail = () => finish(false);
            function finish(ok) {
                signal.removeEventListener('abort', fail);
                script.onload = script.onerror = null;
                script.remove();
                if (signal.aborted) {
                    reject(new Error());
                } else {
                    resolve(ok);
                }
            }
            script.src = url;
            script.onload = () => finish(typeof window[key] === 'function');
            script.onerror = fail;
            signal.addEventListener('abort', fail, {once: true});
            document.head.append(script);
        });
    }

    function connectCart() {
        if (!cart && text.cartScript) {
            cart = window.KramKitQuickCart({
                dialog, form, fields, price, status, submit, quantity, shortcuts, confirm, drawer, basket,
                template, cards, find, element, button, stepper, ruleLabel, active: () => current, open,
                displayDrawer, sameStore, signal, updateNavigation, main, gallery, showGallery, limits, showTiers, load
            });
        }
    }

    function signal(type, count, product = current.id) {
        if (text.events !== '1') {
            return;
        }
        try {
            if (window.kramKitAjaxCartConsent?.() === true) {
                const detail = {type, product: Number(product)};
                if (count) {
                    detail.lines = count;
                }
                window.dispatchEvent(new CustomEvent('kramkit:ajax-cart', {detail}));
            }
        } catch (error) {
            // A merchant consent callback cannot interrupt shopping.
        }
    }

    function showTiers(breaks, base) {
        const list = find('[data-breaks]');
        list.replaceChildren();
        price.textContent = base;
        quantity.oninput = null;
        if (!breaks?.length) {
            return;
        }
        const tiers = breaks.slice().sort((a, b) => a.amount - b.amount);
        breaks.forEach(tier => {
            element('small', text.tier.replace('%1', tier.qty).replace('%2', tier.price), list);
        });
        quantity.oninput = () => {
            price.textContent = tiers.find(tier => quantity.valueAsNumber >= tier.qty)?.price || base;
        };
        quantity.oninput();
    }

    function cardActions(purchase) {
        if (!shortcuts || purchase.choices.fields || purchase.options || purchase.bundle ||
            purchase.members || purchase.links) {
            return;
        }
        shortcuts.querySelectorAll('button').forEach(action => {
            const name = action.dataset.native;
            const native = current.card.querySelector('a.to' + name + '[data-post], button[data-addto="' + name + '"]');
            const post = native?.dataset.addto && window.hyva?.postForm;
            const url = action.dataset.url;
            const eligible = () => native?.isConnected && current.card.contains(native) && !native.disabled &&
                native.getAttribute('aria-disabled') !== 'true' && !native.closest('[hidden], [aria-hidden="true"]');
            action.hidden = !eligible() || (post && (!url || !sameStore(url)));
            if (!action.hidden) {
                shortcuts.hidden = false;
                action.onclick = () => {
                    if (!dialog.open || cart?.writing || !eligible()) {
                        return;
                    }
                    dialog.close();
                    // Hyvä may defer the original card's Alpine handlers until they enter the viewport.
                    if (post) {
                        post({action: url, data: {product: current.id}});
                    } else {
                        native.click();
                    }
                };
            } else {
                action.onclick = null;
            }
        });
    }

    function render(data, variants) {
        title.textContent = data.name;
        if (reviews && data.reviews?.count) {
            const {percent, count} = data.reviews;
            const labels = [];
            if (percent) {
                let stars = String(percent / 20);
                try {
                    const locale = document.documentElement.lang.replaceAll('_', '-') || undefined;
                    stars = (percent / 20).toLocaleString(locale);
                } catch (error) {
                    // Keep the numerical rating if a custom theme declares an invalid language tag.
                }
                labels.push(reviews.dataset.rating.replace('%1', stars));
            }
            labels.push(count === 1 ? reviews.dataset.single : reviews.dataset.many.replace('%1', count));
            const link = new URL(details.href);
            link.hash = window.hyva ? 'customer-review-list' : 'reviews';
            reviews.href = link.href;
            reviews.textContent = labels.join(' · ');
            reviews.hidden = false;
        }
        find('[data-description]').textContent = data.description;
        main.alt = data.name;
        showGallery(data.images);
        price.textContent = data.price || '';
        status.textContent = '';
        if (!data.purchase || !cart || !sameStore(form.action)) {
            find('[data-fallback]').hidden = false;
            return;
        }
        const purchase = data.purchase;
        cardActions(purchase);
        submit.disabled = false;
        limits(purchase.quantity, true);
        find('[data-order-quantity]').hidden = Boolean(purchase.members);
        const draft = drafts.get(current);
        if (draft && purchase.choices.fields) {
            quantity.value = draft.qty;
        }
        if (purchase.choices.fields) {
            saveChoice = variants.configure(data, drafts);
        }
        if (purchase.options || purchase.bundle || purchase.members || purchase.links?.length) {
            window.KramKitProductFields(purchase, fields, price, text, submit, element);
        }
        if (purchase.tiers) {
            showTiers(purchase.tiers, data.price);
        }
        form.hidden = false;
    }

    async function open(button) {
        if (cart?.writing) {
            return;
        }
        saveChoice?.();
        saveChoice = null;
        pending?.abort();
        const controller = new AbortController();
        pending = controller;
        current = cards.get(button);
        title.textContent = current.name;
        if (reviews) {
            reviews.hidden = true;
            reviews.removeAttribute('href');
            reviews.textContent = '';
        }
        displayDrawer(false);
        if (basket) {
            basket.disabled = true;
        }
        if (!dialog.open) {
            opener = button;
            dialog.showModal();
            document.documentElement.classList.add('kk-quick-active');
        }
        updateNavigation();
        find('.kk-body').scrollTop = 0;
        dialog.querySelectorAll('[data-checkout]').forEach(link => { link.hidden = true; });
        details.href = current.link.href;
        const image = current.card.querySelector('.product-item-photo img');
        if (image?.currentSrc) {
            main.src = image.currentSrc;
        } else {
            main.removeAttribute('src');
        }
        main.alt = current.name;
        fields.oninput = fields.onchange = quantity.oninput = null;
        fields.replaceChildren();
        if (shortcuts) {
            shortcuts.hidden = true;
        }
        find('[data-breaks]').replaceChildren();
        find('[data-no-photo]').hidden = find('[data-limits]').hidden = true;
        main.hidden = gallery.hidden = false;
        delete price.dataset.amount;
        gallery.replaceChildren();
        price.textContent = '';
        find('[data-description]').textContent = '';
        form.hidden = confirm.hidden = find('[data-fallback]').hidden = true;
        status.textContent = text.loading;
        status.removeAttribute('data-state');
        const timer = setTimeout(() => controller.abort(), 10000);
        try {
            const url = new URL(text.preview, location.href);
            url.searchParams.set('id', current.id);
            const [response, cartLoaded] = await Promise.all([
                fetch(url, {
                    mode: 'same-origin', cache: 'no-store', signal: controller.signal,
                    headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}
                }),
                load('KramKitQuickCart', text.cartScript, controller.signal)
            ]);
            if (cartLoaded && controller === pending && dialog.open) {
                connectCart();
            }
            if (!response.ok) {
                throw new Error();
            }
            const data = await response.json();
            if (controller !== pending || !dialog.open) {
                return;
            }
            if (String(data.id) !== current.id) {
                throw new Error();
            }
            const purchase = data.purchase;
            let variants;
            const matrix = purchase?.choices?.fields;
            if (cart && (matrix || purchase?.options || purchase?.bundle || purchase?.members || purchase?.links?.length)) {
                const loaded = matrix ? (variants = await cart.loadVariants(controller.signal)) :
                    await load('KramKitProductFields', text.fieldScript, controller.signal);
                if (!loaded) {
                    // Keep the preview readable and send the shopper to the full form for required options.
                    data.purchase = null;
                }
                if (pending !== controller || !dialog.open || controller.signal.aborted) {
                    return;
                }
            }
            render(data, variants);
            signal('preview');
        } catch (error) {
            if (controller === pending && dialog.open) {
                controller.abort();
                signal('failure');
                status.textContent = text.error;
                status.dataset.state = 'error';
            }
        } finally {
            clearTimeout(timer);
            if (pending === controller && dialog.open) {
                if (basket) {
                    basket.disabled = !cart;
                }
                cart?.recover();
            }
        }
    }

    function displayDrawer(show) {
        if (!drawer) {
            return;
        }
        drawer.hidden = !show;
        find('.kk-body').hidden = find('.kk-bar').hidden = show;
        dialog.classList.toggle('kk-show-cart', show);
        dialog.setAttribute('aria-labelledby', show ? 'kk-cart-name' : 'kk-quick-name');
    }

    function element(tag, label, parent) {
        const node = document.createElement(tag);
        node.textContent = label;
        parent.append(node);
        return node;
    }

    function button(name, parent, listener) {
        const node = element('button', name, parent);
        node.type = 'button';
        node.addEventListener('click', listener);
        return node;
    }

    details.addEventListener('click', () => signal('handoff'));
    previous?.addEventListener('click', () => move(-1));
    next?.addEventListener('click', () => move(1));
    dialog.querySelectorAll('[data-close]').forEach(button => button.addEventListener('click', () => dialog.close()));
    // Keep gallery shortcuts on the underlying product page out of the native modal.
    if (text.placement === 'product_lists') {
        dialog.addEventListener('keydown', event => {
            if (['Escape', ' ', 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'].includes(event.key)) {
                event.stopPropagation();
            }
        });
    }
    dialog.addEventListener('click', event => {
        if (event.target === dialog && !cart?.writing) {
            dialog.close();
        }
    });
    dialog.addEventListener('close', () => {
        saveChoice = null;
        drafts = new WeakMap();
        pending?.abort();
        displayDrawer(false);
        document.documentElement.classList.remove('kk-quick-active');
        const replacement = !opener?.isConnected && Array.from(scope.querySelectorAll('.kk-quick-open'))
            .find(node => cards.get(node)?.id === cards.get(opener)?.id);
        const target = opener?.isConnected ? opener : replacement || scope.querySelector('.kk-quick-open');
        target?.focus({preventScroll: true});
    });

    const scope = document.querySelector('main') || document.body;
    register(scope);
    new MutationObserver(mutations => {
        mutations.forEach(mutation => mutation.addedNodes.forEach(node => {
            if (node.nodeType === Node.ELEMENT_NODE && !dialog.contains(node) && !node.matches('.kk-quick-open')) {
                register(node);
            }
        }));
    }).observe(scope, {childList: true, subtree: true});
}());
