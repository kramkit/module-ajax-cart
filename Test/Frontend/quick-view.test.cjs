'use strict';

const {test} = require('node:test');
const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {execFileSync} = require('node:child_process');
const {resolve} = require('node:path');
const {gzipSync} = require('node:zlib');
const {JSDOM} = require('jsdom');

const view = resolve(__dirname, '../../view/frontend');
const script = readFileSync(resolve(view, 'web/js/quick-view.js'), 'utf8');
const cartScript = readFileSync(resolve(view, 'web/js/cart.js'), 'utf8');
const variantScript = readFileSync(resolve(view, 'web/js/variants.js'), 'utf8');
const tick = () => new Promise(done => setImmediate(done));

test('listing and deferred purchase assets stay within their gzip budgets', () => {
    const size = source => gzipSync(source, {level: 9}).length;
    const initial = size(script) + size(readFileSync(resolve(view, 'web/css/quick-view.css')));
    const cart = size(cartScript);
    const fields = size(readFileSync(resolve(view, 'web/js/product-fields.js')));
    const variants = size(variantScript);
    const purchase = size(script) + cart;
    assert.ok(initial < 7.5 * 1024, 'Listing assets in bytes ' + initial);
    assert.ok(purchase < 8.6 * 1024, 'Simple purchase JavaScript in bytes ' + purchase);
    assert.ok(initial + cart < 12 * 1024, 'Simple purchase assets in bytes ' + (initial + cart));
    assert.ok(variants < 2.5 * 1024, 'Variant controls in bytes ' + variants);
    assert.ok(purchase + variants < 11 * 1024, 'Configurable purchase JavaScript budget exceeded');
    assert.ok(purchase + variants + fields < 12.5 * 1024, 'All JavaScript budget exceeded');
    assert.ok(fields < 1.6 * 1024, 'Optional fields in bytes ' + fields);
});

function template(drawer) {
    const render = [
        'function __($s) {return $s;}',
        '$block = $escaper = $secureRenderer = new class {',
        '    public function isActive() {return true;}',
        '    public function hasDrawer() {return (bool)$GLOBALS["argv"][2];}',
        '    public function hasNavigation() {return true;}',
        '    public function currency() {return "USD";}',
        '    public function options() {return $this;}',
        '    public function canAdd() {return true;}',
        '    public function reviews() {return true;}',
        '    public function coupons() {return true;}',
        '    public function checkout() {return true;}',
        '    public function shortcuts() {return true;}',
        '    public function placement() {return "category";}',
        '    public function palette() {return "forest";}',
        '    public function triggerLabel() {return "Quick view";}',
        '    public function events() {return true;}',
        '    public function minicart() {return false;}',
        '    public function getUrl($s) {return "/" . $s;}',
        '    public function getViewFileUrl($s) {return $s;}',
        '    public function renderTag(...$params) {return "";}',
        '    public function __call($name, $args) {return htmlspecialchars($args[0]);}',
        '};',
        'require $argv[1];'
    ].join('\n');
    return execFileSync('php', ['-r', render, resolve(view, 'templates/dialog.phtml'), String(+drawer)], {
        encoding: 'utf8'
    });
}

const templates = [template(false), template(true)];
const preview = id => ({
    id, name: 'Pack ' + id, price: '$49.00', images: [], description: '',
    purchase: {quantity: {min: 1, max: 100, step: 1}, choices: []}
});
const cart = (qty = 2) => ({
    items: [{id: 7, name: 'Pack 1', qty, price: '$49.00', options: ['Color · Blue'], editable: true}],
    total: '$' + qty * 49 + '.00', subtotal: '$' + qty * 49 + '.00', version: 'snapshot' + qty
});
const added = {state: 'added', line: 7, cart: cart()};

function shop(t, drawer = true, placement = 'category', scripts = 'ready') {
    const cards = [1, 2].map(id => '<li class="product-item"><a class="product-item-link" href="/p' +
        id + '">Bag</a><input name="product" value="' + id + '"></li>').join('');
    const {window} = new JSDOM('<main><ul class="products wrapper">' + cards + '</ul></main>' +
        templates[+drawer], {url: 'https://shop.example/bags', runScripts: 'outside-only'});
    t.after(() => window.close());
    const {document, Event} = window;
    const find = selector => document.querySelector(selector);
    window.HTMLElement.prototype.getClientRects = () => [{}];
    window.HTMLDialogElement.prototype.showModal = function () {
        this.nameAtOpen = find('#kk-quick-name').textContent;
        this.open = true;
    };
    window.HTMLDialogElement.prototype.close = function () {
        this.open = false;
        this.dispatchEvent(new Event('close'));
    };
    const calls = [];
    const refreshes = [];
    window.requirejs = (modules, callback) => callback({
        invalidate: () => {},
        reload: sections => refreshes.push(Array.from(sections))
    });
    window.fetch = (url, init) => new Promise((done, fail) => calls.push({
        url: String(url), ...init, fail,
        reply: (data, status = 200) => done({ok: status === 200, status, json: async () => data})
    }));
    document.cookie = 'form_key=active';
    const dialog = find('#kk-quick');
    dialog.dataset.placement = placement;
    const list = find('.products.wrapper');
    if (placement === 'widgets') {
        list.className = 'widget block-products-list';
    } else if (placement === 'product_lists') {
        list.className = 'products-related';
    }
    if (scripts === 'ready') {
        window.eval(cartScript);
        window.eval(variantScript);
    } else if (scripts === 'preview') {
        delete dialog.dataset.cartScript;
    }
    window.eval(script);
    const trigger = find('.kk-quick-open');
    trigger.click();
    const form = find('.kk-info form');
    const add = () => form.dispatchEvent(new Event('submit', {cancelable: true}));
    return {window, document, find, calls, trigger, add, form, refreshes};
}

test('an older preview cannot replace the next product, even if the transport ignores abort', async t => {
    const {find, calls, form} = shop(t);
    assert.equal(calls.length, 1);
    assert.ok(form.hidden);
    find('[data-next]').click();
    assert.ok(calls[0].signal.aborted);
    calls[1].reply(preview(2));
    await tick();
    calls[0].reply(preview(1));
    await tick();
    assert.equal(find('#kk-quick-name').textContent, 'Pack 2');
    assert.equal(find('[data-details]').pathname, '/p2');
    assert.ok(!form.hidden);
});

test('closing a pending preview cancels it, restores focus and ignores a late reply', async t => {
    const {find, calls, trigger, document, form} = shop(t);
    find('[data-close]').click();
    assert.equal(document.activeElement, trigger);
    assert.ok(calls[0].signal.aborted);
    calls[0].reply(preview(1));
    await tick();
    assert.ok(!find('dialog').open && form.hidden);
    assert.equal(calls.length, 1);
});

