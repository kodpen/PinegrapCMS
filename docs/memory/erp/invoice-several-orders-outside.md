---
name: invoice-several-orders-outside
description: An invoice of several orders outside the panel: order_ids of the ERP API and its webhooks, marketplace invoice links, Xero and QuickBooks, the personal data export, the counter sale
module: accounting_sync, accounting_sync_payout, accounting_sync_quickbooks, accounting_sync_xero, privacy_export, privacy_vat_ids
---

Every reader below asks `includes/erp/invoice_orders.php`; none reads the header's `order_id` as "the order". A file outside the ERP loads `includes/erp/bootstrap.php` first.

## How does the API name the orders of an invoice?
- `order_id` is the order of an invoice of one order and 0 on an invoice of several; `order_ids` lists every order, one entry for one order, empty on a typed invoice. Webhooks of `erp.invoice.*` carry both.
- `GET /erp/invoices?order_id=` finds the shared invoice under each of its orders (`erp_invoice_of_orders_sql()`).
- `order_ids` asks the right `order_id` asks: `erp:read` alone. `order_number` stays the number of the header's order: null on a shared invoice.
- A page of invoices reads its orders in one query (`erp_invoices_orders()`), never one a row.

## Which invoice link does a marketplace order get?
- Its invoice, own or shared: `mp_invoice_push_invoice()` for one order, `mp_invoice_push_invoices()` for a page. Each marketplace package is told once, with the same document's link and number.
- `mp_order_invoiced()` asks `erp_invoice_of_order()`, so an order on a shared invoice counts as invoiced.

## What do Xero and QuickBooks get?
- One document an invoice: the queue row is the invoice's (`erp_invoices`, its id), so several orders or a retry make no second one.
- Xero's Reference and QuickBooks' private note name every order's number (`pg_accounting_sync_order_numbers()`: "9001, 9002 +3" when the text would be too long; 200 characters for Xero, 3900 for QuickBooks). One order reads as before.
- Money paid back on an order (`accounting_sync_payout.php`) goes to a return invoice that names the order on its header or on a line. What is still open on a note is its total less what was paid back on all of its orders.

## How does a statement join another table's orders to their invoices?
- With `erp_invoices_of_rows_sql($table, $where)`, a UNION of the headers' orders and the lines'. A join on `order_id = … OR EXISTS (a line)` has no key: with 20,000 synced invoices and 2,000 payments out of one account it was stopped after 40 s, the UNION took 34 ms.

## What does the personal data export show?
- The person's invoices are those of their customer account. On a shared one `order_ids` lists only the orders that are the person's own; another person's order on the same account is not named.
- The VAT number erasure keeps the number of every order whose issued paper is stored, shared or not (`pg_privacy_vat_kept_orders()`).

## Does a counter sale or an order get a second invoice?
- No. `orders.erp_invoice_id` is this order's invoice, shared or not, and `erp_invoice_from_order()` refuses an order that has one ("order_invoiced"). A counter sale is never put on a shared invoice.

## Which file may read orders.erp_invoice_id directly?
- One that asks for this order's own invoice: `local_order.php`, `counter_sale.php`, `order_access_paid.php`, `workspace/watch.php`. The column holds the shared invoice's id on each of its orders.

Related: docs/memory/erp/invoice-several-orders.md
