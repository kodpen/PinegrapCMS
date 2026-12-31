---
name: one-invoice-several-orders-hunt
description: Bug hunt of one invoice for several orders (2026-12-31): five faults fixed (returns, paid mark, tax number, refund questions), what read clean, what was left
module: cash_on_delivery, order_tax_edit, refund_money_elsewhere
---

## How was it hunted?
- Twins on a sandbox: the same orders once with an invoice each and once on a shared one, put through the same events; an order's figures must be the same in both. Any difference was a fault.

## What was fixed? (#23944)
- Goods returned counted for no order: the return of a shared invoice has 0 on its header, and `pg_order_erp_returned_amount_sql()` asked the header alone. The amount due, the customer value, reminders, late fee and the most a refund may give were too high. It sums the returned lines that name the order.
- What an order received (`pg_order_erp_received_amount_sql()`) is its total less what was credited before `paid_at`; goods that go back later had been paid for. The parts come to the receipts to the minor unit.
- An order cancelled or returned in full was marked paid when the others were paid, so what waits for a payment ran for it. `erp_invoice_orders_given_back()` leaves it out: only money makes an order paid, as on its own invoice.
- The tax number could still be changed, and the number of event tickets lowered, on an order of a shared invoice (`pg_order_tax_edit_document()`).
- No question came when the money to be refunded already pays a later invoice: the other orders' money on the shared invoice hid it (`pg_refund_elsewhere_own_part()`; rule in `commerce/refund-money-used-elsewhere.md`).
- "Refund of the money" offered another order's refund on an order whose goods were credited before the payment. What the others were paid for and gave back is theirs first (`erp_order_flow_money_over()`).

## Why did the source test miss two of them?
- `invoice_order_readers_test.php` sees neither a table name put in from a variable nor a read through `erp_invoice_one_order_sql()`.

## What read clean? (confirmed 1, 2026-12-31)
- Sums of about 70 random invoices, USD and EUR, prices with and without tax, five tax rates, discount, shipping and surcharge: parts, lines, header, ledger and base value agree, also after random returns until nothing was left.
- Orders in another currency, two people pressing at once, a locked day, cancel and invoice again, delivery notes before and after a cancel.
- Refund by hand and as store credit, order profit, Profit and loss, VAT report, the API's invoice, the printed invoice, My Invoices.
- The review window, the invoice and the order's screen at 1,440 and 390 px, light and dark.

## What was left?
- The cancel window of View Order says the document card will offer to cancel the invoice; for a shared one it offers the return alone (issue #23953).
- The review window does not say that an order goes by another tax number than the account's; only the order's own screen does.
- Not tried: a real e-document service.

Related: docs/memory/erp/invoice-several-orders.md, docs/memory/erp/invoice-several-orders-returns.md, docs/memory/erp/invoice-several-orders-money.md, docs/memory/commerce/refund-money-used-elsewhere.md
