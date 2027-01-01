---
name: counter-sale-refund-by-lines
description: A counter sale paid without a payment service is refunded by lines on View Order: the money is given from the till and recorded; which orders, how much, the ERP's hand-over, who may
module: order_refund_till
---

## How is one unit of a counter sale refunded that was never handed over?
- View Order > Refund, by lines, then "Record the refund" (#23899, PR #23923). No goods come back, so it is not a return. Before, a cash sale had no refund: the whole sale was cancelled, or a hand-over that did not happen was recorded and returned.
- Pinegrap sends no money: it is given by hand from the till or on the card terminal and then recorded. Decision: `workflow/decisions-made-product-494.md`.

## Which orders?
- A counter sale (`orders.type` `local`) that no payment service took money for (`pg_order_refund_till_order()`). An order paid through a service keeps its own refund; bank transfer and cash on delivery are no part of it.
- The API, the MCP and a Workspace change do not open it: only `'till' => true` in the ask of `pg_order_refund_plan()` does, and View Order alone sends it.

## Who may?
- `pg_order_refund_till_may()`: with the ERP on, `local_sale_can_cash()`. Asked by the button, the preview and the save.

## And with the ERP off?
- The door is open too (#23931): the lines are optional and their sum may be lowered (`order-refund-lines-without-erp.md`). Without a line it is a sum, and the window says that the waiting units go on waiting.
- Who may: whoever records the refund of a counter sale's return by hand (role below 3 or `manage_ecommerce`).
- No receipt is known there, so the most that goes back is what is left of the total.

## How is it made?
- The path of every refund by lines (`order-refund-by-lines-gives-back.md`): plan, lock, booking, what follows. `pg_order_refund_send()` books at once instead of asking a service, so there is no attempt. The row is `refund_type` `refund` with an empty `transaction_id` and the lines in its note.
- A sale without an invoice is refunded on the order's own lines (`pg_order_refund_lines_own()`).

## How much?
- With the ERP on, the lines' worth, at most what a return would give: collected on the sale's invoice less what the goods kept come to (`pg_order_refund_till_money()`, `return-refund-part-paid.md`). 129.78 with 100.00 paid, 36.08 taken off: 93.70 is kept, so 6.30. What the ERP card paid back already comes off too (`order-refund-after-erp-paid-back.md`).
- "Collect later": 0. The row is written with 0, the return invoice takes the units off what is owed, and View Order asks for it until it is issued (`erp_order_taken_off_unpaid()`). No e-mail goes out for 0.
- `refunded_amount` does not move with 0, so the window also carries how many units were given back (`given_was`): one opened earlier records nothing.
- Cash is rounded in the buyer's favour (`counter-sale-cash-rounding.md`): the window and the notice name the cash, the order keeps the exact amount.
- All of the money cancels the sale, as every refund by lines does ([[order-refund-cancels]]: not while cards still pay for goods left on it). A sale of 0 stays: its other units still wait.

## What follows with the ERP on?
- The return invoice opens with the same lines, then "Record the refund" on the documents card opens Record a Payment, which asks for the till.

## And the goods?
- The unit leaves the units to hand over; one kept for the order goes back on sale, unless a unit still owed needs it (`order-refund-stock.md`). Goods that come in later are not kept for it.
- Limit: on an unpaid sale, a return closed with 0 and a refund of 0 on the same line may count as one unit (`pg_credit_points_units_taken()`), so one unit more reads as to hand over.

Tests: `tests/order_refund_till_test.php`.

Related: docs/memory/commerce/counter-sale-preorder.md, docs/memory/commerce/counter-sale-returns.md
