---
name: invoice-several-orders-screens
description: An invoice of several orders on screens, in print and mail - lines under their order, search by any order, an order's part, what it allows (#23822)
---

## How does a screen show an invoice of several orders?
- It names every order: the "Orders" line and the group rows of the Lines table on `edit_erp_invoice.php`, the Order column of the invoices list, the accountant's pack, the exports, Files, My Invoices (`__invoice_order_number`). `erp_invoices_order_numbers($rows)` fills `order_number` for a list in one read.
- The lines stand under "Order <number>, <day>" on the invoice's screen, in print and in the PDF (`erp_invoice_lines_headed()`); the mail lists the orders, each with its part of the total. The grouped Lines table is not sortable.
- An invoice of one order and a typed one get no heading and print and mail as before.
- The PDF kept at issue is the document: a change of the headings shows only on invoices issued after it.

## Which function answers which question?
- All in `includes/erp/invoice_orders.php`; no screen asks `erp_invoices.order_id` whether an invoice is typed. Typed: `erp_invoice_is_typed()`. Its orders: `erp_invoice_orders_read()` for many, `erp_invoice_orders_named()` for one. An order's invoice: `erp_invoice_of_order()`; after a cancel `erp_invoice_last_of_order()`. In SQL: `erp_invoice_orders_in_sql()`.
- The mail and My Invoices still read the header's order for what only an order invoiced alone has: the open difference of an exchange order.

## What does an order's screen say about a shared invoice?
- The invoice step shows its number and whole total, then "It also stands for …; this order's part is …". The part is `erp_invoice_order_share()`: its lines after discount, with tax, less withholding; the parts add up to the total.
- Money is counted over all orders of the invoice, and an order is owed no more than its own lines that came back.
- Cancelling one of the orders never offers to cancel the shared invoice: the return invoice is offered, with a sentence; `erp_order_flow_run()` refuses `invoice_cancel` too.
- An assistant's `unbill` is refused with the same sentence (`erp_order_flow_shared_kept()`). `return_inv` gives back this order's lines alone (`erp_order_flow_return_rest()`); "returned in full" and "fully refunded" are measured by its part.
- The delivery note is asked for by order, never by the shared invoice, on the order's screen and in the invoice's three-dots menu (one entry per order).

## Which search finds it?
- The invoices list and Files find it by the number of any of its orders; the orders list finds each of its orders by the invoice's number.

## What may be done with it?
- What an order's invoice allows, never what a typed one does: no Copy, no repeat (`invoice_recurring.php`), no draft form.
- India's papers (`india_papers.php`) read all its orders: the place of supply names each place, and the title (bill of supply, or invoice and bill) goes over the goods of all of them; where one order's goods are not told it stays an invoice. The first order never speaks for the others.
- The mail and the PDF are in the orders' language when all were placed in one, else in the account's.

Related: docs/memory/erp/invoice-several-orders.md, docs/memory/erp/erp-order-documents-flow.md
