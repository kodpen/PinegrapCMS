---
name: made-to-measure-furniture-hunt
description: Bug hunt of furniture made to measure (2026-12-25, #20369): an order sent in two parts, a quote with 2.75 m and two tax rates, payments in parts; what was fixed, clean, left
module: units_to_send
---

## What was walked?
- A German sandbox shop (euro, 19% added to the price, own van): a wardrobe and a table with typed measurements bought by a guest, 40 % by transfer, the wardrobe delivered first, the table two weeks later, the rest half in cash and half by transfer, a return request for a scratched door.
- An ERP quote of 1 piece less 10%, 2.75 m and 3.5 hours at 7%, accepted, 40 % on account, invoiced, allocated, closed by two receipts.
- The story of a kitchen (`erp/kitchen-made-to-order-hunt.md`) had walked the quote's guest link, its changes and a yen site.

## What was fixed?
- Three faults of an address sent in two parts: `order-sent-in-parts.md`.

## What read clean?
- "182,5" and "61,3" as typed on the cart, receipt, order screen, order page, printed order and packing slip; the slip names only what is still to send.
- "Partially paid", "Received so far" and "Still to be paid" on View Order and in My Account; the payment e-mail goes once, when the last receipt closes the invoice.
- 3,467.35 and 2,423.74 close to 0.00; the account, the tills (5,891.09), the VAT report (two rates) and Profit and loss (4,970.97) agree.
- No screen of the walk is wider than a phone of 390 px.

## What was left?
- The delivery note of an order lists all lines of the address, also those not sent, and the address takes one open note: the first part's note is corrected on the form, the second part's is typed by hand.
- The shipping e-mail says "Your order … has been shipped" for a part too: no merge field names the goods.
- A review is asked for at the first part, for every line (`product-review-request-email.md`).
- A price reduction without goods coming back has no document of its own: a return takes whole units.
- A booking has no field for the customer's address.

## What was not walked?
- The request form with photos and its task, bookings at the customer's home, the refund of the return, a site that adds tax in another currency, a designed order page, a carrier's live answer.

Related: docs/memory/commerce/order-sent-in-parts.md, docs/memory/erp/kitchen-made-to-order-hunt.md, docs/memory/commerce/florist-week-hunt.md
