---
name: counter-sale-refund-by-lines
description: A counter sale paid without a payment service is refunded by lines on View Order: the money is given from the till and recorded; which orders, how much, the ERP's hand-over, who may
---

## How is one unit of a counter sale refunded that was never handed over?
- View Order > Refund, by lines (#23899). No goods come back, so it is not a return. Before, a cash sale had no refund: the whole sale was cancelled, or a hand-over that did not happen was recorded and returned.
- Pinegrap sends no money: it is given by hand from the till and then recorded.

## Which orders?
- A counter sale (`orders.type` `local`) that no payment service took money for. An order paid through a service keeps its own refund; bank transfer and cash on delivery are no part of it.

Related: docs/memory/commerce/counter-sale-preorder.md, docs/memory/commerce/order-refund-by-lines-gives-back.md
