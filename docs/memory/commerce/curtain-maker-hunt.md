---
name: curtain-maker-hunt
description: Bug hunt of a firm that measures, sews and hangs curtains and blinds (2026-12-28, #22787), from the first enquiry to the hung curtain; no fault found, what read clean, what was not walked
---

## What was walked, and how?
- On a sandbox (dollars, one tax zone, ERP, Workspace, shipping and "Offline Payment" on), the cart, checkout, order and return screens in a browser, the rest by the functions the screens call.
- The seams only: each part alone has its own hunt (`made-to-measure-furniture-hunt.md`, `flooring-shop-hunt.md`, `erp/quote-revised-three-times-hunt.md`, `workspace/plumbing-firm-hunt.md`).

## What was fixed?
- Nothing: no fault was confirmed.

## What read clean from the quote to the money?
- Nine lines at two tax rates (goods and fitting), some in metres with fractions, revised twice, accepted by the link, a deposit of 40 %, the invoice, the rest by card and transfer: the account closes at 0. An old copy of the quote is refused when saved over the new one.
- 40 m of fabric ordered, 38 delivered: the purchase order keeps 2 m open and the second draft holds exactly those.
- A measuring visit booked, tagged on a task and moved: the tag reads the new day. 2 h 30 m and 45 m become one draft of 3.25 hours, and the same hours are not billed twice.

## What read clean in the shop?
- Four curtains of one product, each with its own width, height, lining and window, beside a free sample. "262,5" and "120.5" stay as typed in the preview, the receipt, the order and the return.
- Sent in three parts: a delivery note each for what left, a fourth refused with the three numbers. Forty curtains in 14, 14 and 12 the same, and one invoice takes the three notes.
- One curtain made again: the new order carries that piece's measures alone, at 0.
- One piece returned: a quarter of the goods and tax, the return invoice of the same amount.
- A curtain marked "Made to order or personalised" cannot be withdrawn from; the sample beside it can.

## What read clean in the profit?
- The order's Profit card, By product and Profit and loss agree: the returned curtain lowers revenue and cost once, the one made again stands in "Goods sent again" and on its own order's card.

## What looks like a fault and is not?
- "Issue the return invoice" on the order's documents opens with every line still returnable, though one piece was refunded: only the way straight from the refund brings the quantities (`erp/erp-return-refund-hand-off.md`). The card names the refunded amount and asks to choose what came back.

## What does the software not do?
- Price from the width and height typed; the cost of a sample taken off a later order by itself (an offer code is given by hand); profit by job across several documents.

## What was not walked?
- Photos taken with a phone, a real card, carrier or mail, right-to-left languages. The booking widget, its mails and a moved booking have their own hunts: `booking-visitor-hunt.md`, `booking-messages-links-hunt.md`, `booking-move-hunt.md`.

Tests: none new.

Related: docs/memory/commerce/order-sent-again.md, docs/memory/commerce/product-withdrawal-mark.md, docs/memory/erp/erp-profit-goods-sent-again.md
