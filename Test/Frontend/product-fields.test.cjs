'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const {JSDOM} = require('jsdom');

const source = fs.readFileSync(path.join(__dirname, '../../view/frontend/web/js/product-fields.js'), 'utf8');
const text = {
    currency: 'USD', optional: 'optional', select: 'Select', none: 'None',
    choose: 'Choose', quantity: 'Quantity', downloads: 'Downloads', rules: 'Minimum %1, step %2'
};

function setup(purchase) {
    const dom = new JSDOM('<!doctype html><html lang="en"><body><form><div id="fields"></div>' +
        '<button type="submit">Add</button></form><strong id="price"></strong></body></html>', {
        runScripts: 'outside-only', url: 'https://example.test/'
    });
    const {window} = dom;
    const {document} = window;
    const form = document.querySelector('form');
    const fields = document.querySelector('#fields');
    const price = document.querySelector('#price');
    const submit = document.querySelector('button');
    function element(tag, content, parent) {
        const node = document.createElement(tag);
        if (content) {
            node.textContent = content;
        }
        parent.append(node);
        return node;
    }
    window.eval(source);
    window.KramKitProductFields(purchase, fields, price, text, submit, element);
    function control(name) {
        const result = Array.from(form.elements).find(item => item.name === name);
        assert.ok(result, 'Missing control ' + name);
        return result;
    }
    function change(node, value) {
        if (node.type === 'checkbox' || node.type === 'radio') {
            node.checked = value;
        } else {
            node.value = value;
        }
        node.dispatchEvent(new window.Event('input', {bubbles: true}));
        node.dispatchEvent(new window.Event('change', {bubbles: true}));
    }
    function entries() {
        return Array.from(new window.FormData(form).entries());
    }
    return {dom, form, fields, price, submit, control, change, entries};
}

test('custom text, select, radio and optional date serialize and update the price', () => {
    const ui = setup({
        amount: 10,
        options: [
            {id: '1', label: 'Engraving', type: 'field', required: true, max: 8, amount: 2, values: []},
            {id: '2', label: 'Note', type: 'area', required: false, max: 20, amount: 1, values: []},
            {id: '3', label: 'Finish', type: 'drop_down', required: true, amount: 0,
                values: [{id: '31', label: 'Matte', amount: 3}]},
            {id: '4', label: 'Ribbon', type: 'radio', required: false, amount: 0,
                values: [{id: '41', label: 'Red', amount: 4}, {id: '42', label: 'Blue', amount: 5}]},
            {id: '5', label: 'Date', type: 'date', required: false, amount: 6, values: []}
        ]
    });
    try {
        assert.equal(ui.price.dataset.amount, '10.00');
        assert.equal(ui.form.checkValidity(), false);
        assert.equal(ui.entries().some(([name]) => name.startsWith('options[5]')), false);
        ui.change(ui.control('options[1]'), 'Hello');
        ui.change(ui.control('options[2]'), 'Note');
        ui.change(ui.control('options[3]'), '31');
        const radio = Array.from(ui.form.elements).find(item => item.name === 'options[4]' && item.value === '42');
        ui.change(radio, true);
        assert.equal(ui.form.checkValidity(), true);
        assert.equal(ui.price.dataset.amount, '21.00');
        const date = ui.fields.querySelector('input[type="date"]');
        ui.change(date, '2028-02-29');
        assert.equal(ui.price.dataset.amount, '27.00');
        const entries = Object.fromEntries(ui.entries());
        assert.equal(entries['options[1]'], 'Hello');
        assert.equal(entries['options[2]'], 'Note');
        assert.equal(entries['options[3]'], '31');
        assert.equal(entries['options[4]'], '42');
        assert.equal(entries['options[5][date]'], '2028-02-29');
        assert.equal(entries['options[5][date_internal]'], '2028-02-29 00:00:00');
        ui.change(date, '');
        assert.equal(ui.price.dataset.amount, '21.00');
        assert.equal(ui.entries().some(([name]) => name.startsWith('options[5]')), false);
    } finally {
        ui.dom.window.close();
    }
});

test('required custom checkbox and multiple selections contribute each amount', () => {
    const ui = setup({amount: 5, options: [
        {id: '8', label: 'Extras', type: 'checkbox', required: true, amount: 0,
            values: [{id: '81', label: 'A', amount: 2}, {id: '82', label: 'B', amount: 3}]},
        {id: '9', label: 'Colors', type: 'multiple', required: false, amount: 0,
            values: [{id: '91', label: 'C', amount: 4}]}
    ]});
    try {
        assert.equal(ui.form.checkValidity(), false);
        const extras = Array.from(ui.fields.querySelectorAll('input[name="options[8][]"]'));
        ui.change(extras[1], true);
        assert.equal(ui.form.checkValidity(), true);
        ui.change(extras[0], true);
        ui.change(ui.control('options[9][]'), true);
        assert.equal(ui.price.dataset.amount, '14.00');
        assert.deepEqual(ui.entries(), [
            ['options[8][]', '81'], ['options[8][]', '82'], ['options[9][]', '91']
        ]);
    } finally {
        ui.dom.window.close();
    }
});

