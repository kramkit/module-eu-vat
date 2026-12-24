(function () {
    'use strict';

    function init(options) {
        const elements = new Map(),
            allowed = (options.countries || '').split(',').map(code => code.trim().toUpperCase()).filter(Boolean),
            selector = 'input[name="vat_id"], input[name="taxvat"], input[name$="[vat_id]"], input[name$="[taxvat]"], input[name$=".vat_id"], input[name$=".taxvat"], input[data-kramkit-vat-input]' + (options.aliases || '').split(',').map(name => name.trim()).filter(name => /^[a-zA-Z0-9_-]+$/.test(name)).map(name => ', input[name="' + name + '"], input[name$="[' + name + ']"], input[name$=".' + name + '"]').join(''),
            addressSelector = 'form, [data-kramkit-vat-address], [data-form="billing-new-address"], ' +
                '[data-form="shipping-new-address"], .form-shipping-address, .billing-address-form, .payment-method',
            fieldsSelector = 'input, textarea, select',
            contextNames = ['country_id', 'country', 'postcode'],
            assistantSelector = '.kramkit-vat-assistant';
        if (options.requirement === 'company') { contextNames.push('company'); }
        const contextSelector = contextNames.map(name =>
            '[name="' + name + '"], [name$="[' + name + ']"], [name$=".' + name + '"]').join(', '),
            candidates = new Set(), changed = new Set(), areas = new Set(), groups = new Set();
        const formats = new Map(), committed = new WeakSet(), requests = new Map();
        let sequence = 0;

        // Share only the pending HTTP response. Each address owns its own UI and cancellation.
        function checkNumber(country, vat, signal) {
            const cookie = document.cookie.match(/(?:^|;\s*)form_key=([^;]*)/),
                formKey = cookie ? decodeURIComponent(cookie[1]) : document.querySelector('input[name="form_key"]')?.value,
                body = new URLSearchParams({form_key: formKey || '', country, vat}).toString();
            let request = requests.get(body);
            if (!request) {
                const controller = new AbortController();
                const result = fetch(options.url, {
                    method: 'POST', credentials: 'same-origin', signal: controller.signal,
                    headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest'},
                    body
                }).then(response => {
                    if (!response.ok) { throw new Error('Request failed'); }
                    return response.json();
                }).finally(() => {
                    if (requests.get(body) === request) { requests.delete(body); }
                });
                request = {controller, result, readers: 0};
                requests.set(body, request);
            }
            request.readers++;
            const release = () => {
                if (--request.readers === 0 && requests.get(body) === request) {
                    requests.delete(body);
                    request.controller.abort();
                }
            };
            signal.addEventListener('abort', release, {once: true});
            return request.result.finally(() => signal.removeEventListener('abort', release));
        }

        function offerRetry(input, state, isCurrent) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'kramkit-vat-retry';
            button.textContent = options.messages.retry;
            if (state.result === 'limited') {
                button.disabled = true;
                state.cooldown = setTimeout(() => { button.disabled = false; }, 60000);
            }
            button.addEventListener('click', () => {
                if (!button.isConnected || button.disabled || !isCurrent()) { return; }
                state.signature = null;
                committed.add(input);
                update(input, state);
                input.focus({preventScroll: true});
            });
            state.suggestion.replaceChildren(button);
        }

        // Only reject unambiguous structural errors. Confirmation always comes from the store.
        function formatError(country, vat) {
            const patterns = options.patterns;
            if (!patterns || vat.length > 64 || /[^ -~]/.test(vat) || (!country && allowed.length)) {
                return null;
            }
            const normalize = code => code === 'GR' ? 'EL' : code;
            let code = normalize(country), digits = vat.toUpperCase().replace(/[ .-]/g, '');
            if (!digits) { return null; }
            const prefix = normalize(digits.slice(0, 2));
            if (Object.hasOwn(patterns, prefix)) {
                if (code && prefix !== code) { return {status: 'mismatch', country}; }
                code = prefix;
                digits = digits.slice(2);
            }
            if (!Object.hasOwn(patterns, code)) { return null; }
            if (!formats.has(code)) { formats.set(code, new RegExp('^(?:' + patterns[code] + ')$')); }
            return formats.get(code).test(digits) ? null :
                {status: 'malformed', country: code === 'EL' ? 'GR' : code};
        }

        function isActive(input, visibility) {
            if (!input.isConnected || input.matches(':disabled, [readonly], [type="hidden"]') ||
                input.closest('[hidden], [inert], [aria-hidden="true"]')) {
                return false;
            }
            for (let node = input; node; node = node.parentElement) {
                let visible = visibility?.get(node);
                if (visible === undefined) {
                    const style = window.getComputedStyle(node);
                    visible = style.display !== 'none' && style.visibility !== 'hidden' && style.visibility !== 'collapse';
                    visibility?.set(node, visible);
                }
                if (!visible) { return false; }
            }
            return true;
        }

        function checkContext(input) {
            const vat = input.value.trim(), selected = vat || allowed.length ? addressValue(input, 'country_id').toUpperCase() : '',
                code = /^[A-Z]{2}$/.test(selected) ? selected : '',
                country = code === 'GB' && /^BT[0-9]/i.test(addressValue(input, 'postcode')) ? 'XI' : code;
            return {vat, country, signature: JSON.stringify([country, vat]), scope: input.closest(addressSelector)};
        }

        function render(input, state) {
            const field = input.closest('.field') || input.parentElement;
            if (state.box.parentElement !== field) { field.appendChild(state.box); }
            const message = state.message || state.prompt;
            if (state.status.textContent !== message) { state.status.textContent = message; }
            if (state.result && state.box.dataset.state !== state.result) { state.box.dataset.state = state.result; }
            else if (!state.result && state.box.hasAttribute('data-state')) { state.box.removeAttribute('data-state'); }
            const ids = (input.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
            if (!ids.includes(state.box.id)) {
                input.setAttribute('aria-describedby', ids.concat(state.box.id).join(' '));
            }
        }

        function update(input, state) {
            const completed = committed.delete(input);
            const {vat, country, signature, scope} = checkContext(input),
                prefix = vat.match(/^([a-z]{2})/i), code = country || (prefix ? prefix[1].toUpperCase() : ''),
                visible = !allowed.length || !code || allowed.includes(code === 'EL' ? 'GR' : (code === 'XI' ? 'GB' : code)),
                required = options.requirement === 'required' ||
                    (options.requirement === 'company' && Boolean(addressValue(input, 'company')));
            state.prompt = options.tooltip || options.messages.hint;
            if (required && !input.matches('[name="taxvat"], [data-kramkit-vat-input]')) {
                state.prompt += ' ' + options.messages.required;
            }
            if (signature === state.signature && scope === state.scope) {
                if (completed && state.pending) { state.pending(); }
                render(input, state);
                return;
            }
            state.signature = signature;
            state.scope = scope;
            clearTimeout(state.timer);
            clearTimeout(state.cooldown);
            state.pending = null;
            if (state.controller) { state.controller.abort(); }
            state.status.removeAttribute('aria-busy');
            state.result = '';
            state.suggestion.replaceChildren();
            state.box.hidden = !visible;
            state.message = vat && visible ? options.messages.wait : '';
            render(input, state);
            if (!vat || !visible) { return; }
            const isCurrent = () => {
                if (elements.get(input) !== state || !input.matches(selector) || !isActive(input)) { return false; }
                const current = checkContext(input);
                return current.signature === signature && current.scope === scope;
            };
            const local = formatError(country, vat);
            state.pending = async function () {
                clearTimeout(state.timer);
                state.pending = null;
                if (!isCurrent()) { return; }
                if (local) {
                    state.result = local.status;
                    state.message = options.messages[local.status];
                    render(input, state);
                    input.dispatchEvent(new CustomEvent('kramkit:vat:checked', {bubbles: true, detail: local}));
                    return;
                }
                const controller = new AbortController();
                state.controller = controller;
                state.message = options.messages.checking;
                state.status.setAttribute('aria-busy', 'true');
                render(input, state);
                let data;
                try {
                    data = await checkNumber(country, vat, controller.signal);
                } catch (error) {
                    data = {status: 'unavailable', message: navigator.onLine === false ?
                        options.messages.offline : options.messages.unavailable};
                } finally {
                    if (state.controller === controller) {
                        state.controller = null;
                        state.status.removeAttribute('aria-busy');
                    }
                }
                if (controller.signal.aborted || !isCurrent()) { return; }
                state.result = data?.status || 'unavailable';
                input.dispatchEvent(new CustomEvent('kramkit:vat:checked', {
                    bubbles: true, detail: {status: state.result, country: data?.country || ''}
                }));
                if (!isCurrent()) { return; }
                state.message = data?.message || options.messages.unavailable;
                if (state.result === 'valid' && data.suggestion) { offer(input, state, data.suggestion, isCurrent); }
                if (state.result === 'unavailable' || state.result === 'limited') { offerRetry(input, state, isCurrent); }
                render(input, state);
            };
            if (completed || (local && document.activeElement !== input)) {
                state.pending();
            } else {
                state.timer = setTimeout(state.pending, options.delay);
            }
        }

        function addressValue(input, key) {
            return addressField(input, key, true)?.value.trim() || '';
        }

        // Magento UI drops the first scope segment from input names, so split
        // shipping and billing forms can contain the same unqualified names.
        function addressField(input, key, read = false) {
            const name = input.name || '', bracket = name.match(/^(.*\[)[^\]]+\]$/),
                dot = name.match(/^(.*\.)[^.]+$/),
                scope = input.closest(addressSelector),
                expected = bracket ? bracket[1] + key + ']' : (dot ? dot[1] + key : key),
                names = key === 'street' ? [expected, expected + '[0]', expected + '[]', expected + '.0'] : [expected];
            if (key === 'country_id') {
                names.push(expected.replace(/country_id(?=\]?$)/, 'country'));
            }
            if (scope && /^custom_attributes[.\[]/.test(name)) {
                names.push(key);
                if (key === 'street') { names.push('street[0]', 'street[]', 'street.0'); }
            }
            for (let parent = input.parentElement; parent && parent !== document.body; parent = parent.parentElement) {
                if (!scope && !bracket && !dot && Array.from(parent.querySelectorAll(selector)).some(field => field !== input)) {
                    break;
                }
                const matches = Array.from(parent.querySelectorAll(fieldsSelector)).filter(field =>
                    names.includes(field.name) && field.closest(addressSelector) === scope &&
                    (read && key === 'country_id' ? field.type !== 'hidden' || /^[a-z]{2}$/i.test(field.value) :
                        isActive(field))
                );
                if (matches.length === 1 || (key === 'street' && matches.length &&
                    matches.every(field => field.name === matches[0].name && field.name.endsWith('[]')))) {
                    return matches[0];
                }
                if (matches.length > 1 || parent === scope) { break; }
            }
            return null;
        }

        function writeField(field, value) {
            const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
            if (field.tagName === 'INPUT' && setter && setter.set) { setter.set.call(field, value); }
            else { field.value = value; }
            field.dispatchEvent(new Event('input', {bubbles: true}));
            field.dispatchEvent(new Event('change', {bubbles: true}));
        }

        // A checkout refresh can overtake the normal deferred autosave, especially
        // when Undo clears required fields. Flush a single address form as a batch.
        function saveAddress(input, state, items) {
            const form = input.closest('form'), id = form && form.getAttribute('wire:id');
            if (!items.length || !window.Magewire || !/^checkout\.(shipping|billing)-details\.address-form$/.test(id)) {
                return;
            }
            const changes = items.map(({field}) => [field, field.getAttribute('wire:model.defer')])
                .filter(([field, path]) => field.form === form && field.hasAttribute('wire:auto-save') &&
                    /^address\.(company|street(\.0)?|postcode|city)$/.test(path));
            if (!changes.length) { return; }
            const signature = state.signature;
            const failed = () => {
                if (elements.get(input) === state && isActive(input) && state.signature === signature) {
                    state.message = options.messages.saveFailed;
                    render(input, state);
                }
            };
            try {
                const wire = window.Magewire.find(id);
                if (!wire || typeof wire.set !== 'function' || typeof wire.call !== 'function') { return; }
                changes.forEach(([field, path]) => wire.set(path, field.value, true));
                Promise.resolve(wire.call('store')).then(saved => {
                    if (saved === false) { failed(); }
                }).catch(failed);
            } catch (error) {
                failed();
            }
        }

        function offer(input, state, data, isCurrent) {
            const mode = options.fillMode, entries = ['company', 'street', 'postcode', 'city'].map(key => ({
                key, value: typeof data[key] === 'string' ? data[key].trim() : '', field: addressField(input, key)
            })).filter(item => item.value && item.field);
            if (mode === 'empty') {
                const company = entries.find(item => item.key === 'company');
                if (company && !company.field.value.trim()) {
                    writeField(company.field, company.value);
                    saveAddress(input, state, [company]);
                }
                return;
            }
            if (mode !== 'ask' || !entries.length) { return; }
            const panel = state.suggestion, button = document.createElement('button');
            button.type = 'button'; button.className = 'kramkit-vat-offer'; button.textContent = options.messages.suggestion;
            panel.replaceChildren(button);
            button.addEventListener('click', function () {
                if (!isCurrent()) { return; }
                panel.replaceChildren();
                const description = document.createElement('p'); description.textContent = options.messages.preview; panel.appendChild(description);
                const checks = [];
                entries.forEach(item => {
                    const field = addressField(input, item.key);
                    if (!field) { return; }
                    const label = document.createElement('label'), check = document.createElement('input');
                    check.type = 'checkbox'; check.checked = !field.value.trim();
                    check.disabled = Boolean(field.value.trim());
                    label.append(check, document.createTextNode(' ' + options.messages[item.key] + ': ' + item.value));
                    panel.appendChild(label); checks.push({item, check});
                });
                const apply = document.createElement('button'); apply.type = 'button'; apply.textContent = options.messages.apply;
                panel.appendChild(apply);
                apply.addEventListener('click', function () {
                    if (!isCurrent()) { return; }
                    const changed = [];
                    checks.forEach(({item, check}) => {
                        const field = addressField(input, item.key);
                        if (check.checked && field && !field.value.trim()) {
                            changed.push({...item, field}); writeField(field, item.value);
                        }
                    });
                    panel.replaceChildren();
                    if (changed.length) {
                        saveAddress(input, state, changed);
                        const undo = document.createElement('button'); undo.type = 'button'; undo.textContent = options.messages.undo;
                        undo.addEventListener('click', function () {
                            if (!isCurrent()) { return; }
                            const restored = [];
                            changed.forEach(item => {
                                const field = addressField(input, item.key);
                                if (field && field.value === item.value) {
                                    writeField(field, '');
                                    restored.push({field});
                                }
                            });
                            saveAddress(input, state, restored);
                            panel.replaceChildren();
                        });
                        panel.appendChild(undo);
                    }
                });
            });
        }

        function attach(input) {
            let state = elements.get(input);
            if (!state) {
                const field = input.closest('.field') || input.parentElement;
                if (field.querySelectorAll(selector).length === 1) {
                    field.querySelectorAll(assistantSelector).forEach(box => box.remove());
                }
                const box = document.createElement('div');
                box.className = 'kramkit-vat-assistant';
                box.setAttribute('wire:ignore', '');
                box.id = 'kramkit-vat-status-' + (++sequence);
                const status = document.createElement('div'), suggestion = document.createElement('div');
                status.setAttribute('role', 'status');
                status.setAttribute('aria-live', 'polite');
                box.append(status, suggestion);
                state = {box, status, suggestion};
                elements.set(input, state);
            }
            update(input, state);
        }

        function detach(input, state) {
            clearTimeout(state.timer);
            clearTimeout(state.cooldown);
            if (state.controller) { state.controller.abort(); }
            state.box.remove();
            const ids = (input.getAttribute('aria-describedby') || '').split(/\s+/)
                .filter(id => id && id !== state.box.id);
            if (ids.length) { input.setAttribute('aria-describedby', ids.join(' ')); }
            else { input.removeAttribute('aria-describedby'); }
            elements.delete(input);
        }

        function group(element) {
            return element?.closest(addressSelector) || element?.closest('body > *') || document.body;
        }

        // Keep hidden controls discoverable so checkout can reveal them without a full rescan.
        function markCandidate(input) {
            candidates.add(input);
            changed.add(input);
        }

        let pending = false, scanAll = true;
        function schedule() {
            if (pending) { return; }
            pending = true;
            requestAnimationFrame(function () {
                pending = false;
                if (scanAll) { document.querySelectorAll(selector).forEach(markCandidate); }
                const visibility = new Map(), affected = [...areas], updates = [];
                // Read visibility before rendering assistants into the same address containers.
                candidates.forEach(input => {
                    const state = elements.get(input);
                    if (!input.isConnected || !input.matches(selector)) {
                        candidates.delete(input);
                        if (state) { updates.push([input, state, false]); }
                    } else if (scanAll || changed.has(input) || (groups.size && groups.has(group(input))) ||
                        (state && !state.box.isConnected) || affected.some(area => area.contains(input))) {
                        updates.push([input, state, isActive(input, visibility)]);
                    }
                });
                watch(candidates.size > 0);
                scanAll = false;
                changed.clear();
                areas.clear();
                groups.clear();
                updates.forEach(([input, state, active]) => {
                    if (active) { attach(input); }
                    else if (state) { detach(input, state); }
                });
            });
        }

        function isContextControl(element) {
            return element.closest(fieldsSelector)?.matches(contextSelector);
        }

        function affectsContext(element) {
            return isContextControl(element) ||
                (element.firstElementChild && element.querySelector(contextSelector));
        }

        function noteSubtree(node, added) {
            if (node.nodeType !== Node.ELEMENT_NODE || node.matches(assistantSelector)) { return false; }
            const nested = node.firstElementChild ? node.querySelectorAll(selector) : [],
                ownCandidate = node.tagName === 'INPUT' && node.matches(selector);
            if (added && node.isConnected) {
                if (ownCandidate) { markCandidate(node); }
                nested.forEach(markCandidate);
            }
            return ownCandidate || nested.length || (candidates.size > 0 && affectsContext(node));
        }

        document.addEventListener('focusout', event => {
            const input = event.target;
            if (input instanceof Element && input.matches(selector)) {
                committed.add(input);
                if (elements.has(input) && isActive(input)) {
                    update(input, elements.get(input));
                } else {
                    markCandidate(input);
                    schedule();
                }
            }
        });
        ['input', 'change'].forEach(event => document.addEventListener(event, function (e) {
            const input = e.target;
            if (!(input instanceof Element) || !input.matches(fieldsSelector) || input.closest(assistantSelector)) {
                return;
            }
            if (input.matches(selector)) { markCandidate(input); }
            if (input.matches(contextSelector)) { groups.add(group(input)); }
            if (changed.size || groups.size) { schedule(); }
        }));
        document.addEventListener('kramkit:vat:rescan', function () {
            scanAll = true;
            schedule();
        });
        const discovery = ['name', 'data-kramkit-vat-input'],
            visibility = discovery.concat('aria-hidden', 'class', 'data-form', 'data-kramkit-vat-address',
                'disabled', 'hidden', 'inert', 'readonly', 'selected', 'style', 'type', 'value');
        let tracking;
        function watch(active) {
            if (tracking === active) { return; }
            tracking = active;
            observer.observe(document.body, {
                childList: true,
                subtree: true,
                attributeFilter: active ? visibility : discovery
            });
        }
        const observer = new MutationObserver(records => {
            if (scanAll || !window.document?.body) { return; }
            // Checkout can add hundreds of nested nodes before the first address appears.
            // Discover the completed form once per frame without inspecting every subtree.
            if (!tracking) {
                if (records.some(record => record.addedNodes.length || record.target.tagName === 'INPUT')) {
                    scanAll = true;
                    schedule();
                }
                return;
            }
            let removed = false;
            records.forEach(({target, type, attributeName, addedNodes, removedNodes}) => {
                // Status and suggestion changes belong to the assistant.
                if (target.closest(assistantSelector)) { return; }
                if (type === 'childList') {
                    let context = isContextControl(target);
                    const markChange = (node, added) => {
                        if (noteSubtree(node, added)) { context = true; }
                        if (target.tagName === 'FIELDSET' && node.tagName === 'LEGEND') { areas.add(target); }
                    };
                    addedNodes.forEach(node => markChange(node, true));
                    removedNodes.forEach(node => {
                        if (node.nodeType === Node.ELEMENT_NODE) {
                            removed = true;
                            markChange(node, false);
                        }
                    });
                    if (context) { groups.add(group(target)); }
                    return;
                }
                if (target.tagName === 'INPUT' && (candidates.has(target) || target.matches(selector))) {
                    markCandidate(target);
                }
                if (attributeName !== 'value' && target.firstElementChild) { areas.add(target); }
                if (affectsContext(target) ||
                    ((attributeName === 'name' || attributeName === 'data-kramkit-vat-input') &&
                        target.matches(fieldsSelector))) {
                    groups.add(group(target));
                    if (attributeName === 'class' || attributeName === 'data-form' ||
                        attributeName === 'data-kramkit-vat-address') {
                        groups.add(group(target.parentElement));
                    }
                }
            });
            if (removed || changed.size || areas.size || groups.size) { schedule(); }
        });
        watch(false);
        schedule();
    }

    function start() {
        const element = document.querySelector('[data-kramkit-vat-config]');
        if (!element) { return; }
        const options = JSON.parse(element.getAttribute('data-kramkit-vat-config'));
        if (!options.url) { return; }
        if (options.stylesheet) {
            const style = document.createElement('link');
            style.rel = 'stylesheet';
            style.href = options.stylesheet;
            document.head.appendChild(style);
        }
        init(options);
    }

    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', start); }
    else { start(); }
}());
