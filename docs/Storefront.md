# Storefront VAT assistant

When the module and live checking are enabled, the assistant adds an accessible status to existing VAT number fields on customer and address forms and to checkout fields. While the shopper types, it waits for the configured delay. Leaving the field runs a pending check immediately. The browser uses the store's format rules to flag malformed numbers and conflicting country prefixes without a network request. A number that passes these rules still needs confirmation from the store's endpoint.

If a check fails, choose **Check again** to keep the current number and retry without submitting the checkout form. When the store limits requests, the button becomes available after one minute. No automatic retry runs in the browser.

Matching live requests from two visible addresses share a single pending lookup. Editing one address removes only that address from the request. The browser cancels the lookup when the last address stops using it. Once a response arrives, subsequent checks go back to the store and follow its cache policy.

The assistant loads its styles after the page markup. Cart estimates have a separate stylesheet and remain usable with live checking off. The live endpoint checks the form key and closes the session before looking up the registration, allowing a simultaneous checkout request to use the same session.

On Luma and Hyvä, the theme owns the original VAT input. While a checkout builds its form, the assistant groups changes into a single search per animation frame and ignores visibility changes until it finds a VAT field. It then tracks visibility and address changes for those fields. Removing the last field restores the lighter discovery mode. No additional checkout templates are requested.

During native checkout rendering, the module can inspect the address layout already held by Magento. It releases that reference when the block finishes, including on an exception. If a custom serializer or a later extension changes the output, the module checks the final JSON before adding a missing field.

Changing the number or country clears the previous result. Out-of-order responses are ignored. The script keeps suggestions in page memory. Applied fields follow the checkout’s usual persistence and browser storage policies. The server evaluates the quote independently when an order is placed. Saved addresses can be enrolled for monitoring.

The standard Magento checkout layout can supply a VAT field to an address fieldset with a country binding. Other forms use Magento's existing customer or address VAT attributes. Enable those attributes in Magento where needed. A country prefix can be used when the form has no country selector. The country list restricts live checks and placement requirements. Numbers outside the check area cannot confirm a business route. The configured tooltip appears as plain text.

Checkout totals and shipping rates follow Magento's normal address submission and refresh flow. A live result is advisory and does not by itself change the quote. Custom checkout themes and third-party address forms should be tested for their own field names and quote refresh behavior. Additional VAT field names can be configured as comma-separated terminal names. Integrations that replace form content can dispatch the bubbling `kramkit:vat:rescan` event after rendering.

On the cart, the VAT estimate form posts the selected country and number to the cart. It applies to delivery, or billing for a virtual quote, without changing saved customer addresses. Submitting the form reloads the cart and its totals. The form accepts a blank number to clear a previously applied estimate, subject to server policy.

Hyvä Checkout uses its native address fields and Magewire save flow. The module permits Hyvä's VAT field to render when enabled, provided the field is present in the checkout address configuration and has not been explicitly hidden. Check both shipping and billing address configurations when customizing Hyvä Checkout. Magento's customer VAT widget and the native registration/address fields remain subject to their own storefront visibility settings.

When registered details are available for a valid result, the optional assistant can offer a preview with individually selected fields. Existing values are protected and applying details can be undone while their values remain unchanged. The empty mode fills only an empty company field. The assistant uses structured fields when supplied. For selected two-line European addresses it can also recognize a street and a postal code followed by a city. Ambiguous multi-line addresses are omitted. Use **Registered company details** to select a mode. The default is off.

## Custom checkout forms

**OneStepCheckout Iosc** controls the visibility and position of the native VAT field separately in shipping and billing. Enable it in both field lists if you want it in both forms. The assistant respects the final field lists and uses the checkout's existing quote update. Check that the selected payment method shows the correct billing form when the addresses differ.

**Hyvä Checkout** can defer address updates until the next checkout action. On address forms with automatic saving, Apply and Undo send the changed fields together through the current Magewire component. A save error requires a review of the form before continuing. On versions with field lists, enable VAT separately for each address. On newer versions, check the address attribute and any customer-type visibility rules. After changing checkout settings, test a new cart and refresh the page after undoing suggested fields.

For other custom checkout forms, enable the existing Magento address VAT field in the checkout's field settings. The checkout controls its field order, visibility, required state, and address submission. The assistant binds visible fields as the checkout displays or replaces address forms. It uses the country belonging to that address. Enable VAT in each address type used by your store and verify the field in the billing form placement configured for your checkout.

Review the following settings where available.

- Enable **Show VAT Number on Storefront** in Magento and move VAT to the enabled list in **Manage Checkout Fields**.
- Check the separate **Shipping Fields Customization** and **Billing Fields Customization** lists.
- In **Manage Fields**, enable VAT Number under **Address Information**. Enable Company if you want to apply the registered name. Review the separate **Billing Address** setting.
- Check the native VAT field and the billing address shown by the selected payment method.
- Review VAT visibility dependencies in **Address Field Manager** and the **Display Billing Address On** option.

In the tested one-step checkout 4.1.0 installation, the default address field list omitted VAT Number. With VAT enabled, a shared address displays one field. Clear **My billing and shipping address are the same** to enter a separate billing VAT number. Changing the country in one address should only refresh that address's feedback.

Before enabling a third-party checkout in production, test its exact version and payment configuration in staging. Check a physical cart with shared and separate addresses, a virtual cart, and switching payment methods when billing is displayed per method. Enter or clear a VAT number, change each country independently, and confirm the Magento quote address and recalculated totals. The local PHP and DOM fixtures cover field visibility, country binding, routing, and form replacement using synthetic checkout layouts.

Add the full action to **Additional checkout actions** when a custom page uses a different route. The page needs the standard layout asset and body containers. Use **Additional VAT input names** for aliases or mark the input with `data-kramkit-vat-input`. Map custom values to the Magento address `vat_id` before collecting totals. Address fields should use the same bracket or dot namespace, or a separate form per address. The optional `data-kramkit-vat-address` container bounds field discovery. The `kramkit:vat:checked` event bubbles from the VAT field and reports only `status` and `country`. A rescan binds new fields and skips unchanged checks. The server independently verifies order inputs.
