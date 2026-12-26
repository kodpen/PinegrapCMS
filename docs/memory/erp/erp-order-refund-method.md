---
name: erp-order-refund-method
description: The Payment Method "Record the refund" opens Record a Payment with: the one the order's receipt came in with, of several the one most of the money still to give back came in with (#20963)
---

## Which method does "Record the refund" open the form with?
- The one the order's money came in with: that of the receipts on its invoice or recorded for the order (`erp_order_flow_refund_method()`, `includes/erp/order_flow.php`).
- Several receipts with different methods: the form takes one, so the method with the most money still to give back: added up by method in the home currency, less the payments already recorded from the order by the same method; of two alike the later receipt's. Counting only what came in offered Bank transfer again after the whole transfer had gone back and only the cash was owed. The person can change it on the form.
- No receipt tied to the order: the order's own payment method, Card or Cash.
- Before (#20963) only the order's method was asked, so an order paid by bank transfer opened with Cash, and the cash book said the money left the bank as cash.

Test: `tests/erp_order_refund_method_test.php`.

Related: docs/memory/erp/erp-order-cancel-and-refund.md
