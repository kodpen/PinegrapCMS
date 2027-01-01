---
name: erp-overdue-cancelled-order
description: The open invoice of a cancelled order: no reminder, text message or late payment fee to the customer; what the digest, My Invoices and Edit Invoice say of it (#23123)
---

## Is the customer reminded of a cancelled order's open invoice?
- Architect (2026-12-29): no letter, no text message and no late payment fee. The order is off, and what is open is the shop's work: cancel the invoice or return it. Before, the customer was asked to pay for goods they never got (#23123).
- An assistant's reminder follows the letters' rule: its card names the other invoices alone, and with no other it is refused with "its order was cancelled" (`ws_reminder_reasons()`).
- The late fee takes the whole invoice off on its due date (`erp_late_fee_order_facts()`), for a fee not charged yet; one already charged stays.

## Who still shows it?
- My Invoices, the balance, the credit limit and Aging: it stands in the books until it is cancelled or returned.
- The shop's own digest lists and announces it, with the words that its order was cancelled. Edit Invoice says the same under Reminders.

## Where is it decided?
- `erp_overdue_asked_of_customer()` (`includes/erp/notify.php`) is what a customer may be asked for: `erp_overdue_unpaid_documents()` less the orders `erp_overdue_cancelled_orders()` names, less what the money on the account pays. `erp_overdue_unpaid_documents()` itself keeps the cancelled order's invoice, as My Invoices and the credit limit read it.
- `erp_overdue_notify_sort()` sets the account's money against such an invoice after all the others: otherwise it took the money that pays the invoice the letter asks for. Of an invoice of several orders the cancelled ones' part alone is weighed so (`cancelled_open`, `cancelled_left`).

Tests: `tests/erp_order_paid_or_on_road_test.php`, `tests/erp_overdue_customer_account_test.php`, `tests/workspace_reminder_reasons_test.php`.

Related: docs/memory/erp/erp-overdue-reminders.md, docs/memory/erp/erp-order-paid-invoice-open.md, docs/memory/erp/erp-late-fee.md
