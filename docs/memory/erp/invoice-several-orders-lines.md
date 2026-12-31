---
name: invoice-several-orders-lines
description: What a writer of invoice lines puts in erp_invoice_items.order_id (order's invoice, typed, return), and how it is read while the column is missing
---

## What does a writer of invoice lines set?
- `erp_invoice_line_order_set_sql($order_id)` in the `INSERT`: empty while the column is missing, so an invoice is written before the upgrade has run too.
- Order's invoice (`erp_invoice_from_order_locked()`): the order. Typed invoices, repeats, quotes and purchase orders: 0.
- A return (`erp_invoice_return()`) writes 0 on its lines and takes the header from its invoice. Right for one order. For several both would be 0 and the return would read as typed: its lines have to take the order of the line they give back.

## What happens while the column is missing?
- `erp_invoice_line_orders_ready()` is false then, no statement names the column, and the header answers alone, as before.

Related: docs/memory/erp/invoice-several-orders.md
