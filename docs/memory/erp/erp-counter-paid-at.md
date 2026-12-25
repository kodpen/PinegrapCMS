---
name: erp-counter-paid-at
description: orders.paid_at of a counter sale (PR #20359): when it is stamped, who leaves such an open invoice alone, "Counter payments to record", the way back when a receipt is cancelled, what stays as it was
module: local_order
---

## When does a counter sale carry `orders.paid_at`?
- With the ERP on, every counter sale paid now in full, at the till and through `POST /orders`, whoever sells it and whether a receipt is written or not (`pg_local_order_paid_now()`). "Collect later", a split and a total of 0 stamp nothing.
- With the ERP off nothing is stamped: the accounting sync reads `paid_at` there, and whether counter sales travel to a shop's bookkeeping software is a question of its own.
- Architect (2026-12-25): one meaning for the column (paid at the counter), so not only where the booking failed; never a new column, never the invoice's note. Sales made before stay as they are.

## Why?
- A cashier without the cash right, a receipt that failed and a shop with no till leave an open invoice after taking the money. Nothing told it from one still owed, so a buyer who had paid was reminded and could be charged a late fee.

## Who leaves such an invoice alone?
- The customer's e-mail and text, the late fee, held money and My Invoices: `erp_overdue_unpaid_documents()`, as for a paid web order.
- The digest, the Workspace follow-up and the flow event `erp.invoice.overdue`: `erp_overdue_without_counter_paid()`, the same condition asked of counter sales alone. A paid web order stays in them: its receipt is announced to the store on purpose.
- Edit Invoice says so in its reminder card (phase `counter_paid`), with the reminders off too.

## Where does the manager find them?
- Invoices, the due date filter, "Counter payments to record" (`filter=counter_paid`, `erp_counter_payments_to_record()`): counter sale, stamped, invoice still open.
- "The money was not taken" on its row (the right that records a receipt, a question first) puts a cashier's wrong press right: `erp_counter_payment_not_taken()` sets `paid_at` to 0 while the invoice is open and no money stands on it, asked again under the invoice's lock, with a Site Log line and an audit line. Access the sale opened stays.
- Recording the money sends the buyer no "payment received" mail (`pg_order_paid_mail_send()`).

## What when the receipt is cancelled or a cheque bounces?
- The invoice stops being paid and `paid_at` goes back to 0, as for a bank transfer (`pg_order_unmark_paid_sql()`): the amount is owed again and reminded. The window that asks first names the order and says reminders can go out again (`erp_txn_orders_to_wait()`, `erp_orders_waiting_text()`).

## What else reads it?
- The limit for cancelling unpaid bank transfers leaves counter sales out (`pg_transfer_cancel_first_payment_sql()`).
- The orders list's pill and its search word say "Payment to record" too (`pg_counter_sale_payment_pill()`).
- View Order says "Paid at the counter" with the pill "Payment to record"; the printed order never says "Unpaid"; a cancelled one says the money goes back by hand (`pg_order_view_counter_payment()`).
- The API's order gives `payment.paid_at` and `payment.to_record` (`pg_counter_sale_to_record_sql()`); the invoice gets its payment date; the buyer's order page shows its "Payment Received" step.
- Awaiting payment, cancel and refund, exports, bulk payments and reviews ask `payment_method`, which is empty on a counter sale: unchanged.

Tests: `tests/local_sale_payment_test.php`, `tests/erp_order_paid_or_on_road_test.php`, `tests/order_unmark_paid_test.php`.

Related: docs/memory/erp/erp-counter-sale-completion.md, docs/memory/erp/erp-order-paid-invoice-open.md, docs/memory/erp/erp-overdue-reminders.md
