(function () {
    'use strict';

    function start() {
        const sample = document.getElementById('kramkit-vat-lookup');
        if (!sample || !sample.content.querySelector('option')) { return; }
        const controls = new WeakMap(),
            selector = 'input[name="vat_id"], input[name="taxvat"], input[name$="[vat_id]"], input[name$="[taxvat]"]';

        function attach(input) {
            if (controls.get(input)?.isConnected || input.type === 'hidden') { return; }
            const group = sample.content.firstElementChild.cloneNode(true),
                button = group.querySelector('button'),
                stores = group.querySelector('select');
            controls.set(input, group);
            button.addEventListener('click', function () {
                if (!input.value.trim()) { input.focus(); return; }
                const form = document.createElement('form');
                form.action = stores.value;
                form.method = 'post';
                form.target = '_blank';
                form.rel = 'noopener noreferrer';
                const countryName = input.name.replace(/vat_id\]?$/, input.name.endsWith(']') ? 'country_id]' : 'country_id');
                const country = input.form && input.form.elements.namedItem(countryName);
                const values = {
                    form_key: button.dataset.key, action_type: 'lookup', vat: input.value.trim(),
                    country: country && country.tagName === 'SELECT' ? country.value : ''
                };
                Object.keys(values).forEach(name => {
                    const hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = name;
                    hidden.value = values[name];
                    form.appendChild(hidden);
                });
                document.body.appendChild(form);
                form.submit();
                form.remove();
            });
            input.insertAdjacentElement('afterend', group);
        }

        function scan() { document.querySelectorAll(selector).forEach(attach); }
        scan();
        new MutationObserver(scan).observe(document.body, {subtree: true, childList: true});
    }

    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', start); }
    else { start(); }
}());