test('a double submit followed by a lost response issues only one write and a receipt read', async t => {
    const {calls, find, add, refreshes} = shop(t);
    calls[0].reply(preview(1));
    await tick();
    find('[name=qty]').value = '2';
    add();
    add();
    assert.equal(calls.length, 2);
    const token = calls[1].headers['X-KramKit-Operation'];
    assert.match(token, /^[a-f0-9]{32}$/);
    assert.equal(calls[1].body.get('qty'), '2');
    calls[1].fail(new Error('reply lost'));
    await tick();
    assert.equal(calls[2].body.get('intent'), 'review');
    assert.equal(calls[2].headers['X-KramKit-Operation'], token);
    calls[2].reply(added);
    await tick();
    assert.equal(calls.length, 3);
    assert.match(find('[data-feedback]').textContent, /Blue · In cart 2/);
    assert.equal(find('[data-total]').textContent, '$98.00');
    assert.ok(!find('.kk-drawer').hidden && find('.kk-body').hidden);
    assert.ok(refreshes[0].includes('cart'));
    find('[data-return]').click();
    assert.ok(find('.kk-drawer').hidden && !find('.kk-info form').hidden);
});

test('a closed dialog with an uncertain write checks the receipt on reopen, including without a drawer', async t => {
    const {calls, find, trigger, add, window} = shop(t, false);
    calls[0].reply(preview(1));
    await tick();
    add();
    find('[data-close]').click();
    calls[1].fail();
    await tick();
    calls[2].fail();
    await tick();
    assert.equal(window.sessionStorage.length, 1);
    trigger.click();
    calls[3].reply(preview(1));
    await tick();
    assert.equal(calls[4].body.get('intent'), 'review');
    assert.equal(calls[4].headers['X-KramKit-Operation'], calls[1].headers['X-KramKit-Operation']);
    calls[4].reply(added);
    await tick();
    assert.equal(window.sessionStorage.length, 0);
    assert.match(find('[data-status]').textContent, /Added to your cart/);
    assert.equal(calls.filter(call => call.url.endsWith('/cart/add')).length, 1);
});

test('price changes and stock errors preserve valid fields and require a fresh deliberate submit', async t => {
    const {calls, find, add, form, window} = shop(t);
    const data = preview(1);
    data.purchase.choices = {
        fields: [{label: 'Color', id: '93', values: [{id: '5', label: 'Blue'}]}],
        variants: [{price: '$65.00', selection: {'93': '5'}}]
    };
    calls[0].reply(data);
    await tick();
    const select = find('select');
    select.value = '5';
    select.dispatchEvent(new window.Event('change'));
    find('[name=qty]').value = '3';
    add();
    calls[1].reply({state: 'price', price: '$67.00', cart: cart()});
    await tick();
    assert.equal(calls.length, 2);
    assert.equal(find('[data-price]').textContent, '$67.00');
    assert.ok(!form.hidden && find('.kk-drawer').hidden);
    add();
    assert.equal(calls[2].headers['X-KramKit-Price'], '%2467.00');
    assert.equal(calls[2].body.get('super_attribute[93]'), '5');
    assert.notEqual(calls[1].headers['X-KramKit-Operation'], calls[2].headers['X-KramKit-Operation']);
    calls[2].reply({state: 'rejected', message: 'Insufficient stock', cart: cart()});
    await tick();
    assert.equal(find('[data-status]').textContent, 'Insufficient stock');
    assert.equal(find('[name=qty]').value, '3');
    assert.equal(select.value, '5');
});

test('a stale edit displays the saved cart and requires a new decision before removal', async t => {
    const {calls, find, window} = shop(t);
    calls[0].reply(preview(1));
    await tick();
    find('[data-basket]').click();
    calls[1].reply({state: 'ready', cart: cart()});
    await tick();
    const qty = find('.kk-edits input');
    qty.value = '3';
    qty.dispatchEvent(new window.Event('input'));
    find('.kk-edits button[type=submit]').click();
    assert.equal(calls[2].body.get('version'), 'snapshot2');
    assert.equal(calls[2].body.get('intent'), 'update');
    calls[2].reply({state: 'conflict', cart: cart(4)});
    await tick();
    assert.equal(find('.kk-edits input').value, '4');
    assert.equal(find('[data-feedback]').dataset.state, 'error');
    find('.kk-edits .kk-remove').click();
    find('.kk-edits + div button:last-child').click();
    assert.equal(calls.length, 3);
    find('.kk-edits .kk-remove').click();
    find('.kk-edits + div button.kk-remove').click();
    assert.equal(calls[3].body.get('version'), 'snapshot4');
    assert.equal(calls[3].body.get('intent'), 'remove');
    calls[3].reply({state: 'removed', line: 7, cart: {items: [], version: 'empty'}});
    await tick();
    assert.ok(find('[data-totals]').hidden);
    assert.match(find('[data-lines]').textContent, /empty/);
});

test('an expired form key never produces a success confirmation', async t => {
    const {calls, find, add, form} = shop(t);
    calls[0].reply(preview(1));
    await tick();
    add();
    calls[1].reply({state: 'session'}, 403);
    await tick();
    assert.match(find('[data-status]').textContent, /expired/);
    assert.equal(find('[data-status]').dataset.state, 'error');
    assert.ok(form.hidden);
    assert.equal(calls.length, 2);
});

test('a slow private section refresh cannot overwrite a later cart edit', async t => {
    const {calls, find, window, add} = shop(t);
    const reloads = [];
    window.requirejs = (deps, done) => done({
        invalidate: () => {},
        reload: sections => new Promise(resolve => reloads.push({sections, resolve}))
    });
    calls[0].reply(preview(1));
    await tick();
    add();
    calls[1].reply(added);
    await tick();
    assert.equal(reloads.length, 1);
    const qty = find('.kk-edits input');
    qty.value = '3';
    qty.dispatchEvent(new window.Event('input'));
    find('.kk-edits button[type=submit]').click();
    calls[2].reply({state: 'updated', line: 7, cart: cart(3)});
    await tick();
    assert.equal(find('[data-total]').textContent, '$147.00');
    assert.equal(reloads.length, 1);
    reloads[0].resolve();
    await tick();
    assert.equal(reloads.length, 2);
    assert.deepEqual(Array.from(reloads[1].sections), ['cart', 'messages']);
    reloads[1].resolve();
});

test('a preview timeout leaves a working product link and no purchase controls', async t => {
    const {calls, find, window, form} = shop(t);
    let expire;
    const schedule = window.setTimeout;
    window.setTimeout = (fn, delay) => {
        if (delay === 10000) {
            expire = fn;
            return 0;
        }
        return schedule(fn, delay);
    };
    find('[data-next]').click();
    calls[1].signal.addEventListener('abort', () => calls[1].fail(new Error('deadline')));
    expire();
    await tick();
    assert.equal(find('[data-status]').dataset.state, 'error');
    assert.equal(find('[data-details]').pathname, '/p2');
    assert.ok(form.hidden);
    assert.equal(calls.length, 2);
});

