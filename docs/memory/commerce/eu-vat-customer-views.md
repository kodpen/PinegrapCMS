---
name: eu-vat-customer-views
description: Where the customer sees the EU VAT check and the reverse charge: checkout notices, the Order Preview, the Order Receipt page and e-mails, the designer widgets (#13245)
module: vat_checkout
---

## Where do the checkout forms tell the customer?
- Billing information page: the notice goes to the `order_preview` liveform, which keeps notices until the order is placed; an earlier VAT notice is removed first (`pg_vat_checkout_notices()`).
- Express order: on the same form; a submit whose answer changes the tax is sent back by submit_order.php's "the total has changed" check.

## Where do the order preview, receipt and e-mails show the reverse charge?
- Order Preview, Order Receipt page and both receipt e-mails (HTML, plain text): a "Tax-Exempt" line and the `pg_vat_order_note()` text in the billing block, through `pg_vat_customer_billing($order, $exempt_offered)` and `pg_vat_order_columns($order_id)`.
- The reverse charge shows whatever Allow tax-exempt is. The ticked box needs the setting on the preview only: a placed order says how it was sold (receipt, e-mails, My Account's order page, which prints the note too). Layouts get `$tax_exempt` and `$vat_note` (#13245: before, a store with Allow tax-exempt off showed totals without VAT and no reason).
- Starter sites (english_default, turkish_default): the preview, receipt and receipt e-mail layouts print `$vat_note` under the tax-exempt line. A running site's own copied layout prints only the line until `<?php if (!empty($vat_note)): ?><?=h($vat_note)?><br><?php endif ?>` is added.
- Designer Order Preview widget: flag `has_vat_note` and token `__vat_note` (`pg_op_flags()`, the starter's "Reverse Charge Note" line); the layout converter maps `!empty($vat_note)` and `h($vat_note)` to them.
- Order Preview also prints the billing country in the visitor's language (`pg_geo_country_label()`), as the receipt does.

## Which tests cover it?
- `tests/vat_checkout_test.php`: `test_vat_customer_billing_shows_the_reverse_charge_whatever_the_exempt_setting`; `tests/order_preview_layout_test.php`: the `has_vat_note` flag; `tests/layout_convert_test.php`: the preview template converts with the note.
