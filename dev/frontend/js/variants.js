'use strict';

window.KramKitVariants = function ({
    dialog, fields, status, submit, quantity, drawer, find, element, button, stepper, ruleLabel, active, signal,
    main, gallery, showGallery, limits, showTiers
}, transact, busy) {
    const text = dialog.dataset;
    const feedback = find('[data-feedback]');
    function swatches(field, select) {
        if (field.values.length > 12 || !field.values.some(option => option.color || option.image)) {
            return [];
        }
        const row = element('div', '', fields);
        row.setAttribute('role', 'group');
        row.setAttribute('aria-label', field.label);
        row.className = 'kk-swatches';
        select.hidden = true;
        select.required = false;
        return field.values.map(value => {
            const option = button(value.label, row, () => {
                if (select.value === value.id) {
                    return;
                }
                select.value = value.id;
                select.dispatchEvent(new Event('change', {bubbles: true}));
            });
            option.value = value.id;
            if (value.image) {
                const img = element('img', '', option);
                img.alt = '';
                img.src = value.image;
                option.prepend(img);
            } else if (value.color) {
                const ns = 'http://www.w3.org/2000/svg';
                const icon = document.createElementNS(ns, 'svg');
                const dot = document.createElementNS(ns, 'circle');
                icon.setAttribute('viewBox', '0 0 20 20');
                icon.setAttribute('aria-hidden', 'true');
                dot.setAttribute('cx', '10');
                dot.setAttribute('cy', '10');
                dot.setAttribute('r', '9');
                dot.setAttribute('fill', value.color);
                icon.append(dot);
                option.prepend(icon);
            }
            return option;
        });
    }

    // Share option ordering, availability and reset behavior between preview and cart editing.
    function bindChoices(parent, choices, draft, change) {
        const selections = choices.fields.map(field => {
            const label = document.createElement('label');
            const select = document.createElement('select');
            label.textContent = field.label;
            select.required = true;
            select.name = 'super_attribute[' + field.id + ']';
            select.add(new Option(text.select, ''));
            field.values.forEach(value => select.add(new Option(value.label, value.id)));
            label.append(select);
            parent.append(label);
            return {select, id: field.id, label: field.label, buttons: parent === fields ? swatches(field, select) : []};
        });

        // The first choice anchors the matrix, even when the shopper starts with the last selector.
        let order = [];
        function update(event) {
            let candidates = choices.variants;
            const cleared = [];
            order = order.filter(entry => entry.select.value);
            const remaining = selections.filter(entry => !order.includes(entry));
            const picked = remaining.filter(entry => entry.select.value);
            order.push(...picked);
            const unselected = remaining.filter(entry => !entry.select.value);
            [...order, ...unselected].forEach(({select, id, label, buttons}) => {
                const allowed = new Set(candidates.map(variant => variant.selection[id]));
                Array.from(select.options).forEach(option => {
                    option.disabled = option.value !== '' && !allowed.has(option.value);
                });
                if (select.value && !allowed.has(select.value)) {
                    cleared.push(label);
                    select.value = '';
                }
                buttons.forEach(node => {
                    node.disabled = !allowed.has(node.value);
                    node.setAttribute('aria-pressed', String(node.value === select.value));
                });
                if (select.value) {
                    candidates = candidates.filter(variant => variant.selection[id] === select.value);
                }
            });
            order = order.filter(entry => entry.select.value);
            const selected = order.length === selections.length && candidates.length === 1;
            change(selected ? candidates[0] : null, cleared, event);
        }
        selections.forEach(({select}) => {
            if (!draft) {
                const picked = active().card.querySelector('input[name="' + select.name + '"]');
                if (picked?.value) {
                    select.value = picked.value;
                }
            }
            select.addEventListener('change', update);
        });
        for (const [id, value] of draft?.values || []) {
            const entry = selections.find(row => row.id === id);
            if (entry) {
                entry.select.value = value;
                order.push(entry);
            }
        }
        if (selections.length > 1) {
            button(text.reset, parent, () => {
                selections.forEach(({select}) => { select.value = ''; });
                update();
                const first = selections[0];
                (first.buttons[0] || first.select).focus();
            }).className = 'kk-reset';
        }
        update();
        return () => order.map(row => [row.id, row.select.value]);
    }

    let preview;
    function configure(data, drafts) {
        const card = active();
        const draft = drafts.get(card);
        preview = data;
        const read = bindChoices(fields, data.purchase.choices, draft, (variant, cleared, event) => {
            submit.disabled = !variant;
            const previousQty = quantity.value;
            limits(variant?.quantity || data.purchase.quantity, false);
            const messages = [];
            if (cleared.length) {
                messages.push(text.reselect.replace('%1', () => cleared.join(', ')));
            }
            if ((event || draft) && quantity.value !== previousQty) {
                messages.push(text.quantityReset.replace('%1', quantity.value));
            }
            status.textContent = messages.join(' ');
            status.removeAttribute('data-state');
            showTiers(variant?.tiers, variant?.price || '');
            const missing = Boolean(variant && variant.image === '');
            find('[data-no-photo]').hidden = !missing;
            main.hidden = missing;
            gallery.hidden = Boolean(variant);
            if (variant?.image) {
                main.src = variant.image;
            } else if (!variant) {
                showGallery(data.images);
            }
            if (variant && event) {
                signal('selection');
            }
        });
        return () => drafts.set(card, {qty: quantity.value, values: read()});
    }

    let cancelEditor;
    function closeEditor() {
        cancelEditor?.();
    }
    dialog.addEventListener('close', () => {
        preview = null;
        closeEditor();
    });

    async function editVariant(row, item, version, origin) {
        closeEditor();
        const controls = origin.parentElement;
        controls.hidden = true;
        const editor = element('form', '', row.closest('article'));
        editor.className = 'kk-editor';
        editor.setAttribute('aria-label', text.variant + ' — ' + item.name);
        const controller = new AbortController();
        const stop = () => {
            controller.abort();
            editor.remove();
            controls.hidden = false;
            cancelEditor = null;
        };
        cancelEditor = stop;
        const inputs = element('div', '', editor);
        const info = element('div', text.loading, editor);
        info.setAttribute('role', 'status');
        info.tabIndex = -1;
        const cancel = button(text.cancel, editor, () => {
            stop();
            origin.focus();
        });
        editor.onkeydown = event => {
            if (event.key === 'Escape' && !busy()) {
                event.preventDefault();
                cancel.click();
            }
        };
        editor.onsubmit = event => event.preventDefault();
        const timer = setTimeout(() => controller.abort(), 10000);
        try {
            if (preview?.id !== item.product) {
                info.focus();
                const url = new URL(text.preview, location.href);
                url.searchParams.set('id', item.product);
                url.searchParams.set('edit', '1');
                const response = await fetch(url, {
                    mode: 'same-origin', cache: 'no-store', signal: controller.signal
                });
                const data = await response.json();
                if (!response.ok || data.id !== item.product || !data.purchase?.choices?.fields ||
                    controller.signal.aborted) {
                    throw new Error();
                }
                preview = data;
            }
            const {choices, quantity: limits} = preview.purchase;
            const qty = element('input', '', editor);
            qty.type = 'number';
            qty.required = true;
            qty.value = item.qty;
            qty.setAttribute('aria-label', text.quantity + ' — ' + item.name);
            const refresh = stepper(qty, item.name);
            const save = element('button', text.saveVariant, editor);
            save.type = 'submit';
            editor.append(info, save, cancel);
            let selected, amount;
            const update = note => {
                amount = selected?.tiers?.filter(tier => tier.qty <= qty.valueAsNumber)
                    .sort((a, b) => a.amount - b.amount)[0]?.price || selected?.price;
                info.textContent = [note, amount, ruleLabel(selected?.quantity || limits)].filter(Boolean).join(' · ');
                save.disabled = !selected || !qty.validity.valid || (qty.valueAsNumber === item.qty &&
                    Object.entries(selected.selection).every(([key, value]) => item.selection[key] === value));
            };
            qty.oninput = () => update();
            bindChoices(inputs, choices, {values: Object.entries(item.selection)}, (variant, cleared) => {
                selected = variant;
                const rule = variant?.quantity || limits;
                qty.min = rule.min;
                qty.step = rule.step;
                qty.max = rule.max;
                let note = cleared.length ? text.reselect.replace('%1', () => cleared.join(', ')) : '';
                if (variant && !qty.validity.valid) {
                    qty.value = rule.min;
                    note += ' ' + text.quantityReset.replace('%1', qty.value);
                }
                refresh();
                update(note);
            });
            editor.onsubmit = event => {
                event.preventDefault();
                if (!save.disabled && editor.isConnected && !drawer.hidden) {
                    const values = {item: item.id, version, qty: qty.value, price: amount};
                    for (const [id, value] of Object.entries(selected.selection)) {
                        values['super_attribute[' + id + ']'] = value;
                    }
                    transact('variant', values);
                }
            };
            if (document.activeElement === info || !document.activeElement || document.activeElement === origin ||
                document.activeElement === document.body) {
                inputs.querySelector('select').focus();
            }
        } catch (error) {
            if (editor.isConnected) {
                stop();
                feedback.hidden = false;
                feedback.dataset.state = 'error';
                feedback.textContent = text.editFallback;
                feedback.focus();
            }
        } finally {
            clearTimeout(timer);
        }
    }

    return {configure, editVariant, closeEditor, invalidate() { preview = null; }};
};