test('Hyvä supplies its current form key and reloads private data after the verified change', async t => {
    const {calls, window, refreshes, add} = shop(t);
    let reloads = 0;
    window.hyva = {getFormKey: () => 'live-key'};
    window.addEventListener('reload-customer-section-data', () => reloads++);
    calls[0].reply(preview(1));
    await tick();
    add();
    assert.equal(calls[1].body.get('form_key'), 'live-key');
    calls[1].reply(added);
    await tick();
    assert.equal(reloads, 1);
    assert.equal(refreshes.length, 0);
});

test('dependent swatches update the image and quantity rules and clear incompatible choices', async t => {
    const {calls, find, window, form, add} = shop(t);
    const data = preview(1);
    data.images = ['/bag.jpg', '/side.jpg'];
    data.purchase.choices = {
        fields: [
            {label: 'Color', id: '93', values: [{id: 'blue', label: 'Blue', color: '#00f'},
                {id: 'red', label: 'Red', image: '/red-swatch.jpg'}]},
            {label: 'Size', id: '140', values: [{id: 'small', label: 'Small', color: '#aaa'},
                {id: 'large', label: 'Large', color: '#bbb'}]}
        ],
        variants: [
            {selection: {'93': 'blue', '140': 'small'}, price: '$60.00', image: '/blue.jpg',
                tiers: [{qty: 9, amount: 51, price: '$51.00'}], quantity: {min: 3, max: 15, step: 3}},
            {selection: {'93': 'red', '140': 'large'}, price: '$70.00', image: '/red.jpg',
                quantity: {min: 2, max: 10, step: 2}}
        ]
    };
    calls[0].reply(data);
    await tick();
    const swatch = value => find('.kk-swatches button[value="' + value + '"]');
    const qty = find('[name=qty]');
    const submit = form.querySelector('button[type=submit]');
    assert.ok(submit.disabled);
    assert.equal(swatch('red').querySelector('img').getAttribute('src'), '/red-swatch.jpg');
    swatch('blue').click();
    assert.ok(swatch('large').disabled);
    swatch('small').click();
    assert.equal(find('[data-main]').getAttribute('src'), '/blue.jpg');
    assert.equal(find('[data-price]').textContent, '$60.00');
    assert.deepEqual([qty.value, qty.min, qty.max, qty.step], ['3', '3', '15', '3']);
    qty.value = '9';
    qty.dispatchEvent(new window.Event('input'));
    swatch('small').click();
    assert.equal(qty.value, '9');
    assert.equal(find('[data-price]').textContent, '$51.00');
    swatch('red').click();
    assert.equal(find('[data-breaks]').textContent, '');
    assert.ok(swatch('small').disabled);
    assert.equal(swatch('small').getAttribute('aria-pressed'), 'false');
    assert.equal(find('select[name="super_attribute[140]"]').value, '');
    assert.ok(submit.disabled);
    add();
    assert.equal(calls.length, 1);
    swatch('large').click();
    assert.equal(find('[data-main]').getAttribute('src'), '/red.jpg');
    assert.deepEqual([qty.value, qty.min, qty.max, qty.step], ['2', '2', '10', '2']);
    assert.equal(find('[data-price]').textContent, '$70.00');
    qty.value = '3';
    assert.equal(qty.checkValidity(), false);
    qty.value = '4';
    form.dispatchEvent(new window.Event('submit', {cancelable: true}));
    assert.equal(calls[1].body.get('super_attribute[93]'), 'red');
    assert.equal(calls[1].body.get('super_attribute[140]'), 'large');
    calls[1].reply(added);
    await tick();
});

test('new product cards are registered once and participate in navigation', async t => {
    const {document, find, calls} = shop(t);
    const list = document.querySelector('.products.wrapper');
    const card = document.createElement('li');
    card.className = 'product-item';
    card.innerHTML = '<a class="product-item-link" href="/p3">New bag</a><input name="product" value="3">';
    list.append(card);
    await tick();
    assert.equal(card.querySelectorAll('.kk-quick-open').length, 1);
    assert.match(card.querySelector('.kk-quick-open').getAttribute('aria-label'), /New bag/);
    find('[data-next]').click();
    calls[1].reply(preview(2));
    await tick();
    find('[data-next]').click();
    assert.equal(new URL(calls[2].url).searchParams.get('id'), '3');
    calls[2].reply(preview(3));
    await tick();
    assert.equal(find('[data-details]').pathname, '/p3');
    assert.ok(find('[data-next]').disabled);
});

test('events require explicit consent and expose only the permitted fields', async t => {
    const {window, calls, find, add} = shop(t);
    const events = [];
    window.addEventListener('kramkit:ajax-cart', event => events.push({...event.detail}));
    window.kramKitAjaxCartConsent = () => false;
    calls[0].reply(preview(1));
    await tick();
    assert.deepEqual(events, []);
    window.kramKitAjaxCartConsent = () => true;
    find('[data-details]').addEventListener('click', event => event.preventDefault());
    find('[data-details]').click();
    add();
    calls[1].reply({...added, lines: [7]});
    await tick();
    assert.deepEqual(events, [{type: 'handoff', product: 1}, {type: 'added', product: 1, lines: 1}]);
    window.kramKitAjaxCartConsent = () => { throw new Error('Consent unavailable'); };
    find('[data-return]').click();
    add();
    calls[2].reply(added);
    await tick();
    assert.equal(events.length, 2);
    assert.equal(find('[data-feedback]').dataset.state, 'success');
});

test('verified native sections are set directly and a coupon is applied in the drawer', async t => {
    const {window, calls, find, add} = shop(t);
    const sets = [];
    let reloads = 0;
    window.requirejs = (deps, done) => done({
        set: (name, data) => sets.push([name, data]),
        invalidate: () => { throw new Error('Unexpected invalidation'); },
        reload: () => { reloads++; }
    });
    calls[0].reply(preview(1));
    await tick();
    add();
    const sections = {cart: {summary_count: 2}, messages: {messages: []}};
    calls[1].reply({...added, sections, cart: {...cart(), coupon: ''}});
    await tick();
    assert.deepEqual(sets, [['cart', sections.cart], ['messages', sections.messages]]);
    assert.equal(reloads, 0);
    assert.equal(find('[data-promotion]').hidden, false);
    find('[data-coupon] input').value = ' SAVE10 ';
    find('[data-coupon]').dispatchEvent(new window.Event('submit', {cancelable: true}));
    assert.equal(calls[2].body.get('intent'), 'apply');
    assert.equal(calls[2].body.get('code'), 'SAVE10');
    assert.equal(calls[2].body.get('version'), 'snapshot2');
    calls[2].reply({state: 'applied', message: 'Coupon applied', sections,
        cart: {...cart(), coupon: 'SAVE10', discount: '$10.00', total: '$88.00', version: 'discounted'}});
    await tick();
    assert.equal(find('[data-applied-code] strong').textContent, 'SAVE10');
    assert.equal(find('[data-total]').textContent, '$88.00');
    assert.equal(find('[data-feedback]').dataset.state, 'success');
    assert.equal(reloads, 0);
    assert.equal(sets.length, 4);
});

