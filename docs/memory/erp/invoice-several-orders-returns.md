---
name: invoice-several-orders-returns
description: Returns and cancel of an invoice of several orders: which order a credit note's line names, how one order's own lines are found, what a cancel frees
module: returns, return_tickets, shipment_correction
---

## Which order does a credit note name?
- Each line of a return invoice names the order of the line it gives back (`erp_invoice_line_order()`); its header repeats its invoice's, so it is 0 for an invoice of several orders.

## What does a cancel free?
- `erp_invoice_cancel()` frees every order `erp_invoice_orders()` names: each waits on Orders without an Invoice again.

Related: docs/memory/erp/invoice-several-orders.md
