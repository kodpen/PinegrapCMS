---
name: decisions-made-product-494
description: Decisions made, product part 494 (2026-12-31, architect): a unit of a counter sale that was never handed over is refunded by lines on View Order, given from the till and recorded
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-493.md`.

## Which door refunds a counter sale's unit that was never handed over? (architect, 2026-12-31, issue #23899)
- How it came up: a sale paid in cash with units on pre-order. The buyer did not want one of them, and nothing but cancelling the whole sale gave its money back.
- The refund by lines on View Order. No goods come back, so it is not a return (the decision of 2026-12-25 stands: `decisions-made-product-370.md`).
- Only for a counter sale without a payment service, and as a record: Pinegrap sends no money, it is given by hand from the till and then recorded, in the words and steps of a return's refund by hand. An order paid through a service keeps today's door. Orders outside the counter (bank transfer, cash on delivery) are not decided here.
- One code path, `pg_order_refund_plan()`, `pg_order_refund_send()`, `pg_order_refund_follow()`: a record in place of the call to the service. It takes back what `decisions-made-product-372.md` lists.
- Never more than was collected on the sale's invoice, and what is owed for the goods kept comes off first, as in a return. A "Collect later" sale gives 0 and the unit comes off the debt. The cash rounding rule holds for the refund too.
- With the ERP on the return invoice opens with the same lines, then "Record a Payment" asks for the till.
- The unit leaves the units to hand over, goods kept for it go back on sale, and goods that come in later are not kept for the order.
- A person without the right to record money at the counter (`local_sale_can_cash()`) cannot write it, decided on the server.
- With the ERP off the door stays closed, and the screen says why: a refund by lines exists only with the ERP, and a sum would leave the unit waiting, so goods could be handed over whose money went back. The whole sale is cancelled instead. How lines are picked without the ERP is decided on issue #23931.
- The API does not change with it. No schema change.

Related: docs/memory/commerce/counter-sale-refund-by-lines.md, docs/memory/commerce/counter-sale-preorder.md
