# Verification and rollback

## Repeatable checks

From the module directory run the following checks on PHP 8.4 and Node.js. The standalone fixtures define local test doubles and must be run separately.

```sh
for test in Test/Audit/*.php Test/Registry/*.php Test/Policy/*.php Test/Setup/*.php Test/Pricing/*.php Test/Frontend/*.php Test/Diagnostics/*.php
do
    php -d zend.assertions=1 -d assert.exception=1 "$test" || exit 1
done
node --check view/frontend/web/js/registration.js
node --check view/adminhtml/web/js/fields.js
NODE_PATH=/path/to/node_modules node Test/Frontend/registration.js
```

Use a separate installation of jsdom (tested with 31.3.0) for the DOM fixture. Run the integration scripts only on a disposable Magento installation with a transactional database, a simple salable test SKU and no outbound order or account integrations. The script creates temporary tax classes and rules and rolls back database writes. Sequence counters, Magento caches and third-party side effects are outside the transaction. The optional customer fixture assumes groups 1 and 2, automatic group assignment off, and an installation that accepts the supplied test address.

```sh
KRAMKIT_MAGENTO_ROOT=/path/to/magento KRAMKIT_TEST_DB=disposable KRAMKIT_STORE=1 \
KRAMKIT_TEST_SKU=your-simple-sku KRAMKIT_TEST_CUSTOMER=yes php Test/Integration/magento.php
```

The test compares split shipping with Magento's own calculator for both price input modes, checks the checkout configuration, changes a quote’s class and validates its reset, simulates a confirmed registration and an invalid registration, checks order evidence and the PDF note model, and exercises customer monitoring. It does not place or pay for an order.

Use the same environment variables for `Test/Integration/admin.php`, `setup.php` and `checkout.php`. The Admin test uses an unprovisioned EU store view with class selection off. It renders a preview and applies the plan inside an outer transaction. The setup test checks both profiles, class reuse, conflicts, changed plans and rollback. Checkout checks area configuration and synthetic layouts. Repeat for each store.

With live checks enabled, run `Test/Integration/session.php` on each disposable store. It opens a local PHP session, sends a rejected form key and a valid key through the controller, and checks session state inside a simulated lookup. It never contacts a registry.

Run `Test/Integration/diagnostics.php` for each store to verify the permissions declared on the Admin actions, report rendering and invalid form key rejection. It does not contact the registries.

To check the Admin order view, replace 123 with the entity ID of an existing test order in a disposable en_US store. Run this command from the EU VAT module directory.

```sh
KRAMKIT_MAGENTO_ROOT=/path/to/magento KRAMKIT_TEST_DB=disposable KRAMKIT_ORDER_ID=123 \
php Test/Integration/order-view.php
```

The fixture uses an in-memory copy of the order and temporary roles to render Magento's order information container. It checks escaped output and missing, incomplete or malformed VAT records. With KramKit Checkout Fields installed and enabled, it checks both sections and their independent permissions. It does not save the order or change any Admin account.

Run `Test/Integration/sales.php` only with actual network isolation allowing the local disposable database, disabled mail transport, and `KRAMKIT_TEST_NETWORK=isolated` in addition to the earlier environment variables. The variable is an assertion and provides no isolation by itself. This fixture uses an offline payment and refund, restricts observers to order evidence and the review queue, checks a stored order through the audit service and renders both PDFs in memory. All database resources must share a transactional connection. Sequence counters can advance.

Repeat with `KRAMKIT_TEST_ALERTS=yes` to exercise a review order, the email template, a simulated delivery failure and recovery with a test mailer. Use an empty queue. Verify actual delivery separately with a staging mail capture service.

### OneStepCheckout integration fixture

Use the same isolation as for the sales fixture and enable Iosc in the selected store. Run `php Test/Integration/iosc.php` with the environment variables above. Select a physical taxable SKU and tax-exclusive prices with no discounts or extra fees. Enable flat-rate delivery with a positive charge and Check / Money Order. Apply the class override, map review and consumer transactions to the same taxable class and select the highest destination rate for delivery. Configure the test class for 19% in Germany, 20% in France and 21% in the Netherlands. These are fixture values.

The fixture submits five updates to the installed checkout, verifies separate VAT numbers and clearing, compares delivery tax, total tax and grand totals in the stored quote and rolls the transaction back. It does not submit an order. Also test the actual storefront with each address field turned off and on and confirm the field positions.

## Acceptance checklist

