---
name: erp-order-refund-currency
description: In which currency the order card's "Refund of the money" step works out what the store owes back and opens Record a Payment, for an order charged in another currency (#19397)
---

## In which currency is the owed money worked out? (#19397)
- In the currency of the order's invoice: `erp_order_flow_money()` (`includes/erp/order_flow.php`) names it as `currency`, and the step prints it. An order in the home currency reads its `amount_base` figures as before.
- Why: in the home currency, receipts and payments of different days carry different rates, so what the rate did counted as money owed. 100.00 EUR in at 1.12 on an invoice at 1.10 asked for 112.00 USD back, and a part refund never ended ("$0.20 came in for this order and the store owes it back").
- The rate's part is no debt to the customer: it is an exchange difference on the account (`erp_fx_square_settle()`), whether the rate rose or fell.

## What if the order's money is in more than one currency?
- A receipt, a payment or store credit in the invoice's currency counts as it is; one in another currency by its home value at the invoice's rate (`erp_order_flow_in_currency()`), as `erp_store_credit_order_money()` does for store credit. Home money that came in and went back so cancels out exactly.
- An order whose cancelled invoice was in one currency and its new one in another is worked out in the new one's. Each payment already made is listed in the currency it was paid in.

## And the guess from the account's credit?
- Only when nothing tied to the order says what came in ([[erp-order-cancel-and-refund]]). For a foreign invoice the credit is the account's position in that currency (`erp_fx_square_position()`) plus the rest of its balance at the invoice's rate, at most the invoice's total less the store credit given.

## What does Record a Payment open with?
- The amount and its currency (`&currency=` beside `&amount=`); the form presets the code only when the ERP takes that currency.
- Foreign currencies off, or that currency not among the ERP's: a payment in it is refused (`erp_post_receipt_check()`), so the form opens with the home value at the invoice's rate and the step says so. Never the same number in the home currency.

Tests: `tests/erp_order_flow_test.php`. Related: docs/memory/erp/erp-order-invoice-currency.md, docs/memory/erp/erp-receipt-foreign-invoice-switch-off.md