test('grouped quantities update price, constraints and native names', () => {
    const ui = setup({members: [
        {id: '10', label: 'First', amount: 2.5, quantity: {min: 2, max: 8, step: 2}},
        {id: '20', label: 'Second', amount: 4, quantity: {min: 1, max: 10, step: 1}}
    ]});
    try {
        assert.equal(ui.submit.disabled, true);
        ui.change(ui.control('super_group[10]'), '1');
        assert.equal(ui.form.checkValidity(), false);
        ui.change(ui.control('super_group[10]'), '4');
        ui.change(ui.control('super_group[20]'), '2');
        assert.equal(ui.submit.disabled, false);
        assert.equal(ui.form.checkValidity(), true);
        assert.equal(ui.price.dataset.amount, '18.00');
        assert.deepEqual(ui.entries(), [['super_group[10]', '4'], ['super_group[20]', '2']]);
    } finally {
        ui.dom.window.close();
    }
});

test('bundle choices use native selection names and only active editable quantities', () => {
    const ui = setup({amount: 10, bundle: {fields: [
        {id: '1', label: 'Single', type: 'select', required: true, values: [
            {id: '11', label: 'A', amount: 3, qty: 2, editable: true},
            {id: '12', label: 'B', amount: 5, qty: 1, editable: false}
        ]},
        {id: '2', label: 'Checks', type: 'checkbox', required: false, values: [
            {id: '21', label: 'C', amount: 5, qty: 1, editable: true},
            {id: '22', label: 'D', amount: 7, qty: 2, editable: true}
        ]},
        {id: '3', label: 'Multiple', type: 'multi', required: false, values: [
            {id: '31', label: 'E', amount: 2, qty: 1, editable: true}
        ]}
    ]}});
    try {
        ui.change(ui.fields.querySelector('select'), '11');
        ui.change(ui.control('bundle_option_qty[1]'), '4');
        ui.change(ui.control('bundle_option[2][21]'), true);
        ui.change(ui.control('bundle_option_qty[2][21]'), '2');
        ui.change(ui.control('bundle_option[3][]'), true);
        ui.change(ui.control('bundle_option_qty[3][31]'), '3');
        assert.equal(ui.price.dataset.amount, '38.00');
        assert.equal(ui.form.checkValidity(), true);
        assert.deepEqual(ui.entries().sort(), [
            ['bundle_option[1]', '11'], ['bundle_option_qty[1]', '4'],
            ['bundle_option[2][21]', '21'], ['bundle_option_qty[2][21]', '2'],
            ['bundle_option[3][]', '31'], ['bundle_option_qty[3][31]', '3']
        ].sort());
        ui.change(ui.control('bundle_option[1]'), '12');
        assert.equal(ui.entries().some(([name]) => name === 'bundle_option_qty[1]'), false);
        assert.equal(ui.price.dataset.amount, '31.00');
    } finally {
        ui.dom.window.close();
    }
});

test('downloadable links serialize with native names and change the price', () => {
    const ui = setup({amount: 8, links: [
        {id: '41', label: 'PDF', amount: 2}, {id: '42', label: 'Audio', amount: 3}
    ]});
    try {
        assert.equal(ui.form.checkValidity(), false);
        const links = Array.from(ui.fields.querySelectorAll('input[name="links[]"]'));
        ui.change(links[0], true);
        ui.change(links[1], true);
        assert.equal(ui.form.checkValidity(), true);
        assert.equal(ui.price.dataset.amount, '13.00');
        assert.deepEqual(ui.entries(), [['links[]', '41'], ['links[]', '42']]);
    } finally {
        ui.dom.window.close();
    }
});

test('an optional bundle radio can be cleared without posting its quantity or an empty ID', () => {
    const ui = setup({amount: 5, bundle: {fields: [
        {id: '4', label: 'Bottle', type: 'radio', required: false, values: [
            {id: '23', label: 'Small', amount: 2, qty: 2, editable: true}
        ]}
    ]}});
    try {
        assert.ok(ui.submit.disabled);
        ui.change(ui.control('bundle_option[4]'), true);
        assert.equal(ui.price.dataset.amount, '9.00');
        assert.ok(!ui.submit.disabled);
        ui.fields.querySelector('button').click();
        assert.equal(ui.price.dataset.amount, '5.00');
        assert.deepEqual(ui.entries(), []);
        assert.ok(ui.submit.disabled);
    } finally {
        ui.dom.window.close();
    }
});