1. Confirm with a fresh guest cart and a signed-in account on every active theme. Verify registration, address edits, cart, shipping, alternate billing and virtual checkout.
2. Compare product, shipping, tax and order totals for the same cart under domestic, cross-border, missing, invalid and temporarily unavailable registrations. Test an edited number after a previous confirmation.
3. Test the actual rate matrix, shipping discounts, precision, tax-inclusive prices, currency conversion and mixed product types. Reconcile all invoice and credit memo totals against the order.
4. Confirm the role permissions for lookup, recheck, settings and CSV export. Check the saved order record and historical note after changing current configuration.
5. Run scheduled checks and review queue changes and any group transitions. Verify native group assignment does not interfere. Review logs for configuration errors and avoid logging buyer input.
6. Verify all sales channels and custom integrations before enabling tax overrides. Payment providers that bypass Magento quote collection or submission require independent testing.

## Local verification scope

The initial local pass used Magento Open Source 2.4.9, PHP 8.4, Magento Luma and Hyvä with Hyvä Checkout. It covered registration format feedback, cart country mismatches and estimate submission, shipping checkout feedback after an address update, separate billing forms after switching countries, product price notes, Magento DI compilation, a negative VIES response and cache reuse, an unavailable response, a synthetic positive route, a server-rendered Admin simulation, an anonymous REST permission denial, a service response serialization check, GraphQL format feedback and both store views in the integration fixture. The browser checks stopped before payment and no purchase was made. The follow-up release exercised live registered company suggestions and undo for shipping and separate billing on both themes, a 27-country Admin setup with rollback, native tax and display modes, order submission, invoice and credit memo totals, PDF generation and scoped evidence auditing. Tests used local storefronts and a separate network-restricted sales process. No real payment was taken. Live merchant gateways, production tax compliance, merchant-specific consultation references and delivered email remain unverified.

### Checks for 1.2.4

On Magento Open Source 2.4.9 with PHP 8.4.18 and compiled dependency injection, four offline orders retained their VAT decisions and encrypted answers with KramKit Checkout Fields 1.0.0 enabled. The Luma checkout enforced a required gift message. Guest REST requests covered an empty registration, a registration with online checks off, rejection of a missing required number and a mapped customer tax class. The Admin order page showed both sections and the original totals. No live registry or payment service was used.

### Checks for 1.2.3

The local fixture used Magento Open Source 2.4.9, PHP 8.4.18, Luma and Hyvä Checkout 1.3.16 with compiled dependency injection. Both stores used delivery-based pricing and the same customer and product tax classes. The checks covered late layout changes, nested renders, mandatory VAT at submission, registration, cart estimates, country changes and retry after a simulated outage.

For a repeatable comparison, warm every store first. Alternate the build order across all six permutations of three installations. Measure navigation to the first visible and editable VAT input separately from the assistant message. Record both PHP memory allocated by the runtime and memory used by the request. Use the same physical product, shipping method and tax rules, and verify the resulting totals for each build. Shared host load can change navigation timings between runs.

### Checks for 1.2.2

Magento Open Source 2.4.9 with PHP 8.4.18 passed dependency injection compilation and the integration checks on both stores. Luma and Hyvä Checkout 1.3.16 showed one VAT field, retained the number during a country switch and cleared the previous message when the field was emptied. A simulated registry outage followed by a manual retry produced exactly one extra request per store. The number stayed in place and the checkout form was never submitted.

The DOM suite covers concurrent checks, cancellation by one or both addresses, clearing rate-limited input, deferred styles and retry after a network failure. The pricing fixture changes customer group, display area, store and configuration within the same process. For performance tests, rotate the order of the builds with the same product and warmed assets. Record first visible frame, response end and time from entering an incomplete number to the displayed error separately.

### Checks for 1.2.1

The storefront tests ran on Magento Open Source 2.4.9 and PHP 8.4.18 with Luma and Hyvä Checkout 1.3.16. Both stores displayed a single VAT field for a shared address. A malformed German number produced feedback without a VAT request. Changing the country to France reported a prefix conflict. A complete Dutch registration reached the store, returned a positive result and offered registered details. Clearing the number restored the field guidance.

To repeat the browser timings, use a physical product, a fresh guest cart per sample, and warmed static assets. Measure the time from checkout navigation until the VAT field is visible. Separately, select Germany, wait for the address update, enter `DE12`, leave the field and measure until the format message appears. Count VAT requests during this interval. Repeat with a complete registration to confirm the server still handles eligible checks.

The DOM tests use PHP on the command path to load the same structural rules as Magento. They check late field insertion, replacing address nodes, disabled controls and avoiding whole-page searches for unrelated updates. The pricing fixture checks class reads across nested totals passes, group and address changes, thresholds and exceptions.

