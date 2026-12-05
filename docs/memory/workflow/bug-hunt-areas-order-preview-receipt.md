---
name: bug-hunt-areas-order-preview-receipt
description: Bug hunt of the customer's order preview and receipt after the reverse-charge note (2026-12-05, PR #13585): four faults fixed, what read clean, what was left
---

## Which area was hunted?
- `get_order_preview.php`, `get_order_receipt.php`, `get_order_receipt_in_plain_text.php`, `includes/fn/widgets_order_preview.php`, `includes/templates/order_preview.php`, `includes/templates/order_receipt.php`; `includes/fn/vat_checkout.php` read only.
- Changed since the earlier hunts (`-order-emails.md`, `-payment-order-currency.md`, `-markets-price-lists.md`, `-vat-number-checkout.md`): the reverse-charge note (#13245, `commerce/eu-vat-customer-views.md`), the designer widget's `has_vat_note` / `__vat_note`, the whole-unit rounding of a zero-decimal market, the pre-order note read from the order line.

## What did PR #13585 fix?
- An empty cart on a custom layout or the designer Order Preview widget logged an undefined `$vat_note` warning on every visit: only a cart with recipients set it. It starts empty beside `$tax_exempt`.
- The classic Order Preview wrote "Istanbul,  34000" for an address without a state and an empty line without a country; it uses `pg_order_receipt_city_line()` as the receipts do.
- The classic preview and receipt wrote "Remaining Balance" and the remove link's "Remove" in English and headed one card "Applied Gift Cards"; now `lang()` and a count, as the plain-text receipt.
- The HTML receipt of a Stripe method that is not a card printed "Card Type: iDEAL" over an empty "Card Number:"; it says "Paid with" now, layouts get `$paid_with` (`commerce/payment-stripe-method-named.md`).
- Tests: `tests/order_preview_receipt_hunt_test.php`.

## What read clean?
- `pg_vat_customer_billing()` and `pg_vat_order_columns()` on all five places (classic preview, layout preview, classic receipt, layout receipt, plain text): the note only for `tax_exempt` '1' with a stored id, the line whatever Allow tax-exempt is, the columns probed before the upgrade.
- The widget's `has_vat_note` flag and `__vat_note` token (escaped), the layout converter's mapping, the templates' escaping of the note.
- The zero-decimal market's surcharge and gift card discount on the preview, both rounded as `submit_order.php` charges them; the per-card remaining balances in id order, as `pg_order_complete_gift_cards()` redeems them.
- No other value of the layout preview's data is left unset for an empty cart.

## What was left?
- The receipt template and the starters still print "City, State Zip" from separate fields; the layout converter maps those tokens one by one.
- The classic preview and receipt show no pre-order note on a line; only the order view widget and the plain-text receipt do (`commerce/product-preorder.md`).
- The classic preview asks only Allow tax-exempt for the ticked box's line, the layout preview also asks tax on; an old behaviour, not changed.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/eu-vat-customer-views.md
