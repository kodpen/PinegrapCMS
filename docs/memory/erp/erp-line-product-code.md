---
name: erp-line-product-code
description: The product's code (Product ID / SKU) under a line's name on the ERP papers and screens: the template field, where it is read from, when a line prints none (#19416)
---

## Which papers print a product's code?
- The invoice, the return, the quote, the purchase order and the delivery note, in small type under the line's name, through the shipped templates' `lines` field `.product_code`.
- A shop's own saved template stays as it is; the field is in its placeholder list.

## Where is the code read from?
- From the line's product as it is now (`products.name`, the panel's Product ID / SKU); nothing is stored on the line. A line without a product, or whose product was deleted, prints none.

Related: docs/memory/erp/erp-invoice-document-pdf.md, docs/memory/erp/erp-document-archive.md
