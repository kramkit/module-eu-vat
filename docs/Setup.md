# Tax setup and provisioning

## Create rules from VAT Desk

1. Set the dispatch country for the intended store. Leave **Select customer tax classes** off during setup. Open **Stores → Taxes → VAT Desk**, select the store view and choose **Build tax rules**. The role needs desk access, provisioning permission, module settings access and Magento tax management permission.
2. Select destination rates or use the dispatch country's rates for all selected markets. Include the dispatch country. Choose separate standard and reduced product classes or leave either on the dedicated class option.
3. Review the selected countries and percentages. The editable standard rate suggestions use the [Your Europe table](https://europa.eu/youreurope/business/finance-and-tax/vat/vat-rules-rates/index_en.htm) reviewed on 13 July 2026. A blank reduced field uses the standard percentage. Confirm applicable rates and regional exceptions independently. This snapshot requires maintenance and does not determine product eligibility or supply dates.
4. Choose **Preview rules and mappings**. Check the market rates, proposed classes and changes to store settings. A new 27-country plan with dedicated classes creates three classes, 54 country rates and 54 rules. Each rate covers the entire country. Resolve conflicting names or overlapping rules before applying.
5. Confirm the reviewed changes. Check the resulting class assignments against actual products and orders before enabling automatic selection. Save the previous four setting values for rollback. To revert, switch class selection off, restore those settings and inspect all dependencies before retiring any created tax resources.

## CSV import without store mappings

Prepare a UTF-8 CSV with exactly this header and one row per EU country. Rates are percentages, supplied and maintained by the operator. The CSV path requires both percentages for every row.

```csv
country,standard,reduced
DE,19,7
FR,20,5.5
```

Run `bin/magento kramkit:vat:setup /path/to/rates.csv` to review the plan. Run the same command with `--apply` to confirm and create the mappings. Dry run validates and displays the input. It does not inspect existing database entries. Apply prints customer and product class, rate and rule IDs for each country and category. Assign the dedicated customer and product tax classes deliberately in Magento after review. The command does not change global configuration, assign classes to customers or products, or remove or alter other tax data. Check your store's tax calculation settings and existing rules before using the classes.

There is one customer class, two product classes and a country-wide rate and rule per country and category. Rate codes and rule codes start with `KramKit EU VAT`. A repeat with identical input reuses matching entries. A conflicting rate, rule or class name stops the operation. Matching names and settings are treated as the dedicated entries. Changed percentages require manual review and management in Magento. Rows omitted from a later file are not removed. Only ISO EU country codes are accepted. Use `GR` for Greece. Percentages must be between 0 and 100 with at most four decimal places. Blank reduced rates are rejected. Specify zero only when that is the intended rate.

Apply takes a database advisory lock and wraps repository writes in one transaction on Magento's default connection. It rolls back database changes on an error, provided tax resources use that connection and transactional tables. Extensions with external side effects or alternate connections cannot be rolled back by this command. Back up the database and test in staging before production. Other tools that do not honor the advisory lock can race with this command. The displayed mapping is not a determination of applicable tax law.

## Store provisioning service

The administrative provisioning workflow uses `Provision::plan($storeId, $rows, $profile)` and `Provision::apply($storeId, $rows, $profile, $fingerprint)`. The input uses the same country and percentage format as the CSV reader. Include the configured EU origin country. Choose `destination` to use each destination's supplied rates or `origin` to use the origin's supplied rates for every listed destination. The operator must verify the rates and the chosen profile.

The plan reports normalized rates, resource actions and counts, existing effective settings, target classes and a fingerprint. Review all mappings and resolve conflicts before applying. Apply checks the fingerprint and conflicts again under the setup lock, then creates or reuses the dedicated tax resources and writes store-scoped consumer, domestic, standard shipping and reduced shipping class settings in one transaction. It does not enable the module or class selection, change Magento's global tax configuration, assign product classes to products, or create business exemptions. Other rules involving the dedicated customer and product classes in the same country are treated as conflicts because they can affect the resulting calculation. Other tools that ignore the advisory lock can still race with setup.

After applying, review the store's effective tax settings, assign the dedicated product classes to the intended products, and test actual domestic and destination transactions including shipping. Existing product classes are not changed. The legacy command above remains separate and does not apply the store provisioning mappings.

To review store-specific provisioning from the command line, run `bin/magento kramkit:vat:setup /path/to/rates.csv --store=1 --profile=destination`. Review the JSON output, including the fingerprint, conflicts and current settings. Apply that exact plan with `--apply --fingerprint=<fingerprint>` and the same store, profile and CSV. Each store and profile has separate dedicated resource names. Switching profiles leaves the previous resources in place and changes the four store mappings after review. The previous resources can be managed separately in Magento.

## Reusing product classes

Store provisioning can use existing product tax classes in place of either dedicated product class. Provide `--standard-class=<id>` and/or `--reduced-class=<id>` when generating the scoped plan and repeat the same options when applying its fingerprint. Each ID must identify an existing Magento product tax class, and standard and reduced must resolve to different classes. The plan displays the chosen names and IDs, the rules that would link them to the dedicated customer class, and any conflicts. Existing product classes and product assignments are not modified. The API accepts the same selections as `['standard' => 12, 'reduced' => 13]` in the optional final argument to `plan` and to `apply` after the fingerprint. Omit a key to use its dedicated class.

Turn off **Select customer tax classes** for the store before applying a provisioning plan. Provisioning does not turn it back on. Review the resulting rules and store mappings before enabling class selection again.
