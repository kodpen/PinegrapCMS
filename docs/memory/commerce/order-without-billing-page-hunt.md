---
name: order-without-billing-page-hunt
description: Bug hunt of an order sent from the Order Preview without a billing page (2026-12-31, #23847): the next page set to the preview, the store's receipt copy, a signed-in buyer's name; clean, left
module: order_billing, checkout_next_page
---

## What was hunted?
- A checkout where the buyer never sees a billing page, held column by column (order, contact, visitor, recipient) against the same cart sent through the billing page: guest, signed-in buyer, goods with and without shipping, a free order. Sandbox, offline payment.

## Why could nobody send an order whose cart leads to the Order Preview?
- `billing_information_page_id` in the session is the next page of the cart or of the shipping method step, whatever it is. Set to the Order Preview itself, Purchase Now sent the buyer back to that page as "the billing page", with no message.
- `pg_checkout_billing_page_id()` counts the kept page only when it takes the billing details (`pg_checkout_page_takes_billing()`: billing information or Express Order, by type or by widget); else the site's own page is found, and with none the order is sold as before. Asked on the way out and on a payment's return.

## What does the order of a signed-in buyer hold?
- Salutation, name, company, phone and e-mail address of the buyer's own contact, where the order has none: what the billing page starts its form with (`pg_order_billing_unasked_write()`), written on the way out; no salutation and no company where the order names another person (`order-preview-asks-billing-hunt.md`). Before, the order was nameless and no receipt went to the buyer.
- Not the address: it decides the tax, and the buyer has seen the total without it. A guest's order holds nothing.

## Who reads the receipt of an order without an e-mail address?
- The store: `pg_order_receipt_copies()` makes one copy for each store and product address. Before, the message had a BCC and nobody it went to, so it failed and the store got a delivery failure instead.

## What do the pages show?
- The Order Preview, the Order Receipt (page and plain text) and View Order leave Billing Information out where nothing stands in it (`pg_order_billing_shown()`). The Change link is not drawn when the step's page takes no billing details.

## What read clean?
- Terms and legal documents (asked and kept alike), `opt_in`, recipient and shipping cost, tax of shipped goods, stock, the payment method, a free order (no method kept), the contact made for a guest (`opt_in` 0, `opt_in_unasked` 1).

## What was left?
- The submitter e-mail to an empty address and the emptied visit are mended: `order-without-address-mail-and-visit.md` (#23849).
- Closed since: the Order Preview asks the buyer's details on such a site (#23872, #23925, `order-preview-asks-billing-rule.md`). A guest's cash-on-delivery order with the SMS code is placed, and iyzico and PayTR are sent the name, e-mail address, phone and address (stand-in services).
- Layouts generated from the shipped templates of the receipt and View Order still print an empty "Billing" block with "Phone:": the layout converter knows no such condition.

Tests: `tests/submit_order_incomplete_step_test.php`, `tests/order_billing_test.php`, `tests/auto_registration_order_test.php`, `tests/order_preview_session_steps_test.php`.

Related: docs/memory/commerce/checkout-incomplete-step-page.md, docs/memory/commerce/order-opt-in-nobody-asked.md, docs/memory/commerce/order-mails-contact-address.md
