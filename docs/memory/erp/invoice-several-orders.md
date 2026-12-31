---
name: invoice-several-orders
description: Which orders an invoice stands for (includes/erp/invoice_orders.php): on its header or on its lines (erp_invoice_items.order_id), when it is typed, what a writer of lines sets
---

## Where does an invoice say which orders it stands for?
- An invoice of one order names it on its header (`erp_invoices.order_id`), and each line names it too (`erp_invoice_items.order_id`). Lines written before 2026.11.0's step 11.0.465 hold 0 and are read through the header; no row is filled.
- An invoice of several orders holds 0 on the header and an order on every line; each of those orders holds the invoice in `orders.erp_invoice_id`. `erp_invoice_from_orders()` writes one; no screen calls it yet.
- A typed invoice (written by hand, by a repeat or over the API) holds 0 in both.
- A cancel frees the orders (`orders.erp_invoice_id` = 0) and leaves the lines as they are, so the paper still says whose they were.

## How is one invoice written for several orders?
- `erp_invoice_from_orders($order_ids, $options)` in `includes/erp/order_bridge.php`: two to 50 orders of one account, one currency and one price mode, on which nothing was received yet. Each refused order is named with its reason; with fewer than two left nothing is written.

## Who is asked?
- `includes/erp/invoice_orders.php`, never the header's column alone: it reads 0 on an invoice of several orders, as on a typed one.
- `erp_invoice_orders($invoice)`: the orders, in the order of the lines. The row given must hold `id` and `order_id`. `erp_invoice_orders_from($invoice, $lines)` does the same from lines already read.
- `erp_invoice_line_order($invoice, $line)`: a line's order.
- `erp_invoice_is_typed($invoice)` and `erp_invoice_typed_sql($alias)`: no order on the header and none on a line. Such a sales invoice takes its goods out of stock; one from orders does not, the orders took them.
- `erp_invoice_of_order($order_id)`: the order's sales invoice that is not cancelled, by its header or by a line; `erp_invoice_for_order()` asks it. Order 0 has none (before, it answered with any typed invoice).

## What does a writer of invoice lines set?
- `erp_invoice_line_order_set_sql($order_id)` in the `INSERT`: empty while the column is missing, so an invoice is written before the upgrade has run too.
- Order's invoice (`erp_invoice_from_order_locked()`): the order. Typed invoices, drafts, repeats, quotes and purchase orders (`erp_invoice_draft_save()`): 0.
- A return (`erp_invoice_return()`) writes 0 on its lines and takes the header from its invoice. For an invoice of one order that is right. For one of several orders both would be 0 and the return would read as typed: its lines have to take the order of the line they give back before such an invoice can be written.

## What happens while the column is missing?
- Files land before the upgrade runs. `erp_invoice_line_orders_ready()` is false then, no statement names the column, and the header answers alone, as before.

Related: docs/memory/erp/erp-order-documents-flow.md, docs/memory/erp/erp-books-start-date.md, docs/memory/erp/erp-stock-moves-and-cost.md, docs/memory/workflow/decisions-made-schema-145.md
