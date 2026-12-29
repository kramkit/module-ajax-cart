(function () {
    'use strict';

    // Loaded on demand for products with priced choices or independent line quantities.
    window.KramKitProductFields = function (purchase, fields, price, text, submit, element) {
        const options = {style: 'currency', currency: text.currency};
        let currency;
        try {
            currency = new Intl.NumberFormat(document.documentElement.lang.replaceAll('_', '-') || 'en', options);
        } catch (error) {
            currency = new Intl.NumberFormat('en', options);
        }
        const collect = [];
        let bundleSelected;
        const label = (name, amount) => name + (amount ? '  +' + currency.format(amount) : '');
        const title = field => field.label + (field.required ? ' *' : ' (' + text.optional + ')');

        function input(parent, name, type, required) {
            const control = element(type === 'area' ? 'textarea' : 'input', '', parent);
            if (type !== 'area') {
                control.type = type;
            }
            control.name = name;
            control.required = Boolean(required);
            return control;
        }

        function count(parent, name, value, min = 1, max = 10000, step = 1) {
            const control = input(parent, name, 'number', true);
            control.min = min;
            control.max = max;
            control.step = step;
            control.value = value;
            control.inputMode = 'numeric';
            return control;
        }

        function custom(field) {
            const name = 'options[' + field.id + ']';
            if (field.values.length) {
                return choices(field, name, false);
            }
            const wrap = element('label', label(title(field), field.amount), fields);
            const date = field.type === 'date';
            const value = input(wrap, date ? name + '[date]' : name, date ? 'date' : field.type === 'area' ?
                'area' : 'text', field.required);
            if (field.max) {
                value.maxLength = field.max;
            }
            const internal = date && input(wrap, name + '[date_internal]', 'hidden');
            collect.push(() => {
                if (date) {
                    value.name = value.value ? name + '[date]' : '';
                    internal.disabled = !value.value;
                    internal.value = value.value + ' 00:00:00';
                }
                return value.value.trim() ? field.amount : 0;
            });
        }

        function choices(field, name, bundle) {
            const multi = ['multi', 'multiple', 'checkbox'].includes(field.type);
            const checkboxes = multi || field.type === 'radio';
            const box = element(checkboxes ? 'fieldset' : 'label', '', fields);
            const caption = title(field);
            if (checkboxes) {
                element('legend', caption, box);
            } else {
                box.textContent = caption;
            }
            let select;
            if (!checkboxes) {
                select = element('select', '', box);
                select.name = name;
                select.required = field.required;
                select.add(new Option(text.select, ''));
            } else if (!multi && !field.required && !bundle) {
                const row = element('label', '', box);
                input(row, name, 'radio').value = '';
                row.append(text.none);
            }
            const rows = field.values.map(value => {
                const display = label(value.label, value.amount * (value.qty || 1));
                let control;
                if (select) {
                    select.add(new Option(display, value.id));
                } else {
                    const row = element('label', '', box);
                    const suffix = bundle && field.type === 'checkbox' ? '[' + value.id + ']' : multi ? '[]' : '';
                    control = input(row, name + suffix, multi ? 'checkbox' : 'radio',
                        field.required && !multi);
                    control.value = value.id;
                    row.append(display);
                }
                let units;
                if (bundle && value.editable) {
                    const wrap = element('label', text.quantity + ' · ' + value.label, fields);
                    units = count(wrap, 'bundle_option_qty[' + field.id + ']' +
                        (multi ? '[' + value.id + ']' : ''), value.qty);
                }
                return {control, value, units};
            });
            if (bundle && field.type === 'radio' && !field.required) {
                const reset = element('button', text.none, box);
                reset.type = 'button';
                reset.addEventListener('click', () => {
                    rows.forEach(row => {
                        row.control.checked = false;
                    });
                    update();
                });
            }
            collect.push(() => {
                let amount = 0;
                let selected = false;
                for (const {control, value, units} of rows) {
                    const active = select ? select.value === value.id : control.checked;
                    if (units) {
                        units.disabled = units.parentElement.hidden = !active;
                    }
                    if (active) {
                        selected = true;
                        amount += value.amount * (units ? Number(units.value) : value.qty || 1);
                    }
                }
                if (bundle && selected) {
                    bundleSelected = true;
                }
                if (field.required && multi) {
                    rows[0].control.setCustomValidity(selected ? '' : text.choose);
                }
                // Do not post an empty optional bundle ID to the native cart controller.
                if (bundle && select) {
                    select.name = selected ? name : '';
                }
                return amount;
            });
        }

        (purchase.options || []).forEach(custom);
        if (purchase.links?.length) {
            choices({label: text.downloads, values: purchase.links, type: 'multiple', required: true}, 'links', false);
        }
        for (const field of purchase.bundle?.fields || []) {
            choices(field, 'bundle_option[' + field.id + ']', true);
        }
        const members = (purchase.members || []).map(item => {
            const wrap = element('label', item.label + ' · ' + currency.format(item.amount), fields);
            const {min, max, step} = item.quantity;
            const qty = count(wrap, 'super_group[' + item.id + ']', 0, 0, max, step);
            const limits = text.rules.replace('%1', min).replace('%2', step)
                .replace('%3', Math.floor(max / step) * step);
            if (min > 1 || step > 1) {
                element('small', limits, wrap);
            }
            collect.push(() => {
                const n = Number(qty.value);
                qty.setCustomValidity(n > 0 && n < min ? limits : '');
                return item.amount * n;
            });
            return qty;
        });

        function update() {
            bundleSelected = false;
            const amount = collect.reduce((sum, read) => sum + read(), purchase.amount || 0);
            if (purchase.bundle) {
                submit.disabled = !bundleSelected;
            }
            if (members.length) {
                submit.disabled = !members.some(control => control.valueAsNumber > 0);
            }
            price.dataset.amount = amount.toFixed(2);
            price.textContent = currency.format(amount);
        }
        fields.oninput = fields.onchange = update;
        update();
    };
}());
