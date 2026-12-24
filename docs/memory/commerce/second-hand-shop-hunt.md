---
name: second-hand-shop-hunt
description: Bug hunt (2026-12-24, #20276) of a second-hand shop whose products exist once: put on sale, bought in, two buyers, a quote, the counter, a return, the month's end; what was fixed, what read clean
---

## What was fixed?
- A piece quoted to one customer and sold meanwhile was invoiced a second time without a word: the draft and the issued invoice say it now (`erp/erp-stock-shortage-message.md`).
- Stock Planning called a piece added today dead stock when the daily record had just begun: the count starts no earlier than the day it was added (`erp/erp-stock-plan-dead-stock.md`).

## What read clean on a sandbox?
- A product with stock 1 and two pictures made at 390 px; two photographs with one file name keep apart.
- Two visitors with the same piece in the cart: one orders, the other's Express Order says it was removed and the cart is empty; the product page says "Out of stock"; the site search still finds it.
- The counter at 390 px: a second scan of the last piece is refused, the sale takes the stock.
- A cost typed under Opening costs, also for a piece already sold: order profit, Profitability and Profit and loss count that piece's own cost.
- A return recorded, approved and received at 390 px; no refund is offered while the payment is not recorded.
- The Products list finds a piece by a serial number kept in a custom field.

## How does a shop keep a piece until Saturday at an agreed price?
- With a sales quote (its own price, a Valid until day), which holds no stock. A cart quote carries no price (`commerce/cart-quotes.md`).

## What does the shop have to know?
- A purchase invoice always adds its goods to the count. A piece already put on sale with a stock of 1 stands at 2 afterwards: start it at 0, or type its cost under Opening costs instead.
- The Orders search does not read custom fields: a serial number is found on the Products list, not on Orders.

## What was not walked?
- A marketplace order in the same minute, a payment that comes back late, offers, the feeds, the refund itself: read in their own hunts (`last-pieces-channels-hunt.md`, `stock-holds-hunt.md`, `product-feeds-hunt.md`, `order-returns-hunt.md`).

Related: docs/memory/commerce/one-piece-shop-hunt.md, docs/memory/erp/erp-stock-moves-and-cost.md
