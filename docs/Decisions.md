# How the decision is made

## Route inputs

The dispatch country comes from the store setting or Magento’s shipping origin. Delivery determines the physical route. For virtual-only carts the billing address supplies both the destination and the registration. For physical carts, choose delivery, billing or billing when a number is present. A registration on one address never silently supplies a different address with a VAT number. The customer profile field is advisory.

When the quote is priced, the module passes the mapped customer class to Magento only for the current address calculation. The native tax calculator still resolves the product classes, rates, discounts and rounding. Neither a JavaScript response nor a posted verification flag grants a different class. The module checks the selected input again at placement using the current registry policy. A material total change needs a new review. Multi-shipping records a decision for each order address.

## Route priority

| Input | Class selection |
| --- | --- |
| Missing dispatch or destination country | Magento group default |
| Group listed in Keep the native customer tax class | Magento group default |
| Merchant-defined country, prefix, exact code or range | Special territory |
| Rejected or malformed registration, or registry outage | Separate optional mappings, falling back to review |
| Confirmed three-country goods route with an exact approved entry and class | Dedicated route class |
| Number rejected, unconfirmed, outside the configured check area or inconsistent with the destination | Unconfirmed registration |
| Confirmed number in the dispatch and destination country | Domestic business |
| Confirmed registration for a different EU delivery country | Cross-border goods or virtual order |
| Eligible import with an enabled consignment rule and usable value | Within or above the applicable limit |
| No number on an intra-EU route | EU consumer |
| Confirmed registration outside an intra-EU route | Optional dedicated class or other countries |
| Remaining destinations | Other countries |

If a selected class is absent, deleted or a product class, the Magento group class remains in use. Assign taxable fallback rules for review and consumer cases. Check the store default as well. A native tax exemption can still exist independently of this module.

Greece uses the ISO country GR and the registration prefix EL. A physical GB delivery whose postcode begins with BT followed by a digit uses XI for this route. Test Northern Ireland separately. Region overrides match uppercase alphanumeric postcode prefixes after removing separators. Enter one prefix per line, such as `ES:35` and `ES:38`. A country code alone matches every postcode in that country. No special territory overrides are installed by default.

Use `DE:=10115` for an exact match and `DE:10000-10999` for an inclusive numeric range with equal-length endpoints. An exclusion such as `!DE:=10115` wins over an included area. Missing postcodes for a country requiring a postcode match, or invalid rules, keep the native class. Explicitly protect any group that should keep its usual class, including guest group 0. Field checks continue to run.

## Different delivery and registration countries

For a reviewed physical route, enter dispatch, registration and delivery countries in that order. For example, `NL>BE>DE` requires all three countries to match and a confirmed Belgian registration. Select billing as the source for this example and map the dedicated class. Only distinct EU countries are eligible. No wildcard, reciprocal, virtual or unconfirmed route is inferred. These mappings do not produce an automatic exemption or a reverse-charge note. A merchant determines the applicable treatment.

With **Check both VAT numbers at placement**, different numbers on shipping and billing block submission when both are supplied. Standard formatting differences are normalized first. A missing second number remains allowed. An outage and a rejected registration can use separate taxable class mappings. An offline or unchecked result remains a review case.

## Thresholds

The optional Great Britain and EU import controls start with configurable comparison amounts of 135 GBP and 150 EUR. They classify eligible single consignments at or below the configured amount, or above it. They apply only to physical carts without a registration. Select the corresponding customer classes and configure Magento rates explicitly. Test both sides of each boundary with the current rules for the supply date.

For supported carts the module adds base row totals after line discounts, excludes separately charged shipping and uses the store's base currency conversion rate. A missing conversion rate, multi-shipping, gross catalog prices, composite products, mixed virtual and physical items or excluded product tax classes leave the threshold decision with Magento. Set exclusions for ineligible merchandise. The software does not infer a customs consignment from multiple shipments.

For a store using destination rates under OSS, maintain the appropriate country rates and use Magento’s destination-based calculation with the consumer class. The module does not track cumulative turnover across channels.

Review the [EU cross-border VAT guidance](https://europa.eu/youreurope/business/finance-and-tax/vat/cross-border-vat/index_en.htm), [EU import scheme information](https://vat-one-stop-shop.ec.europa.eu/index_en) and [HMRC guidance for direct overseas sales](https://www.gov.uk/guidance/vat-and-overseas-goods-sold-directly-to-customers-in-the-uk) with a qualified adviser. Check current scheme changes before enabling any thresholds.
