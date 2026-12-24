---
name: erp-order-refund-currency
description: The order card's "Refund of the money" step counts what is owed in the invoice's currency and opens Record a Payment in it; what the rate did is never owed (#19397)
---

## In which currency is the money owed back on an order counted?
- In its invoice's: 100.00 EUR that came in is 100.00 EUR to give back, whatever the rate was on the day of the order, of the receipt or of the refund (`erp_order_flow_money()`, `includes/erp/order_flow.php`).
- Before (#19397) home currency figures of different days were taken off each other: 100.00 EUR came back as 112.00 in the home currency, and a part refund already paid still "owed" 0.20.
