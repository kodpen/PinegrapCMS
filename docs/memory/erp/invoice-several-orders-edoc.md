---
name: invoice-several-orders-edoc
description: An invoice of several orders as an e-document: what Paraşüt and İşbaşı are told of its orders, how its total is kept there, and the order screen's Paraşüt buttons on an order that shares an invoice
module: parasut
---

## Whom do the drivers ask which orders an invoice stands for?
- `includes/erp/invoice_orders.php` ([[invoice-several-orders]]), never `erp_invoices.order_id`: it reads 0 on an invoice of several orders, as on a typed one.

Related: docs/memory/erp/invoice-several-orders.md, docs/memory/erp/erp-edoc-overview.md
