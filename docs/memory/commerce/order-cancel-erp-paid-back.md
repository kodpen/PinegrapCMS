---
name: order-cancel-erp-paid-back
description: "An order's cancel counts what the ERP card's Refund of the money already paid back: no void over it, the rest left to staff by amount, nothing asked for once all went back (#24020)"
module: ecommerce, order_cancel_paid_back, store_credit_refunds
---

## What does a cancel do with money already paid back from the ERP card?
- It counts as a refund of a part does (`order-cancel-refunded-payment.md`). A void takes no amount, so none is sent: the payment is left to staff with what is still owed. Of $119.85 with $39.95 paid out of the till, $79.90 (#24020, PR #24032).
- All of it paid back: the cancel does nothing with the payment. No void, no refund flag, no notice, no refund sentence in the e-mail or on the customer's page; Restore is refused, as after a refund in full (`pg_order_refunded_in_full()`).
- What gift cards paid is told apart as ever: it can set the flag alone.

## Which symptom did it fix?
- "Refund of the money" on the order's ERP card moves no `refunded_amount`, so the cancel voided the whole payment: the customer had $159.80 of $119.85. A bank transfer sent back whole was flagged, and the notice asked for it once more.

## Who works it out?
- One measure: `pg_credit_refund_cancel_owed()`'s `sent`, which the Refund Pending banner names (`refund-credit-after-till.md`). No second sum.
- `pg_order_cancel_paid_back()` (`includes/fn/order_cancel_paid_back.php`, loaded where needed) takes it off the plan by `pg_order_refund_left()`, which a refund and the rest of a return read too (#24134, #24144); `pg_order_cancel_settle()` asks it, so the order screen, the Orders list, the customer, the Site API, the Workspace and a flow give one answer.
- Asked again under the payment refund lock just before the void: a payment recorded while the order is being cancelled stops it.
- `pg_refund_elsewhere_cancel()` and the API's gate for a connection by sign-in (`api-moves-money-path.md`) read `pg_order_cancel_settle()` and keep no plan of their own.

## What does not count?
- A payment cancelled in the ERP; one recorded to the account without the order; another order's on an invoice of several orders.
- A payment that only records a refund the order counts already: one recorded after that refund. One recorded before it is other money and counts (`order-refund-after-erp-paid-back.md`, #24144).
- The till's own payment for a refund that came back and was not sent again: the customer has nothing of it.

## What does the Orders list say?
- After a part went back its notice names the sum: "To give back by hand: $79.90.", for several orders with each number (`pg_order_cancel_left_text()`).

## And with the ERP off?
- What it recorded before stays paid back, so it still counts.

Tests: `tests/order_cancel_payment_test.php`, `tests/customer_order_cancel_test.php`, `tests/api_plugin_scopes_test.php`. Tried on a sandbox with a stand-in service: part and all, card and transfer, a deposit, gift cards beside, EUR, a shared invoice, the ERP off, restored and cancelled again (confirmed 1, 2027-01-01).

Related: docs/memory/commerce/order-view-erp-paid-back.md, docs/memory/commerce/order-cancel-refunded-payment.md, docs/memory/commerce/payment-refunds.md, docs/memory/commerce/order-cancel-deposit-owed.md
