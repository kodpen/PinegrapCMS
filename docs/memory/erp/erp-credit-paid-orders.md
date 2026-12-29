---
name: erp-credit-paid-orders
description: A paid order and the ERP credit limit: its open invoice without a receipt does not weigh (#23287), nor a paid order without an invoice (#23047); how money on the account is not counted twice
module: cash_on_delivery
---

## Does the open invoice of a paid order use the credit limit?
- Architect (2026-12-29): no. The customer paid, the shop has still to write the receipt; the limit asks what the customer owes. Before, a customer who had paid was refused a new order on account until staff wrote the receipt (#23287).
- Which invoice is of a paid order is asked of the reader My Account and the reminders use (`erp_storefront_paid_ids()`, over `erp_overdue_unpaid_documents()`), and what comes off is `erp_storefront_paid_orders_off()`: no second rule. A part the gift cards left unpaid still weighs, and so does the invoice of a cancelled order that was never paid.
- `includes/erp/credit_paid_orders.php`: `erp_credit_paid_positions()` gives the sum by account. `erp_credit_owed()` takes it off and answers it as `paid`; the SQL twin `erp_credit_owed_sql()` gets the same figures as a `CASE`, as they cannot be summed in SQL. `erp_credit_held_select()` adds `paid_position` for a list's rows.
- The refusal of a typed invoice of such an order weighs only what it adds (`erp_credit_adding()`).
- Edit Account names the sum beside "Owed, as the limit counts it": "Paid orders without a receipt yet". The ledger balance, the statement and Aging do not change.
- The locked check at issue drops the paid part when the account's balance moved since it was read: it may refuse once too often, never let a debt through.

## Does a paid order on account without an invoice still use the limit? (#23047)
- No. An unpaid one counts whole; a paid one only up to the money that stands on the account with no document to take it (`erp_storefront_paid_orders_held()`, `erp_storefront_unallocated()`). Such money may be the order's receipt, which has lowered the balance already, so the payment frees the limit once. Before, it counted whole.
- The balance alone does not tell whether a receipt was entered: an open invoice hides it, a deposit to be given back looks like one.
- Money in the order's own currency is met first, at the rate it was booked at. A typed invoice's own order takes its receipt with it.
- Kept: money held for another reason (store credit, part of an unpaid order) is taken for the paid order's receipt, so the limit is freed later, never twice. A receipt matched to another open invoice pays that invoice.
- A cancelled order leaves the sum; a return needs an invoice.

Tests: `tests/erp_on_account_paid_test.php`, `tests/erp_credit_waiting_orders_test.php`.

Related: docs/memory/erp/erp-credit-owed.md, docs/memory/erp/erp-order-paid-invoice-open.md