test('simple product quantity tiers show the lowest eligible price and confirm the cart', async t => {
    const {window, calls, find, add} = shop(t, false);
    const data = preview(1);
    data.purchase.tiers = [{qty: 5, amount: 45, price: '$45.00'}, {qty: 10, amount: 40, price: '$40.00'}];
    calls[0].reply(data);
    await tick();
    const qty = find('[name=qty]');
    qty.value = '10';
    qty.dispatchEvent(new window.Event('input'));
    assert.equal(find('[data-price]').textContent, '$40.00');
    qty.value = '6';
    qty.dispatchEvent(new window.Event('input'));
    assert.equal(find('[data-price]').textContent, '$45.00');
    qty.value = '2';
    qty.dispatchEvent(new window.Event('input'));
    assert.equal(find('[data-price]').textContent, '$49.00');
    add();
    assert.equal(calls[1].body.get('qty'), '2');
    assert.equal(calls[1].headers['X-KramKit-Price'], '%2449.00');
    calls[1].reply(added);
    await tick();
    assert.equal(find('[data-confirm]').hidden, false);
    assert.equal(find('[data-status]').dataset.state, 'success');
    assert.match(find('[data-status]').textContent, /In cart 2/);
});

test('drawer recommendations open inside the same dialog and retain the original focus target', async t => {
    const {calls, find, add, trigger, document} = shop(t);
    calls[0].reply(preview(1));
    await tick();
    add();
    calls[1].reply({...added, suggestions: [
        {id: 9, name: 'Guide', url: '/guide'},
        {id: 10, name: 'Unrelated site', url: 'https://example.org/not-local'}
    ]});
    await tick();
    assert.equal(document.querySelectorAll('.kk-related a').length, 1);
    assert.equal(calls.length, 2);
    find('.kk-related button').click();
    assert.equal(document.activeElement, find('.kk-bar [data-close]'));
    assert.equal(new URL(calls[2].url).searchParams.get('id'), '9');
    calls[2].reply(preview(9));
    await tick();
    assert.equal(find('[data-details]').pathname, '/guide');
    add();
    assert.equal(calls[3].body.get('product'), '9');
    calls[3].reply({...added, cart: {...cart(), items: [{...cart().items[0], product: 9}]}});
    await tick();
    find('.kk-drawer [data-close]').click();
    assert.equal(document.activeElement, trigger);
});

test('a named dialog retains focus at the end of the list and during an uncertain write', async t => {
    const {calls, document, find, add} = shop(t, false);
    assert.equal(find('dialog').nameAtOpen, 'Bag');
    calls[0].reply(preview(1));
    await tick();
    const next = find('[data-next]');
    next.focus();
    next.click();
    assert.ok(next.disabled);
    assert.equal(document.activeElement, find('#kk-quick-name'));
    assert.equal(find('#kk-position').textContent, 'Product 2 of 2');
    calls[1].reply(preview(2));
    await tick();
    find('.kk-purchase button').focus();
    add();
    assert.equal(document.activeElement, find('[data-status]'));
    calls[2].reply({state: 'unknown'});
    await tick();
    assert.equal(document.activeElement, find('[data-status]'));
    assert.ok(find('[data-confirm] [data-checkout]').hidden);
});

for (const placement of ['widgets', 'product_lists']) {
    test(placement + ' limits controls and navigation to the active list', async t => {
        const {document, find, calls} = shop(t, true, placement);
        const list = find('.product-item').parentElement;
        const copy = list.cloneNode(true);
        const unrelated = list.cloneNode(true);
        unrelated.className = 'products wrapper';
        unrelated.querySelectorAll('.kk-quick-open').forEach(button => button.remove());
        document.querySelector('main').append(copy, unrelated);
        await tick();
        assert.equal(copy.querySelectorAll('.kk-quick-open').length, 2);
        assert.equal(unrelated.querySelectorAll('.kk-quick-open').length, 0);
        find('[data-next]').click();
        calls[1].reply(preview(2));
        await tick();
        assert.ok(find('[data-next]').disabled);
        assert.equal(find('#kk-position').textContent, 'Product 2 of 2');
    });
}

test('the drawer withdraws checkout when the updated quote stops qualifying', async t => {
    const {calls, find, add} = shop(t);
    calls[0].reply(preview(1));
    await tick();
    assert.ok(find('.kk-drawer [data-checkout]').hidden);
    add();
    calls[1].reply({...added, cart: {...cart(), checkout: true}});
    await tick();
    assert.equal(find('.kk-drawer [data-checkout]').pathname, '/checkout');
    assert.equal(find('.kk-drawer [data-checkout]').hidden, false);
    find('.kk-edits .kk-remove').click();
    assert.match(find('.kk-edits + div').getAttribute('aria-label'), /Pack 1/);
    find('.kk-edits + div button.kk-remove').click();
    calls[2].reply({state: 'removed', cart: {items: [], version: 'empty'}});
    await tick();
    assert.ok(find('.kk-drawer [data-checkout]').hidden);
});

test('card shortcuts activate the existing control once without mutating the basket', async t => {
    const {document, find, calls, trigger} = shop(t);
    const native = document.createElement('button');
    native.type = 'button';
    native.dataset.addto = 'wishlist';
    let activations = 0;
    native.onclick = () => activations++;
    trigger.closest('.product-item').append(native);
    calls[0].reply(preview(1));
    await tick();
    assert.ok(!find('[data-shortcuts]').hidden);
    assert.ok(find('[data-native="compare"]').hidden);
    find('[data-native="wishlist"]').click();
    assert.equal(activations, 1);
    assert.equal(calls.length, 1);
    assert.ok(!find('dialog').open);
});

test('a replaced trigger restores focus to its current listing card', async t => {
    const {document, trigger, find} = shop(t);
    const card = trigger.closest('.product-item');
    const replacement = card.cloneNode(true);
    card.replaceWith(replacement);
    await tick();
    find('[data-close]').click();
    assert.equal(document.activeElement, replacement.querySelector('.kk-quick-open'));
});

test('product gallery shortcuts cannot cancel the native modal keyboard behavior', t => {
    const {document, find, window} = shop(t, true, 'product_lists');
    document.addEventListener('keydown', event => event.preventDefault());
    for (const key of ['Escape', ' ', 'ArrowLeft', 'ArrowRight', 'Home', 'End']) {
        const event = new window.KeyboardEvent('keydown', {key, bubbles: true, cancelable: true});
        assert.ok(find('[data-close]').dispatchEvent(event));
    }
    const outside = new window.KeyboardEvent('keydown', {key: 'Escape', bubbles: true, cancelable: true});
    assert.ok(!document.querySelector('main').dispatchEvent(outside));
});

