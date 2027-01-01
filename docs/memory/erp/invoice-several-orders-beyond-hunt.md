---
name: invoice-several-orders-beyond-hunt
description: Bug hunt of an invoice of several orders as the rest of the site reads it (2026-12-31, #24006): late fee, reminders, invoice e-mail, bank lines, a receipt taken back; what read clean, what was left
---

## What was hunted, and how?
- What starts from the invoice or the account and not from the order; an order's own figures were walked before (`one-invoice-several-orders-hunt.md`).
- Twins on a sandbox: three orders with an invoice each and once on a shared one, through the same events on the same days; the account's balance, credit limit, My Invoices, reminder, late fee, aging and the orders' paid marks compared after each step.

## What was fixed? (#24006)
- A late fee was charged on an order paid through a service or cancelled, for the days before its goods came back: only the rest of it was off. `erp_overdue_orders()` now gives each such order its `returns` by day, and the order is off from its own day, the return from its day.
- A cancelled receipt or a bounced cheque put the order given back in full to "waiting for payment" too, and the next receipt left it there for good. It keeps its mark (`erp_invoice_refresh_paid()`), and the question before the cancel does not name it.
- The money held on the account paid the whole invoice, a cancelled order's part too, before the reminder counted: the customer was asked for that much more. The cancelled part (`cancelled_open`) is weighed after all other documents.
- The invoice's e-mail asked for the money of orders already paid through a service, also when all of them were (`erp_mail_invoice_orders_asked()`).
- A bank line of what the unpaid orders come to found no invoice (`erp_bank_open_shared_invoices()`).

## What read clean?
- On twins (confirmed 1, 2026-12-31): part and full receipts, a cheque that bounced, an invoice in euro, money freed after a return and put on a later invoice, a refund paid out after it, a second invoice of the account beside it.
- Opened with no error: Edit Invoice in five states, the account, Aging, Cash Flow, the invoices list, the accountant's pack, Record a Receipt, Return an Invoice.
- Read only: Paraşüt and İşbaşı (a return goes to neither), Xero and QuickBooks payments and payouts, webhooks, the API's invoice, delivery notes, the personal data export, flows that start on an invoice.

## What do the twins show that is decided?
- A part receipt pays no order of a shared invoice, while with an invoice each the oldest is paid (`invoice-several-orders.md`, rule 3).

## What was left?
- One order paid through a service and the customer pays the rest: they are asked for the first one again until its receipt is written, as only the larger of the two sums is taken off (issue #24016, needs a decision).
- Not tried: a real e-document or accounting service.

Related: docs/memory/erp/one-invoice-several-orders-hunt.md, docs/memory/erp/invoice-several-orders-money.md, docs/memory/erp/erp-overdue-cancelled-order.md
