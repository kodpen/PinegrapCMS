---
name: product-recall-hunt
description: Bug hunt (2026-12-23) of a product recall: a variant off sale at once, its buyers and recipients found and told, the pieces taken back; what was fixed, read clean and left
module: returns, order_page_list
---

## How does a shop find who bought a recalled product?
- All Orders with the exact product filter (`order-list-product-filter.md`), narrowed by date; the variant is a product of its own, so the filter names it alone.

Related: docs/memory/commerce/product-off-sale-hunt.md, docs/memory/commerce/order-returns-hunt.md