test('a featured CMS link keeps its fallback and has independent navigation', async t => {
    const {document, calls, find} = shop(t, true, 'widgets');
    const link = document.createElement('span');
    link.className = 'kk-featured';
    link.innerHTML = '<a class="product-item-link" data-product-id="7" href="/p7">Trail guide</a>';
    document.querySelector('main').append(link);
    await tick();
    assert.equal(link.firstElementChild.pathname, '/p7');
    const trigger = link.querySelector('.kk-quick-open');
    assert.equal(trigger.getAttribute('aria-label'), 'Quick view — Trail guide');
    trigger.click();
    calls[1].reply(preview(7));
    await tick();
    assert.equal(find('[data-details]').pathname, '/p7');
    assert.equal(find('#kk-position').textContent, 'Product 1 of 1');
    assert.ok(find('[data-prev]').disabled && find('[data-next]').disabled);
});

for (const [name, route] of [['wishlist', '/wishlist/index/add'], ['compare', '/catalog/product_compare/add']]) {
    test('Hyva uses the native post helper once even with deferred ' + name + ' controls', async t => {
        const {window, document, find, calls, trigger} = shop(t);
        const posts = [];
        window.hyva = {postForm: data => posts.push(JSON.parse(JSON.stringify(data)))};
        const native = document.createElement('button');
        native.dataset.addto = name;
        native.setAttribute('x-ignore', '');
        native.onclick = () => posts.push('duplicate');
        trigger.closest('.product-item').append(native);
        calls[0].reply(preview(1));
        await tick();
        const action = find('[data-native="' + name + '"]');
        assert.ok(!action.hidden);
        action.click();
        assert.deepEqual(posts, [{action: route, data: {product: '1'}}]);
        assert.equal(calls.length, 1);
    });
}

function jacket() {
    const data = preview(1);
    data.purchase.choices = {
        fields: [
            {label: 'Color', id: '93', values: [{id: 'blue', label: 'Blue'}, {id: 'red', label: 'Red'}]},
            {label: 'Size', id: '140', values: [{id: 's', label: 'Small'}, {id: 'l', label: 'Large'}]}
        ],
        variants: [
            {selection: {'93': 'blue', '140': 's'}, price: '$69.00', image: '/blue.jpg'},
            {selection: {'93': 'red', '140': 's'}, price: '$69.00', image: '/red.jpg'},
            {selection: {'93': 'blue', '140': 'l'}, price: '$74.00', image: '/large.jpg',
                quantity: {min: 4, max: 20, step: 2}}
        ]
    };
    return data;
}

function choose(window, element, value) {
    element.value = value;
    element.dispatchEvent(new window.Event('change', {bubbles: true}));
}

test('a size-first choice limits colors and preserves a compatible entered quantity', async t => {
    const {find, calls, window, add} = shop(t);
    calls[0].reply(jacket());
    await tick();
    const size = find('select[name="super_attribute[140]"]');
    const color = find('select[name="super_attribute[93]"]');
    const qty = find('[name=qty]');
    choose(window, size, 'l');
    assert.ok(color.querySelector('[value=red]').disabled);
    choose(window, color, 'blue');
    assert.equal(qty.value, '4');
    assert.match(find('[data-status]').textContent, /adjusted to 4/);
    const plus = find('.kk-purchase .kk-stepper button:last-child');
    plus.click();
    assert.equal(qty.value, '6');
    choose(window, size, 's');
    assert.equal(qty.value, '6');
    choose(window, color, 'red');
    assert.equal(qty.value, '6');
    assert.equal(find('[data-main]').getAttribute('src'), '/red.jpg');
    add();
    assert.equal(calls[1].body.get('qty'), '6');
    assert.equal(calls[1].body.get('super_attribute[93]'), 'red');
});

test('in-dialog choices survive navigation and are revalidated, then cleared on close', async t => {
    const {find, calls, window, trigger, form} = shop(t);
    calls[0].reply(jacket());
    await tick();
    choose(window, find('select[name="super_attribute[140]"]'), 'l');
    choose(window, find('select[name="super_attribute[93]"]'), 'blue');
    form.elements.qty.value = '8';
    find('[data-next]').click();
    calls[1].reply(preview(2));
    await tick();
    assert.equal(form.elements.qty.value, '1');
    find('[data-prev]').click();
    calls[2].reply(jacket());
    await tick();
    assert.equal(form.elements.qty.value, '8');
    assert.equal(find('[data-price]').textContent, '$74.00');
    assert.ok(find('select option[value=red]').disabled);
    assert.equal(window.sessionStorage.length, 0);
    find('[data-next]').click();
    calls[3].reply(preview(2));
    await tick();
    find('[data-prev]').click();
    const changed = jacket();
    changed.purchase.choices.variants.pop();
    calls[4].reply(changed);
    await tick();
    assert.ok(find('.kk-purchase [type=submit]').disabled);
    assert.equal(find('select[name="super_attribute[140]"]').value, '');
    assert.match(find('[data-status]').textContent, /Size/);
    find('[data-close]').click();
    trigger.click();
    calls[5].reply(jacket());
    await tick();
    assert.equal(find('select').value, '');
    assert.equal(form.elements.qty.value, '1');
});

test('reset options returns keyboard focus and does not submit the product', async t => {
    const {find, calls, window, document} = shop(t);
    calls[0].reply(jacket());
    await tick();
    choose(window, find('select'), 'red');
    find('.kk-reset').click();
    assert.equal(find('select').value, '');
    assert.equal(document.activeElement, find('select'));
    assert.ok(!find('option[value=l]').disabled);
    assert.equal(calls.length, 1);
});

test('steppers enforce pack sizes and never save until Update is chosen', async t => {
    const {find, calls} = shop(t);
    calls[0].reply(preview(1));
    await tick();
    find('[data-basket]').click();
    const data = cart(4);
    data.items[0].quantity = {min: 4, max: 7, step: 2};
    calls[1].reply({state: 'ready', cart: data});
    await tick();
    const minus = find('.kk-edits .kk-stepper button:first-child');
    const plus = find('.kk-edits .kk-stepper button:last-child');
    const update = find('.kk-edits [type=submit]');
    assert.ok(minus.disabled && update.disabled);
    assert.match(plus.getAttribute('aria-label'), /Increase quantity.*Pack 1.*Blue/);
    plus.focus();
    plus.click();
    assert.equal(plus.ownerDocument.activeElement, find('.kk-edits input'));
    assert.equal(find('.kk-edits input').value, '6');
    assert.ok(plus.disabled && !update.disabled);
    assert.equal(calls.length, 2);
    minus.click();
    assert.ok(update.disabled && minus.disabled);
    plus.click();
    update.click();
    update.click();
    assert.equal(calls.length, 3);
    assert.equal(calls[2].body.get('qty'), '6');
    assert.equal(calls[2].body.get('version'), 'snapshot4');
});

