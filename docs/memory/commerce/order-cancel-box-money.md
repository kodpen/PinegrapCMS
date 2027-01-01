---
name: order-cancel-box-money
description: The figure the cancel box's payment line names is the one the cancelled order's screen names: less what a till paid back, and a counter sale's money that goes back by hand
module: order_cancel_box
---

## Which money does the payment line name?
- What the cancelled order's screen will name: `pg_order_cancel_box_payment()` (`includes/fn/order_cancel_box.php`, pure) puts `pg_credit_refund_cancel_owed()` into the plan before it is worded; the store credit offer reads the same figure.
- A part paid back from the order's ERP card ("Refund of the money") moves no `refunded_amount`, so the plan does not know it. The box: "$39.95 of the payment was refunded already. The remaining $79.90 …". Before, it asked for the payment as if whole.
- A counter sale paid in full names no method, so the cancel flags nothing (`order-cancel-deposit-owed.md`). The box asks the Payment card what it will say once cancelled (`pg_order_view_counter_payment()`): when its note asks for the money, "Give the amount back to the customer." Before, no line. "Collect later" with nothing received: no line.
- A void is not sent once a till paid a part back, and the box says so: the part as refunded already, the rest by hand (`order-cancel-erp-paid-back.md`).

## How is it checked?
- `tests/order_cancel_effects_test.php`. On a sandbox: read the box, cancel, compare with the Refund Pending banner and the counter sale's Payment card.

Related: docs/memory/commerce/order-cancel-box-effects.md, docs/memory/commerce/refund-credit-after-till.md, docs/memory/commerce/counter-sale-order-screen.md
