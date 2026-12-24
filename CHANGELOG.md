# Release notes

## 1.2.4 · 2026-12-24

- Fixed the Admin order view when Magento renders VAT information inside the additional information container. The VAT section reads the saved order decision without requiring a parent block.
- Kept checkout answers visible when the VAT record is missing or unreadable. Each section respects its own Admin permission.
- Added an integration test for the Magento order layout, including optional KramKit Checkout Fields coverage.

## 1.2.3 · 2026-12-22

- Reduced checkout memory use by reusing the matching native address layout within its render call. Changed JSON and custom objects retain the fallback path.
- Started the deferred assistant earlier, grouped checkout updates by animation frame and limited visibility tracking to forms with VAT controls.
- Skipped unnecessary country lookups for unrestricted empty fields and avoided loading unrelated tax settings during totals collection.
- Added regression checks for layout lifetime, third-party changes, late address rendering and required VAT numbers.

## 1.2.2 · 2026-12-22

- Removed the assistant stylesheet from the initial rendering path and separated cart styles. Disabled live checks omit the assistant assets.
- Added explicit retry after a failed lookup, busy status for assistive technology and a cooldown for rate-limited responses.
- Shared simultaneous matching checks across address forms while preserving independent cancellation and suggestions.
- Released the Magento session before registry work and reduced checkout form processing while fields are loading.
- Reused parsed price display rules while the configuration remains unchanged. Customer groups are evaluated for each price read.

## 1.2.1 · 2026-12-22

- Added immediate feedback for country conflicts and malformed VAT numbers using the same 29 format rules as the server. Validity still requires a server response.
- Deferred the storefront script, limited form discovery to affected checkout sections and combined updates within each animation frame.
- Reused unchanged consumer tax decisions within one address totals pass. Import thresholds and addresses containing VAT numbers still receive independent checks.
- Skipped unused shipping allocation work and avoided a second layout scan when no address field needs insertion.
- Added regression checks for local feedback, stale fields, checkout updates, nested totals, customer group changes and import thresholds.

## 1.2.0 · 2026-12-22

- Added an optional VIES SOAP backup after eligible REST failures. Both transports check the response identity. Rate limits and permanent errors stop retries.
- Added store diagnostics in Admin and the CLI, including role restrictions, JSON output, suggested remedies and explicit connectivity checks.
- Added a store-specific review email queue for order exceptions, bounded retries and recovery commands. Delivery is disabled by default.
- Preserved checkout field visibility and address-specific feedback when one-step checkouts replace or hide controls.
- Added offline transport, diagnostics, order alert and checkout regression tests. Run Magento setup upgrade to create the alert queue.

## 1.1.1 · 2026-12-22

- Preserved per-address field visibility and ordering in OneStepCheckout Iosc.
- Kept delivery VAT in repeated totals when payment extensions supply duplicate fee codes.
- Synchronized registered details and Undo with deferred Hyvä Checkout address saves. Undo preserves fields the shopper edited after applying a suggestion.
- Added regression checks for checkout updates, stored address values, fee lines and failed saves.

## 1.1.0 · 2026-12-22

- Added guided setup for 27 markets, optional catalog class reuse, store-specific profiles and protection against stale or conflicting plans.
- Added opt-in company and address suggestions, field selection, undo, encrypted short-lived caching and custom checkout bindings.
- Added exact postcodes, numeric ranges and exclusions, approved delivery routes, address consistency enforcement and separate fallback classes.
- Added destination-rate and quantity shipping methods, multi-class allocation, gross discount handling and separate display modes for each price area.
- Added a read-only order audit and transactional checks covering provisioning, order evidence, offline invoicing, refunds and PDF rendering.

## 1.0.0 · 2026-12-22

- Added structural checks for EU registrations, XI and optional Norwegian registrations, scoped registry lookups and a separate outage result.
- Added VAT Desk route previews, scheduled address reviews, class mapping, consignment controls, price display rules and weighted shipping tax.
- Added Luma and Hyvä field assistance, cart estimates, order evidence, merchant notes, REST and GraphQL checks, CSV export and setup commands.
- Added standalone and transactional Magento integration checks. Review the verification guide before using live tax overrides.