test('public review labels are store-specific and cleared between requests', async t => {
    const {find, calls, window} = shop(t);
    window.document.documentElement.lang = 'en_US';
    calls[0].reply({...preview(1), reviews: {percent: 90, count: 2}});
    await tick();
    const link = find('[data-reviews]');
    assert.equal(link.textContent, '4.5 out of 5 · 2 reviews');
    assert.equal(link.href, 'https://shop.example/p1#reviews');
    find('[data-next]').click();
    assert.ok(link.hidden && !link.hasAttribute('href'));
    window.hyva = {};
    calls[1].reply({...preview(2), reviews: {percent: 0, count: 1}});
    await tick();
    assert.equal(link.textContent, '1 review');
    assert.equal(link.href, 'https://shop.example/p2#customer-review-list');
    find('[data-prev]').click();
    calls[2].reply(preview(1));
    await tick();
    assert.ok(link.hidden && link.textContent === '');
});

test('preview-only mode requests no cart asset', async t => {
    const {find, calls, form} = shop(t, false, 'category', 'preview');
    calls[0].reply({...preview(1), purchase: null});
    await tick();
    assert.ok(form.hidden);
    assert.ok(!find('head script'));
    assert.equal(calls.length, 1);
});

test('cart code starts alongside a preview and retries after an unavailable asset', async t => {
    const {find, calls, form, window} = shop(t, true, 'category', 'slow');
    assert.match(find('head script').src, /cart.js$/);
    assert.equal(calls.length, 1);
    find('head script').dispatchEvent(new window.Event('error'));
    const data = preview(1);
    data.purchase.options = [{id: 5}];
    calls[0].reply(data);
    await tick();
    assert.ok(form.hidden && find('[data-basket]').disabled);
    assert.ok(!find('[data-fallback]').hidden);
    assert.equal(find('head script'), null);
    assert.equal(find('[data-price]').textContent, '$49.00');
    find('[data-next]').click();
    calls[1].reply(preview(2));
    window.eval(cartScript);
    find('head script').dispatchEvent(new window.Event('load'));
    await tick();
    assert.ok(!form.hidden && !find('[data-basket]').disabled);
    assert.equal(find('head script'), null);
});

test('a missing field script keeps the product readable without an incomplete order form', async t => {
    const {find, calls, window, form, add} = shop(t);
    const data = preview(1);
    data.purchase.options = [{id: 5}];
    data.description = 'Trail bag';
    calls[0].reply(data);
    await tick();
    find('head script').dispatchEvent(new window.Event('error'));
    await tick();
    assert.equal(find('[data-description]').textContent, 'Trail bag');
    assert.equal(find('[data-details]').pathname, '/p1');
    assert.ok(!find('[data-fallback]').hidden && form.hidden);
    assert.ok(!find('[data-basket]').disabled);
    add();
    assert.equal(calls.length, 1);
});

test('the preview deadline cancels stalled option code and leaves the next item usable', async t => {
    const {find, calls, window, form} = shop(t);
    let timeout;
    window.setTimeout = callback => { timeout = callback; return 1; };
    find('[data-next]').click();
    const data = preview(2);
    data.purchase.options = [{id: 5}];
    calls[1].reply(data);
    await tick();
    assert.match(find('head script').src, /product-fields.js$/);
    timeout();
    await tick();
    assert.equal(find('head script'), null);
    assert.ok(form.hidden);
    assert.equal(find('[data-status]').dataset.state, 'error');
    assert.equal(find('[data-details]').pathname, '/p2');
    find('[data-prev]').click();
    calls[2].reply(preview(1));
    await tick();
    assert.ok(!form.hidden);
});

for (const withDrawer of [true, false]) {
    test('a prior price receipt never changes the next product with drawer ' + withDrawer, async t => {
        const {find, calls, add, window, form} = shop(t, withDrawer);
        calls[0].reply(preview(1));
        await tick();
        add();
        find('[data-close]').click();
        calls[1].fail();
        await tick();
        calls[2].fail();
        await tick();
        window.document.querySelectorAll('main .kk-quick-open')[1].click();
        calls[3].reply({...preview(2), price: '$22.00'});
        await tick();
        calls[4].reply({state: 'price', price: '$85.00', cart: cart()});
        await tick();
        if (withDrawer) {
            find('[data-return]').click();
        }
        assert.equal(find('[data-price]').textContent, '$22.00');
        assert.ok(!form.hidden);
        add();
        assert.equal(calls[5].body.get('product'), '2');
        assert.equal(calls[5].headers['X-KramKit-Price'], '%2422.00');
    });
}

const suggestedBottle = {id: 9, name: 'Bottle', url: '/bottle', offer: '$29.00'};

async function recommendations(t, suggestions = [suggestedBottle]) {
    const ctx = shop(t);
    ctx.calls[0].reply(preview(1));
    await tick();
    ctx.add();
    ctx.calls[1].reply({...added, suggestions});
    await tick();
    return ctx;
}

test('adding a recommendation sends only the selected item once and never carries over fields', async t => {
    const {calls, find, form, document, window} = await recommendations(t);
    form.elements.qty.value = '18';
    const note = document.createElement('input');
    note.name = 'options[7]';
    note.value = 'private';
    form.append(note);
    find('[data-price]').dataset.amount = '49.00';
    const events = [];
    window.kramKitAjaxCartConsent = () => true;
    window.addEventListener('kramkit:ajax-cart', event => events.push({...event.detail}));
    const buy = find('[data-quick-add-item]');
    assert.equal(buy.getAttribute('aria-label'), 'Add 1 · $29.00 — Bottle');
    buy.click();
    buy.click();
    assert.equal(calls.length, 3);
    assert.deepEqual(Object.fromEntries(calls[2].body), {
        product: '9', qty: '1', form_key: 'active', kk_quickview: '1'
    });
    assert.equal(calls[2].headers['X-KramKit-Price'], '%2429.00');
    const saved = {...cart(1).items[0], id: 8, product: 9, name: 'Bottle', price: '$29.00', options: []};
    calls[2].reply({state: 'added', line: 8, lines: [8], cart: {...cart(1), items: [cart(1).items[0], saved],
        total: '$78.00', subtotal: '$78.00'}});
    await tick();
    assert.equal(find('[data-total]').textContent, '$78.00');
    assert.match(find('[data-feedback]').textContent, /Bottle/);
    assert.equal(document.activeElement, find('[data-feedback]'));
    assert.deepEqual(events, [{type: 'added', product: 9, lines: 1}]);
    buy.click();
    assert.equal(calls.length, 3);
    find('[data-return]').click();
    assert.equal(form.elements.qty.value, '18');
    assert.equal(find('[data-price]').dataset.amount, '49.00');
});

