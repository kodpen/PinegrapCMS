---
name: return-payment-not-recorded
description: The refund date of a return whose order's payment is not recorded: what View Return, the Returns list, the daily reminder, the API and the customer's order page say (#20697)
module: returns
---

## What does a return say while its order's payment is not recorded? (#20697)
- The date and the reminder stay, since the money may be with the courier of a cash on delivery order. Staff read "Payment not recorded: check it, then refund or close the return" in place of "Refund due by" and "Refund overdue".
- The customer sees no date until a payment is recorded.

Related: docs/memory/commerce/return-refund-part-paid.md, docs/memory/commerce/order-returns-reminders.md, docs/memory/workflow/decisions-made-product-373.md
