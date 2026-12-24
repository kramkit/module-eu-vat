# Delivery plan

1. Keep the module disabled after installation. Separate registration checks from the choice of tax treatment, and leave existing tax rules intact.
2. Connect native Magento address fields, cart estimates, Luma checkout and Hyvä forms. Verify field discovery and use the same server decision for orders created from the storefront, Admin and APIs.
3. Build a store-specific decision table for domestic, cross-border, import and special-region scenarios. Keep uncertain cases taxable under the merchant’s fallback rules. Exercise the table with synthetic examples before selecting classes.
4. Give operations staff a simulation workspace, a review queue for saved addresses and a record of what happened when an order was placed. Provide controlled rechecks, retention and a command-line setup path.
5. Exercise the package on a local Magento installation with both storefronts, validate documents and archive contents, and record remaining limits.
