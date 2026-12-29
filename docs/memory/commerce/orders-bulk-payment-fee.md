---
name: orders-bulk-payment-fee
description: Fee kept from the payment in the Orders list's Payment Received dialog: a carrier or payment service that pays out less than the orders cost, the expense it becomes, tax rate, supplier, refusals
module: order_payments_bulk
---

## What happens with the fee a carrier or a payment service keeps?
- Orders list › Payment Received › "Fee kept from the payment" (#19402). The buyers paid in full, so each receipt is for the full amount and closes its invoice; the fee is one expense, paid from the same till on the same date (`erp_expense_save()`). The till then holds what arrived, and the cost shows in the profit report.
- Architect (2026-12-24): the words name no carrier alone, since a payment service or a marketplace pays out less its fee the same way everywhere.
- The amount typed is the sum kept, tax included; the tax rate is optional and empty is none. The category is required, "Bank fees and commissions" chosen where the shop has it.
- The expense's supplier is the carrier's name when one carrier took the parcels of all the orders (`pg_order_payments_carrier()`), else empty.
- The dialog shows the sum, the fee and what arrives while the fee is typed, read as `erp_kurus()` reads it: 0.080 is 0.08, not 80 (#23445, `tests/order_payments_fee_reading_test.php`).

## When is there no fee box?
- With the ERP off, without the right to record receipts, without an active till, or while the orders to record are in more than one currency.

## What is refused, and when?
- Before the first receipt (`pg_order_payments_fee()`): a fee above the sum, a minus, no number, no category, a locked date. Nothing is recorded then.
- The expense is checked there without its payment: a cash till holds too little until the receipts are in it.
- After the run (`pg_order_payments_fee_record()`): when the receipts that went into the till do not reach the fee (orders without an invoice, failed ones, a second press), the fee is not recorded and the list says so.

Tests: `tests/order_payments_bulk_test.php`.

Related: docs/memory/commerce/orders-bulk-payment-received.md, docs/memory/erp/erp-expenses.md
