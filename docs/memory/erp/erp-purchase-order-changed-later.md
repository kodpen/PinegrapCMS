---
name: erp-purchase-order-changed-later
description: What of an ERP purchase order can still change after it was sent or part of its goods came in: the expected day of a partly received order (#22996)
---

## What can still change once goods have come in?
- The expected day alone, while the order is `partial`: the card "Expected delivery" on the order's screen, `erp_purchase_order_expected_save()`, announced as `erp.purchase_order.changed`. Not before the order's date; empty when no day is agreed.
- Before, nothing could: the order stayed late against the first day for ever (`erp_purchase_order_late_count()`), and a reminder e-mail asked for the rest by a day that had passed.
- The API still answers 409 `purchase_order_not_editable` for it.

Related: docs/memory/erp/erp-purchase-orders.md, docs/memory/erp/interior-designer-hunt.md