test('a changed offer stays in the drawer and requires explicit acceptance of the fresh price', async t => {
    const {calls, find, document} = await recommendations(t);
    find('[data-quick-add-item]').click();
    calls[2].reply({state: 'price', price: '$32.00', cart: cart(),
        suggestions: [{...suggestedBottle, offer: '$32.00'}]});
    await tick();
    assert.equal(calls.length, 3);
    assert.match(find('[data-feedback]').textContent, /price changed/);
    assert.equal(document.activeElement, find('[data-feedback]'));
    assert.equal(find('[data-price]').textContent, '$49.00');
    const fresh = find('[data-quick-add-item]');
    assert.match(fresh.textContent, /32\.00/);
    fresh.click();
    assert.equal(calls[3].headers['X-KramKit-Price'], '%2432.00');
    calls[3].reply({state: 'rejected', message: 'Unavailable', cart: cart()});
    await tick();
    assert.equal(find('[data-feedback]').textContent, 'Unavailable');
    assert.ok(!find('[data-quick-add-item]'));
});

test('an interrupted recommendation write checks its receipt without resubmission', async t => {
    const {calls, find} = await recommendations(t);
    find('[data-quick-add-item]').click();
    calls[2].fail();
    await tick();
    assert.equal(calls.length, 4);
    assert.equal(calls[3].body.get('intent'), 'review');
    assert.ok(!calls[3].body.has('product'));
    assert.equal(calls[3].headers['X-KramKit-Operation'], calls[2].headers['X-KramKit-Operation']);
    calls[3].reply({state: 'unknown', cart: cart()});
    await tick();
    assert.equal(find('[data-feedback]').dataset.state, 'error');
    assert.equal(calls.length, 4);
});

test('recommendations with no verified offer or an external URL have no direct add', async t => {
    const {find} = await recommendations(t, [
        {...suggestedBottle, offer: null},
        {...suggestedBottle, url: 'https://elsewhere.example/item'}
    ]);
    assert.ok(!find('[data-quick-add-item]'));
    assert.ok(find('.kk-related .kk-quick-open'));
});

test('native configuration is same-store and Escape cancels removal while retaining the drawer', async t => {
    const {calls, find, document, window, add} = shop(t);
    calls[0].reply(preview(1));
    await tick();
    add();
    const basket = cart(4);
    Object.assign(basket.items[0], {configure: '/checkout/cart/configure/id/7/', quantity: {min: 4, max: 21, step: 2}});
    basket.items.push({...basket.items[0], id: 8, configure: 'https://elsewhere.example/line'});
    calls[1].reply({...added, cart: basket});
    await tick();
    const link = find('[data-lines] article a');
    assert.equal(link.pathname, '/checkout/cart/configure/id/7/');
    assert.equal(document.querySelectorAll('[data-lines] article a').length, 1);
    assert.match(link.getAttribute('aria-label'), /Edit options.*Pack 1.*Blue/);
    assert.match(find('#kk-line-rule-7').textContent, /Maximum 20/);
    const remove = find('.kk-edits .kk-remove');
    remove.click();
    const event = new window.KeyboardEvent('keydown', {key: 'Escape', bubbles: true, cancelable: true});
    document.activeElement.dispatchEvent(event);
    assert.ok(event.defaultPrevented && find('dialog').open && !find('.kk-drawer').hidden);
    assert.equal(document.activeElement, remove);
    assert.equal(calls.length, 2);
});

test('a cached Luma card waits for the native form key and sends a single fresh add', async t => {
    const {calls, find, window, add, document} = shop(t);
    document.cookie = 'form_key=; Max-Age=0; path=/';
    find('.product-item').insertAdjacentHTML('beforeend', '<input name="form_key" value="cached">');
    let provider;
    window.requirejs = ([name], ready) => {
        if (name === 'Magento_PageCache/js/form-key-provider') provider = ready;
    };
    calls[0].reply(preview(1));
    await tick();
    add();
    add();
    assert.equal(calls.length, 1);
    assert.equal(window.sessionStorage.length, 0);
    provider(() => { document.cookie = 'form_key=current; path=/'; });
    await tick();
    assert.equal(calls.length, 2);
    assert.equal(calls[1].body.get('form_key'), 'current');
    calls[1].reply(added);
    await tick();
    assert.equal(find('[data-feedback]').dataset.state, 'success');
    assert.equal(window.sessionStorage.length, 0);
});

for (const state of ['closed', 'timeout', 'unavailable']) {
    test('a ' + state + ' form key request never starts a cart write or reserves a receipt', async t => {
        const {calls, find, window, add, document} = shop(t);
        document.cookie = 'form_key=; Max-Age=0; path=/';
        let expire, provider, fail;
        window.requirejs = ([name], ready, error) => {
            if (name === 'Magento_PageCache/js/form-key-provider') {
                provider = ready;
                fail = error;
            }
        };
        calls[0].reply(preview(1));
        await tick();
        window.setTimeout = callback => { expire = callback; return 1; };
        add();
        if (state === 'closed') find('[data-close]').click();
        if (state === 'timeout') expire();
        if (state === 'unavailable') fail();
        provider(() => { document.cookie = 'form_key=late; path=/'; });
        await tick();
        assert.equal(calls.length, 1);
        assert.equal(document.cookie, '');
        assert.equal(window.sessionStorage.length, 0);
        if (state !== 'closed') assert.match(find('[data-status]').textContent, /expired/);
    });
}

const picks = [
    {...suggestedBottle, amount: 29},
    {id: 10, name: 'Cap', url: '/cap', offer: '$15.00', amount: 15},
    {id: 11, name: 'Light', url: '/light', offer: '$19.50', amount: 19.5}
];

test('a set of accessories uses the displayed prices and one versioned request', async t => {
    const {calls, find, document, form} = await recommendations(t, picks);
    const boxes = document.querySelectorAll('.kk-related input');
    const summary = find('.kk-related [role=status]');
    const submit = summary.nextElementSibling;
    assert.equal(boxes.length, 3);
    assert.equal(boxes[1].getAttribute('aria-label'), 'Select — Cap — $15.00');
    assert.ok(submit.disabled);
    form.elements.qty.value = '11';
    boxes[0].click();
    assert.ok(submit.disabled);
    boxes[1].click();
    assert.match(summary.textContent, /2 selected · \$44.00/);
    boxes[2].click();
    assert.match(summary.textContent, /3 selected · \$63.50/);
    boxes[0].click();
    submit.click();
    submit.click();
    assert.equal(calls.length, 3);
    assert.equal(calls[2].url, '/kkquickview/cart/manage');
    assert.deepEqual(Object.fromEntries(calls[2].body), {
        intent: 'group', version: 'snapshot2', 'offers[10]': '$15.00', 'offers[11]': '$19.50', form_key: 'active'
    });
    const saved = cart();
    saved.items.push(...picks.slice(1).map(item => ({...item, product: item.id, qty: 1, options: []})));
    calls[2].reply({state: 'added', line: 10, lines: [10, 11], cart: saved});
    await tick();
    assert.equal(document.querySelectorAll('.kk-recent').length, 2);
    assert.match(find('[data-feedback]').textContent, /Cap.*Light/);
    assert.equal(document.activeElement, find('[data-feedback]'));
    assert.equal(form.elements.qty.value, '11');
});

