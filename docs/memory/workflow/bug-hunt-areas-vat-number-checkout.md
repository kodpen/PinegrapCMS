---
name: bug-hunt-areas-vat-number-checkout
description: Bug hunt of the EU VAT number at checkout (2026-12-04): VIES check, reverse charge, billing and express forms, the order's VAT columns; three faults fixed, one issue, what read clean
---

## Which area was hunted?
- includes/fn/vat_check.php, includes/fn/vat_checkout.php, billing_information.php, get_billing_information.php, express_order.php, get_express_order.php, the express order and billing information widgets' prefill, submit_order.php's express branch, view_order.php, print_order.php, erp_order_invoice_notes() in includes/erp/order_bridge.php, the ERP account card's check.
- Rules checked against: `commerce/eu-vat-check.md`, `commerce/eu-vat-checkout.md`, `erp/erp-account-vat-check.md`. Tax zones and rates were hunted before (`bug-hunt-areas-tax-automatic.md`, `-tax-rates-calculation.md`).

## What did the hunt's PR fix?
- The tax-exempt box (store with Allow tax-exempt on) came back ticked from a reverse charge VIES set; a customer who then changed the billing country to the store's or cleared the VAT id posted the box and the order stayed untaxed. Now `pg_tax_exempt_box_start()` ticks it only when the order holds no confirmed `vat_id`, on all five prefill places (classic and widget, billing and express).
- A submit with no check behind it (tax off, a form without the tax number box) left the VAT columns of an earlier confirmed check, so a taxed order showed "Reverse charge" on its screen, printout and ERP invoice. The early return now clears them, and `pg_vat_order_note()` gives '' for an order whose `tax_exempt` is not 1.
- A French VAT number typed without FR whose two-character key is another state's prefix (AT123456789) was read as that state's id and refused as malformed. `pg_vat_id_clean()` takes the billing country when the read prefix's pattern does not fit and the billing country's takes the whole id.
- Tests: `tests/vat_checkout_test.php`, `tests/vat_check_test.php`.

## What was read clean?
- VIES down or timing out: 10 s, connect 5 s, `unavailable` never cached, the order taxed with a notice, the next submit asks again.
- Spaces, dots, dashes and non-breaking spaces in a typed id; a lower-case prefix; GR typed for Greece.
- An old check after the country changes: the decision compares the id's state with the billing country on every submit; the notices of an earlier try are dropped from the order preview.
- The cart recalculated: `update_order_item_taxes()` reads `orders.tax_exempt` each time and zeroes every line; shipping and surcharge then go on the invoice at 0% (`erp_order_charge_lines()` shares by the goods' rates).

## What was left?
- The customer's order preview and receipt show "Tax-Exempt" only with Allow tax-exempt on, and never the reverse-charge note: a behaviour question, opened as an issue.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/eu-vat-checkout.md, docs/memory/commerce/eu-vat-check.md
