---
name: one-hour-sale-hunt
description: Bug hunt (2026-12-23) of a sale that lasts one hour, from the day before to the unpaid order: what was fixed, what read clean, what was left
module: sales_watch
---

## How is a sale of one hour made?
- Offers run by whole days and products have no dated price, so the shop switches an offer on at 10:00 and off at 11:00, or changes the price twice. No countdown exists for a page (`designer/designer-block-motion.md`).

## What was fixed (PR #19226)?
- The price history, Google Merchant Center and the product feeds missed the sale or kept it until the next day: `offer-prices-look.md`.
- The "payment broken" alert rang when an article sold out in minutes: the emptied carts of the shoppers who lost the last piece counted as carts left at payment (`sales-watch-flow.md`).

## What read clean, tried on a sandbox with parallel requests?
- A cart from the day before takes the sale price on its next page; one still open after the end says the offer has ended, switched off by hand or by date.
- The sale ends while the card is typed: nothing is charged, the shopper reads that the total changed and sends again. 40 shoppers for 20 pieces with the offer switched off in between: 10 orders, all at the sale price, 30 sent back, no hold left.
- The last piece among six buyers: sold once, the others told. A piece in a cart is not held; a cancelled order gives it back, and the next buyer gets it.
- A higher price set on the product while the checkout page is open: the page's figure is charged (`cart-product-changes-hunt.md`).
- List, search, product page and its structured data, cart, checkout, receipt, e-mail, order screen, orders list and Order Report give one figure.
- A quantity above Max. Quantity posted with the purchase is cut and told.
- A Google feed file and the price history through the sale's start and end, the clock moved: the sale price is in the file from the start and out of it at the end.
- Read only: the return's amount from the order's own prices (`pg_return_refund_estimate()`).

## What was left?
- An offer link (`?o=`) opened before the offer starts, by a shopper who has a cart, loses its code without a word (`pg_session_offer_code_step()`): #19237.
- Max. Quantity counts each cart line: two recipients of one order get the maximum each. #19238, needs a decision.
- Not tried: a real payment service, a real Merchant Center account, sending e-mail or SMS, the designer's cart and checkout widgets, a limit per customer (the offers' own counting).

Related: docs/memory/commerce/two-buyers-same-moment-hunt.md, docs/memory/data/start-and-end-times-hunt.md, docs/memory/commerce/stock-holds.md
