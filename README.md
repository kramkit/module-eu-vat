# KramKit EU VAT

> [Guided demo](https://kramkit.com/extensions/eu-vat/#demo) · [Screenshots](https://kramkit.com/extensions/eu-vat/#extension-screenshots-title) · [Installation](https://kramkit.com/extensions/eu-vat/#installation) · [Check compatibility](https://kramkit.com/tools/compatibility/) · [Request a free assessment](https://kramkit.com/assessment/?service=install&module=eu-vat)

KramKit EU VAT checks VAT registrations in Magento 2, selects a customer tax class for each delivery and records the decision when an order is placed. The merchant controls the tax rules and can test a route without changing a cart. The storefront supports standard Luma and Hyvä forms. Hyvä Checkout is optional.

For a new store, use **VAT Desk → Build tax rules** to preview and provision destination or dispatch rates. You can reuse product classes and inspect conflicts before any write. Optional company suggestions let buyers select individual fields or undo changes. The order audit summarizes historical coverage and changes in class mappings without returning customer identifiers.

Open **Stores → VAT Diagnostics** to review store settings, class mappings and queue health. Optional VIES connectivity tests send no registration numbers. Merchants can opt into a SOAP backup for temporary REST failures and receive a digest of orders that need manual review.

## Start in observation mode

The package starts disabled. Install it first in a test shop with a database backup. This build was exercised on Magento Open Source 2.4.9 and PHP 8.4 with cURL, DOM, JSON and mbstring. Use compatible versions of PHP and Magento. No product key is required. Set up outbound HTTPS to the European Commission for VIES and optionally to the Norwegian register.

For a manual installation, install KramKit Core 0.1.x and its AI Assistant dependency first. Unpack the module contents in `app/code/KramKit/EuVat` with `registration.php` immediately inside that directory. For Composer deployments use the package name `kramkit/module-eu-vat` from your configured package repository. Use one installation method only.

```sh
php bin/magento module:enable KramKit_EuVat
php bin/magento setup:upgrade
php bin/magento cache:clean config compiled_config
php bin/magento setup:di:compile
php bin/magento setup:static-content:deploy -f en_US
php bin/magento cache:clean config layout block_html full_page reflection config_webservice config_integration_api
```

Deploy the active themes and locales according to the store’s release procedure. Purge any separate page cache after changing prices or field visibility.

1. Open **Stores → Configuration → Sales → KramKit EU VAT**. Choose the correct scope. Set the dispatch country or confirm the shipping origin. Enable EU VAT and leave customer tax class selection off.
2. Keep field requirements optional while testing. Review the registry privacy implications before sending real numbers. For account forms set **Customers → Customer Configuration → Name and Address Options → Show Tax/VAT Number** to Optional if the account field should be present. Checkout uses the address field.
3. Open **Stores → Taxes → VAT Desk**. Choose the store view. Preview a domestic business, a consumer, an invalid number, a registry outage and a delivery to another country. A preview uses synthetic input. A registration lookup sends the number to the configured registry.
4. Review the class and rule matrix with the person responsible for taxation. Test native Magento product, shipping and customer classes on a representative cart. Only then enable the mappings you intend to use.
5. Enable saved address monitoring, group changes, price display overrides or consignment checks independently. These settings affect different operations. Observation mode only prevents the dynamic customer class override. Other enabled features can still affect the storefront, customer records or checkout.

## What to check before release

The merchant remains responsible for tax treatment, registration eligibility, transport evidence, rates, invoicing and retention. A successful lookup alone cannot establish entitlement to a tax exemption. A class without matching rules can lead to zero tax. A group can also carry discounts or privileges. Test positive and negative cases with the store’s actual rules and payment integrations.

Use a store view for each dispatch origin. Keep native automatic VAT group assignment off when using managed groups. A multichannel seller needs separate procedures for marketplaces, split consignments, excise goods and warehouse-specific origins. This module does not submit tax returns, calculate customs duties, determine eligibility for special schemes or update official tax rates automatically.

## Operator guides

- [How the decision is made](docs/Decisions.md)
- [Buyer forms and checkout](docs/Storefront.md)
- [Registry connections](docs/Registry.md)
- [Tax setup and provisioning](docs/Setup.md)
- [Shipping and price display](docs/Pricing.md)
- [Address monitoring](docs/Monitoring.md)
- [Order review alerts](docs/Alerts.md)
- [VAT diagnostics](docs/Diagnostics.md)
- [VAT Desk, evidence and integrations](docs/Operations.md)
- [Order evidence audit](docs/Audit.md)
- [Verification and rollback](docs/Verification.md)
- [Delivery plan](docs/Plan.md)
- [Release notes](CHANGELOG.md)

The module is distributed under the [MIT license](LICENSE).
