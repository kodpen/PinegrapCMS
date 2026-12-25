---
name: prices-with-tax-books
description: "Prices include tax" (plan shop-prices-with-tax) in the books: the ERP invoice of an order, its returns and refunds, profit, and the reports take a line's amount without tax by the order's mark
---

## Which rule do the books follow?
- The order's own mark, `orders.prices_include_tax`, never the setting: an invoice drawn today for an order placed before the switch reads as that order was charged.

Related: docs/memory/commerce/prices-with-tax-rule.md, docs/memory/commerce/prices-with-tax-papers.md, docs/memory/erp/erp-discounted-order-vat.md
