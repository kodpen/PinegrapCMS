---
name: counter-sale-tax-exempt
description: The "Tax-Exempt" switch of the counter sale and tax_exempt of POST /orders: when it is offered, whose exemption it is, the one function that answers whether a contact is exempt (#19880)
module: local_order
---

## How is a sale without tax rung up at the counter?
- While Allow tax-exempt (and Tax) is on, the customer part of Create Order has a "Tax-Exempt" switch, off for each new sale. Whoever may sell may use it. On, every line's rate is 0, a product's own rate too, and the totals, the search list and the till's price captions follow at once.
- The order is written with `orders.tax_exempt = 1` and lines at `tax_rate` 0, so View Order, the invoice's note, a return's credit note, the API and the exports read it as they read the checkout's box. The Site Log names the person who switched it on and the audit trail gets a `create` line.
- Before (#19880), the counter always took the store's own rate and a finished order cannot be changed.

## Who answers whether a buyer is exempt?
- `pg_contact_tax_exempt_today($contact_id, $switched)` (`includes/fn/local_order.php`) alone. Today nobody is exempt by themselves: only what the operator or the call said counts, and never while the shop does not offer it. An answer kept on the contact (a certificate) goes in there; the till, the completion and `POST /orders` already pass the contact.
- The checkout's box is its own question (`eu-vat-checkout.md`).

## Whose exemption is it?
- The buyer's. It stays when the first customer is picked on a walk-in sale (it may be switched on before the name is found) and goes, with a message, when that customer is replaced or removed.
- Kept in the session (`local_sale_tax_exempt`: on, by), as the customer is; a new session takes it back from the open page with the cart (`local_sale_resume()`).
- Allow tax-exempt switched off while a sale is open: the switch leaves the screen and the completion refuses once with the new total.

## What does POST /orders take?
- `tax_exempt` true sells without tax; refused with 422 on that field while the shop does not offer it. False or left out: taxed. The dry run answers the total.
- The Workspace assistant has no proposal for a counter sale yet (`ai_parity_writes.php`, `orders.create` is owed).

## What is not offered?
- A reverse charge: goods handed over in the shop's country are a domestic sale. The screen says nothing of it.

Tests: `tests/counter_sale_tax_exempt_test.php`.

Related: docs/memory/commerce/counter-sale-overview.md, docs/memory/commerce/no-tax-outside-the-tax-area.md
