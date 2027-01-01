---
name: invoice-several-orders-door
description: Where a person makes one invoice for several orders: "One invoice for the selected orders" on Orders without an Invoice, its review window, and the test that guards erp_invoices.order_id
module: erp_orders_one_invoice
---

## Where is one invoice for several orders made?
- Accounting › Orders without an Invoice (`erp_orders_to_invoice.php`): select the orders, "One invoice for the selected orders" in the bulk bar. For who may write in the ERP; the read-only accountant has no button and the POST refuses them.
- In the groups "waiting" and "before the books' start"; not in "Invoiced outside Pinegrap", whose orders the writer refuses.
- No other screen, API call or job makes such an invoice.

## What does the window show before anything is written?
- The account, the issue date (today), the series; each order with number, day and total; the sum; under "Not on this invoice" every refused order with its reason, none cut.
- `pg_erp_one_invoice_review()` asks `erp_invoice_orders_review()` and builds each order as the writer does, so a total that does not match is told here. Fewer than two orders left: the reason, and "Write the invoice" stays closed.
- The count (two to 50) is asked before the orders are read: the selection can be the whole list.
- Date and series are facts, not fields: Invoice an Order offers neither for an order's invoice.
- A warning where the account has an opening balance dated on or after one of the orders: the balance may already hold them.

## What does "Write the invoice" do?
- It posts the ids the window showed, not the selection, and calls `erp_invoice_from_orders()` alone. The writer reads the orders again under their locks: one that was paid or invoiced meanwhile falls out and is named in a warning; fewer than two left writes nothing.
- The list then shows the invoice's number as a link. The orders leave the list; a cancel of the invoice brings them back.

## How long does the review take?
- Sandbox, 50 orders of two lines: 0.1 s and about 480 queries, some ten an order (the facts and lines of each); ten orders 0.05 s. The list's own page is unchanged. (confirmed 1, 2026-12-31)

## What stops new code from reading `erp_invoices.order_id`?
- `tests/invoice_order_readers_test.php`: it scans every PHP file (`tests/helpers/invoice_order_scan.php`) for SQL that compares or takes the column and for `['order_id']` of an invoice's row, and fails on a function that is not in its list.
- Red: ask a reader of `includes/erp/invoice_orders.php` instead. A line is added to the list only where the header is enough, with the reason beside it (a counter sale never shares an invoice; the 0 is answered apart).
- The scan sees a row by the query that fills it or by its name (`$invoice`, `$parent`, `$doc`); a row handed to a function under another name escapes it.

## What does a refund of one of its orders ask?
- `pg_order_has_return()`: a return counts for the order whose line went back, not for the others. With foreign currencies off, `erp_receipt_money_invoice()` takes the currency and rate of the order's newest invoice, shared or its own: an order that has received money enters no shared invoice, so the money came in after an older cancelled one.

Related: docs/memory/erp/invoice-several-overview.md, docs/memory/erp/invoice-several-orders.md, docs/memory/erp/invoice-several-orders-screens.md, docs/memory/erp/erp-books-start-date.md, docs/memory/commerce/orders-bulk-payment-received.md
