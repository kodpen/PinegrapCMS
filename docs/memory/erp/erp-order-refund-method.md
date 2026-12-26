---
name: erp-order-refund-method
description: The Payment Method "Record the refund" opens Record a Payment with: the one the order's receipt came in with, of several the one most of the money came in with (#20963)
---

## Which method does "Record the refund" open the form with?
- The one the order's money came in with: that of the receipts on its invoice or recorded for the order (`erp_order_flow_refund_method()`, `includes/erp/order_flow.php`).
- Several receipts with different methods: the form takes one, so the method most of the money came in with, added up by method in the home currency; of two alike the later receipt's. The person can change it on the form.
- No receipt tied to the order: the order's own payment method, Card or Cash.
- Before (#20963) only the order's method was asked, so an order paid by bank transfer opened with Cash, and the cash book said the money left the bank as cash.

Test: `tests/erp_order_refund_method_test.php`.

Related: docs/memory/erp/erp-order-cancel-and-refund.md
