# VAT Desk, evidence and integrations

## Investigate a decision

Choose **Stores → Taxes → VAT Desk** and select the store view. The top strip shows the origin, class selection mode and saved address counts. **Test a route** previews the class with a hypothetical result, country, postcode, order type and optional amount in the target currency. An empty registration country in the simulator uses the delivery country. A preview never calls the registry or changes an order.

**Check a registration** makes a fresh request under that store's settings. Include a prefix. Registry names and addresses appear only when supplied. Check them against the buyer's details independently. On supported customer and order editing forms, choose the store beside the VAT field and use **Check in VAT Desk** to open the result separately. This action does not save the form or rewrite historical evidence.

**Address reviews** lists scheduled records with the previous and current result, last check and next attempt in UTC. Filter by attention, due date or changes. Rechecking can update the customer group when managed changes are enabled. The recent orders section links to order details and can export the latest 5,000 recorded decisions in the selected store. The CSV omits registry names, addresses and VAT numbers.

## Permissions and retention

Give administrators only the permissions their role needs. Settings, viewing the desk, provisioning, registry checks and exports have separate ACL resources. Store selection is a reporting filter. It is not a substitute for store-level access controls in a shared administration environment.

The order record contains the original route, reason, registration result, time, optional registry reference and class decision. A later recheck does not amend the order. The optional merchant note is captured for a mapped, verified cross-border order with zero tax. Magento order pages, order and invoice messages, credit memo messages and standard invoice or credit memo PDF totals can show the captured text. Use concise wording appropriate to the supply. Test custom templates, fonts and long text. No message is sent by the module itself.

The order snapshot follows the order retention period. The review schedule references the saved address and store with cascading deletion. Removing a number clears monitoring on a subsequent eligible save unless a managed default billing address needs a fallback decision. The component adds no separate copy of the full number to either record. Native Magento addresses still contain the buyer’s input. Set retention and deletion procedures for orders, customer records, exports, session storage, caches and backups. Treat the requester number as sensitive store configuration.

## Headless checkout

Use the native address `vat_id` for shipping and billing. A storefront may make an advisory GraphQL mutation at `/graphql`. Supply a store header as appropriate.

```graphql
mutation CheckVat($country: String, $vat: String!) {
  kramkitCheckVat(country: $country, vat: $vat) {
    status
    message
    country
    checked_at
  }
}
```

Use variables and a POST request. The storefront form and mutation share a limit of 24 checks per minute per remote address and store through the Magento cache. Configure trusted proxy handling at the server. A limited or unavailable response provides no confirmation. GraphQL omits company and address fields. Only the opt-in form response includes suggestions for a confirmed number. Review this disclosure before enabling it on public forms. Check the security of GraphQL request logging on the deployment.

For an authorized integration use `POST /rest/default/V1/kramkit-vat/check` with the **Check VAT registrations** permission. Substitute the store code for `default`. The response contains status, country, checked time, optional reference and cache flag. Set refresh to true to bypass the cached result. Use HTTPS and a narrowly scoped integration credential.

```json
{"country":"DE","vat":"DE12","refresh":false}
```

This example should return `malformed` without a remote lookup. The storefront, service contract and Admin all use the same registry service. These endpoints do not write to a cart. Persist the VAT field through the standard Magento cart address APIs and fetch totals after saving the address.
