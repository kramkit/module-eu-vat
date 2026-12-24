// Run with NODE_PATH pointing to a jsdom installation.
const assert = require('assert');
const fs = require('fs');
const path = require('path');
const {JSDOM} = require('jsdom');
const {execFileSync} = require('node:child_process');
const script = fs.readFileSync(path.join(__dirname, '../../view/frontend/web/js/registration.js'), 'utf8');
const messages = {hint: 'Hint', required: 'Required', wait: 'Wait', checking: 'Checking', unavailable: 'Unavailable',
    malformed: 'Malformed', mismatch: 'Mismatch', retry: 'Check again', offline: 'Offline',
    suggestion: 'Use registered details', preview: 'Preview', apply: 'Apply', undo: 'Undo',
    company: 'Company', street: 'Street', postcode: 'Postal code', city: 'City', saveFailed: 'Save failed'};
const details = {company: 'Registered', street: 'Main 1', postcode: '12345', city: 'City'};
const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
async function until(predicate, description) {
    for (let i = 0; i < 80; i++) { if (predicate()) { return; } await sleep(10); }
    throw new Error('Timed out: ' + description);
}
function setup(html, settings = {}, fetcher) {
    const dom = new JSDOM('<div data-kramkit-vat-config></div>' + html, {
        runScripts: 'outside-only', pretendToBeVisual: true, url: 'https://example.test/'
    });
    const w = dom.window;
    w.document.querySelector('[data-kramkit-vat-config]').setAttribute('data-kramkit-vat-config', JSON.stringify({
        url: '/check', delay: 0, fillMode: 'ask', messages, ...settings
    }));
    w.fetch = fetcher || (async () => ({ok: true, json: async () => ({
        status: 'valid', country: 'DE', message: 'Valid', suggestion: details
    })}));
    w.eval(script);
    return {dom, w, doc: w.document};
}
function field(doc, name) { return [...doc.querySelectorAll('input, select')].find(el => el.name === name); }
function change(w, el, value) { el.value = value; el.dispatchEvent(new w.Event('input', {bubbles: true})); }
async function frames(w) {
    await new Promise(resolve => w.requestAnimationFrame(() => w.requestAnimationFrame(resolve)));
}
async function offer(doc) {
    await until(() => doc.querySelector('.kramkit-vat-offer'), 'offer');
    doc.querySelector('.kramkit-vat-offer').click();
}
async function run(name, fn) { await fn(); console.log('Passed: ' + name); }
(async () => {
    const [patterns, numbers] = JSON.parse(execFileSync('php', ['-r',
        'ob_start(); require $argv[1]; ob_end_clean(); echo json_encode([$syntax::PATTERNS, $examples]);',
        path.join(__dirname, '../Registry/countries.php')], {encoding: 'utf8'}));
    await run('inactive live checks do not request assistant styles or attach controls', async () => {
        const {dom, doc, w} = setup('<form><input name="vat_id"></form>', {url: '', stylesheet: '/assistant.css'});
        try {
            await frames(w);
            assert(!doc.querySelector('link[rel=stylesheet], .kramkit-vat-assistant'));
        } finally { dom.window.close(); }
    });
    await run('late checkout discovery coalesces changes and resumes after the last address disappears', async () => {
        const {dom, doc, w} = setup('<form id="checkout"></form>');
        try {
            await frames(w);
            const form = doc.getElementById('checkout'), original = doc.querySelectorAll.bind(doc);
            let scans = 0;
            doc.querySelectorAll = selector => {
                if (selector.includes('vat_id')) { scans++; }
                return original(selector);
            };
            for (let i = 0; i < 50; i++) {
                form.classList.toggle('loading');
                form.hidden = !form.hidden;
            }
            await frames(w);
            assert.equal(scans, 0, 'visibility changes before the first field');
            for (let i = 0; i < 50; i++) {
                form.insertAdjacentHTML('beforeend', '<div><input name="line"></div>');
                await Promise.resolve();
            }
            const input = form.querySelector('input');
            input.name = 'vat_id';
            await frames(w);
            assert.equal(scans, 1, 'one search for the complete form');
            assert(input.hasAttribute('aria-describedby'));
            form.hidden = true;
            await frames(w);
            assert(!input.hasAttribute('aria-describedby'));
            form.hidden = false;
            await frames(w);
            assert(input.hasAttribute('aria-describedby'));
            input.name = 'other';
            await frames(w);
            assert(!form.querySelector('.kramkit-vat-assistant'));
            input.setAttribute('data-kramkit-vat-input', '');
            await frames(w);
            assert(input.hasAttribute('aria-describedby'));
            assert.equal(form.querySelectorAll('.kramkit-vat-assistant').length, 1);
        } finally { dom.window.close(); }
    });
    await run('one pending request serves two addresses without sharing later edits', async () => {
        const requests = [];
        const {dom, doc, w} = setup('<form><div class="field"><input name="vat_id" value="DE111"></div></form>'.repeat(2),
            {stylesheet: '/assistant.css'}, (url, opts) => new Promise(resolve => requests.push({opts, resolve})));
        try {
            const [a, b] = doc.querySelectorAll('input');
            await until(() => doc.querySelectorAll('[aria-busy="true"]').length === 2, 'two readers');
            assert.equal(doc.querySelectorAll('link[rel=stylesheet]').length, 1);
            assert.equal(requests.length, 1);
            change(w, a, 'DE222');
            await until(() => requests.length === 2, 'changed address');
            assert(!requests[0].opts.signal.aborted);
            requests[0].resolve({ok: true, json: async () => ({status: 'invalid', message: 'First'})});
            await until(() => b.form.textContent.includes('First'), 'unchanged address');
            assert(!a.form.textContent.includes('First'));
            change(w, a, 'DE111');
            await until(() => requests.length === 3, 'settled responses are not stored in the browser');
            assert(requests[1].opts.signal.aborted);
            requests[2].resolve({ok: true, json: async () => ({status: 'valid', message: 'Third'})});
            await until(() => a.form.textContent.includes('Third'), 'current reply');
            assert.equal(doc.querySelectorAll('[aria-busy]').length, 0);
        } finally { dom.window.close(); }
    });
    await run('late address controls release a shared request only after the last removal', async () => {
        const requests = [];
        const {dom, doc, w} = setup('<main></main>', {}, (url, opts) => new Promise(resolve => requests.push({opts, resolve})));
        try {
            await frames(w);
            doc.querySelector('main').innerHTML = '<form><div class="field"><input value="DE123"></div></form>'.repeat(2);
            await frames(w);
            const [a, b] = doc.querySelectorAll('input');
            a.name = b.name = 'vat_id';
            await until(() => doc.querySelectorAll('[aria-busy="true"]').length === 2, 'late inputs');
            assert.equal(requests.length, 1);
            a.form.remove();
            await frames(w);
            assert(!requests[0].opts.signal.aborted);
            b.form.remove();
            await until(() => requests[0].opts.signal.aborted, 'last input removed');
            requests[0].resolve({ok: true, json: async () => ({status: 'valid', message: 'Discarded'})});
            await frames(w);
            assert(!doc.querySelector('.kramkit-vat-assistant'));
        } finally { dom.window.close(); }
    });
    await run('retry after an outage preserves input and never submits the form', async () => {
        let calls = 0, submits = 0;
        const {dom, doc} = setup('<form><div class="field"><input name="vat_id" value="DE111"></div></form>',
            {}, async () => {
                if (++calls === 1) { throw new Error('Offline'); }
                return {ok: true, json: async () => ({status: 'valid', message: 'Confirmed'})};
            });
        try {
            doc.addEventListener('submit', event => { submits++; event.preventDefault(); });
            await until(() => doc.querySelector('.kramkit-vat-retry'), 'retry available');
            const button = doc.querySelector('.kramkit-vat-retry');
            assert.equal(button.type, 'button');
            button.click();
            button.click();
            await until(() => doc.querySelector('[data-state=valid]'), 'recovered');
            assert.equal(calls, 2);
            assert.equal(submits, 0);
            assert.equal(field(doc, 'vat_id').value, 'DE111');
            assert(!doc.querySelector('.kramkit-vat-retry'));
        } finally { dom.window.close(); }
    });
    await run('rate-limited retries wait and disappear on clearing the number', async () => {
        let calls = 0;
        const {dom, doc, w} = setup('<form><div class="field"><input name="vat_id" value="DE111"></div></form>',
            {}, async () => {
                calls++;
                return {ok: true, json: async () => ({status: 'limited', message: 'Wait a minute'})};
            });
        try {
            await until(() => doc.querySelector('.kramkit-vat-retry:disabled'), 'limited');
            doc.querySelector('.kramkit-vat-retry').click();
            change(w, field(doc, 'vat_id'), '');
            await frames(w);
            assert(!doc.querySelector('.kramkit-vat-retry'));
            assert.equal(calls, 1);
        } finally { dom.window.close(); }
    });
    await run('all 29 country formats agree with the PHP fixtures before server confirmation', async () => {
        assert.equal(Object.keys(patterns).length, 29);
        const inputs = numbers.map(number => '<form><div class="field"><input name="vat_id" value="' +
            number.toLowerCase() + '"></div></form>').join('');
        const calls = [];
        const {dom, doc, w} = setup(inputs, {patterns}, async (url, params) => {
            calls.push(new URLSearchParams(params.body).get('vat').toUpperCase());
            return {ok: true, json: async () => ({status: 'invalid', message: 'Not confirmed'})};
        });
        try {
            await until(() => calls.length === numbers.length, 'all well-formed examples reached the server');
            assert.deepEqual(calls.slice().sort(), numbers.slice().sort());
            assert.equal(doc.querySelectorAll('[data-state="valid"]').length, 0);
            doc.querySelectorAll('input[name="vat_id"]').forEach(input => change(w, input, input.value + '!'));
            await frames(w);
            assert.equal(doc.querySelectorAll('[data-state="malformed"]').length, numbers.length);
            assert.equal(calls.length, numbers.length);
        } finally { dom.window.close(); }
    });
    await run('shared formats, immediate feedback on blur and one request for a complete number', async () => {
        const calls = [], events = [];
        const {dom, w, doc} = setup('<form><div class="field"><input name="vat_id"></div>' +
            '<input name="country_id" value="DE"></form>', {patterns, delay: 1500}, async (url, params) => {
            calls.push(new URLSearchParams(params.body).get('vat'));
            return {ok: true, json: async () => ({status: 'invalid', message: 'Registry rejection'})};
        });
        try {
            const input = field(doc, 'vat_id'), country = field(doc, 'country_id');
            doc.addEventListener('kramkit:vat:checked', e => events.push([e.detail.status, e.detail.country]));
            input.focus();
            change(w, input, 'de-12');
            await frames(w);
            assert.equal(events.length, 0);
            input.blur();
            await frames(w);
            assert.deepEqual(events, [['malformed', 'DE']]);
            change(w, country, 'FR');
            await frames(w);
            assert.deepEqual(events.at(-1), ['mismatch', 'FR']);
            assert.equal(calls.length, 0);
            change(w, country, 'GR');
            input.focus();
            change(w, input, 'el 123.456.789');
            input.blur();
            await frames(w);
            assert.deepEqual(calls, ['el 123.456.789']);
            assert.equal(events.at(-1)[0], 'invalid');
            input.focus();
            input.blur();
            await frames(w);
            assert.equal(calls.length, 1);
        } finally { dom.window.close(); }
    });
    await run('alias, dot scope, preview, conflicts, events and undo', async () => {
        const {dom, w, doc} = setup('<form><div class="field"><input name="shipping.tax_number" value="DE123"></div><select name="shipping.country_id"><option value="DE">Germany</option></select><input name="shipping.company"><input name="shipping.street.0"><input name="shipping.postcode"><input name="shipping.city" value="Existing"><input name="billing.company" value="Other"></form>', {aliases: 'tax_number'});
        try {
            const events = [];
            doc.addEventListener('kramkit:vat:checked', e => events.push(e.detail));
            await offer(doc);
            assert.equal(events.length, 1);
            assert.deepStrictEqual(JSON.parse(JSON.stringify(events[0])), {status: 'valid', country: 'DE'});
            const checks = doc.querySelectorAll('.kramkit-vat-assistant input');
            assert.equal(checks.length, 4); assert(checks[3].disabled);
            // A value typed after preview must also be protected.
            change(w, field(doc, 'shipping.postcode'), 'Typed');
            const delivered = [];
            field(doc, 'shipping.company').addEventListener('input', () => delivered.push('input'));
            field(doc, 'shipping.company').addEventListener('change', () => delivered.push('change'));
            doc.querySelector('.kramkit-vat-assistant button').click();
            assert.equal(field(doc, 'shipping.company').value, 'Registered');
            assert.equal(field(doc, 'shipping.street.0').value, 'Main 1');
            assert.equal(field(doc, 'shipping.postcode').value, 'Typed');
            assert.equal(field(doc, 'shipping.city').value, 'Existing');
            assert.equal(field(doc, 'billing.company').value, 'Other');
            assert.deepStrictEqual(delivered, ['input', 'change']);
            change(w, field(doc, 'shipping.company'), 'Edited');
            doc.querySelector('.kramkit-vat-assistant button').click();
            assert.equal(field(doc, 'shipping.company').value, 'Edited');
            assert.equal(field(doc, 'shipping.street.0').value, '');
            assert.equal(field(doc, 'shipping.postcode').value, 'Typed');
        } finally { dom.window.close(); }
    });
    for (const role of ['shipping', 'billing']) {
        await run(role + ' deferred autosave batches only changed fields', async () => {
            const component = 'checkout.' + role + '-details.address-form';
            const {dom, w, doc} = setup('<form wire:id="' + component + '">' +
                '<div class="field"><input name="vat_id" value="DE123"></div>' +
                '<input name="company" wire:model.defer="address.company" wire:auto-save>' +
                '<input name="street[0]" wire:model.defer="address.street.0" wire:auto-save>' +
                '<input name="city" wire:model.defer="address.city"></form>' +
                '<form><input name="company" value="Other"></form>');
            try {
                const calls = [];
                w.Magewire = {find: id => {
                    assert.equal(id, component);
                    return {
                        set: (...args) => calls.push(args),
                        call: method => { calls.push(method); return Promise.resolve(true); }
                    };
                }};
                await offer(doc);
                doc.querySelector('.kramkit-vat-assistant button').click();
                assert.deepStrictEqual(calls, [
                    ['address.company', 'Registered', true], ['address.street.0', 'Main 1', true], 'store'
                ]);
                calls.length = 0;
                const street = field(doc, 'street[0]');
                street.replaceWith(street.cloneNode(true));
                change(w, field(doc, 'company'), 'Edited');
                doc.querySelector('.kramkit-vat-assistant button').click();
                assert.deepStrictEqual(calls, [['address.street.0', '', true], 'store']);
                assert.equal(field(doc, 'company').value, 'Edited');
                assert.equal(doc.forms[1].elements.company.value, 'Other');
                assert.equal(field(doc, 'street[0]').value, '');
            } finally { dom.window.close(); }
        });
    }
    await run('autosave failure is visible', async () => {
        const {dom, w, doc} = setup('<form wire:id="checkout.shipping-details.address-form">' +
            '<div class="field"><input name="vat_id" value="DE123"></div>' +
            '<input name="company" wire:model.defer="address.company" wire:auto-save></form>');
        try {
            w.Magewire = {find: () => ({set() {}, call: () => Promise.reject(new Error('Offline'))})};
            await offer(doc);
            doc.querySelector('.kramkit-vat-assistant button').click();
            await until(() => doc.querySelector('.kramkit-vat-assistant').textContent.includes(messages.saveFailed), 'failure');
        } finally { dom.window.close(); }
    });
    await run('late replacement and explicit rescan', async () => {
        const {dom, w, doc} = setup('<form id="form"><div class="field"><input name="vat_id" value="DE123"></div><input name="company"></form>');
        try {
            await offer(doc);
            const old = doc.querySelector('.field');
            const replacement = old.cloneNode(false);
            replacement.innerHTML = '<input name="vat_id" value="DE456">';
            old.replaceWith(replacement);
            doc.dispatchEvent(new w.Event('kramkit:vat:rescan', {bubbles: true}));
            await until(() => replacement.querySelector('.kramkit-vat-offer'), 'replacement offer');
            assert.equal(doc.querySelectorAll('.kramkit-vat-assistant').length, 1);
            assert(!replacement.textContent.includes('Preview'));
        } finally { dom.window.close(); }
    });
    await run('aborted and late stale responses', async () => {
        const requests = [];
        const {dom, w, doc} = setup('<form><div class="field"><input name="vat_id" value="DE111"></div><input name="company"></form>', {}, (url, opts) => new Promise(resolve => requests.push({opts, resolve})));
        try {
            const input = field(doc, 'vat_id'), events = [];
            input.addEventListener('kramkit:vat:checked', e => events.push(e.detail.status));
            await until(() => requests.length === 1, 'first request');
            change(w, input, 'DE222');
            await until(() => requests.length === 2, 'second request');
            assert(requests[0].opts.signal.aborted);
            requests[1].resolve({ok: true, json: async () => ({status: 'invalid', country: 'DE', message: 'Newest'})});
            await until(() => doc.querySelector('.kramkit-vat-assistant').textContent.includes('Newest'), 'new response');
            requests[0].resolve({ok: true, json: async () => ({status: 'valid', country: 'DE', message: 'Stale', suggestion: details})});
            await sleep(50);
            assert(!doc.querySelector('.kramkit-vat-assistant').textContent.includes('Stale'));
            assert(!doc.querySelector('.kramkit-vat-offer'));
            assert.deepStrictEqual(events, ['invalid']);
        } finally { dom.window.close(); }
    });
    await run('split checkout fieldsets read only their own country and company', async () => {
        const requests = [];
        const {dom, w, doc} = setup('<div class="form-shipping-address">' +
            '<div class="field"><input name="vat_id" value="123"></div>' +
            '<select name="country_id"><option value="DE">Germany</option></select><input name="company"></div>' +
            '<div class="billing-address-form"><div class="field"><input name="vat_id" value="456"></div>' +
            '<select name="country_id" disabled><option value="FR">France</option></select><input name="company"></div>',
        {}, (url, opts) => {
            const params = new URLSearchParams(opts.body);
            requests.push([params.get('country'), params.get('vat')]);
            return Promise.resolve({ok: true, json: async () => ({
                status: 'valid', country: params.get('country'), message: 'Valid', suggestion: details
            })});
        });
        try {
            const billing = doc.querySelector('.billing-address-form');
            await until(() => billing.querySelector('.kramkit-vat-offer'), 'billing suggestion');
            assert.deepStrictEqual(requests, [['DE', '123'], ['FR', '456']]);
            await offer(billing);
            billing.querySelector('.kramkit-vat-assistant button').click();
            assert.equal(billing.querySelector('[name="company"]').value, 'Registered');
            assert.equal(field(doc, 'company').value, '');
            const old = billing.querySelector('select');
            const replacement = old.cloneNode(false);
            replacement.append(new w.Option('Netherlands', 'NL'));
            old.replaceWith(replacement);
            await until(() => requests.length === 3, 'replacement country request');
            assert.deepStrictEqual(requests[2], ['NL', '456']);
        } finally { dom.window.close(); }
    });
    await run('hidden and replaced billing controls skip checks and cancel pending results', async () => {
        const requests = [];
        const {dom, doc} = setup('<style>.collapsed {display: none}</style><form>' +
            '<div class="field"><input name="vat_id" type="hidden" value="Hidden"></div>' +
            '<div class="field"><input name="extra_vat" value="Readonly" readonly></div>' +
            '<div class="billing-address-form collapsed"><div class="field"><input name="vat_id" value="Active" ' +
            'aria-describedby="merchant-note"></div><input name="country_id" type="hidden" value="NL"></div></form>',
        {aliases: 'extra_vat'}, (url, opts) => new Promise(resolve => requests.push({opts, resolve})));
        try {
            const billing = doc.querySelector('.billing-address-form');
            const input = billing.querySelector('[name="vat_id"]');
            await sleep(50);
            assert.equal(requests.length, 0);
            assert.equal(doc.querySelectorAll('.kramkit-vat-assistant').length, 0);
            billing.classList.remove('collapsed');
            await until(() => requests.length === 1, 'visible billing request');
            assert.equal(new URLSearchParams(requests[0].opts.body).get('country'), 'NL');
            billing.hidden = true;
            await until(() => requests[0].opts.signal.aborted, 'hidden billing cancellation');
            requests[0].resolve({ok: true, json: async () => ({status: 'valid', message: 'Stale', suggestion: details})});
            assert.equal(input.getAttribute('aria-describedby'), 'merchant-note');
            assert.equal(doc.querySelectorAll('.kramkit-vat-assistant').length, 0);
            billing.hidden = false;
            await until(() => requests.length === 2, 'reopened billing request');
            assert(!billing.textContent.includes('Stale'));
        } finally { dom.window.close(); }
    });
    await run('unrelated checkout updates skip VAT discovery and visibility checks', async () => {
        const {dom, w, doc} = setup('<form id="shipping"><div class="field"><input name="vat_id"></div>' +
            '<input name="company"><input name="city"><select name="country_id"><option>DE</option>' +
            '<option>GB</option></select><input name="postcode"><div class="upsell"></div></form>' +
            '<form id="billing"><div class="field"><input name="vat_id"></div></form>' +
            '<div id="summary"></div>', {requirement: 'company'});
        try {
            const shipping = doc.getElementById('shipping'), billing = doc.getElementById('billing'),
                vat = shipping.elements.vat_id, company = shipping.elements.company,
                styleReads = [];
            let searches = 0;
            const getComputedStyle = w.getComputedStyle, querySelectorAll = doc.querySelectorAll;
            w.getComputedStyle = element => {
                styleReads.push(element);
                return getComputedStyle(element);
            };
            doc.querySelectorAll = selector => {
                if (selector.includes('vat_id')) { searches++; }
                return querySelectorAll.call(doc, selector);
            };
            await until(() => vat.getAttribute('aria-describedby'), 'initial assistant');
            await frames(w);
            assert.equal(searches, 1, 'initial discovery and assistant rendering');
            searches = 0;
            styleReads.length = 0;
            for (let i = 0; i < 3; i++) {
                change(w, shipping.elements.city, 'City ' + i);
                shipping.querySelector('.upsell').innerHTML = '<div><input name="gift_message"></div>';
                shipping.querySelector('.upsell').classList.toggle('loading');
                doc.getElementById('summary').innerHTML = '<p>Updated total ' + i + '</p>';
                await frames(w);
            }
            assert.equal(searches, 0, 'unrelated updates avoid document-wide VAT searches');
            assert.equal(styleReads.length, 0, 'unrelated updates avoid VAT visibility checks');
            change(w, company, 'Company');
            company.dispatchEvent(new w.Event('change', {bubbles: true}));
            await frames(w);
            assert(shipping.textContent.includes(messages.required));
            assert.equal(styleReads.filter(element => element === vat).length, 1, 'coalesced address events');
            assert(!styleReads.includes(billing.elements.vat_id), 'billing unaffected by shipping edits');
            assert.equal(searches, 0);
            doc.getElementById('summary').innerHTML = '<form><input name="vat_id"></form>';
            await until(() => doc.querySelector('#summary .kramkit-vat-assistant'), 'late address');
            assert.equal(searches, 0, 'late fields are discovered in the added subtree');
        } finally { dom.window.close(); }
    });
    await run('country and postcode edits produce one request for the final address', async () => {
        const requests = [];
        const {dom, w, doc} = setup('<form><div class="field"><input name="custom_attributes.vat_id" ' +
            'value="123"></div><select name="country_id"><option>DE</option><option>GB</option></select>' +
            '<input name="postcode"></form>', {}, (url, opts) => {
            const params = new URLSearchParams(opts.body);
            requests.push([params.get('country'), params.get('vat')]);
            return Promise.resolve({ok: true, json: async () => ({status: 'valid', message: 'Valid'})});
        });
        try {
            await until(() => requests.length === 1, 'initial request');
            const form = doc.forms[0];
            change(w, form.elements.country_id, 'GB');
            change(w, form.elements.postcode, 'BT1 1AA');
            form.elements.country_id.dispatchEvent(new w.Event('change', {bubbles: true}));
            await until(() => requests.length === 2, 'final address request');
            await frames(w);
            assert.deepStrictEqual(requests, [['DE', '123'], ['XI', '123']]);
        } finally { dom.window.close(); }
    });
    await run('VAT marker and assistant replacement preserve the merchant description', async () => {
        const {dom, w, doc} = setup('<form><div class="field">' +
            '<input name="custom" aria-describedby="merchant-note"></div></form>');
        try {
            await frames(w);
            const input = field(doc, 'custom');
            assert(!doc.querySelector('.kramkit-vat-assistant'));
            input.setAttribute('data-kramkit-vat-input', '');
            await until(() => doc.querySelector('.kramkit-vat-assistant'), 'new VAT marker');
            const original = doc.querySelector('.kramkit-vat-assistant');
            assert.equal(input.getAttribute('aria-describedby'), 'merchant-note ' + original.id);
            original.remove();
            await until(() => original.isConnected, 'assistant restored after rerender');
            input.removeAttribute('data-kramkit-vat-input');
            await until(() => !original.isConnected, 'removed VAT marker');
            assert.equal(input.getAttribute('aria-describedby'), 'merchant-note');
        } finally { dom.window.close(); }
    });
    await run('changing the first legend updates disabled fieldset controls', async () => {
        const {dom, doc} = setup('<form><fieldset disabled><legend><input name="vat_id"></legend></fieldset></form>');
        try {
            const fieldset = doc.querySelector('fieldset'), input = field(doc, 'vat_id');
            await until(() => input.getAttribute('aria-describedby'), 'initial legend assistant');
            const legend = doc.createElement('legend');
            fieldset.prepend(legend);
            await until(() => !input.getAttribute('aria-describedby'), 'disabled second legend');
            legend.remove();
            await until(() => input.getAttribute('aria-describedby'), 'enabled first legend');
        } finally { dom.window.close(); }
    });
    for (const mode of ['empty', 'off']) {
        await run(mode + ' mode protects fields', async () => {
            const {dom, doc} = setup('<form><div class="field"><input name="vat_id" value="DE123"></div><input name="company"><input name="street[0]"><input name="city" value="Typed"></form>', {fillMode: mode});
            try {
                await until(() => doc.querySelector('.kramkit-vat-assistant')?.textContent.includes('Valid'), mode + ' result');
                assert.equal(field(doc, 'company').value, mode === 'empty' ? 'Registered' : '');
                assert.equal(field(doc, 'street[0]').value, '');
                assert.equal(field(doc, 'city').value, 'Typed');
                assert(!doc.querySelector('.kramkit-vat-offer'));
            } finally { dom.window.close(); }
        });
    }
    await run('empty mode preserves an existing company', async () => {
        const {dom, doc} = setup('<form><div class="field"><input name="vat_id" value="DE123"></div><input name="company" value="Merchant choice"></form>', {fillMode: 'empty'});
        try {
            await until(() => doc.querySelector('.kramkit-vat-assistant')?.textContent.includes('Valid'), 'empty mode result');
            assert.equal(field(doc, 'company').value, 'Merchant choice');
        } finally { dom.window.close(); }
    });
    await run('untrusted registry text is not HTML', async () => {
        const payload = '<img src=x onerror=alert(1)>';
        const {dom, doc} = setup('<form><div class="field"><input name="vat_id" value="DE123"></div><input name="company"></form>', {}, async () => ({ok: true, json: async () => ({status: 'valid', country: 'DE', message: payload, suggestion: {company: payload}})}));
        try {
            await offer(doc);
            assert(doc.querySelector('.kramkit-vat-assistant').textContent.includes(payload));
            assert.equal(doc.querySelectorAll('.kramkit-vat-assistant img').length, 0);
            doc.querySelector('.kramkit-vat-assistant button').click();
            assert.equal(field(doc, 'company').value, payload);
            assert.equal(doc.querySelectorAll('.kramkit-vat-assistant img').length, 0);
        } finally { dom.window.close(); }
    });
})().catch(error => { console.error(error); process.exitCode = 1; });
