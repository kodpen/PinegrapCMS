---
name: counter-sale-returns
description: How staff record a return of a counter sale (order type local): which lines are goods, received at once with ship_to_id 0, the refund, its till and date, Collect later, who may not record one
module: returns
---

## Can the goods of a counter sale be recorded as a return?
- Yes, by staff: Record a Return with the order number, or the Returns card on View Order. The architect chose it (#19102, 2026-12-24, PR #19609); before, the screen answered that nothing on the order could be returned.
- `order_returns.ship_to_id` is 0, the column's default: no schema step. `pg_return_delivery_state($order_id, 0)` answers for a `local` order alone, with `counter` true.
- One piece of three may come back; a piece already in a return is refused, as on every order.

## Which lines are goods?
- `pg_return_counter_goods()`: a shippable product, or one deleted since. With shipping switched off the product screen never asks, so every product is goods but a donation, a membership, folder access, a subscription and an event ticket (staff return a ticket all the same: `order-returns-without-delivery.md`; `pg_return_counter_no_goods_columns()`; SQL twin `pg_return_counter_goods_sql()`). Cash on delivery reads the same rule (`cash-on-delivery.md`).
- None left: "Nothing on this counter sale can be returned: …".

## Which steps does it go through?
- Written as `received`, approved by the person who records it: no approval, carrier or parcel step, no request-received e-mail. `order.return.requested` and `order.return.received` are both announced, with status `received`. The refund reminders count from that moment.
- The day of the sale shows as "Handed over". There is no return period: withdrawal is a distance sale's right, so `withdrawal` in the API is null and no "too late" warning is drawn.

## How does the money go back?
- As every return (`order-returns-refund.md`): given from the till or on the card terminal by hand, then recorded; no driver is offered.
- With the ERP on, the refund opens the return invoice with the same lines, and View Order's "Record the refund" then opens Record a Payment: the operator picks the till, the date starts as today. The sale's own till is not preselected.
- Never more than the receipts on the sale's invoice less what is still owed for the goods kept (`return-refund-part-paid.md`). A Collect later sale has none: the card says to enter 0, and the return invoice takes the goods off what is owed.
- That return invoice: View Order asks for it until it is issued, and the return screen says that no money was given back (`pg_return_closed_before_payment()`: `local`, invoiced, `paid_at` 0). Before, it said "the money went back from the order screen".
- ERP off, or a sale that never had an invoice: it counts as paid.
- Its invoice was cancelled in the ERP: the receipts tied to the order are the most that goes back, 0 with none (`pg_return_counter_invoice_cancelled()`). Less what the goods kept come to (`return-refund-part-paid.md`). Invoiced again: that invoice's receipts alone count. Before, the card offered the whole total of a sale paid in part.
- Paid in full at the till (`orders.paid_at`) with no receipt written, its invoice cancelled: it counts as paid, as a sale the ERP never took money for.
- Store credit goes to the buyer's account (`pg_return_customer_id()`), never to `orders.user_id`, who is the operator; a walk-in customer has none.
- Stock moves only when the form says where the goods go (`order-returns-goods-into-stock.md`).

## Who cannot record one?
- The customer: My Account does not offer it, `order_return.php` is refused. An app may, for the shop: `order-returns-without-delivery.md`.

Tests: `tests/returns_counter_sale_test.php`.

Related: docs/memory/commerce/order-returns-scope.md, docs/memory/commerce/order-returns-staff-request.md, docs/memory/commerce/counter-sale-overview.md
