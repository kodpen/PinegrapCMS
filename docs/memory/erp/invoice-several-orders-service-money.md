---
name: invoice-several-orders-service-money
description: Which receipt on an invoice of several orders is the money a payment service took for one of them: one measure for the order's ERP card and for all that asks the customer; known limits
---

## When is a paid order's money counted beside the receipts?
- Architect (2027-01-01, #24016): as long as the invoice holds no receipt of that order's own amount, nor one of the sum of its paid orders. Once it does, the receipts alone count. It is the order's ERP card's measure: while the card says the receipt is missing, the readers take the order for paid.
- Before, the larger of the paid orders' totals and the receipts was taken off: a customer who had paid all they were asked for was asked again for the order the service had taken (120.00 + 84.00 + 65.40, the 84.00 by a service, 185.40 received: 84.00 asked, now nothing).
- Reason: asking a customer for more than they owe is a heavier fault than asking too little for a while, and the store sees the open amount in Aging, on the invoice and on the card.

## Where is it asked?
- `erp_auto_receipt_shared_waiting()` (`includes/erp/auto_receipt_writer.php`, pure) over `erp_auto_receipt_shared_waits()`. `erp_overdue_orders()` hands each such order the receipts of its invoice (`receipts`).
- What is asked now: `erp_overdue_shared_asked()` through `erp_overdue_unpaid_documents()` (reminders, My Invoices, credit limit, bank lines, the invoice's e-mail). Its caller gives the document's real open amount, not its total.
- Day by day: `erp_overdue_shared_reductions()` (late fee, held money). An order is paid from the day the service took the money; a receipt counts from its own day, one taken back up to the day it was.
- The card's Record a Receipt opens the form with the order's own amount (`&amount=`), so the receipt written there is the one that ends the notice.

## What does the late fee count of an order cancelled without being paid?
- Architect (2027-01-01): from the day of the cancel (`orders.cancelled_at`) its amount is in no day's fee, whatever money came in, so each day's figure is the one the reminder asks. Receipts pay the orders that stand.
- The days before the cancel keep their figure, and a fee already written stays. An order with no day of its cancel kept is read as on those days: no day is made up.
- Architect (2027-01-01): held money keeps the cancelled order (`erp_held_money_paid_credits()` gives no day): its amount is in the account's balance until the shop cancels or returns the invoice; off the open invoices alone the customer's unmatched money read as 34.60 of 100.00, and the fee counted more than the reminder asks (confirmed 1, 2027-01-01).
- Restored, the order is owed for the days it was cancelled too: a restore clears the day.
- Before, a receipt was taken for the cancelled order's money first: the others paid, the fee went on over the cancelled amount, which the reminder did not ask for.

## What are the known limits?
- Booked without the service's commission (82.00 of 84.00): counted twice, so 82.00 too little is asked until the invoice is closed. The open amount and the notice stay. The right record is a receipt of the gross amount and the commission as an expense.
- Two orders of the same amount, one paid through the service, the customer pays the other: the receipt counts as the service's and that amount is asked for too much. A receipt names no order.

## What was weighed and not taken?
- Counting the service's money only until the receipts reach some sum: after a part payment of the rest it goes on asking too much.
- Marking the other orders paid at that moment: a part receipt is the invoice's. The service's receipt closes the invoice, and that marks them.

Tests: `tests/erp_shared_invoice_service_money_test.php`.

Related: docs/memory/erp/invoice-several-orders-money.md, docs/memory/erp/invoice-several-orders.md, docs/memory/erp/erp-auto-receipt-on-payment.md
