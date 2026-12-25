---
name: erp-parasut-product-card-code
description: The code of a new Paraşüt product card is the SKU; a card refused with its code is asked for once more without it; the SKU behind the name on an invoice line
module: parasut
---

## What stands in the card's code?
- The SKU (`products.name`), whole, on a new card only; a card already kept is not updated. Before, no code was sent. `products.code` is the image block, never a code.
- Paraşüt's rule for the field (length, unique) is not known, so a code never stops an invoice: a card refused with 400 or 422 is asked for once more without its code (`parasut_product_body_without_code()`). After no answer or a 5xx it is not: the card may be there.
- An invoice line's description carries the SKU in brackets behind the name, unless the name says it (`erp_edoc_parasut_line_text()`).

Related: docs/memory/erp/erp-parasut-product-card.md, docs/memory/erp/erp-isbasi-product-card.md, docs/memory/commerce/orders-table-columns.md