### Checks for 1.2.0

The local installation used Magento Open Source 2.4.9, PHP 8.4.18 and two store views. Both Admin reports rendered and rejected a connectivity request with an invalid form key. Each store recorded a review order, retried a simulated delivery failure five times including the initial attempt, recovered a failed entry and generated one digest with the test mailer. The tests rendered the email template, checked invoice and credit memo PDFs, then rolled back the order and queue entry. Actual inbox delivery remains a staging check.

An HTTPS request to the production VIES SOAP service returned a matching positive result for a public company registration. Automated fixtures simulate REST outages, rate limits and mismatched responses. A live registry outage was not required for these checks.

On Luma with the tested one-step checkout 4.1.0, disabling VAT removed both address bindings from the checkout layout. Enabling it supplied one shipping and one billing binding. Browser checks covered a shared address, separate billing, switching back, country changes, malformed input, a confirmed registration with a suggestion and clearing the value. A billing error left the empty shipping field unchanged.

The additional compatibility tests use simulated checkout layouts and DOM changes. Test the installed package and the store's payment methods before enabling these integrations.

### Commercial checkout checks for 1.1.1

The test shop used Magento Open Source 2.4.9 and PHP 8.4.18 with separate Luma and Hyvä stores. Each version ran in a local installation. No commercial extension is bundled.

| Checkout | Tested behavior |
| --- | --- |
| Luma and OneStepCheckout Iosc 1.2.060 | Field order and visibility in both address groups, independent validation, registered details, clearing, address changes and repeated tax collection. The stock package passed the field and totals checks. |
| Luma and OneStepCheckout Iosc 1.2.056 | The stock package failed on a dynamic property during checkout setup, including with EU VAT disabled. Tests passed after applying separate PHP compatibility changes to the test copy. |
| Hyvä Checkout 1.3.3, 1.3.4, 1.3.9, 1.3.12 and 1.3.14 | Disabled and enabled shipping fields, actual Magewire address updates, saving and clearing four fields while keeping VAT. |
| Hyvä Checkout 1.3.15 and 1.3.16 | Native VAT field, address updates and stored quote values with Hyvä Checkout AutoComplete 1.1.0 and Hyvä Checkout PostcodeNL 1.1.1 installed. Paid address lookups were outside the test. |

Browser checks covered both Iosc releases and Hyvä Checkout 1.3.3 and 1.3.16. On Hyvä, applying and undoing a suggestion was checked across checkout updates and a page reload. On 1.3.16, separate billing also retained the cleared fields across country changes while the shipping summary and delivery tax stayed unchanged. Intermediate Hyvä versions used storefront HTTP and Magewire requests. The DOM fixture covers both address components, edited fields, replacement nodes and a failed save.

For Iosc, a 15.00 item plus 5.00 delivery produced 3.80, 4.00 and 4.20 tax for the German, French and Dutch fixtures. Both versions also passed guest REST address and offline payment selection with the optional PHP 8.4 patches, without placing an order. The patches are separate from EU VAT. Prefer a vendor release supported by the target PHP version. Verify any custom payment and shipping integrations in the merchant's own build.

### Compiled deployments

Run `bin/magento setup:di:compile` on an isolated build with the same locked dependencies as the shop. The legacy Iosc packages tested here had a dependency injection preference pointing to another interface. Both also used implicit nullable parameters. The tested PostcodeNL address extension had two implicit nullable arguments. These issues can prevent compilation on Magento 2.4.9 and PHP 8.4 even when storefront updates work in developer mode.

Use supported upstream packages where possible. If a shop must stay on the tested releases, the separate compatibility archive provides version-specific patches, original source checksums and reversal instructions. Only use the matching patch after verifying its checksums. The compiled test environment used `google/recaptcha` 1.5.2. Magento dependency injection compilation and the post-build storefront checks passed with Iosc 1.2.060 and Hyvä Checkout 1.3.15, then with Iosc 1.2.056 and Hyvä Checkout 1.3.16. Both builds used the matching compatibility patches. Installing EU VAT alone makes no changes to any of these dependencies.

## Rollback

Turn off group changes and monitoring. Disable the class override, then disable EU VAT and clean configuration, layout, block and page caches. Restore previous customer group memberships and product, tax and price settings if you changed them. Review orders placed during the affected interval individually. Disabling features does not reverse group changes or edit prior transactions. Preserve the order evidence and review data before removing the module or changing the schema. Back up the database before deployment, upgrade and removal.
