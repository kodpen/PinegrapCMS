---
name: invoice-several-orders-outside
description: An invoice of several orders outside the panel: order_ids of the ERP API and its webhooks, outbound orders, Xero and QuickBooks, the personal data export, the counter sale
---

## How does the API name the orders of an invoice?
- `order_id` is the order of an invoice of one order and 0 on an invoice of several; `order_ids` lists every order (`erp_invoice_orders()`), empty on a typed one.

Related: docs/memory/erp/invoice-several-orders.md
