---
name: order-preview-asks-billing-screen
description: Plan OPB, the screen in words: where the billing block stands on the Order Preview, its fields and order, when the address is asked, the states and their words
---

## Where does the block stand?
- On the Order Preview, classic page and designer widget alike, inside the page's one form, above the payment method. Heading "Billing Information", the page's own heading rank.
- Its fields, labels and marks are the billing page's (`pg_bi_address_fields()` and the fields beside them): no new part and no new look. One column at 390 px.
- The read-only "Billing Information" review block is not drawn beside it, and there is no "Change" link: the fields stay open until the order is placed.

## Which fields, in which order?
- E-mail address, first name, last name, phone. Always.
- Then, where the address is asked: country, address 1, address 2, city, and state and postcode as the country needs (`pg_ship_to_address_needs()`).

## When is the address asked?
- The cart holds a taxable line that is not shipped while the site takes tax: such a line's rate is read from `orders.billing_country` and `billing_state`.
- Or a payment service that is sent the buyer's address is on for the page, and the order has not exactly one recipient. The step lists those services in its PR.
- With exactly one recipient and no address asked, an empty billing address takes that recipient's at submit, by the copy `express_order.php` makes for "billing same as shipping". The name, e-mail address and phone are never taken from a recipient.
- A signed-in buyer's contact address starts the fields and so the tax shown; a guest starts with the shop's default country.

## Which states and words?
- Nothing to ask (another site): no block, the page as it is.
- First view: the fields with what the order or the contact holds; required marks as on the billing page.
- Sent with a field missing or wrong: back on the Order Preview, the billing page's own sentence at the field, the page at the block, every other value kept.
- The address changed the total: the page's own "total has changed" notice with the new total; nothing is charged in that round.
- Back from a payment that failed: the fields hold what the order holds.
- The shop is off, or the order is being paid for: no block (`pg_shop_off()`, the page's own guards).

## What does the step show?
- 1,440 and 390 px, a guest and a signed-in buyer, goods not shipped and shipped: the four views named in the PR's "Screen check".
