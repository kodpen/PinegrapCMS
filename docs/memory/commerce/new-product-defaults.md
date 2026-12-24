---
name: new-product-defaults
description: What a new product starts with when nobody said: one function for Create Product, Import Products, the Site API, the Workspace, the shop import and supplier feeds; taxed unless it is a gift card
---

## Is a new product taxed when nobody said?
- Yes, through every door: `pg_new_product_defaults()` (`includes/fn/new_product_defaults.php`) says so once. A gift card is not (`gift-card-product-tax.md`).
- Architect (2026-12-24): products imported without a `taxable` column were stored untaxed, nothing said so, and the orders carried no VAT.
- An updated product keeps its value; products stored before are not changed.

Related: docs/memory/commerce/gift-card-product-tax.md, docs/memory/commerce/product-shipping-zones-default.md
