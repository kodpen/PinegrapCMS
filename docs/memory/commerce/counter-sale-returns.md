---
name: counter-sale-returns
description: How staff record a return of a counter sale (order type local): the lines that can come back, received at once with ship_to_id 0, the refund and its till, stock, who may not (customer form)
module: returns
---

## Can the goods of a counter sale be recorded as a return?
- Yes, by staff: Record a Return, or the Returns card on View Order. The architect chose it (#19102, 2026-12-24); before, the screen answered that nothing on the order could be returned.
- A counter sale has no delivery, so its return is written with `order_returns.ship_to_id` 0, the column's default: no schema step.
- Its physical lines count as handed over on the day of the sale. Each quantity follows the rule of every return: one piece of three may come back, a piece already in a return is refused.

## Which steps does it go through?
- Received at once: the goods are on the counter, so there is no approval, carrier or parcel step. Then it is refunded like any return.
- The customer's own form does not offer it.

Related: docs/memory/commerce/order-returns-scope.md, docs/memory/commerce/order-returns-staff-request.md, docs/memory/commerce/counter-sale-overview.md
