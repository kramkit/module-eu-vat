# Order review alerts

Use the **Order review alerts** section in the store's EU VAT configuration when staff need to review orders whose registrations could not be checked. Delivery starts disabled. Enter one monitored staff mailbox, select the store sender, enable the feature, and confirm the mailbox and cron setup on a staging store with a mail capture service. The settings follow the order's store view.

## What goes into a digest

- A registration was provided but the registry was unavailable, or online checking was disabled.
- Optionally include invalid registrations, incorrect formats and conflicting details. An order must have been accepted by checkout to enter this queue.
- Empty fields, valid registrations and countries outside the configured check area are excluded.

The order and its queue entry use the sales database transaction. A rollback removes both. The queue key is the order ID, so a later save cannot create a second entry for the same order. Email delivery runs separately from checkout. Each email contains order numbers and short reasons. It excludes VAT numbers, street addresses, email addresses of buyers and consultation references. Staff should review the original order in Magento. Alerts do not block shipping or alter existing tax totals.

## Delivery and recovery

Magento cron processes up to 25 orders per active store view every five minutes. A store lock prevents simultaneous workers. After a transport error, the next attempts wait 5, 10, 20 and 40 minutes. A fifth failure marks the entry as failed. Check **Stores → VAT Diagnostics** and resolve the sender, recipient or transport issue before retrying. An interrupted worker's entries become eligible after 30 minutes. Delivery is at least once during recovery. If a mail server accepted a digest just before the worker stopped, the recipient can receive a duplicate.

Use the commands below with an active store view ID. The first command only reads counts. The second can send a real email. The third requeues all failed entries for the store and attempts one batch. Cron handles the remaining batches.

```sh
bin/magento kramkit:vat:alerts --store=1
bin/magento kramkit:vat:alerts --store=1 --send
bin/magento kramkit:vat:alerts --store=1 --send --retry-failed
```

Turning off alerts pauses delivery. Re-enabling them can send outstanding orders to the currently configured recipient. Entries older than 30 days are removed during processing, including failed entries. Deleting an order removes its queue entry. Order evidence and mail retention have separate lifecycles.
