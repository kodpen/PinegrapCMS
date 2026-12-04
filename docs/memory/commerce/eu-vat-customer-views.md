---
name: eu-vat-customer-views
description: Where the customer sees the EU VAT check and the reverse charge: checkout notices, the Order Preview, the Order Receipt page and e-mails, the designer widgets (#13245)
module: vat_checkout
---

## Where do the checkout forms tell the customer?
- Billing information page: the notice goes to the `order_preview` liveform, which keeps notices until the order is placed; an earlier VAT notice is removed first (`pg_vat_checkout_notices()`).
- Express order: on the same form; a submit whose answer changes the tax is sent back by submit_order.php's "the total has changed" check.

## Where do the order preview, receipt and e-mails show the reverse charge?
- Order Preview, Order Receipt page and both receipt e-mails (HTML, plain text): a "Tax-Exempt" line and the `pg_vat_order_note()` text in the billing block, through `pg_vat_customer_billing($order, $exempt_offered)` and `pg_vat_order_columns($order_id)`. The reverse charge shows whatever Allow tax-exempt is; the ticked box alone still needs the setting. Layouts get `$tax_exempt` and `$vat_note` (#13245: before, a store with Allow tax-exempt off showed totals without VAT and no reason).
- Designer order preview and receipt widgets: `is_tax_exempt` turns on for a reverse charge, but no binding prints the note yet; the layout converter reports `!empty($vat_note)` as dropped.

## Which tests cover it?
- `tests/vat_checkout_test.php`: `test_vat_customer_billing_shows_the_reverse_charge_whatever_the_exempt_setting`.
