---
name: erp-order-reverse-hunt
description: Bug hunt of a cancelled or refunded order's way into Accounting (order_refund.php, the reverse steps of order_flow.php): what was fixed, what read clean, what was left
---

## Which area was hunted?
- The order screen's documents card's two reverse steps (Return or cancellation, Refund of the money), the card's invoice cancel, re-invoicing after a cancel, the refund by lines (`includes/erp/order_refund.php`) and the money owed per order (`erp_order_flow_money()`).
