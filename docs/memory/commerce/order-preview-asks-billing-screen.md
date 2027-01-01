---
name: order-preview-asks-billing-screen
description: Where the Order Preview's billing fields stand on a site without a billing page, their order, when the address is asked, the page's states, what is never asked there and why
module: order_preview_billing
---

## What is decided, and by whom?
- Owner (2026-12-31, `workflow/decisions-made-product-492.md`): on a site without a page that takes the billing details the Order Preview asks them itself.
- Architect (2026-12-31): everything below. Built by #23872 (the rule and the classic page, `order-preview-asks-billing-rule.md`) and #23925 (the designer's widget, `order-preview-asks-billing-widget.md`).

## Where does the block stand?
- On the Order Preview, classic page and designer widget alike, inside the page's one form, above the payment method, under "Billing Information" in the page's own heading rank.
- Its fields, labels and required marks are the billing page's (`pg_bi_address_fields()` and the fields beside them): no new part and no look of its own. One column at 390 px.
- The read-only "Billing Information" review block is not drawn beside it and there is no "Change" link: the fields stay open until the order is placed.

## Which fields, in which order?
- E-mail address, first name, last name, phone: always, all required.
- Then, where the address is asked: country, address 1, address 2, city, and state and postcode as the country needs (`pg_ship_to_address_needs()`).
- When the address is asked, and which payment services are sent it: `order-preview-asks-billing-rule.md`.

## Which states does the page have?
- Another site (one with a billing page): no block, the page reads and posts as before. A test says so.
- First view: the fields hold what the order holds, else the signed-in buyer's contact; a guest starts with the shop's default country.
- Sent with a field missing or wrong: back on the Order Preview at the block, the billing page's own sentence at the field, every other value kept.
- The address changed the total: the page's own "total has changed" notice with the new total; nothing is charged in that round.
- Back from a payment that failed: the fields hold what the order holds.
- The shop is off, or the order is being paid for: no block.

## What is never asked there?
- Marketing mail (`order-opt-in-nobody-asked.md` stands), custom billing fields, the tax number, the PO number, the referral source. A site that wants them adds a billing page.

## Which rules does later work on the block keep?
- It asks nothing on a site that has a billing page and never changes that page.
- It adds no field the billing page does not have and no rule of its own for one it has: the sentences are `pg_order_billing_missing()`'s, the write is `pg_order_billing_write()`. No second validator, no new column.
- The tax is never taken on an address the buyer has not seen on the page.
- The order and its contact end as the same cart sent through a billing page leaves them, column by column, but for what the block does not ask.

## What was not tried?
- A real payment service's own refusal of an empty field (iyzico, PayTR), PayPal and the other card gateways: stand-in services alone.

## Which page of the user documentation tells it?
- `/pages-cont#order-preview-billing` (`workflow/user-docs-pages.md`).

Related: docs/memory/commerce/order-preview-asks-billing-rule.md, docs/memory/commerce/order-preview-asks-billing-widget.md, docs/memory/commerce/order-without-billing-page-hunt.md, docs/memory/commerce/express-order-tax-address.md