test('a stale group offer clears checkboxes, keeps the original price and never retries', async t => {
    const {calls, find, document} = await recommendations(t, picks);
    document.querySelectorAll('.kk-related input').forEach(input => input.click());
    find('.kk-related [role=status] + button').click();
    calls[2].reply({state: 'price', cart: cart(), suggestions: picks});
    await tick();
    assert.match(find('[data-feedback]').textContent, /price changed/);
    assert.equal(document.querySelectorAll('.kk-related :checked').length, 0);
    assert.equal(find('[data-price]').textContent, '$49.00');
    assert.equal(calls.length, 3);
});

test('a lost group response is checked with the original receipt and no second add', async t => {
    const {calls, find, document} = await recommendations(t, picks);
    document.querySelectorAll('.kk-related input').forEach(input => input.click());
    find('.kk-related [role=status] + button').click();
    calls[2].fail(new Error('disconnected'));
    await tick();
    assert.equal(calls[3].body.get('intent'), 'review');
    assert.equal(calls[3].headers['X-KramKit-Operation'], calls[2].headers['X-KramKit-Operation']);
    assert.equal(calls[3].body.has('offers[9]'), false);
    calls[3].reply({state: 'unknown', cart: cart()});
    await tick();
    assert.equal(calls.length, 4);
    assert.match(find('[data-feedback]').textContent, /unconfirmed/);
});

test('one eligible accessory keeps its direct action without group controls', async t => {
    const {find} = await recommendations(t, [picks[0], {...picks[1], offer: null}]);
    assert.ok(find('[data-quick-add-item]'));
    assert.equal(find('.kk-related input'), null);
});

async function savedJacket(t, other = false) {
    const ctx = shop(t);
    ctx.calls[0].reply(other ? preview(1) : jacket());
    await tick();
    ctx.find('[data-basket]').click();
    const saved = cart();
    Object.assign(saved.items[0], {
        product: other ? 2 : 1, configure: '/configure/7', selection: {93: 'blue', 140: 's'}
    });
    ctx.calls[1].reply({state: 'ready', cart: saved});
    await tick();
    const edit = ctx.find('.kk-edits button[aria-label^="Change variant"]');
    edit.focus();
    edit.click();
    await tick();
    return {...ctx, edit, saved};
}

test('the inline editor reuses the matrix and Escape returns focus without a write', async t => {
    const {window, calls, find, edit, document} = await savedJacket(t);
    const first = find('.kk-editor select');
    assert.equal(first.value, 'blue');
    assert.equal(document.activeElement, first);
    assert.equal(find('.kk-editor input').value, '2');
    assert.ok(find('.kk-editor button[type=submit]').disabled);
    const escape = new window.KeyboardEvent('keydown', {key: 'Escape', bubbles: true, cancelable: true});
    first.dispatchEvent(escape);
    assert.ok(escape.defaultPrevented && !find('.kk-editor') && find('dialog').open);
    assert.equal(document.activeElement, edit);
    assert.equal(calls.length, 2);
});

test('variant editing adjusts the pack size, checks the price and preserves the underlying preview', async t => {
    const {window, calls, find, document, saved, form} = await savedJacket(t);
    const [, size] = document.querySelectorAll('.kk-editor select');
    choose(window, size, 'l');
    assert.equal(find('.kk-editor input').value, '4');
    assert.match(find('.kk-editor [role=status]').textContent, /adjusted to 4.*\$74.00/);
    const save = find('.kk-editor button[type=submit]');
    save.click();
    save.click();
    assert.equal(calls.length, 3);
    assert.deepEqual(Object.fromEntries(calls[2].body), {
        intent: 'variant', version: 'snapshot2', item: '7', qty: '4', price: '$74.00', form_key: 'active',
        'super_attribute[93]': 'blue', 'super_attribute[140]': 'l'
    });
    saved.items[0] = {...saved.items[0], id: 12, qty: 4, options: ['Blue', 'Large']};
    calls[2].reply({state: 'updated', line: 12, cart: saved});
    await tick();
    assert.match(find('[data-feedback]').textContent, /Cart item updated.*Blue.*Large.*4/);
    assert.equal(find('.kk-editor'), null);
    assert.equal(form.querySelector('select').value, '');
});

test('changed variant prices invalidate the matrix and require a fresh choice', async t => {
    const {window, calls, find, saved} = await savedJacket(t);
    choose(window, find('.kk-editor select'), 'red');
    find('.kk-editor button[type=submit]').click();
    calls[2].reply({state: 'price', price: '$82.00', cart: saved});
    await tick();
    assert.match(find('[data-feedback]').textContent, /price changed/);
    assert.equal(find('[data-price]').textContent, '');
    find('.kk-edits button[aria-label^="Change variant"]').click();
    assert.match(calls[3].url, /id=1&edit=1/);
    find('.kk-editor button').click();
    assert.ok(calls[3].signal.aborted);
    calls[3].reply(jacket());
    await tick();
    assert.equal(find('.kk-editor'), null);
    assert.equal(calls.length, 4);
});

test('an unavailable saved matrix leaves the native edit link working', async t => {
    const {calls, find} = await savedJacket(t, true);
    assert.match(calls[2].url, /id=2&edit=1/);
    calls[2].reply({available: false}, 404);
    await tick();
    assert.match(find('[data-feedback]').textContent, /Use Edit options/);
    assert.equal(find('[data-lines] article a').pathname, '/configure/7');
    assert.equal(find('.kk-editor'), null);
});

test('a failed variant script keeps a readable preview and the native product route', async t => {
    const {calls, find, form, window} = shop(t);
    delete window.KramKitVariants;
    calls[0].reply(jacket());
    await tick();
    assert.match(find('head script').src, /variants.js$/);
    find('head script').dispatchEvent(new window.Event('error'));
    await tick();
    assert.ok(form.hidden);
    assert.ok(!find('[data-fallback]').hidden);
    assert.equal(find('[data-details]').pathname, '/p1');
});

test('repeated edit clicks share one script request and failure leaves the native editor available', async t => {
    const {window, calls, find, document} = shop(t);
    delete window.KramKitVariants;
    calls[0].reply(preview(1));
    await tick();
    find('[data-basket]').click();
    const saved = cart();
    Object.assign(saved.items[0], {product: 2, configure: '/configure/7', selection: {93: 'blue', 140: 's'}});
    calls[1].reply({state: 'ready', cart: saved});
    await tick();
    const trigger = find('.kk-edits button[aria-label^="Change variant"]');
    trigger.click();
    trigger.click();
    assert.equal(document.querySelectorAll('head script').length, 1);
    find('head script').dispatchEvent(new window.Event('error'));
    await tick();
    assert.ok(!trigger.hasAttribute('aria-busy'));
    assert.equal(document.activeElement, find('[data-feedback]'));
    assert.equal(find('article a').pathname, '/configure/7');
    assert.equal(calls.length, 2);
});
