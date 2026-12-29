---
name: preorder-real-checkout-hunt
description: Bug hunt of a pre-order bought through the site checkout (2026-12-29, #23140), from the last place and the unpaid sweep to the ERP books and 300 orders of picking: fixed, clean, left
module: preorder, preorder_restore
---

## Which walk was hunted?
- A product on pre-order with a limit and a day, alone, in a set and beside an ordinary product, bought in a browser on a sandbox (1440 and 390, guest and signed in, USD and EUR, coupon, gift card, two recipients) and followed to the books.

## What was fixed?
- Restore Order of a cancelled order whose place was sold meanwhile passed the limit in silence: `order-restore.md`.
- The documents card named the address on pre-order as the next delivery note while another was ready: `docs/memory/erp/erp-waybill-per-address-screens.md`.

## What read clean?
- The day is one and the same on the product, cart, order form, receipt, e-mail and My Account; after the day is moved, screens show the new one and the papers keep the day of the sale. A requested arrival before the day is refused in words.
- Two buyers at the last place: one buys, the other is told that none is left and pays nothing.
- A bank transfer: the unpaid order holds its place, the sweep's cancel frees it, the next buyer gets it. A payment that comes after is taken through Restore Order, then Payment Received; the buyer reads "Your order stands", then that the payment arrived.
- The invoice is issued for the whole order when the money arrives (the setting `order_paid`), pre-ordered goods included, with its lines' own VAT; no advance invoice is written. A gift card is a payment on it. Order, invoice, return invoice of the pre-ordered line, receipt, till and the account's statement agree to the cent, and the account closes at 0.
- A set refunded in part before it was sent: Record a Return, Approve Without the Goods; every list follows.
- 300 orders, half of them waiting: To ship, Make a wave, the pick list and the packing slips serve the same 172 addresses; a line not in the shop stands with 0 and its day. Automatic labels ask the same condition (read in code).

## What is left?
- A return invoice made straight in the ERP for goods not sent does not take them off picking or the limit: #23163.
- Whether goods on pre-order may be on a delivery note: #23164.
- "600 units match" on Make a wave counts units on pre-order too; the wave says what is not here.
- Not walked: a carrier's label for real, a card payment.

Related: docs/memory/commerce/product-preorder.md, docs/memory/commerce/preorder-limit.md
