---
name: erp-purchase-order-changed-later
description: What of an ERP purchase order can still change after it was sent or part of its goods came in: the expected day of a partly received order, the warning that the supplier has the old one (#22996)
---

## What can still change once goods have come in?
- The expected day alone, while the order is `partial`: the card "Expected delivery" on the order's screen, `erp_purchase_order_expected_save()`, announced as `erp.purchase_order.changed`. Not before the order's date; empty when no day is agreed.
- Before, nothing could: the order stayed late against the first day for ever (`erp_purchase_order_late_count()`), and a reminder e-mail asked for the rest by a day that had passed.
- `POST /erp/purchase-orders/{id}` moves it too, with the same function, when `expected_date` is the only field sent (#23130). Any other field on a `partial` order, and every change of a `received` or `cancelled` one, answers 409 `purchase_order_not_editable`. The assistant has no tool that writes a purchase order.

## What when a sent order is changed?
- It stays `sent`, and the screen warns that the supplier has it as it was and that it is to be e-mailed again: `resend` in what `erp_purchase_order_save()` answers, true when `sent_at` is set and the paper reads otherwise.
- `erp_purchase_order_same_paper()` compares the supplier, dates, currency, notes and the printed fields of the lines; never the exchange rate, nor the stored JSON, whose fields change order at every save.

Related: docs/memory/erp/erp-purchase-orders.md, docs/memory/erp/interior-designer-hunt.md
